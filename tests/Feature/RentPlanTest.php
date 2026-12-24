<?php

namespace Tests\Feature;

use App\Services\PlanTables;
use App\Services\StudyService;
use App\Models\Project;
use App\Models\RentPlan;
use App\Services\LandCostService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  RentPlanTest — the Rent Plan: the units that are NOT sold are rented.
//
//  Worked example — a study starting 01/2026 for 60 months with ONE property "Tower":
//    24 flats of 120 m² (4 handed to the landowner → 20 free) and 12 flats of 90 m².
//  With no Sales Plan saved, 20 + 12 = 32 units are for rent.
//  Rent: 10,000 a month for a Flat 120, and 100 per m² (= 9,000) for a Flat 90:
//    20 × 10,000 + 12 × 9,000 = 308,000 a month.
//  Leased all in month 0 for 60 months, with the insurance of 2 months and a 1-year lease:
//    rent 308,000 × 60 = 18,480,000; insurance 616,000 at months 0, 12, 24, 36, 48 and paid
//    back at 12, 24, 36, 48 → 616,000 still held at the end.
// ══════════════════════════════════════════════════════════════════
class RentPlanTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    // ── builders ─────────────────────────────────────────────────

    private function project($company, array $over = []): int
    {
        return $this->insertRow('projects', array_merge([
            'company_id' => $company->id, 'name' => 'Palm', 'project_types' => json_encode(['residential']),
            'setup_type' => 'single_building', 'start_month' => '2026-01-01', 'duration_months' => 60, 'currency' => 'EGP',
        ], $over));
    }

    private function building(int $ownerId, string $name, int $count, int $floors, array $units, string $table = 'project_buildings'): int
    {
        $compound = $table === 'compound_buildings';
        $b = $this->insertRow($table, array_merge([
            'name' => $name, 'plot_area_sqm' => 500, 'count' => $count, 'permitted_construction_percent' => 50, 'selling_structure' => 'per_floor',
        ], $compound ? ['compound_land_id' => $ownerId] : ['project_id' => $ownerId]));
        $f = $this->insertRow($compound ? 'compound_building_floors' : 'project_building_floors', array_merge([
            'count' => $floors, 'construction_percent' => 100, 'saleable_conversion_value' => 1.2, 'project_type' => 'residential',
        ], $compound ? ['compound_building_id' => $b] : ['project_building_id' => $b]));
        foreach ($units as $i => [$unitName, $unitCount, $area]) {
            $this->insertRow($compound ? 'compound_building_units' : 'project_building_units', array_merge([
                'name' => $unitName, 'count' => $unitCount, 'saleable_area_sqm' => $area, 'sort_order' => $i,
            ], $compound ? ['compound_building_floor_id' => $f] : ['project_building_floor_id' => $f]));
        }

        return $b;
    }

    private function card(int $projectId, string $unit, float $area, float $price, array $over = []): int
    {
        return $this->insertRow('price_cards', array_merge([
            'project_id' => $projectId, 'unit_name' => $unit, 'project_type' => 'residential', 'saleable_area_sqm' => $area,
            'selling_structure' => 'per_floor', 'pricing_method' => 'direct', 'manual_price_per_sqm' => $price,
        ], $over));
    }

    /** @return array{user: \App\Models\User, company: \App\Models\Company, id: int, building: int} */
    private function single(array $project = []): array
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company, $project);
        $b = $this->building($id, 'Tower', 2, 3, [['Flat 120', 4, 120], ['Flat 90', 2, 90]]);
        $this->card($id, 'Flat 120', 120, 10000);

        return ['user' => $user, 'company' => $company, 'id' => $id, 'building' => $b];
    }

    /** Four of the 24 Flat 120 handed to the landowner. */
    private function freeze(int $id, int $building, bool $switchOn = true): void
    {
        $this->insertRow('project_land_unit_swaps', [
            'project_id' => $id, 'building_id' => $building, 'building_name' => 'Tower', 'unit_name' => 'Flat 120',
            'project_type' => 'residential', 'saleable_area_sqm' => 120, 'units' => 4,
        ]);
        DB::table('projects')->where('id', $id)->update(['land_pay_units' => $switchOn ? 1 : 0]);
    }

    /** @return array{user: \App\Models\User, company: \App\Models\Company, id: int, p1: int, p2: int} */
    private function phased(): array
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company, ['setup_type' => 'compound', 'land_mode' => 'per_phase']);
        $p1 = $this->insertRow('compound_lands', ['project_id' => $id, 'name' => 'Phase 1', 'land_area_sqm' => 60000, 'total_land_cost' => 0, 'payment_mode' => 'cash', 'land_share_percent' => 60]);
        $p2 = $this->insertRow('compound_lands', ['project_id' => $id, 'name' => 'Phase 2', 'land_area_sqm' => 40000, 'total_land_cost' => 0, 'payment_mode' => 'cash', 'land_share_percent' => 40]);
        $this->building($p1, 'Topaz', 20, 1, [['Studio', 20, 60]], 'compound_buildings');
        $this->building($p2, 'Ruby', 1, 2, [['Villa', 5, 300]], 'compound_buildings');

        return ['user' => $user, 'company' => $company, 'id' => $id, 'p1' => $p1, 'p2' => $p2];
    }

    private function key90(int $building): string
    {
        return LandCostService::optionKey(null, $building, 'Flat 90', null, 'residential', 90.0);
    }

    /** One construction plan: 10 even months from month 0, so 10% of the work is done each month. */
    private function constructionPlan(int $projectId, int $companyId, array $over = []): int
    {
        $activity = $this->insertRow('construction_activities', ['company_id' => $companyId, 'name' => 'Structure']);

        return $this->insertRow('construction_plans', array_merge([
            'project_id' => $projectId, 'construction_activity_id' => $activity, 'activity_name' => 'Structure', 'scope' => 'phase',
            'cost_mode' => 'per_m2', 'rate' => 10000, 'start_month' => 0, 'duration_months' => 10, 'curve' => 'even', 'down_percent' => 100,
            'balance_rows' => json_encode([]),
        ], $over));
    }


    private function key120(int $building): string
    {
        return LandCostService::optionKey(null, $building, 'Flat 120', null, 'residential', 120.0);
    }

    /** The plan as the page sends it (settings only). */
    private function planBody(array $over = []): array
    {
        return array_merge([
            'rent_start_after' => 0, 'leasing_period_months' => 1, 'spread' => 'even', 'collection' => 'monthly',
            'lease_years' => 1, 'insurance_months' => 2, 'rent_increase_percent' => 0, 'unit_rows' => [],
        ], $over);
    }

    private function phaseBody(array $over = [], ?int $phaseId = null): array
    {
        return ['phase_id' => $phaseId, 'plan' => $this->planBody($over)];
    }

    /** The rents of the worked example: 10,000 per Flat 120 and 100 per m² for a Flat 90. */
    private function rents(int $building, array $over120 = [], array $over90 = []): array
    {
        return [
            array_merge(['key' => $this->key120($building), 'units_for_rent' => null, 'rent_per_unit' => 10000, 'rent_per_sqm' => null], $over120),
            array_merge(['key' => $this->key90($building), 'units_for_rent' => null, 'rent_per_unit' => null, 'rent_per_sqm' => 100], $over90),
        ];
    }

    private function savePlan($user, int $id, array $phases)
    {
        return $this->actingAs($user)->put("/projects/{$id}/rent-plan", ['phases' => $phases]);
    }

    private function preview($user, int $id, array $phase)
    {
        return $this->actingAs($user)->postJson("/projects/{$id}/rent-plan/preview", ['phase' => $phase]);
    }

    /** A saved Sales Plan that sells $flats120 of the Flat 120 and $flats90 of the Flat 90 (by unit). */
    private function salesPlan(int $id, int $building, int $flats120, int $flats90, ?int $phaseId = null, ?string $key120 = null, ?string $key90 = null): void
    {
        $this->insertRow('sales_plans', [
            'project_id' => $id, 'compound_land_id' => $phaseId, 'name' => 'Sales plan 1', 'sort' => 0, 'pricing_mode' => 'unit',
            'unit_rows' => json_encode([
                ['key' => $key120 ?? $this->key120($building), 'units_for_sale' => $flats120, 'price_per_sqm' => 10000, 'installment_plan_id' => null],
                ['key' => $key90 ?? $this->key90($building), 'units_for_sale' => $flats90, 'price_per_sqm' => 8000, 'installment_plan_id' => null],
            ]),
        ]);
    }

    // ── access ───────────────────────────────────────────────────

    public function test_a_guest_is_sent_to_login(): void
    {
        $s = $this->single();

        $this->get("/projects/{$s['id']}/rent-plan/edit")->assertRedirect('/login');
        $this->put("/projects/{$s['id']}/rent-plan", ['phases' => [$this->phaseBody()]])->assertRedirect('/login');
        $this->post("/projects/{$s['id']}/rent-plan/preview", ['phase' => $this->phaseBody()])->assertRedirect('/login');
    }

    public function test_another_company_cannot_open_save_or_preview_it(): void
    {
        $s = $this->single();
        $stranger = $this->makeUser('company_admin', $this->makeCompany());

        $this->actingAs($stranger)->get("/projects/{$s['id']}/rent-plan/edit")->assertNotFound();
        $this->savePlan($stranger, $s['id'], [$this->phaseBody()])->assertNotFound();
        $this->preview($stranger, $s['id'], $this->phaseBody())->assertNotFound();
        $this->assertDatabaseCount('rent_plans', 0);
    }

    // ── the page ─────────────────────────────────────────────────

    public function test_the_page_opens_with_one_phase_and_the_defaults(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/rent-plan/edit")
            ->assertOk()
            ->assertInertia(fn ($p) => $p->component('Projects/RentPlan/Edit')
                ->where('project.start_month', '2026-01')->where('project.duration_months', 60)->where('project.currency', 'EGP')
                ->has('phases', 1)->where('phases.0.id', null)->where('phases.0.name', 'Palm')->where('phases.0.saved', false)
                ->where('phases.0.plan.rent_start_after', 3)->where('phases.0.plan.leasing_period_months', 12)
                ->where('phases.0.plan.spread', 's_curve')->where('phases.0.plan.collection', 'monthly')
                ->where('phases.0.plan.lease_years', 1)->where('phases.0.plan.insurance_months', fn ($v) => (float) $v === 2.0)
                ->where('phases.0.plan.rent_increase_percent', fn ($v) => (float) $v === 0.0)
                ->where('sectionStatus.rent_plan', false)->where('sectionStatus.sales_plan', false));
    }

    public function test_with_no_sales_plan_every_unit_that_is_not_the_landowners_is_for_rent(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/rent-plan/edit")
            ->assertInertia(fn ($p) => $p
                ->where('phases.0.inventory.sales_saved', false)
                ->has('phases.0.inventory.unit_types', 2)
                ->where('phases.0.inventory.unit_types', function ($types) {
                    $by = collect($types)->keyBy('unit_name');

                    return $by['Flat 120']['for_rent'] === 20 && $by['Flat 120']['frozen'] === 4 && $by['Flat 120']['sold'] === 0
                        && $by['Flat 90']['for_rent'] === 12 && $by['Flat 90']['frozen'] === 0;
                }));
    }

    public function test_units_handed_to_the_landowner_count_only_while_that_land_cost_part_is_on(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building'], false);

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/rent-plan/edit")
            ->assertInertia(fn ($p) => $p->where('phases.0.inventory.unit_types', fn ($types) => collect($types)->keyBy('unit_name')['Flat 120']['for_rent'] === 24));
    }

    public function test_the_units_the_sales_plan_sells_are_taken_off(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);
        $this->salesPlan($s['id'], $s['building'], 8, 0);

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/rent-plan/edit")
            ->assertInertia(fn ($p) => $p
                ->where('phases.0.inventory.sales_saved', true)
                ->where('phases.0.inventory.unit_types', function ($types) {
                    $by = collect($types)->keyBy('unit_name');

                    return $by['Flat 120']['for_rent'] === 12 && $by['Flat 120']['sold'] === 8 && $by['Flat 120']['frozen'] === 4
                        && $by['Flat 90']['for_rent'] === 12 && $by['Flat 90']['sold'] === 0;
                }));
    }

    public function test_a_unit_type_that_is_all_sold_has_nothing_for_rent(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);
        $this->salesPlan($s['id'], $s['building'], 20, 12);

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/rent-plan/edit")
            ->assertInertia(fn ($p) => $p->where('phases.0.inventory.unit_types', fn ($types) => collect($types)->every(fn ($t) => $t['for_rent'] === 0)));
    }

    public function test_the_page_already_carries_the_first_summary(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/rent-plan/edit")
            ->assertInertia(fn ($p) => $p
                ->where('phases.0.summary.counts.units_available', 32)->where('phases.0.summary.counts.units_rent', 32)
                ->where('phases.0.summary.counts.units_without_rent', 32)
                ->where('phases.0.summary.totals.monthly_today', fn ($v) => (float) $v === 0.0)
                ->where('phases.0.summary.construction_linked', false)->where('phases.0.summary.start_pending', true));
    }

    // ── saving ───────────────────────────────────────────────────

    public function test_saving_creates_the_plan_and_comes_back_to_the_page(): void
    {
        $s = $this->single();

        $this->savePlan($s['user'], $s['id'], [$this->phaseBody([
            'rent_start_after' => 6, 'leasing_period_months' => 18, 'spread' => 'front', 'collection' => 'quarterly',
            'lease_years' => 3, 'insurance_months' => 1.5, 'rent_increase_percent' => 5, 'unit_rows' => $this->rents($s['building']),
        ])])->assertRedirect("/projects/{$s['id']}/rent-plan")->assertSessionHas('success');

        $plan = RentPlan::where('project_id', $s['id'])->firstOrFail();
        $this->assertNull($plan->compound_land_id);
        $this->assertSame(6, $plan->rent_start_after);
        $this->assertSame(18, $plan->leasing_period_months);
        $this->assertSame('front', $plan->spread);
        $this->assertSame('quarterly', $plan->collection);
        $this->assertSame(3, $plan->lease_years);
        $this->assertEqualsWithDelta(1.5, $plan->insurance_months, 0.001);
        $this->assertEqualsWithDelta(5.0, $plan->rent_increase_percent, 0.001);
        $this->assertCount(2, $plan->unit_rows);
    }

    public function test_what_was_saved_comes_back_on_the_page(): void
    {
        $s = $this->single();
        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['collection' => 'quarterly', 'lease_years' => 2, 'unit_rows' => $this->rents($s['building'])])]);

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/rent-plan/edit")
            ->assertInertia(fn ($p) => $p->where('phases.0.saved', true)->where('sectionStatus.rent_plan', true)
                ->where('phases.0.plan.collection', 'quarterly')->where('phases.0.plan.lease_years', 2)
                ->where('phases.0.plan.unit_rows.0.rent_per_unit', fn ($v) => (float) $v === 10000.0)
                ->where('phases.0.plan.unit_rows.1.rent_per_sqm', fn ($v) => (float) $v === 100.0));
    }

    public function test_saving_again_changes_the_same_plan(): void
    {
        $s = $this->single();
        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['lease_years' => 1])]);
        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['id' => RentPlan::first()->id, 'lease_years' => 5])])->assertRedirect();

        $this->assertDatabaseCount('rent_plans', 1);
        $this->assertSame(5, RentPlan::first()->lease_years);
    }

    public function test_rows_of_unit_types_that_do_not_exist_are_not_saved(): void
    {
        $s = $this->single();
        $rows = array_merge($this->rents($s['building']), [['key' => 'no-such-unit', 'units_for_rent' => 1, 'rent_per_unit' => 5, 'rent_per_sqm' => null]]);

        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['unit_rows' => $rows])])->assertRedirect();

        $this->assertCount(2, RentPlan::first()->unit_rows);
    }

    public function test_not_more_units_for_rent_than_are_left(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);
        $this->salesPlan($s['id'], $s['building'], 8, 0);   // 12 Flat 120 left for rent

        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['unit_rows' => $this->rents($s['building'], ['units_for_rent' => 13])])])
            ->assertSessionHasErrors('phases.0.plan.unit_rows.0.units_for_rent');
        $this->assertDatabaseCount('rent_plans', 0);

        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['unit_rows' => $this->rents($s['building'], ['units_for_rent' => 12])])])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('rent_plans', 1);
    }

    public function test_wrong_values_are_refused_one_by_one(): void
    {
        $s = $this->single();

        foreach ([
            'rent_start_after' => -1, 'leasing_period_months' => 0, 'spread' => 'wild', 'collection' => 'daily',
            'lease_years' => 0, 'insurance_months' => 25, 'rent_increase_percent' => 101,
        ] as $field => $bad) {
            $this->savePlan($s['user'], $s['id'], [$this->phaseBody([$field => $bad])])->assertSessionHasErrors('phases.0.plan.' . $field);
        }
        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['unit_rows' => [['key' => 'x', 'rent_per_unit' => -5]]])])
            ->assertSessionHasErrors('phases.0.plan.unit_rows.0.rent_per_unit');
        $this->assertDatabaseCount('rent_plans', 0);
    }

    public function test_the_yearly_spread_is_not_offered_here(): void
    {
        $s = $this->single();

        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['spread' => 'yearly'])])->assertSessionHasErrors('phases.0.plan.spread');
    }

    public function test_a_phase_that_is_not_part_of_the_study_is_refused(): void
    {
        $s = $this->single();

        $this->savePlan($s['user'], $s['id'], [$this->phaseBody([], 999999)])->assertSessionHasErrors('phases.0.phase_id');
        $this->assertDatabaseCount('rent_plans', 0);
    }

    public function test_at_least_one_phase_is_needed(): void
    {
        $s = $this->single();

        $this->savePlan($s['user'], $s['id'], [])->assertSessionHasErrors('phases');
    }

    // ── the numbers ──────────────────────────────────────────────

    public function test_the_preview_works_out_the_rent_and_the_insurance_without_saving(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);

        $r = $this->preview($s['user'], $s['id'], $this->phaseBody(['unit_rows' => $this->rents($s['building'])]))->assertOk()->json();

        $this->assertSame(32, $r['counts']['units_rent']);
        $this->assertEqualsWithDelta(308000, $r['totals']['monthly_today'], 0.01);
        $this->assertEqualsWithDelta(3696000, $r['totals']['yearly_today'], 0.01);
        $this->assertEqualsWithDelta(200000, $r['rows'][$this->key120($s['building'])]['monthly'], 0.01);   // 20 × 10,000
        $this->assertEqualsWithDelta(9000, $r['rows'][$this->key90($s['building'])]['rent_per_unit'], 0.01);  // 100 per m² × 90 m²
        $this->assertEqualsWithDelta(108000, $r['rows'][$this->key90($s['building'])]['monthly'], 0.01);
        $this->assertEqualsWithDelta(18480000, $r['totals']['rent_due'], 0.01);
        $this->assertEqualsWithDelta(18480000, $r['totals']['rent_cash'], 0.01);
        $this->assertEqualsWithDelta(3080000, $r['totals']['deposit_in'], 0.01);
        $this->assertEqualsWithDelta(2464000, $r['totals']['deposit_out'], 0.01);
        $this->assertEqualsWithDelta(616000, $r['totals']['deposit_held'], 0.01);
        $this->assertSame(0, $r['first_rent_month']);
        $this->assertArrayNotHasKey('rent_due', $r);     // the month-by-month lists are not sent to the page
        $this->assertDatabaseCount('rent_plans', 0);
    }

    public function test_a_rent_per_unit_wins_over_a_rent_per_m2(): void
    {
        $s = $this->single();

        $r = $this->preview($s['user'], $s['id'], $this->phaseBody(['unit_rows' => $this->rents($s['building'], ['rent_per_unit' => 8000, 'rent_per_sqm' => 500])]))->assertOk()->json();

        $this->assertEqualsWithDelta(8000, $r['rows'][$this->key120($s['building'])]['rent_per_unit'], 0.01);
    }

    public function test_only_the_units_typed_are_rented(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);

        $r = $this->preview($s['user'], $s['id'], $this->phaseBody(['unit_rows' => $this->rents($s['building'], ['units_for_rent' => 10], ['units_for_rent' => 0])]))->assertOk()->json();

        $this->assertSame(10, $r['counts']['units_rent']);
        $this->assertSame(32, $r['counts']['units_available']);
        $this->assertEqualsWithDelta(100000, $r['totals']['monthly_today'], 0.01);
    }

    public function test_units_without_a_rent_are_counted_so_the_page_can_warn(): void
    {
        $s = $this->single();

        $r = $this->preview($s['user'], $s['id'], $this->phaseBody(['unit_rows' => [$this->rents($s['building'])[0]]]))->assertOk()->json();

        $this->assertSame(12, $r['counts']['units_without_rent']);   // the Flat 90 has no rent typed
    }

    public function test_the_rent_starts_after_the_construction_of_the_phase_ends(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);
        $this->constructionPlan($s['id'], $s['company']->id);    // 10 even months: 100% is reached in month 9

        $r = $this->preview($s['user'], $s['id'], $this->phaseBody(['rent_start_after' => 3, 'unit_rows' => $this->rents($s['building'])]))->assertOk()->json();

        $this->assertTrue($r['construction_linked']);
        $this->assertFalse($r['start_pending']);
        $this->assertSame(9, $r['construction_end']);
        $this->assertSame(12, $r['rent_start']);
        $this->assertSame(12, $r['first_rent_month']);
        $this->assertEqualsWithDelta(308000 * 60, $r['totals']['rent_due'], 0.01);   // months 12 … 71: the full rent duration
        $this->assertSame(60, $r['rent_months']);
    }

    public function test_without_a_construction_plan_the_months_are_counted_from_the_study_start(): void
    {
        $s = $this->single();

        $r = $this->preview($s['user'], $s['id'], $this->phaseBody(['rent_start_after' => 5, 'unit_rows' => $this->rents($s['building'])]))->assertOk()->json();

        $this->assertTrue($r['start_pending']);
        $this->assertNull($r['construction_end']);
        $this->assertSame(5, $r['rent_start']);
    }

    public function test_a_rent_that_starts_after_the_study_ends_is_still_counted_for_its_duration(): void
    {
        $s = $this->single();

        $r = $this->preview($s['user'], $s['id'], $this->phaseBody(['rent_start_after' => 70, 'unit_rows' => $this->rents($s['building'])]))->assertOk()->json();

        $this->assertTrue($r['starts_after_study']);
        $this->assertEqualsWithDelta(348000 * 60, $r['totals']['rent_due'], 0.01);
    }

    public function test_the_typed_rent_duration_sets_how_long_the_rent_is_counted(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);
        $body = fn (array $over) => $this->phaseBody($over + ['unit_rows' => $this->rents($s['building'])]);

        $r = $this->preview($s['user'], $s['id'], $body(['rent_duration_months' => 24]))->assertOk()->json();
        $this->assertEqualsWithDelta(308000 * 24, $r['totals']['rent_due'], 0.01);

        // never shorter than letting all the units plus one year
        $this->actingAs($s['user'])->put("/projects/{$s['id']}/rent-plan", ['phases' => [$body(['leasing_period_months' => 18, 'rent_duration_months' => 24])]])
            ->assertSessionHasErrors('phases.0.plan.rent_duration_months');
    }

    public function test_a_rent_duration_equal_to_the_study_keeps_following_the_study(): void
    {
        $s = $this->single();
        $this->actingAs($s['user']);

        $this->put("/projects/{$s['id']}/rent-plan", ['phases' => [$this->phaseBody(['rent_duration_months' => 60, 'unit_rows' => $this->rents($s['building'])])]])->assertSessionHasNoErrors();
        $this->assertNull(RentPlan::where('project_id', $s['id'])->value('rent_duration_months'));

        $this->put("/projects/{$s['id']}/rent-plan", ['phases' => [$this->phaseBody(['rent_duration_months' => 96, 'unit_rows' => $this->rents($s['building'])])]])->assertSessionHasNoErrors();
        $this->assertSame(96, (int) RentPlan::where('project_id', $s['id'])->orderByDesc('id')->value('rent_duration_months'));
    }

    public function test_a_quarterly_rent_is_paid_three_months_in_advance(): void
    {
        $s = $this->single(['duration_months' => 10]);
        $this->freeze($s['id'], $s['building']);

        $monthly = $this->preview($s['user'], $s['id'], $this->phaseBody(['unit_rows' => $this->rents($s['building'])]))->assertOk()->json();
        $quarterly = $this->preview($s['user'], $s['id'], $this->phaseBody(['collection' => 'quarterly', 'unit_rows' => $this->rents($s['building'])]))->assertOk()->json();

        // 13 months: a rent lasts at least the time to lease plus one year
        $this->assertEqualsWithDelta(308000 * 13, $monthly['totals']['rent_cash'], 0.01);
        $this->assertEqualsWithDelta(308000 * 13, $quarterly['totals']['rent_due'], 0.01);        // the rent earned is the same
        $this->assertEqualsWithDelta(308000 * 13, $quarterly['totals']['rent_cash'], 0.01);       // the last payment covers the one month left
    }

    public function test_the_rent_rises_on_every_anniversary_of_the_lease(): void
    {
        $s = $this->single(['duration_months' => 24]);
        $this->freeze($s['id'], $s['building']);

        $r = $this->preview($s['user'], $s['id'], $this->phaseBody(['rent_increase_percent' => 10, 'insurance_months' => 0, 'unit_rows' => $this->rents($s['building'])]))->assertOk()->json();

        $this->assertEqualsWithDelta(308000 * 12 + 338800 * 12, $r['totals']['rent_due'], 0.01);
        $this->assertEqualsWithDelta(0, $r['totals']['deposit_in'], 0.01);
    }

    public function test_the_insurance_is_paid_back_at_the_end_of_each_lease_and_a_new_one_taken(): void
    {
        $s = $this->single(['duration_months' => 36]);
        $this->freeze($s['id'], $s['building']);

        $r = $this->preview($s['user'], $s['id'], $this->phaseBody(['rent_increase_percent' => 10, 'insurance_months' => 1, 'unit_rows' => $this->rents($s['building'])]))->assertOk()->json();

        // terms start at months 0, 12 and 24: the deposit is one month of the rent of that day
        $in = 308000 + 338800 + 372680;
        $out = 308000 + 338800;
        $this->assertEqualsWithDelta($in, $r['totals']['deposit_in'], 0.01);
        $this->assertEqualsWithDelta($out, $r['totals']['deposit_out'], 0.01);
        $this->assertEqualsWithDelta(372680, $r['totals']['deposit_held'], 0.01);
    }

    public function test_the_units_are_leased_over_the_leasing_period(): void
    {
        $s = $this->single(['duration_months' => 4]);
        $this->freeze($s['id'], $s['building']);

        $r = $this->preview($s['user'], $s['id'], $this->phaseBody(['leasing_period_months' => 2, 'insurance_months' => 0, 'unit_rows' => $this->rents($s['building'])]))->assertOk()->json();

        // half of the units are leased in month 0 and the other half in month 1
        $this->assertEqualsWithDelta(308000 / 2 + 308000 * 13, $r['totals']['rent_due'], 0.01);   // 14 months: leasing + one year
        $this->assertSame(1, $r['fully_leased_month']);
    }

    // ── phases ───────────────────────────────────────────────────

    public function test_the_form_of_a_phased_study_shows_the_units_of_the_phase_asked(): void
    {
        $s = $this->phased();

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/rent-plan/edit?phase={$s['p1']}&new=1")
            ->assertOk()
            ->assertInertia(fn ($p) => $p->has('phases', 1)->where('phases.0.id', $s['p1'])->where('phases.0.name', 'Phase 1')
                ->where('phases.0.inventory.unit_types.0.unit_name', 'Studio')->where('phases.0.inventory.unit_types.0.for_rent', 400));
        $this->actingAs($s['user'])->get("/projects/{$s['id']}/rent-plan/edit?phase={$s['p2']}&new=1")
            ->assertInertia(fn ($p) => $p->where('phases.0.id', $s['p2'])->where('phases.0.inventory.unit_types.0.unit_name', 'Villa')->where('phases.0.inventory.unit_types.0.for_rent', 10));
    }

    public function test_the_sales_plan_of_one_phase_never_takes_units_from_another_phase(): void
    {
        $s = $this->phased();
        $b1 = (int) DB::table('compound_buildings')->where('compound_land_id', $s['p1'])->value('id');
        $this->insertRow('sales_plans', [
            'project_id' => $s['id'], 'compound_land_id' => $s['p1'], 'name' => 'Sales plan 1', 'sort' => 0, 'pricing_mode' => 'unit',
            'unit_rows' => json_encode([['key' => LandCostService::optionKey($s['p1'], $b1, 'Studio', null, 'residential', 60.0), 'units_for_sale' => 100, 'price_per_sqm' => 9000, 'installment_plan_id' => null]]),
        ]);

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/rent-plan/edit?phase={$s['p1']}")
            ->assertInertia(fn ($p) => $p->where('phases.0.inventory.unit_types.0.for_rent', 300)->where('phases.0.inventory.unit_types.0.sold', 100));
        $this->actingAs($s['user'])->get("/projects/{$s['id']}/rent-plan/edit?phase={$s['p2']}")
            ->assertInertia(fn ($p) => $p->where('phases.0.inventory.unit_types.0.for_rent', 10));
    }

    public function test_every_phase_is_saved_and_saving_one_phase_leaves_the_other(): void
    {
        $s = $this->phased();

        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['lease_years' => 2], $s['p1']), $this->phaseBody(['lease_years' => 4], $s['p2'])])->assertRedirect();
        $this->assertDatabaseCount('rent_plans', 2);

        $id = RentPlan::where('compound_land_id', $s['p1'])->value('id');
        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['id' => $id, 'lease_years' => 7], $s['p1'])])->assertRedirect();
        $this->assertDatabaseCount('rent_plans', 2);
        $this->assertSame(7, RentPlan::where('compound_land_id', $s['p1'])->value('lease_years'));
        $this->assertSame(4, RentPlan::where('compound_land_id', $s['p2'])->value('lease_years'));
    }

    public function test_a_phased_study_cannot_save_a_plan_without_a_phase(): void
    {
        $s = $this->phased();

        $this->savePlan($s['user'], $s['id'], [$this->phaseBody()])->assertSessionHasErrors('phases.0.phase_id');
    }

    public function test_the_preview_of_a_phased_study_answers_for_the_phase_asked(): void
    {
        $s = $this->phased();
        $b2 = (int) DB::table('compound_buildings')->where('compound_land_id', $s['p2'])->value('id');
        $rows = [['key' => LandCostService::optionKey($s['p2'], $b2, 'Villa', null, 'residential', 300.0), 'units_for_rent' => null, 'rent_per_unit' => 50000, 'rent_per_sqm' => null]];

        $r = $this->preview($s['user'], $s['id'], $this->phaseBody(['unit_rows' => $rows], $s['p2']))->assertOk()->json();

        $this->assertSame(10, $r['counts']['units_rent']);
        $this->assertEqualsWithDelta(500000, $r['totals']['monthly_today'], 0.01);
    }

    public function test_the_preview_refuses_a_phase_that_is_not_part_of_the_study_and_wrong_values(): void
    {
        $s = $this->single();

        $this->preview($s['user'], $s['id'], $this->phaseBody([], 999999))->assertNotFound();
        $this->preview($s['user'], $s['id'], $this->phaseBody(['collection' => 'daily']))->assertStatus(422);
    }

    public function test_deleting_the_study_takes_its_rent_plans_with_it(): void
    {
        $s = $this->single();
        $this->savePlan($s['user'], $s['id'], [$this->phaseBody()]);
        $this->assertDatabaseCount('rent_plans', 1);

        Project::find($s['id'])->forceDelete();

        $this->assertDatabaseCount('rent_plans', 0);
    }

    public function test_the_other_project_pages_know_whether_a_rent_plan_exists(): void
    {
        $s = $this->single();
        $this->savePlan($s['user'], $s['id'], [$this->phaseBody()]);

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/sales-plan/edit")->assertInertia(fn ($p) => $p->where('sectionStatus.rent_plan', true));
    }
    // ── several rent plans in one phase ──────────────────────────

    public function test_a_phase_can_have_two_rent_plans_with_their_own_start_and_rent_and_names(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);       // 20 Flat 120 and 12 Flat 90 are left
        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['unit_rows' => $this->rents($s['building'])])]);
        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['rent_start_after' => 12, 'unit_rows' => $this->rents($s['building'],
            ['units_for_rent' => 5, 'rent_per_unit' => 20000], ['units_for_rent' => 0])])])->assertSessionHasNoErrors();

        $plans = PlanTables::rentPlans(Project::find($s['id']));
        $this->assertSame(['Rent plan 1', 'Rent plan 2'], array_column($plans, 'name'));
        $this->assertSame([27, 5], array_column($plans, 'units'));            // no unit is counted twice
        $this->assertEqualsWithDelta((15 * 10000 + 108000) * 12, $plans[0]['yearly_rent'], 0.01);
        $this->assertEqualsWithDelta(5 * 20000 * 12, $plans[1]['yearly_rent'], 0.01);
        $this->assertSame([0, 12], array_column($plans, 'first_rent'));
    }

    public function test_splitting_a_rent_plan_in_two_changes_no_result(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);
        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['unit_rows' => $this->rents($s['building'])])]);
        $before = StudyService::operatingCash(Project::find($s['id']))['parts'];

        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['unit_rows' => $this->rents($s['building'], ['units_for_rent' => 7], ['units_for_rent' => 4])])]);
        $after = StudyService::operatingCash(Project::find($s['id']))['parts'];

        $this->assertDatabaseCount('rent_plans', 2);
        foreach (['rent', 'deposits_in'] as $key) {
            $this->assertGreaterThan(0, array_sum($before[$key]));
            $this->assertEqualsWithDelta(array_sum($before[$key]), array_sum($after[$key]), 0.01);
        }
    }

    public function test_a_second_plan_cannot_take_units_another_plan_has_typed(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);
        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['unit_rows' => $this->rents($s['building'], ['units_for_rent' => 15])])]);

        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['unit_rows' => $this->rents($s['building'], ['units_for_rent' => 6], ['units_for_rent' => 0])])])
            ->assertSessionHasErrors('phases.0.plan.unit_rows.0.units_for_rent');
        $this->assertDatabaseCount('rent_plans', 1);

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/rent-plan/edit?new=1")
            ->assertInertia(fn ($p) => $p->where('phases.0.saved', false)->where('phases.0.plan.id', null)->where('phases.0.plan.name', 'Rent plan 2')
                ->where('phases.0.plan.unit_rows.0.units_for_rent', 0)
                ->where('phases.0.inventory.unit_types', fn ($t) => collect($t)->firstWhere('unit_name', 'Flat 120')['for_rent'] === 5));
    }

    public function test_a_rent_plan_is_deleted_and_only_by_its_own_company(): void
    {
        $s = $this->single();
        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['name' => 'Shops'])]);
        $plan = RentPlan::firstOrFail();
        $this->assertSame('Shops', $plan->name);
        $other = $this->single();

        $this->actingAs($other['user'])->delete("/projects/{$s['id']}/rent-plan/{$plan->id}")->assertNotFound();
        $this->actingAs($other['user'])->delete("/projects/{$other['id']}/rent-plan/{$plan->id}")->assertNotFound();
        $this->savePlan($other['user'], $other['id'], [$this->phaseBody(['id' => $plan->id])])->assertNotFound();
        $this->assertDatabaseCount('rent_plans', 1);

        $this->actingAs($s['user'])->delete("/projects/{$s['id']}/rent-plan/{$plan->id}")
            ->assertRedirect("/projects/{$s['id']}/rent-plan")->assertSessionHas('success');
        $this->assertDatabaseCount('rent_plans', 0);
    }

}
