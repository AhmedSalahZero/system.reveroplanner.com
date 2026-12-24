<?php

namespace Tests\Feature;

use App\Models\CompoundBuilding;
use App\Models\ProjectBuilding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  PropertyFormTest — the ONE property form, saved inside a study (single /
//  multi-building) and inside a phase of a compound.
//
//   - a property has 1+ uses; a floor keeps a subset and can never add a use the
//     property lacks; a unit's use comes from its floor;
//   - a unit has a Type that belongs to its own use, and an optional Position;
//   - a floor's units can never hold more saleable area than the floor supplies;
//   - the Land Use permit is checked by BUILDING AREA (BUA), use by use:
//     over -> the save is refused and rolled back; no permit entered -> no check;
//     a use the property does not touch is never blamed;
//   - add-on areas (roof, parking slots too) are saved;
//   - another company's floor type / property type is refused.
//
//  Worked example: plot 600 m² x 50% = 300 m² footprint. A floor at 100% x 1 = 300 m² built,
//  saleable 300 / 1.2 = 250 m². Permit residential: 10,000 m² land x 100% x 5% x 1 floor = 500 m².
// ══════════════════════════════════════════════════════════════════
class PropertyFormTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private $company;
    private $user;
    private int $projectId;
    private int $buildingId;
    private int $groundType;
    private int $apartment;
    private int $villa;
    private int $shop;
    private int $clinic;

    private function setUpStudy(string $setup = 'multi_building', array $uses = ['residential', 'commercial']): void
    {
        $this->company = $this->makeCompany();
        $this->user = $this->makeUser('company_admin', $this->company);
        $this->projectId = $this->insertRow('projects', [
            'company_id' => $this->company->id, 'name' => 'Palm', 'project_types' => json_encode($uses),
            'setup_type' => $setup, 'start_month' => '2026-01-01', 'duration_months' => 60, 'currency' => 'EGP',
        ]);
        $this->groundType = $this->insertRow('floor_types', ['company_id' => $this->company->id, 'name' => 'Ground Floor']);
        $this->apartment = $this->insertRow('property_types', ['company_id' => $this->company->id, 'category' => 'residential', 'name' => 'Apartment']);
        $this->villa = $this->insertRow('property_types', ['company_id' => $this->company->id, 'category' => 'residential', 'name' => 'Villa']);
        $this->shop = $this->insertRow('property_types', ['company_id' => $this->company->id, 'category' => 'commercial', 'name' => 'Shop']);
        $this->clinic = $this->insertRow('property_types', ['company_id' => $this->company->id, 'category' => 'medical', 'name' => 'Clinic']);

        $this->buildingId = $this->insertRow('project_buildings', [
            'project_id' => $this->projectId, 'name' => 'Tower', 'plot_area_sqm' => 600, 'count' => 1,
            'permitted_construction_percent' => 50, 'selling_structure' => 'per_floor', 'categories' => json_encode(['residential']),
        ]);
    }

    private function permit(string $use, float $share, float $pct, int $floors, float $land = 10000): void
    {
        $this->insertRow('project_lands', ['project_id' => $this->projectId, 'land_area_sqm' => $land, 'total_land_cost' => 1, 'payment_mode' => 'cash']);
        $this->insertRow('project_land_uses', ['project_id' => $this->projectId, 'category' => $use, 'land_share_percent' => $share, 'construction_percent' => $pct, 'max_floors' => $floors]);
    }

    private function unit(array $over = []): array
    {
        return array_merge([
            'category' => 'residential', 'property_type_id' => $this->apartment, 'position' => null,
            'name' => 'Flat', 'count' => 2, 'unique_count' => 0, 'saleable_area_sqm' => 100,
        ], $over);
    }

    private function floor(array $over = []): array
    {
        return array_merge([
            'floor_type_id' => $this->groundType, 'count' => 1, 'construction_percent' => 100, 'categories' => ['residential'],
            'saleable_conversion_mode' => 'divide', 'saleable_conversion_value' => 1.2, 'units' => [$this->unit()],
        ], $over);
    }

    private function payload(array $over = []): array
    {
        return array_merge([
            'name' => 'Tower', 'categories' => ['residential'], 'plot_area_sqm' => 600, 'count' => 1,
            'permitted_construction_percent' => 50, 'selling_structure' => 'per_floor', 'building_unit' => null,
            'floors' => [$this->floor()],
        ], $over);
    }

    private function save(array $over = [])
    {
        return $this->actingAs($this->user)->put("/projects/{$this->projectId}/buildings/{$this->buildingId}", $this->payload($over));
    }

    // ── saving ──────────────────────────────────────────────────────────

    public function test_a_valid_property_saves_with_its_uses_type_position_and_every_add_on_area(): void
    {
        $this->setUpStudy();
        $unit = $this->unit(['position' => 'front_corner', 'garden_sqm' => 10, 'roof_sqm' => 20, 'parking_sqm' => 30, 'parking_slot_count' => 2, 'storage_sqm' => 5, 'other_sqm' => 4, 'other_label' => 'Terrace']);

        $this->save(['floors' => [$this->floor(['units' => [$unit]])]])->assertSessionHasNoErrors()->assertRedirect("/projects/{$this->projectId}/buildings");

        $b = ProjectBuilding::with('floors.units')->findOrFail($this->buildingId);
        $this->assertSame(['residential'], $b->categories);
        $this->assertSame(['residential'], $b->floors[0]->categories);
        $this->assertSame('residential', $b->floors[0]->project_type);
        $u = $b->floors[0]->units[0];
        $this->assertSame('residential', $u->project_type);
        $this->assertSame($this->apartment, (int) $u->property_type_id);
        $this->assertSame('front_corner', $u->position);
        $this->assertEquals([10, 20, 30, 2, 5, 4], [$u->garden_sqm, $u->roof_sqm, $u->parking_sqm, $u->parking_slot_count, $u->storage_sqm, $u->other_sqm]);
        $this->assertSame('Terrace', $u->other_label);
    }

    public function test_the_edit_page_sends_the_lists_the_form_needs(): void
    {
        $this->setUpStudy();

        $this->actingAs($this->user)->get("/projects/{$this->projectId}/buildings/{$this->buildingId}/edit")->assertOk()
            ->assertInertia(fn ($p) => $p->component('Projects/Buildings/Edit')
                ->where('categories', ['residential', 'commercial'])          // the study's own uses only
                ->where('positions', ['front', 'back', 'side', 'front_corner'])
                ->has('floorTypes', 1)->where('floorTypes.0.name', 'Ground Floor')
                ->has('propertyTypesByCategory.residential', 2)->has('propertyTypesByCategory.commercial', 1)
                ->where('building.categories', ['residential']));
    }

    public function test_an_older_building_without_uses_opens_with_the_uses_of_its_floors(): void
    {
        $this->setUpStudy();
        \DB::table('project_buildings')->where('id', $this->buildingId)->update(['categories' => null]);
        $f = $this->insertRow('project_building_floors', ['project_building_id' => $this->buildingId, 'project_type' => 'commercial', 'count' => 1, 'construction_percent' => 100]);
        $this->insertRow('project_building_units', ['project_building_floor_id' => $f, 'name' => 'Old shop', 'count' => 1, 'saleable_area_sqm' => 50]);

        $this->actingAs($this->user)->get("/projects/{$this->projectId}/buildings/{$this->buildingId}/edit")
            ->assertInertia(fn ($p) => $p->where('building.categories', ['commercial'])
                ->where('building.floors.0.categories', ['commercial'])
                ->where('building.floors.0.units.0.category', 'commercial'));       // the unit takes its floor's use
    }

    // ── uses ────────────────────────────────────────────────────────────

    public function test_a_property_needs_at_least_one_use_and_only_the_studys_own(): void
    {
        $this->setUpStudy('multi_building', ['residential']);

        $this->save(['categories' => []])->assertSessionHasErrors('categories');
        $this->save(['categories' => ['medical'], 'floors' => []])->assertSessionHasErrors('categories.0');
    }

    public function test_a_floor_cannot_have_a_use_the_property_lacks(): void
    {
        $this->setUpStudy();

        $this->save(['floors' => [$this->floor(['categories' => ['residential', 'commercial']])]])->assertSessionHasErrors('floors.0.categories');
    }

    public function test_several_floors_can_share_the_same_use(): void
    {
        $this->setUpStudy();

        $this->save(['floors' => [$this->floor(), $this->floor(), $this->floor()]])->assertSessionHasNoErrors();
        $this->assertSame(3, \DB::table('project_building_floors')->where('project_building_id', $this->buildingId)->count());
        // ...but one floor cannot list the same use twice
        $this->save(['categories' => ['residential', 'commercial'], 'floors' => [$this->floor(['categories' => ['residential', 'residential']])]])->assertSessionHasNoErrors();
        $this->assertSame(['residential'], \DB::table('project_building_floors')->where('project_building_id', $this->buildingId)->first()->categories ? json_decode(\DB::table('project_building_floors')->where('project_building_id', $this->buildingId)->first()->categories, true) : []);
    }

    public function test_a_floor_needs_at_least_one_use(): void
    {
        $this->setUpStudy();

        $this->save(['floors' => [$this->floor(['categories' => []])]])->assertSessionHasErrors('floors.0.categories');
    }

    public function test_a_floor_can_drop_a_use_of_a_mixed_property(): void
    {
        $this->setUpStudy();

        $this->save([
            'categories' => ['residential', 'commercial'],
            'floors' => [$this->floor(['categories' => ['commercial'], 'units' => [$this->unit(['category' => 'commercial', 'property_type_id' => $this->shop])]])],
        ])->assertSessionHasNoErrors();
    }

    public function test_a_unit_must_use_one_of_its_floors_uses(): void
    {
        $this->setUpStudy();

        $this->save([
            'categories' => ['residential', 'commercial'],
            'floors' => [$this->floor(['units' => [$this->unit(['category' => 'commercial', 'property_type_id' => $this->shop])]])],   // floor is residential only
        ])->assertSessionHasErrors('floors.0.units.0.category');
    }

    // ── Type and Position ───────────────────────────────────────────────

    public function test_the_type_must_belong_to_the_units_own_use(): void
    {
        $this->setUpStudy();

        $this->save(['floors' => [$this->floor(['units' => [$this->unit(['property_type_id' => $this->shop])]])]])      // a Shop is commercial
            ->assertSessionHasErrors('floors.0.units.0.property_type_id');
    }

    public function test_the_type_is_required(): void
    {
        $this->setUpStudy();

        $this->save(['floors' => [$this->floor(['units' => [$this->unit(['property_type_id' => null])]])]])
            ->assertSessionHasErrors('floors.0.units.0.property_type_id');
    }

    public function test_another_companys_type_or_floor_type_is_refused(): void
    {
        $this->setUpStudy();
        $other = $this->makeCompany();
        $theirType = $this->insertRow('property_types', ['company_id' => $other->id, 'category' => 'residential', 'name' => 'Theirs']);
        $theirFloor = $this->insertRow('floor_types', ['company_id' => $other->id, 'name' => 'Theirs']);

        $this->save(['floors' => [$this->floor(['units' => [$this->unit(['property_type_id' => $theirType])]])]])->assertSessionHasErrors('floors.0.units.0.property_type_id');
        $this->save(['floors' => [$this->floor(['floor_type_id' => $theirFloor])]])->assertSessionHasErrors('floors.0.floor_type_id');
    }

    public function test_position_is_optional_and_must_be_one_of_the_four(): void
    {
        $this->setUpStudy();

        foreach (['front', 'back', 'side', 'front_corner', null] as $position) {
            $this->save(['floors' => [$this->floor(['units' => [$this->unit(['position' => $position])]])]])->assertSessionHasNoErrors();
        }
        $this->save(['floors' => [$this->floor(['units' => [$this->unit(['position' => 'middle'])]])]])->assertSessionHasErrors('floors.0.units.0.position');
    }

    public function test_a_unit_cannot_have_more_unique_units_than_units(): void
    {
        $this->setUpStudy();

        $this->save(['floors' => [$this->floor(['units' => [$this->unit(['count' => 2, 'unique_count' => 3])]])]])->assertSessionHasErrors('floors.0.units.0.unique_count');
    }

    // ── floor capacity ──────────────────────────────────────────────────

    public function test_units_bigger_than_the_floor_are_refused_in_a_study_too(): void
    {
        $this->setUpStudy();

        // saleable capacity 250 m²; 3 x 100 = 300
        $this->save(['floors' => [$this->floor(['units' => [$this->unit(['count' => 3])]])]])->assertSessionHasErrors('floors.0.units');
        // exactly the capacity (2.5 x 100) is fine
        $this->save(['floors' => [$this->floor(['units' => [$this->unit(['count' => 2, 'saleable_area_sqm' => 125])]])]])->assertSessionHasNoErrors();
    }

    // ── whole building ──────────────────────────────────────────────────

    public function test_a_whole_building_unit_saves_with_type_position_and_the_buildings_count(): void
    {
        $this->setUpStudy();

        $this->save([
            'count' => 4, 'selling_structure' => 'whole_building', 'floors' => [$this->floor(['units' => []])],
            'building_unit' => $this->unit(['property_type_id' => $this->villa, 'position' => 'side', 'name' => 'Villa A', 'saleable_area_sqm' => 250, 'count' => 9]),
        ])->assertSessionHasNoErrors();

        $b = ProjectBuilding::with('wholeUnit')->findOrFail($this->buildingId);
        $this->assertSame($this->villa, (int) $b->wholeUnit->property_type_id);
        $this->assertSame('side', $b->wholeUnit->position);
        $this->assertSame('residential', $b->wholeUnit->project_type);
        $this->assertEquals(4, $b->wholeUnit->count);                       // mirrors the building's Count, not the typed 9
    }

    public function test_a_whole_building_unit_needs_a_type_of_its_use_and_a_use_of_the_property(): void
    {
        $this->setUpStudy();
        $whole = ['selling_structure' => 'whole_building', 'floors' => []];

        $this->save($whole + ['building_unit' => $this->unit(['property_type_id' => $this->shop])])->assertSessionHasErrors('building_unit.property_type_id');
        $this->save($whole + ['building_unit' => $this->unit(['category' => 'commercial', 'property_type_id' => $this->shop])])->assertSessionHasErrors('building_unit.category');
    }

    public function test_a_per_floor_save_needs_no_whole_building_unit(): void
    {
        $this->setUpStudy();

        $this->save(['building_unit' => null])->assertSessionHasNoErrors();
        $this->assertNull(ProjectBuilding::with('wholeUnit')->findOrFail($this->buildingId)->wholeUnit);
    }

    // ── the Land Use permit, by building area ───────────────────────────

    public function test_over_the_permit_is_refused_and_the_old_property_stays(): void
    {
        $this->setUpStudy();
        $this->permit('residential', 100, 5, 1);                            // 10,000 x 100% x 5% x 1 = 500 m²
        $f = $this->insertRow('project_building_floors', ['project_building_id' => $this->buildingId, 'count' => 1, 'construction_percent' => 10, 'project_type' => 'residential']);

        // 2 floors x 300 m² = 600 m² built > 500 permitted
        $this->save(['floors' => [$this->floor(['count' => 2, 'units' => [$this->unit(['count' => 2, 'saleable_area_sqm' => 100])]])]])
            ->assertSessionHasErrors('permit');

        $this->assertDatabaseHas('project_building_floors', ['id' => $f]);                   // rolled back: nothing was replaced
        $this->assertSame(1, \DB::table('project_building_floors')->where('project_building_id', $this->buildingId)->count());
    }

    public function test_the_message_says_what_is_built_and_what_is_permitted(): void
    {
        $this->setUpStudy();
        $this->permit('residential', 100, 5, 1);

        $r = $this->save(['floors' => [$this->floor(['count' => 2, 'units' => [$this->unit(['count' => 1])]])]]);

        $this->assertStringContainsString('600', session('errors')->first('permit'));
        $this->assertStringContainsString('500', session('errors')->first('permit'));
        $r->assertSessionHasErrors('permit');
    }

    public function test_within_the_permit_or_exactly_at_it_saves(): void
    {
        $this->setUpStudy();
        $this->permit('residential', 100, 6, 1);                            // 600 m²

        $this->save(['floors' => [$this->floor(['count' => 2, 'units' => [$this->unit(['count' => 1])]])]])->assertSessionHasNoErrors();     // 600 = 600
    }

    public function test_with_no_permit_entered_nothing_is_checked(): void
    {
        $this->setUpStudy();

        $this->save(['floors' => [$this->floor(['count' => 50, 'units' => [$this->unit(['count' => 1])]])]])->assertSessionHasNoErrors();      // 15,000 m² and no permit
    }

    public function test_a_permit_that_is_only_partly_entered_is_not_a_limit(): void
    {
        $this->setUpStudy();
        $this->insertRow('project_lands', ['project_id' => $this->projectId, 'land_area_sqm' => 10000, 'total_land_cost' => 1, 'payment_mode' => 'cash']);
        $this->insertRow('project_land_uses', ['project_id' => $this->projectId, 'category' => 'residential', 'land_share_percent' => 100]);   // no % and no floors

        $this->save(['floors' => [$this->floor(['count' => 50, 'units' => [$this->unit(['count' => 1])]])]])->assertSessionHasNoErrors();
    }

    public function test_a_use_the_property_does_not_touch_is_never_blamed(): void
    {
        $this->setUpStudy();
        $this->permit('commercial', 100, 1, 1);                             // commercial permit 100 m²; this property is residential only
        $other = $this->insertRow('project_buildings', ['project_id' => $this->projectId, 'name' => 'Mall', 'plot_area_sqm' => 1000, 'count' => 1, 'permitted_construction_percent' => 50, 'selling_structure' => 'per_floor', 'categories' => json_encode(['commercial'])]);
        $f = $this->insertRow('project_building_floors', ['project_building_id' => $other, 'count' => 1, 'construction_percent' => 100, 'project_type' => 'commercial', 'categories' => json_encode(['commercial'])]);
        $this->insertRow('project_building_units', ['project_building_floor_id' => $f, 'project_type' => 'commercial', 'name' => 'Big shop', 'count' => 1, 'saleable_area_sqm' => 400]);   // 500 m² > 100 already

        $this->save()->assertSessionHasNoErrors();                          // residential has no permit; commercial is someone else's problem
    }

    public function test_a_mixed_floor_counts_its_area_under_each_units_own_use(): void
    {
        $this->setUpStudy();
        $this->permit('commercial', 100, 1, 1);                             // commercial permit 100 m²
        // one floor, 300 m² built, shared by the units' saleable area: 100 residential / 100 commercial -> 150 / 150
        $floor = $this->floor([
            'categories' => ['residential', 'commercial'], 'saleable_conversion_value' => 1.2,
            'units' => [
                $this->unit(['count' => 1, 'saleable_area_sqm' => 100]),
                $this->unit(['category' => 'commercial', 'property_type_id' => $this->shop, 'name' => 'Shop', 'count' => 1, 'saleable_area_sqm' => 100]),
            ],
        ]);

        $this->save(['categories' => ['residential', 'commercial'], 'floors' => [$floor]])->assertSessionHasErrors('permit');       // 150 > 100 commercial

        $this->assertStringContainsString('Commercial', session('errors')->first('permit'));
        $this->assertStringNotContainsString('Residential', session('errors')->first('permit'));
    }

    public function test_basement_and_roof_floors_do_not_count_unless_the_permit_says_so(): void
    {
        $this->setUpStudy();
        $this->permit('residential', 100, 5, 1);                            // 500 m²
        $basement = $this->insertRow('floor_types', ['company_id' => $this->company->id, 'name' => 'Basement']);
        $floors = [
            $this->floor(['count' => 1, 'units' => [$this->unit(['count' => 1])]]),                                                  // 300
            $this->floor(['floor_type_id' => $basement, 'count' => 1, 'units' => [$this->unit(['count' => 1])]]),                    // 300 more, but a basement
        ];

        $this->save(['floors' => $floors])->assertSessionHasNoErrors();

        \DB::table('project_land_uses')->where('project_id', $this->projectId)->update(['count_basements' => true]);
        $this->save(['floors' => $floors])->assertSessionHasErrors('permit');                      // now 600 > 500
    }

    public function test_the_permit_counts_every_identical_building(): void
    {
        $this->setUpStudy();
        $this->permit('residential', 100, 5, 1);                            // 500 m²
        $one = $this->floor(['units' => [$this->unit(['count' => 1])]]);    // 300 m² per building

        $this->save(['count' => 1, 'floors' => [$one]])->assertSessionHasNoErrors();
        $this->save(['count' => 2, 'floors' => [$one]])->assertSessionHasErrors('permit');      // 2 x 300 = 600 > 500
    }

    // ── a phase of a compound ───────────────────────────────────────────

    private function setUpPhase(): array
    {
        $this->setUpStudy('compound');
        $p1 = $this->insertRow('compound_lands', ['project_id' => $this->projectId, 'name' => 'Phase 1', 'land_area_sqm' => 10000, 'total_land_cost' => 1]);
        $p2 = $this->insertRow('compound_lands', ['project_id' => $this->projectId, 'name' => 'Phase 2', 'land_area_sqm' => 10000, 'total_land_cost' => 1]);
        $b = $this->insertRow('compound_buildings', ['compound_land_id' => $p1, 'name' => 'Tower', 'plot_area_sqm' => 600, 'count' => 1, 'permitted_construction_percent' => 50, 'selling_structure' => 'per_floor', 'categories' => json_encode(['residential'])]);

        return [$p1, $p2, $b];
    }

    public function test_a_phase_property_uses_the_same_form_and_saves_type_and_position(): void
    {
        [$p1, , $b] = $this->setUpPhase();
        $unit = $this->unit(['position' => 'back']);

        $this->actingAs($this->user)->put("/projects/{$this->projectId}/compound-lands/{$p1}/buildings/{$b}", $this->payload(['floors' => [$this->floor(['units' => [$unit]])]]))
            ->assertSessionHasNoErrors()->assertRedirect("/projects/{$this->projectId}/compound-lands/{$p1}/buildings");

        $saved = CompoundBuilding::with('floors.units')->findOrFail($b);
        $this->assertSame(['residential'], $saved->categories);
        $this->assertSame('back', $saved->floors[0]->units[0]->position);
        $this->assertSame($this->apartment, (int) $saved->floors[0]->units[0]->property_type_id);
    }

    public function test_a_phase_is_checked_against_its_own_permit_only(): void
    {
        [$p1, $p2, $b] = $this->setUpPhase();
        // Phase 1 permits 500 m²; Phase 2 permits 100,000 m² and is irrelevant here
        $this->insertRow('project_land_uses', ['project_id' => $this->projectId, 'compound_land_id' => $p1, 'category' => 'residential', 'land_share_percent' => 100, 'construction_percent' => 5, 'max_floors' => 1]);
        $this->insertRow('project_land_uses', ['project_id' => $this->projectId, 'compound_land_id' => $p2, 'category' => 'residential', 'land_share_percent' => 100, 'construction_percent' => 100, 'max_floors' => 10]);
        $url = "/projects/{$this->projectId}/compound-lands/{$p1}/buildings/{$b}";

        $this->actingAs($this->user)->put($url, $this->payload(['floors' => [$this->floor(['count' => 2, 'units' => [$this->unit(['count' => 1])]])]]))->assertSessionHasErrors('permit');   // 600 > 500
        $this->actingAs($this->user)->put($url, $this->payload(['floors' => [$this->floor(['units' => [$this->unit(['count' => 1])]])]]))->assertSessionHasNoErrors();                     // 300 <= 500
    }

    public function test_a_phase_page_shows_the_permit_by_use(): void
    {
        [$p1, , ] = $this->setUpPhase();
        $this->insertRow('project_land_uses', ['project_id' => $this->projectId, 'compound_land_id' => $p1, 'category' => 'residential', 'land_share_percent' => 50, 'construction_percent' => 40, 'max_floors' => 5]);

        // 10,000 x 50% x 40% x 5 = 10,000 m²
        $this->actingAs($this->user)->get("/projects/{$this->projectId}/compound-lands/{$p1}/buildings")
            ->assertInertia(fn ($p) => $p->where('permit.residential.permit', 10000)->where('permit.residential.used', 0)->where('permit.residential.left', 10000)->where('landUseFilled', true));
    }

    public function test_the_permit_page_is_the_same_for_a_single_building_study(): void
    {
        $this->setUpStudy('single_building');
        $this->permit('residential', 100, 5, 1);

        $this->actingAs($this->user)->get("/projects/{$this->projectId}/buildings")
            ->assertInertia(fn ($p) => $p->where('permit.residential.permit', 500)->where('project.project_types', ['residential', 'commercial']));
    }

    // ── adding a property ───────────────────────────────────────────────

    public function test_adding_a_property_asks_for_its_uses(): void
    {
        $this->setUpStudy();
        $base = ['name' => 'New', 'plot_area_sqm' => 300, 'count' => 1, 'permitted_construction_percent' => 60];

        $this->actingAs($this->user)->post("/projects/{$this->projectId}/buildings", $base)->assertSessionHasErrors('categories');
        $this->actingAs($this->user)->post("/projects/{$this->projectId}/buildings", $base + ['categories' => ['medical']])->assertSessionHasErrors('categories.0');
        $this->actingAs($this->user)->post("/projects/{$this->projectId}/buildings", $base + ['categories' => ['residential', 'commercial']])->assertSessionHasNoErrors();

        $this->assertSame(['residential', 'commercial'], ProjectBuilding::where('name', 'New')->firstOrFail()->categories);
    }

    public function test_there_is_no_plot_against_land_check_any_more(): void
    {
        $this->setUpStudy();
        $this->insertRow('project_lands', ['project_id' => $this->projectId, 'land_area_sqm' => 1000, 'total_land_cost' => 1, 'payment_mode' => 'cash']);

        // a 50,000 m² plot on 1,000 m² of land: the old plot-vs-land block is gone (only the permit by BUA can refuse)
        $this->actingAs($this->user)->post("/projects/{$this->projectId}/buildings", ['name' => 'Big', 'categories' => ['residential'], 'plot_area_sqm' => 50000, 'count' => 1, 'permitted_construction_percent' => 60])
            ->assertSessionHasNoErrors();
    }

    public function test_another_company_cannot_save_a_property(): void
    {
        $this->setUpStudy();
        $stranger = $this->makeUser('company_admin', $this->makeCompany());

        $this->actingAs($stranger)->put("/projects/{$this->projectId}/buildings/{$this->buildingId}", $this->payload())->assertNotFound();
    }

    // ── what was typed for a unit type follows it ───────────────────────
    private function withPriceAndSales(): array
    {
        $this->setUpStudy();
        $floor = $this->floor(['units' => [$this->unit()]]);
        $this->save(['floors' => [$floor]])->assertSessionHasNoErrors();
        $u = ProjectBuilding::with('floors.units')->findOrFail($this->buildingId)->floors[0]->units[0];
        $key = \App\Services\LandCostService::optionKey(null, $this->buildingId, $u->name, $floor['floor_type_id'], $u->project_type, (float) $u->saleable_area_sqm);
        $this->insertRow('price_cards', ['project_id' => $this->projectId, 'unit_name' => $u->name, 'floor_type_id' => $floor['floor_type_id'],
            'project_type' => $u->project_type, 'saleable_area_sqm' => $u->saleable_area_sqm, 'selling_structure' => 'per_floor']);
        $this->insertRow('sales_plans', ['project_id' => $this->projectId, 'unit_rows' => json_encode([['key' => $key, 'units_for_sale' => 1]])]);

        return [$floor, $u];
    }

    public function test_renaming_a_unit_type_keeps_its_price_card_and_sales_row(): void
    {
        [$floor, $u] = $this->withPriceAndSales();
        $floor['units'][0] = ['id' => $u->id, 'name' => 'Renamed flat'] + $floor['units'][0];

        $this->save(['floors' => [$floor]])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('price_cards', ['project_id' => $this->projectId, 'unit_name' => 'Renamed flat']);
        $this->assertStringContainsString('Renamed flat', (string) \DB::table('sales_plans')->where('project_id', $this->projectId)->value('unit_rows'));
    }

    public function test_removing_a_unit_type_in_use_asks_first(): void
    {
        $this->withPriceAndSales();
        $empty = $this->floor(['units' => []]);

        $this->save(['floors' => [$empty]])->assertSessionHasErrors('links_in_use');
        $this->assertCount(1, ProjectBuilding::with('floors.units')->findOrFail($this->buildingId)->floors[0]->units);

        $this->save(['floors' => [$empty], 'confirm_removal' => true])->assertSessionHasNoErrors();
        $this->assertCount(0, ProjectBuilding::with('floors.units')->findOrFail($this->buildingId)->floors[0]->units);
    }
}
