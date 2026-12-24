<?php

namespace Tests\Feature;

use App\Models\ProjectBuilding;
use App\Models\PropertyBank;
use App\Support\PropertyMeasures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  PropertyBankCopyTest — A property in a project is a COPY of a Property
//  Bank design and the other way round. The copy is STRAIGHT: floors stay as
//  they are, and every unit keeps its use, Type, Position and add-on areas
//  (roof, parking slots too), both ways. The copy never links back to the
//  bank, and the areas the properties add up to are what Service & Common
//  Areas shares by. One company can never copy another company's design.
//
//  Worked example (copied twice): plot 1,000 m² at 60% = 600 m² footprint.
//   Ground floor (residential, 100%): 4 flats of 100 m².
//   Mixed floor (50%, residential + commercial): 2 flats of 100 m² + 1 shop of 200 m².
//     The floor's 300 m² of BUA is shared by the units' saleable area: 200 / 200 -> 150 / 150.
//   BUA  residential = (600 + 150) x 2 copies = 1,500   commercial = 150 x 2 = 300
//   Sellable residential = (400 + 200) x 2 = 1,200      commercial = 200 x 2 = 400
// ══════════════════════════════════════════════════════════════════
class PropertyBankCopyTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private function bank($company): int
    {
        $bank = $this->insertRow('property_banks', [
            'company_id' => $company->id, 'name' => 'Mixed Block',
            'categories' => json_encode(['residential', 'commercial']),
            'plot_area_sqm' => 1000, 'permitted_construction_percent' => 60, 'selling_structure' => 'per_floor',
        ]);
        $groundType = $this->insertRow('floor_types', ['company_id' => $company->id, 'name' => 'Ground Floor']);
        $repeatType = $this->insertRow('floor_types', ['company_id' => $company->id, 'name' => 'Repeating Floor']);
        $apartment = $this->insertRow('property_types', ['company_id' => $company->id, 'category' => 'residential', 'name' => 'Apartment']);
        $shop = $this->insertRow('property_types', ['company_id' => $company->id, 'category' => 'commercial', 'name' => 'Shop']);

        $ground = $this->insertRow('property_bank_floors', [
            'property_bank_id' => $bank, 'floor_type_id' => $groundType, 'count' => 1, 'construction_percent' => 100,
            'categories' => json_encode(['residential']), 'saleable_conversion_mode' => 'divide', 'saleable_conversion_value' => 1.2, 'sort_order' => 0,
        ]);
        $this->insertRow('property_bank_units', [
            'property_bank_floor_id' => $ground, 'category' => 'residential', 'property_type_id' => $apartment, 'position' => 'front',
            'name' => 'Flat', 'count' => 4, 'saleable_area_sqm' => 100, 'roof_sqm' => 30, 'parking_slot_count' => 2,
        ]);
        $mixed = $this->insertRow('property_bank_floors', [
            'property_bank_id' => $bank, 'floor_type_id' => $repeatType, 'count' => 1, 'construction_percent' => 50,
            'categories' => json_encode(['residential', 'commercial']), 'saleable_conversion_mode' => 'divide', 'saleable_conversion_value' => 1.2, 'sort_order' => 1,
        ]);
        $this->insertRow('property_bank_units', ['property_bank_floor_id' => $mixed, 'category' => 'residential', 'property_type_id' => $apartment, 'name' => 'Flat', 'count' => 2, 'saleable_area_sqm' => 100]);
        $this->insertRow('property_bank_units', ['property_bank_floor_id' => $mixed, 'category' => 'commercial', 'property_type_id' => $shop, 'position' => 'front_corner', 'name' => 'Shop', 'count' => 1, 'saleable_area_sqm' => 200]);

        return $bank;
    }

    private function project($company, string $type = 'multi_building'): int
    {
        return $this->insertRow('projects', [
            'company_id' => $company->id, 'name' => 'Palm',
            'project_types' => json_encode(['residential', 'commercial']),
            'setup_type' => $type, 'start_month' => '2026-01-01', 'duration_months' => 60, 'currency' => 'EGP',
        ]);
    }

    public function test_a_bank_design_is_copied_into_the_project_as_it_is(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $bank = $this->bank($company);
        $id = $this->project($company);

        $this->actingAs($user)->post("/projects/{$id}/buildings/from-bank", ['property_bank_id' => $bank, 'count' => 2])->assertRedirect();

        $b = ProjectBuilding::with(['floors.units'])->where('project_id', $id)->firstOrFail();
        $this->assertSame('Mixed Block', $b->name);
        $this->assertEquals(2, $b->count);
        $this->assertEquals(1000, $b->plot_area_sqm);
        $this->assertEqualsCanonicalizing(['residential', 'commercial'], $b->categories);
        // two floors, not three: the mixed floor is NOT split
        $this->assertCount(2, $b->floors);
        $this->assertEquals([100, 50], $b->floors->pluck('construction_percent')->map(fn ($v) => (float) $v)->all());
        $this->assertSame([['residential'], ['residential', 'commercial']], $b->floors->pluck('categories')->all());
        $this->assertEquals(['Ground Floor', 'Repeating Floor'], $b->floors->map(fn ($f) => $f->floorType->name)->all());
        // every unit keeps its use, Type, Position and add-on areas (roof and parking slots no longer move to "Other")
        $flat = $b->floors[0]->units[0];
        $this->assertSame('residential', $flat->project_type);
        $this->assertSame('Apartment', $flat->propertyType->name);
        $this->assertSame('front', $flat->position);
        $this->assertEquals(30, $flat->roof_sqm);
        $this->assertEquals(2, $flat->parking_slot_count);
        $this->assertNull($flat->other_sqm);
        $shop = $b->floors[1]->units->firstWhere('name', 'Shop');
        $this->assertSame('commercial', $shop->project_type);
        $this->assertSame('Shop', $shop->propertyType->name);
        $this->assertSame('front_corner', $shop->position);
    }

    public function test_the_areas_the_properties_add_up_to(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $bank = $this->bank($company);
        $id = $this->project($company);
        $this->actingAs($user)->post("/projects/{$id}/buildings/from-bank", ['property_bank_id' => $bank, 'count' => 2]);

        $b = ProjectBuilding::with(['floors.units', 'wholeUnit'])->where('project_id', $id)->get();
        $m = PropertyMeasures::byCategory($b);
        $this->assertEquals(1500, $m['residential']['bua']);
        $this->assertEquals(300, $m['commercial']['bua']);
        $this->assertEquals(1200, $m['residential']['sellable']);
        $this->assertEquals(400, $m['commercial']['sellable']);
        $this->assertSame('residential', PropertyMeasures::mainCategory($b->first()));
    }

    public function test_land_use_page_receives_the_property_areas(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $bank = $this->bank($company);
        $id = $this->project($company);
        $this->insertRow('project_lands', ['project_id' => $id, 'land_area_sqm' => 100000, 'total_land_cost' => 500000000, 'payment_mode' => 'cash']);
        $this->insertRow('project_land_uses', ['project_id' => $id, 'category' => 'residential', 'land_share_percent' => 100]);
        $this->actingAs($user)->post("/projects/{$id}/buildings/from-bank", ['property_bank_id' => $bank, 'count' => 2]);

        $this->actingAs($user)->get("/projects/{$id}/land-use")
            ->assertInertia(fn ($p) => $p->where('fromProperties.residential.sellable', 1200)->where('fromProperties.commercial.bua', 300));
    }

    public function test_the_buildings_page_offers_the_bank_and_the_permit_by_use(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $bank = $this->bank($company);
        $id = $this->project($company);
        $this->insertRow('project_lands', ['project_id' => $id, 'land_area_sqm' => 10000, 'total_land_cost' => 1, 'payment_mode' => 'cash']);
        $this->insertRow('project_land_uses', ['project_id' => $id, 'category' => 'residential', 'land_share_percent' => 80, 'construction_percent' => 50, 'max_floors' => 5]);
        $this->actingAs($user)->post("/projects/{$id}/buildings/from-bank", ['property_bank_id' => $bank, 'count' => 1]);

        // permit = 10,000 x 80% x 50% x 5 floors = 20,000 m²; used = 600 + 150 = 750
        $this->actingAs($user)->get("/projects/{$id}/buildings")
            ->assertInertia(fn ($p) => $p->has('bankTemplates', 1)->where('bankTemplates.0.name', 'Mixed Block')
                ->where('permit.residential.permit', 20000)->where('permit.residential.used', 750)->where('permit.residential.left', 19250)
                ->where('permit.commercial.permit', null)->where('permit.commercial.used', 150)
                ->missing('landLeft')->missing('allocatedSqm'));
    }

    public function test_changing_the_copy_never_changes_the_bank(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $bank = $this->bank($company);
        $id = $this->project($company);
        $this->actingAs($user)->post("/projects/{$id}/buildings/from-bank", ['property_bank_id' => $bank, 'count' => 1]);
        $b = ProjectBuilding::where('project_id', $id)->firstOrFail();
        $b->update(['plot_area_sqm' => 5]);

        $this->assertEquals(1000, PropertyBank::find($bank)->plot_area_sqm);
    }

    public function test_a_project_property_is_saved_to_the_bank_as_a_new_design(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $bank = $this->bank($company);
        $id = $this->project($company);
        $this->actingAs($user)->post("/projects/{$id}/buildings/from-bank", ['property_bank_id' => $bank, 'count' => 2]);
        $b = ProjectBuilding::where('project_id', $id)->firstOrFail();

        $this->actingAs($user)->post("/projects/{$id}/buildings/{$b->id}/to-bank")->assertRedirect();

        $new = PropertyBank::where('company_id', $company->id)->where('id', '!=', $bank)->with('floors.units')->firstOrFail();
        $this->assertSame('Mixed Block (copy)', $new->name);
        $this->assertEqualsCanonicalizing(['residential', 'commercial'], $new->categories);
        $this->assertCount(2, $new->floors);
        $this->assertSame('Ground Floor', $new->floors[0]->floorType->name);
        $this->assertSame(['residential'], $new->floors[0]->categories);
        $this->assertSame(['residential', 'commercial'], $new->floors[1]->categories);
        $this->assertEquals(4, $new->floors[0]->units[0]->count);
    }

    public function test_bank_to_project_to_bank_loses_nothing(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $bank = $this->bank($company);
        $id = $this->project($company);
        $this->actingAs($user)->post("/projects/{$id}/buildings/from-bank", ['property_bank_id' => $bank, 'count' => 3]);
        $b = ProjectBuilding::where('project_id', $id)->firstOrFail();
        $this->actingAs($user)->post("/projects/{$id}/buildings/{$b->id}/to-bank");

        $first = PropertyBank::with('floors.units')->findOrFail($bank);
        $again = PropertyBank::where('company_id', $company->id)->where('id', '!=', $bank)->with('floors.units')->firstOrFail();
        $this->assertEquals($first->plot_area_sqm, $again->plot_area_sqm);
        $this->assertEquals($first->permitted_construction_percent, $again->permitted_construction_percent);
        $this->assertEqualsCanonicalizing($first->categories, $again->categories);
        $this->assertSame($first->floors->pluck('floor_type_id')->all(), $again->floors->pluck('floor_type_id')->all());
        $this->assertEquals(
            $first->floors->flatMap->units->map(fn ($u) => [$u->category, $u->property_type_id, $u->position, $u->name, (float) $u->count, (float) $u->saleable_area_sqm, (float) $u->roof_sqm, (int) $u->parking_slot_count])->all(),
            $again->floors->flatMap->units->map(fn ($u) => [$u->category, $u->property_type_id, $u->position, $u->name, (float) $u->count, (float) $u->saleable_area_sqm, (float) $u->roof_sqm, (int) $u->parking_slot_count])->all(),
        );
    }

    public function test_a_whole_building_unit_is_copied_both_ways_with_its_type_and_position(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $villaType = $this->insertRow('property_types', ['company_id' => $company->id, 'category' => 'residential', 'name' => 'Villa']);
        $bank = $this->insertRow('property_banks', [
            'company_id' => $company->id, 'name' => 'Villa A', 'categories' => json_encode(['residential']),
            'plot_area_sqm' => 500, 'permitted_construction_percent' => 40, 'selling_structure' => 'whole_building',
        ]);
        $this->insertRow('property_bank_units', ['property_bank_id' => $bank, 'category' => 'residential', 'property_type_id' => $villaType, 'position' => 'side', 'name' => 'Villa A', 'count' => 1, 'saleable_area_sqm' => 300, 'garden_sqm' => 80]);
        $id = $this->project($company);

        $this->actingAs($user)->post("/projects/{$id}/buildings/from-bank", ['property_bank_id' => $bank, 'count' => 5])->assertRedirect();
        $b = ProjectBuilding::with('wholeUnit')->where('project_id', $id)->firstOrFail();
        $this->assertSame('Villa', $b->wholeUnit->propertyType->name);
        $this->assertSame('side', $b->wholeUnit->position);
        $this->assertSame('residential', $b->wholeUnit->project_type);
        $this->assertEquals(5, $b->wholeUnit->count);          // always mirrors the building's own Count
        $this->assertEquals(80, $b->wholeUnit->garden_sqm);

        $this->actingAs($user)->post("/projects/{$id}/buildings/{$b->id}/to-bank");
        $new = PropertyBank::where('company_id', $company->id)->where('id', '!=', $bank)->with('wholeUnit')->firstOrFail();
        $this->assertSame('whole_building', $new->selling_structure);
        $this->assertSame($villaType, (int) $new->wholeUnit->property_type_id);
        $this->assertSame('side', $new->wholeUnit->position);
        $this->assertSame('residential', $new->wholeUnit->category);
    }

    public function test_a_design_with_a_use_the_study_does_not_have_is_refused(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $bank = $this->bank($company);                                  // residential + commercial
        $id = $this->insertRow('projects', [
            'company_id' => $company->id, 'name' => 'Only homes', 'project_types' => json_encode(['residential']),
            'setup_type' => 'multi_building', 'start_month' => '2026-01-01', 'duration_months' => 60, 'currency' => 'EGP',
        ]);

        $this->actingAs($user)->post("/projects/{$id}/buildings/from-bank", ['property_bank_id' => $bank, 'count' => 1])->assertSessionHasErrors('property_bank_id');
        $this->assertSame(0, ProjectBuilding::where('project_id', $id)->count());
    }

    public function test_adding_from_the_bank_over_the_permit_is_refused_and_nothing_is_saved(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $bank = $this->bank($company);
        $id = $this->project($company);
        $this->insertRow('project_lands', ['project_id' => $id, 'land_area_sqm' => 1000, 'total_land_cost' => 1, 'payment_mode' => 'cash']);
        // permit residential = 1,000 x 100% x 50% x 1 floor = 500 m²; one copy builds 750
        $this->insertRow('project_land_uses', ['project_id' => $id, 'category' => 'residential', 'land_share_percent' => 100, 'construction_percent' => 50, 'max_floors' => 1]);

        $this->actingAs($user)->post("/projects/{$id}/buildings/from-bank", ['property_bank_id' => $bank, 'count' => 1])->assertSessionHasErrors('permit');
        $this->assertSame(0, ProjectBuilding::where('project_id', $id)->count());       // rolled back
        $this->assertDatabaseCount('project_building_floors', 0);
    }

    public function test_saving_twice_never_repeats_a_bank_name(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $bank = $this->bank($company);
        $id = $this->project($company);
        $this->actingAs($user)->post("/projects/{$id}/buildings/from-bank", ['property_bank_id' => $bank, 'count' => 1]);
        $b = ProjectBuilding::where('project_id', $id)->firstOrFail();
        $this->actingAs($user)->post("/projects/{$id}/buildings/{$b->id}/to-bank");
        $this->actingAs($user)->post("/projects/{$id}/buildings/{$b->id}/to-bank");

        $this->assertEqualsCanonicalizing(
            ['Mixed Block', 'Mixed Block (copy)', 'Mixed Block (copy 2)'],
            PropertyBank::where('company_id', $company->id)->pluck('name')->all()
        );
    }

    public function test_a_single_building_study_cannot_get_a_second_property_from_the_bank(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $bank = $this->bank($company);
        $id = $this->project($company, 'single_building');
        $this->actingAs($user)->post("/projects/{$id}/buildings/from-bank", ['property_bank_id' => $bank, 'count' => 1])->assertRedirect();
        $this->actingAs($user)->post("/projects/{$id}/buildings/from-bank", ['property_bank_id' => $bank, 'count' => 1])->assertSessionHasErrors('name');
        $this->assertSame(1, ProjectBuilding::where('project_id', $id)->count());
    }

    public function test_a_phase_gets_its_own_copy(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $bank = $this->bank($company);
        $id = $this->project($company, 'compound');
        $land = $this->insertRow('compound_lands', ['project_id' => $id, 'name' => 'Phase 1', 'land_area_sqm' => 60000, 'total_land_cost' => 1]);

        $this->actingAs($user)->post("/projects/{$id}/compound-lands/{$land}/buildings/from-bank", ['property_bank_id' => $bank, 'count' => 3])->assertRedirect();

        $this->assertDatabaseHas('compound_buildings', ['compound_land_id' => $land, 'name' => 'Mixed Block', 'count' => 3]);
        $this->assertDatabaseCount('compound_building_floors', 2);
        $b = \App\Models\CompoundBuilding::where('compound_land_id', $land)->firstOrFail();
        $this->actingAs($user)->post("/projects/{$id}/compound-lands/{$land}/buildings/{$b->id}/to-bank")->assertRedirect();
        $this->assertSame(2, PropertyBank::where('company_id', $company->id)->count());
    }

    public function test_another_company_cannot_copy_or_save(): void
    {
        $mine = $this->makeCompany();
        $other = $this->makeCompany();
        $stranger = $this->makeUser('company_admin', $other);
        $bank = $this->bank($mine);
        $id = $this->project($mine);

        $this->actingAs($stranger)->post("/projects/{$id}/buildings/from-bank", ['property_bank_id' => $bank, 'count' => 1])->assertNotFound();

        // and a stranger's own project cannot use my bank design
        $theirs = $this->project($other);
        $this->actingAs($stranger)->post("/projects/{$theirs}/buildings/from-bank", ['property_bank_id' => $bank, 'count' => 1])->assertSessionHasErrors('property_bank_id');
        $this->assertDatabaseCount('project_buildings', 0);
    }

    public function test_bad_numbers_are_refused(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $bank = $this->bank($company);
        $id = $this->project($company);

        $this->actingAs($user)->post("/projects/{$id}/buildings/from-bank", ['property_bank_id' => $bank, 'count' => 0])->assertSessionHasErrors('count');
        $this->actingAs($user)->post("/projects/{$id}/buildings/from-bank", ['count' => 1])->assertSessionHasErrors('property_bank_id');
    }
}
