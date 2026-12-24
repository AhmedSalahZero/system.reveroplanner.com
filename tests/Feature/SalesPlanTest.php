<?php

namespace Tests\Feature;

use App\Models\SalesPlan;
use App\Services\LandCostService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  SalesPlanTest — the Sales Plan: one or more sales plans per selling phase.
//
//  Worked example — a study starting 01/2026 with ONE property "Tower":
//    2 towers × 3 floors × 4 flats of 120 m² = 24 flats (4 of them handed to the
//    landowner → 20 free), priced 10,000 per m² by a Price Card
//    2 towers × 3 floors × 2 flats of  90 m² = 12 flats, with NO Price Card
//  Selling the 20 flats of 120 m² is worth 20 × 120 × 10,000 = 24,000,000.
//
//  A phased study: "Topaz" ×20 with 20 studios of 60 m² on 1 floor = 400 studios
//  in Phase 1; "Ruby" ×1, 2 floors, 5 villas of 300 m² = 10 villas in Phase 2.
// ══════════════════════════════════════════════════════════════════
class SalesPlanTest extends TestCase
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

    /** 20% at the sale, 80% six months later (the delivery payment). */
    private function plan($company, string $name = 'Std', array $over = []): int
    {
        return $this->insertRow('installment_collection_plans', array_merge([
            'company_id' => $company->id, 'name' => $name, 'signing_pct' => 20, 'signing_month' => 0,
            'has_delivery' => 1, 'delivery_pct' => 80, 'delivery_start_month' => 6, 'delivery_count' => 1, 'delivery_interval' => 'monthly',
        ], $over));
    }

    /** @return array{user: \App\Models\User, company: \App\Models\Company, id: int, building: int} */
    private function single(): array
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company);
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

    private function key120(int $building): string
    {
        return LandCostService::optionKey(null, $building, 'Flat 120', null, 'residential', 120.0);
    }

    /** ONE sales plan as the page sends it (settings only — no phase). */
    private function planBody(array $over = []): array
    {
        return array_merge([
            'id' => null, 'name' => 'Sales plan 1', 'categories' => null, 'building_ids' => null,
            'pricing_mode' => 'unit', 'launch_mode' => 'date', 'launch_progress_percent' => 30, 'launch_wait_months' => 0,
            'phase_start_month' => 0, 'sales_start_after' => 0, 'sales_period_months' => 4, 'spread' => 'even', 'yearly_percents' => [],
            'sell_through_percent' => 100, 'price_rise_percent' => 0, 'price_rise_every_months' => 12, 'installment_plan_id' => null,
            'agent_percent' => 0, 'agent_base' => 'sales', 'agent_pay' => 'monthly', 'unit_rows' => [], 'property_rows' => [], 'use_rows' => [],
        ], $over);
    }

    /** A phase with ONE sales plan: the settings typed in $over (and `phase_id`). */
    private function phaseBody(array $over = []): array
    {
        $phaseId = $over['phase_id'] ?? null;
        unset($over['phase_id']);

        return ['phase_id' => $phaseId, 'plans' => [$this->planBody($over)]];
    }

    /** A phase with several sales plans. */
    private function phaseOf(?int $phaseId, array ...$plans): array
    {
        return ['phase_id' => $phaseId, 'plans' => array_map(fn ($p) => $this->planBody($p), $plans)];
    }

    private function row120(int $building, ?int $units, ?float $price = null): array
    {
        return ['key' => $this->key120($building), 'units_for_sale' => $units, 'price_per_sqm' => $price, 'installment_plan_id' => null];
    }

    private function savePlan($user, int $id, array $phases)
    {
        return $this->actingAs($user)->put("/projects/{$id}/sales-plan", ['phases' => $phases]);
    }

    private function preview($user, int $id, array $phase)
    {
        return $this->actingAs($user)->postJson("/projects/{$id}/sales-plan/preview", ['phase' => $phase]);
    }

    // ── access ───────────────────────────────────────────────────

    public function test_a_guest_is_sent_to_login(): void
    {
        $s = $this->single();

        $this->get("/projects/{$s['id']}/sales-plan/edit")->assertRedirect('/login');
        $this->put("/projects/{$s['id']}/sales-plan", ['phases' => [$this->phaseBody()]])->assertRedirect('/login');
        $this->post("/projects/{$s['id']}/sales-plan/preview", ['phase' => $this->phaseBody()])->assertRedirect('/login');
    }

    public function test_another_company_cannot_open_save_or_preview_it(): void
    {
        $s = $this->single();
        $stranger = $this->makeUser('company_admin', $this->makeCompany());

        $this->actingAs($stranger)->get("/projects/{$s['id']}/sales-plan/edit")->assertNotFound();
        $this->savePlan($stranger, $s['id'], [$this->phaseBody()])->assertNotFound();
        $this->preview($stranger, $s['id'], $this->phaseBody())->assertNotFound();
        $this->assertDatabaseCount('sales_plans', 0);
    }

    // ── the page ─────────────────────────────────────────────────

    public function test_the_page_opens_with_one_phase_and_the_defaults(): void
    {
        $s = $this->single();

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/sales-plan/edit")
            ->assertOk()
            ->assertInertia(fn ($p) => $p->component('Projects/SalesPlan/Edit')
                ->where('project.start_month', '2026-01')->where('project.duration_months', 60)->where('project.currency', 'EGP')
                ->has('phases', 1)->where('phases.0.id', null)->where('phases.0.name', 'Palm')->where('phases.0.saved', false)
                ->where('phases.0.plans.0.pricing_mode', 'unit')->where('phases.0.plans.0.launch_mode', 'date')
                ->where('phases.0.plans.0.spread', 's_curve')->where('phases.0.plans.0.sales_period_months', 36)
                ->where('phases.0.plans.0.sell_through_percent', fn ($v) => (float) $v === 100.0)
                ->where('phases.0.plans.0.launch_progress_percent', fn ($v) => (float) $v === 30.0)
                ->where('sectionStatus.sales_plan', false));
    }

    public function test_the_page_reads_the_units_the_price_cards_and_what_is_free(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/sales-plan/edit")->assertInertia(fn ($p) => $p
            ->has('phases.0.inventory.unit_types', 2)
            ->where('phases.0.inventory.unit_types.0.unit_name', 'Flat 120')
            ->where('phases.0.inventory.unit_types.0.total', 24)
            ->where('phases.0.inventory.unit_types.0.frozen', 4)
            ->where('phases.0.inventory.unit_types.0.free', 20)
            ->where('phases.0.inventory.unit_types.0.has_card', true)
            ->where('phases.0.inventory.unit_types.0.price_per_sqm', fn ($v) => (float) $v === 10000.0)
            ->where('phases.0.inventory.unit_types.1.unit_name', 'Flat 90')
            ->where('phases.0.inventory.unit_types.1.free', 12)
            ->where('phases.0.inventory.unit_types.1.has_card', false)
            ->where('phases.0.inventory.unit_types.1.price_per_sqm', null)
            ->has('phases.0.inventory.properties', 1)
            ->where('phases.0.inventory.properties.0.building_name', 'Tower')
            ->where('phases.0.inventory.properties.0.free_units', 32)
            ->where('phases.0.inventory.properties.0.frozen_units', 4)
            ->where('phases.0.inventory.properties.0.free_area_sqm', fn ($v) => (float) $v === 3480.0)
            ->where('phases.0.inventory.properties.0.avg_price_per_sqm', fn ($v) => (float) $v === 10000.0)
            ->has('phases.0.inventory.uses', 1)
            ->where('phases.0.inventory.uses.0.category', 'residential')
            ->where('phases.0.inventory.uses.0.free_area_sqm', fn ($v) => (float) $v === 3480.0));
    }

    public function test_units_handed_to_the_landowner_count_only_while_that_land_cost_part_is_on(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building'], false);

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/sales-plan/edit")->assertInertia(fn ($p) => $p
            ->where('phases.0.inventory.unit_types.0.frozen', 0)
            ->where('phases.0.inventory.unit_types.0.free', 24));
    }

    public function test_the_page_already_carries_the_first_summary(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/sales-plan/edit")->assertInertia(fn ($p) => $p
            ->where('phases.0.summary.total.counts.units_sale', 32)
            ->where('phases.0.summary.total.counts.units_frozen', 4)
            ->where('phases.0.summary.total.totals.sales_today', fn ($v) => abs((float) $v - 24000000) < 0.01)
            ->missing('phases.0.summary.total.sales')->missing('phases.0.summary.total.collections')->missing('phases.0.summary.plans.0.sales'));
    }

    public function test_the_company_payment_plans_are_offered_with_their_delivery_payment(): void
    {
        $s = $this->single();
        $plan = $this->plan($s['company'], 'Std 5 years');

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/sales-plan/edit")->assertInertia(fn ($p) => $p
            ->has('installmentPlans', 1)->where('installmentPlans.0.id', $plan)->where('installmentPlans.0.name', 'Std 5 years')
            ->where('installmentPlans.0.has_delivery', true)
            ->where('installmentPlans.0.delivery_pct', fn ($v) => (float) $v === 80.0)
            ->where('installmentPlans.0.delivery_start_month', 6));
    }

    public function test_another_companys_payment_plans_are_never_offered(): void
    {
        $s = $this->single();
        $this->plan($this->makeCompany(), 'Not mine');

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/sales-plan/edit")->assertInertia(fn ($p) => $p->has('installmentPlans', 0));
    }

    public function test_a_phased_study_has_a_tab_per_phase_each_with_its_own_units(): void
    {
        $s = $this->phased();

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/sales-plan/edit")->assertInertia(fn ($p) => $p
            ->has('phases', 2)
            ->where('phases.0.id', $s['p1'])->where('phases.0.name', 'Phase 1')
            ->where('phases.0.inventory.unit_types.0.unit_name', 'Studio')->where('phases.0.inventory.unit_types.0.total', 400)
            ->where('phases.1.id', $s['p2'])->where('phases.1.name', 'Phase 2')
            ->where('phases.1.inventory.unit_types.0.unit_name', 'Villa')->where('phases.1.inventory.unit_types.0.total', 10)
            ->has('phases.0.inventory.unit_types', 1)->has('phases.1.inventory.unit_types', 1));
    }

    // ── saving ───────────────────────────────────────────────────

    public function test_saving_creates_the_plan_and_comes_back_to_the_page(): void
    {
        $s = $this->single();

        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['sales_period_months' => 24, 'spread' => 'front', 'sell_through_percent' => 90])])
            ->assertSessionHasNoErrors()->assertRedirect("/projects/{$s['id']}/sales-plan");

        $this->assertDatabaseCount('sales_plans', 1);
        $this->assertDatabaseHas('sales_plans', [
            'project_id' => $s['id'], 'compound_land_id' => null, 'pricing_mode' => 'unit', 'launch_mode' => 'date',
            'sales_period_months' => 24, 'spread' => 'front',
        ]);
        $this->assertEqualsWithDelta(90, SalesPlan::first()->sell_through_percent, 0.001);
    }

    public function test_saving_again_changes_the_same_plan(): void
    {
        $s = $this->single();
        $this->savePlan($s['user'], $s['id'], [$this->phaseBody()]);
        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['sales_period_months' => 12])])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('sales_plans', 1);
        $this->assertSame(12, SalesPlan::first()->sales_period_months);
    }

    public function test_what_was_saved_comes_back_on_the_page(): void
    {
        $s = $this->single();
        $key = $this->key120($s['building']);
        $this->savePlan($s['user'], $s['id'], [$this->phaseBody([
            'agent_percent' => 2.5, 'agent_pay' => 'quarterly',
            'unit_rows' => [['key' => $key, 'units_for_sale' => 15, 'price_per_sqm' => 12000, 'installment_plan_id' => null]],
        ])]);

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/sales-plan/edit")->assertInertia(fn ($p) => $p
            ->where('phases.0.saved', true)->where('sectionStatus.sales_plan', true)
            ->where('phases.0.plans.0.agent_percent', fn ($v) => (float) $v === 2.5)->where('phases.0.plans.0.agent_pay', 'quarterly')
            ->where('phases.0.plans.0.unit_rows.0.key', $key)->where('phases.0.plans.0.unit_rows.0.units_for_sale', 15)
            ->where('phases.0.plans.0.unit_rows.0.price_per_sqm', fn ($v) => (float) $v === 12000.0)
            ->where('phases.0.summary.total.counts.units_rent', 9));   // 24 flats, 15 of them for sale
    }

    public function test_all_three_modes_keep_what_was_typed_when_the_mode_is_switched(): void
    {
        $s = $this->single();
        $key = $this->key120($s['building']);

        $this->savePlan($s['user'], $s['id'], [$this->phaseBody([
            'pricing_mode' => 'area',
            'unit_rows' => [['key' => $key, 'units_for_sale' => 10, 'price_per_sqm' => null, 'installment_plan_id' => null]],
            'property_rows' => [['building_id' => $s['building'], 'sale_percent' => 60, 'price_per_sqm' => 11000, 'installment_plan_id' => null]],
            'use_rows' => [['category' => 'residential', 'sale_percent' => 70, 'price_per_sqm' => 12000, 'installment_plan_id' => null]],
        ])])->assertSessionHasNoErrors();

        $plan = SalesPlan::first();
        $this->assertSame('area', $plan->pricing_mode);
        $this->assertSame(10, $plan->unit_rows[0]['units_for_sale']);
        $this->assertEqualsWithDelta(60, $plan->property_rows[0]['sale_percent'], 0.001);
        $this->assertEqualsWithDelta(70, $plan->use_rows[0]['sale_percent'], 0.001);
    }

    public function test_rows_of_things_that_do_not_exist_are_not_saved(): void
    {
        $s = $this->single();

        $this->savePlan($s['user'], $s['id'], [$this->phaseBody([
            'unit_rows' => [['key' => 'nope', 'units_for_sale' => 1]],
            'property_rows' => [['building_id' => 999999, 'sale_percent' => 50]],
        ])])->assertSessionHasNoErrors();

        $plan = SalesPlan::first();
        $this->assertSame([], $plan->unit_rows);
        $this->assertSame([], $plan->property_rows);
    }

    public function test_every_phase_is_saved_in_one_go(): void
    {
        $s = $this->phased();

        $this->savePlan($s['user'], $s['id'], [
            $this->phaseBody(['phase_id' => $s['p1'], 'sales_start_after' => 0]),
            $this->phaseBody(['phase_id' => $s['p2'], 'sales_start_after' => 12, 'phase_start_month' => 6]),
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('sales_plans', 2);
        $this->assertDatabaseHas('sales_plans', ['project_id' => $s['id'], 'compound_land_id' => $s['p1'], 'sales_start_after' => 0]);
        $this->assertDatabaseHas('sales_plans', ['project_id' => $s['id'], 'compound_land_id' => $s['p2'], 'sales_start_after' => 12, 'phase_start_month' => 6]);

        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['phase_id' => $s['p2'], 'sales_start_after' => 18])]);
        $this->assertDatabaseCount('sales_plans', 2);
        $this->assertDatabaseHas('sales_plans', ['compound_land_id' => $s['p2'], 'sales_start_after' => 18]);
    }

    public function test_the_construction_choice_is_saved_with_its_percent_and_wait(): void
    {
        $s = $this->single();

        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['launch_mode' => 'construction', 'launch_progress_percent' => 30, 'launch_wait_months' => 2])])
            ->assertSessionHasNoErrors();

        $plan = SalesPlan::first();
        $this->assertSame('construction', $plan->launch_mode);
        $this->assertEqualsWithDelta(30, $plan->launch_progress_percent, 0.001);
        $this->assertSame(2, $plan->launch_wait_months);
    }

    public function test_the_yearly_spread_is_saved_when_it_adds_up_to_100(): void
    {
        $s = $this->single();

        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['spread' => 'yearly', 'sales_period_months' => 36, 'yearly_percents' => [50, 30, 20]])])
            ->assertSessionHasNoErrors();

        $this->assertEquals([50.0, 30.0, 20.0], SalesPlan::first()->yearly_percents);
    }

    // ── what is refused ──────────────────────────────────────────

    public function test_not_more_units_for_sale_than_are_free(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);
        $key = $this->key120($s['building']);

        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['unit_rows' => [['key' => $key, 'units_for_sale' => 21]]])])
            ->assertSessionHasErrors(['phases.0.plans.0.unit_rows.0.units_for_sale']);
        $this->assertDatabaseCount('sales_plans', 0);

        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['unit_rows' => [['key' => $key, 'units_for_sale' => 20]]])])
            ->assertSessionHasNoErrors();
    }

    public function test_the_yearly_shares_must_add_up_to_100(): void
    {
        $s = $this->single();

        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['spread' => 'yearly', 'sales_period_months' => 36, 'yearly_percents' => [50, 40]])])
            ->assertSessionHasErrors(['phases.0.plans.0.yearly_percents']);
    }

    public function test_wrong_values_are_refused_one_by_one(): void
    {
        $s = $this->single();
        $cases = [
            'phases.0.plans.0.pricing_mode' => ['pricing_mode' => 'x'],
            'phases.0.plans.0.launch_mode' => ['launch_mode' => 'x'],
            'phases.0.plans.0.launch_progress_percent' => ['launch_progress_percent' => 101],
            'phases.0.plans.0.launch_wait_months' => ['launch_wait_months' => -1],
            'phases.0.plans.0.sales_period_months' => ['sales_period_months' => 0],
            'phases.0.plans.0.spread' => ['spread' => 'x'],
            'phases.0.plans.0.sell_through_percent' => ['sell_through_percent' => 101],
            'phases.0.plans.0.price_rise_percent' => ['price_rise_percent' => -1],
            'phases.0.plans.0.price_rise_every_months' => ['price_rise_every_months' => 5],
            'phases.0.plans.0.agent_percent' => ['agent_percent' => 101],
            'phases.0.plans.0.agent_base' => ['agent_base' => 'x'],
            'phases.0.plans.0.agent_pay' => ['agent_pay' => 'yearly'],
            'phases.0.plans.0.phase_start_month' => ['phase_start_month' => -1],
            'phases.0.plans.0.sales_start_after' => ['sales_start_after' => 601],
            'phases.0.plans.0.unit_rows.0.price_per_sqm' => ['unit_rows' => [['key' => 'k', 'price_per_sqm' => -5]]],
            'phases.0.plans.0.property_rows.0.sale_percent' => ['property_rows' => [['building_id' => 1, 'sale_percent' => 150]]],
            'phases.0.plans.0.use_rows.0.category' => ['use_rows' => [['category' => 'x']]],
        ];

        foreach ($cases as $field => $over) {
            $this->savePlan($s['user'], $s['id'], [$this->phaseBody($over)])->assertSessionHasErrors([$field]);
        }
        $this->assertDatabaseCount('sales_plans', 0);
    }

    public function test_a_payment_plan_of_another_company_is_refused(): void
    {
        $s = $this->single();
        $theirs = $this->plan($this->makeCompany(), 'Theirs');
        $mine = $this->plan($s['company'], 'Mine');

        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['installment_plan_id' => $theirs])])->assertSessionHasErrors(['phases.0.plans.0.installment_plan_id']);
        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['unit_rows' => [['key' => 'k', 'installment_plan_id' => $theirs]]])])
            ->assertSessionHasErrors(['phases.0.plans.0.unit_rows.0.installment_plan_id']);
        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['installment_plan_id' => $mine])])->assertSessionHasNoErrors();
    }

    public function test_a_phase_that_is_not_part_of_the_study_is_refused(): void
    {
        $s = $this->single();
        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['phase_id' => 999999])])->assertSessionHasErrors(['phases.0.phase_id']);

        $other = $this->phased();
        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['phase_id' => $other['p1']])])->assertSessionHasErrors(['phases.0.phase_id']);
        $this->assertDatabaseCount('sales_plans', 0);
    }

    public function test_a_phased_study_cannot_save_a_plan_without_a_phase(): void
    {
        $s = $this->phased();
        $this->savePlan($s['user'], $s['id'], [$this->phaseBody(['phase_id' => null])])->assertSessionHasErrors(['phases.0.phase_id']);
    }

    public function test_at_least_one_phase_is_needed(): void
    {
        $s = $this->single();
        $this->actingAs($s['user'])->put("/projects/{$s['id']}/sales-plan", ['phases' => []])->assertSessionHasErrors(['phases']);
    }

    // ── the live numbers ─────────────────────────────────────────

    public function test_the_preview_works_out_the_sales_and_the_cash_without_saving(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);
        $plan = $this->plan($s['company']);

        $res = $this->preview($s['user'], $s['id'], $this->phaseBody(['installment_plan_id' => $plan]))->assertOk();
        $j = $res->json();

        $this->assertEqualsWithDelta(24000000, $j['plans'][0]['totals']['sales_today'], 0.01);
        $this->assertEqualsWithDelta(24000000, $j['plans'][0]['totals']['sales_booked'], 0.01);
        $this->assertEqualsWithDelta(24000000, $j['plans'][0]['totals']['collected'], 0.01);
        $this->assertSame(0, $j['plans'][0]['sales_start']);
        $this->assertSame(3, $j['plans'][0]['sales_end']);
        $this->assertSame(9, $j['plans'][0]['last_cash_month']);   // last sale in month 3 + 6 months
        $this->assertSame(2026, $j['plans'][0]['yearly'][0]['year']);
        $this->assertEqualsWithDelta(24000000, $j['plans'][0]['yearly'][0]['sales'], 0.01);
        $this->assertFalse($j['plans'][0]['launch_pending']);
        $this->assertEqualsWithDelta(100, $j['plans'][0]['plan_totals'][0]['percent'], 0.01);
        $this->assertArrayNotHasKey('sales', $j['plans'][0]);        // no month-by-month lists on the wire
        $this->assertArrayNotHasKey('collections', $j['plans'][0]);
        $this->assertDatabaseCount('sales_plans', 0);
    }

    public function test_the_preview_counts_units_for_sale_rent_and_handed_over(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);
        $key = $this->key120($s['building']);

        $j = $this->preview($s['user'], $s['id'], $this->phaseBody(['unit_rows' => [['key' => $key, 'units_for_sale' => 15]]]))->assertOk()->json();

        $this->assertSame(27, $j['plans'][0]['counts']['units_sale']);    // 15 + 12
        $this->assertSame(5, $j['total']['counts']['units_rent']);
        $this->assertSame(4, $j['plans'][0]['counts']['units_frozen']);
        $this->assertEqualsWithDelta(15 * 120 * 10000, $j['plans'][0]['counts']['value_today'], 0.01);
        $this->assertEqualsWithDelta(15 * 120 * 10000, $j['plans'][0]['rows'][$key]['value'], 0.01);
    }

    public function test_a_typed_price_makes_a_unit_type_without_a_price_card_worth_something(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);
        $key90 = LandCostService::optionKey(null, $s['building'], 'Flat 90', null, 'residential', 90.0);

        $j = $this->preview($s['user'], $s['id'], $this->phaseBody(['unit_rows' => [['key' => $key90, 'price_per_sqm' => 8000]]]))->json();

        $this->assertEqualsWithDelta(24000000 + 12 * 90 * 8000, $j['plans'][0]['totals']['sales_today'], 0.01);
    }

    public function test_the_price_rise_is_counted_from_the_study_start(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);

        $j = $this->preview($s['user'], $s['id'], $this->phaseBody(['sales_start_after' => 12, 'sales_period_months' => 1, 'price_rise_percent' => 10, 'price_rise_every_months' => 12]))->json();

        $this->assertEqualsWithDelta(24000000, $j['plans'][0]['totals']['sales_today'], 0.01);
        $this->assertEqualsWithDelta(26400000, $j['plans'][0]['totals']['sales_booked'], 0.01);
        $this->assertEqualsWithDelta(1.1, $j['plans'][0]['totals']['price_factor_at_start'], 1e-6);
    }

    public function test_the_phase_start_month_moves_the_sales(): void
    {
        $s = $this->single();

        $j = $this->preview($s['user'], $s['id'], $this->phaseBody(['phase_start_month' => 6, 'sales_start_after' => 18]))->json();

        $this->assertSame(24, $j['plans'][0]['sales_start']);
        $this->assertSame(27, $j['plans'][0]['sales_end']);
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

    public function test_by_construction_progress_sales_start_when_the_construction_plan_reaches_the_percent(): void
    {
        $s = $this->single();
        $this->constructionPlan($s['id'], $s['company']->id);

        $r = $this->preview($s['user'], $s['id'], $this->phaseBody(['launch_mode' => 'construction', 'launch_progress_percent' => 30, 'launch_wait_months' => 3, 'sales_start_after' => 20]))->assertOk()->json();

        $this->assertTrue($r['construction_linked']);
        $this->assertFalse($r['plans'][0]['launch_pending']);
        $this->assertSame(2, $r['plans'][0]['construction_month']);   // 10% a month: 30% is done in the third month (month 2)
        $this->assertSame(5, $r['plans'][0]['sales_start']);          // 2 + the wait of 3
    }

    public function test_a_percent_the_construction_never_reaches_stays_pending_but_is_linked(): void
    {
        $s = $this->single();
        $this->constructionPlan($s['id'], $s['company']->id, ['rate' => 0]);

        $r = $this->preview($s['user'], $s['id'], $this->phaseBody(['launch_mode' => 'construction', 'sales_start_after' => 4]))->assertOk()->json();

        $this->assertFalse($r['construction_linked']);   // a plan with no cost covers nothing
        $this->assertTrue($r['plans'][0]['launch_pending']);
        $this->assertSame(4, $r['plans'][0]['sales_start']);
    }

    public function test_the_page_tells_whether_a_construction_plan_covers_the_phase(): void
    {
        $s = $this->single();

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/sales-plan/edit")
            ->assertInertia(fn ($p) => $p->where('phases.0.summary.construction_linked', false));

        $this->constructionPlan($s['id'], $s['company']->id);

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/sales-plan/edit")
            ->assertInertia(fn ($p) => $p->where('phases.0.summary.construction_linked', true));
    }

    public function test_a_plan_by_date_ignores_the_construction_plans(): void
    {
        $s = $this->single();
        $this->constructionPlan($s['id'], $s['company']->id);

        $r = $this->preview($s['user'], $s['id'], $this->phaseBody(['sales_start_after' => 7]))->assertOk()->json();

        $this->assertFalse($r['plans'][0]['launch_pending']);
        $this->assertSame(7, $r['plans'][0]['sales_start']);
        $this->assertNull($r['plans'][0]['construction_month']);
    }

    public function test_by_construction_progress_the_start_is_only_a_stand_in_until_construction_exists(): void
    {
        $s = $this->single();

        $date = $this->preview($s['user'], $s['id'], $this->phaseBody(['sales_start_after' => 5]))->json();
        $built = $this->preview($s['user'], $s['id'], $this->phaseBody(['launch_mode' => 'construction', 'sales_start_after' => 5]))->json();

        $this->assertFalse($date['plans'][0]['launch_pending']);
        $this->assertTrue($built['plans'][0]['launch_pending']);
        $this->assertSame(5, $built['plans'][0]['sales_start']);
    }

    public function test_the_agent_commission_in_the_preview(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);

        $j = $this->preview($s['user'], $s['id'], $this->phaseBody(['agent_percent' => 2]))->json();

        $this->assertEqualsWithDelta(480000, $j['plans'][0]['totals']['agent'], 0.01);   // 2% of 24,000,000
    }

    public function test_by_property_and_by_area_work_in_square_metres(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);

        $prop = $this->preview($s['user'], $s['id'], $this->phaseBody([
            'pricing_mode' => 'property',
            'property_rows' => [['building_id' => $s['building'], 'sale_percent' => 70, 'price_per_sqm' => 11000]],
        ]))->json();
        $this->assertEqualsWithDelta(3480 * 0.7 * 11000, $prop['plans'][0]['totals']['sales_today'], 0.01);
        $this->assertEqualsWithDelta(3480 * 0.3, $prop['total']['counts']['area_rent'], 0.01);

        $area = $this->preview($s['user'], $s['id'], $this->phaseBody(['pricing_mode' => 'area']))->json();
        $this->assertEqualsWithDelta(3480 * 10000, $area['plans'][0]['totals']['sales_today'], 0.01);   // average price of what has a Price Card
    }

    public function test_the_sell_through_lowers_what_is_sold(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);

        $j = $this->preview($s['user'], $s['id'], $this->phaseBody(['sell_through_percent' => 50]))->json();

        $this->assertEqualsWithDelta(12000000, $j['plans'][0]['totals']['sales_today'], 0.01);
    }

    public function test_a_plan_of_the_phase_and_a_plan_of_one_unit_type_are_collected_each_their_own_way(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);
        $long = $this->plan($s['company'], 'Long', ['signing_pct' => 10, 'delivery_pct' => 90, 'delivery_start_month' => 24]);
        $key = $this->key120($s['building']);

        $j = $this->preview($s['user'], $s['id'], $this->phaseBody([
            'installment_plan_id' => $this->plan($s['company'], 'Std'),
            'unit_rows' => [['key' => $key, 'installment_plan_id' => $long]],
        ]))->json();

        $this->assertCount(2, $j['plans'][0]['plan_totals']);
        $this->assertEqualsWithDelta(24000000, $j['plans'][0]['totals']['collected'], 0.01);
        $this->assertSame(27, $j['plans'][0]['last_cash_month']);     // last sale month 3 + 24
    }

    public function test_a_payment_plan_that_does_not_collect_100_percent_is_reported(): void
    {
        $s = $this->single();
        $short = $this->plan($s['company'], 'Short', ['signing_pct' => 20, 'delivery_pct' => 70]);

        $j = $this->preview($s['user'], $s['id'], $this->phaseBody(['installment_plan_id' => $short]))->json();

        $this->assertEqualsWithDelta(90, $j['plans'][0]['plan_totals'][0]['percent'], 0.01);
    }

    public function test_the_preview_of_a_phased_study_answers_for_the_phase_asked(): void
    {
        $s = $this->phased();

        $one = $this->preview($s['user'], $s['id'], $this->phaseBody(['phase_id' => $s['p1']]))->assertOk()->json();
        $two = $this->preview($s['user'], $s['id'], $this->phaseBody(['phase_id' => $s['p2']]))->assertOk()->json();

        $this->assertSame(400, $one['plans'][0]['counts']['units_sale']);
        $this->assertSame(10, $two['plans'][0]['counts']['units_sale']);
    }

    public function test_the_preview_refuses_a_phase_that_is_not_part_of_the_study(): void
    {
        $s = $this->single();
        $this->preview($s['user'], $s['id'], $this->phaseBody(['phase_id' => 999999]))->assertNotFound();
    }

    public function test_the_preview_refuses_wrong_values(): void
    {
        $s = $this->single();
        $this->preview($s['user'], $s['id'], $this->phaseBody(['spread' => 'x']))->assertStatus(422);
        $this->preview($s['user'], $s['id'], $this->phaseBody(['sales_period_months' => 0]))->assertStatus(422);
    }

    public function test_deleting_the_study_takes_its_sales_plans_with_it(): void
    {
        $s = $this->single();
        $this->savePlan($s['user'], $s['id'], [$this->phaseBody()]);
        $this->assertDatabaseCount('sales_plans', 1);

        \App\Models\Project::find($s['id'])->forceDelete();

        $this->assertDatabaseCount('sales_plans', 0);
    }

    // ══════════════════════════════════════════════════════════════
    //  SEVERAL SALES PLANS IN ONE PHASE
    //  Tower after the freeze: 20 flats of 120 m² (10,000 per m²) and 12 flats of 90 m² (no Price Card).
    // ══════════════════════════════════════════════════════════════

    public function test_a_phase_that_was_never_saved_shows_one_default_plan_that_sells_everything(): void
    {
        $s = $this->single();

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/sales-plan/edit")->assertInertia(fn ($p) => $p
            ->has('phases.0.plans', 1)
            ->where('phases.0.plans.0.id', null)->where('phases.0.plans.0.name', 'Sales plan 1')
            ->where('phases.0.plans.0.categories', null)->where('phases.0.plans.0.building_ids', null)
            ->has('phases.0.summary.plans', 1)->has('phases.0.summary.total'));
    }

    public function test_several_plans_are_saved_in_order_each_with_its_name_and_scope(): void
    {
        $s = $this->single();

        $this->savePlan($s['user'], $s['id'], [$this->phaseOf(null,
            ['name' => 'Early birds', 'categories' => ['residential'], 'building_ids' => [$s['building']]],
            ['name' => 'Later', 'categories' => ['commercial'], 'sales_start_after' => 12],
            ['name' => 'Third', 'categories' => [], 'building_ids' => []],
        )])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('sales_plans', 3);
        $plans = SalesPlan::orderBy('sort')->get();
        $this->assertSame(['Early birds', 'Later', 'Third'], $plans->pluck('name')->all());
        $this->assertSame([0, 1, 2], $plans->pluck('sort')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(['residential'], $plans[0]->categories);
        $this->assertSame([$s['building']], $plans[0]->building_ids);
        $this->assertSame(['commercial'], $plans[1]->categories);
        $this->assertNull($plans[1]->building_ids);
        $this->assertSame([], $plans[2]->categories);
        $this->assertSame([], $plans[2]->building_ids);
        $this->assertSame(12, $plans[1]->sales_start_after);
    }

    public function test_the_plans_come_back_on_the_page_in_the_order_they_were_saved(): void
    {
        $s = $this->single();
        $this->savePlan($s['user'], $s['id'], [$this->phaseOf(null,
            ['name' => 'Second one first', 'categories' => []],
            ['name' => 'Then this'],
        )]);

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/sales-plan/edit")->assertInertia(fn ($p) => $p
            ->where('phases.0.saved', true)
            ->has('phases.0.plans', 2)
            ->where('phases.0.plans.0.name', 'Second one first')->where('phases.0.plans.0.categories', [])
            ->where('phases.0.plans.1.name', 'Then this')->where('phases.0.plans.1.categories', null)
            ->has('phases.0.summary.plans', 2));
    }

    public function test_saving_again_with_the_plan_ids_changes_those_plans_and_removes_the_ones_left_out(): void
    {
        $s = $this->single();
        $this->savePlan($s['user'], $s['id'], [$this->phaseOf(null, ['name' => 'A'], ['name' => 'B', 'categories' => []], ['name' => 'C', 'categories' => []])]);
        [$a, $b, $c] = SalesPlan::orderBy('sort')->get()->all();

        $this->savePlan($s['user'], $s['id'], [$this->phaseOf(null,
            ['id' => $c->id, 'name' => 'C renamed', 'categories' => [], 'sales_period_months' => 9],
            ['id' => $a->id, 'name' => 'A renamed'],
        )])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('sales_plans', 2);
        $this->assertDatabaseMissing('sales_plans', ['id' => $b->id]);
        $this->assertSame('C renamed', SalesPlan::find($c->id)->name);
        $this->assertSame(0, (int) SalesPlan::find($c->id)->sort);
        $this->assertSame(9, SalesPlan::find($c->id)->sales_period_months);
        $this->assertSame('A renamed', SalesPlan::find($a->id)->name);
        $this->assertSame(1, (int) SalesPlan::find($a->id)->sort);
    }

    public function test_the_id_of_a_plan_of_another_phase_or_study_is_never_taken_over(): void
    {
        $mine = $this->single();
        $other = $this->single();
        $this->savePlan($other['user'], $other['id'], [$this->phaseBody(['name' => 'Not yours'])]);
        $theirs = SalesPlan::where('project_id', $other['id'])->first();

        $this->savePlan($mine['user'], $mine['id'], [$this->phaseBody(['id' => $theirs->id, 'name' => 'Stolen?'])])->assertSessionHasNoErrors();

        $this->assertSame('Not yours', $theirs->fresh()->name);
        $this->assertDatabaseCount('sales_plans', 2);
        $this->assertDatabaseHas('sales_plans', ['project_id' => $mine['id'], 'name' => 'Stolen?']);
    }

    public function test_saving_one_phase_never_removes_the_plans_of_another_phase(): void
    {
        $s = $this->phased();
        $this->savePlan($s['user'], $s['id'], [
            $this->phaseOf($s['p1'], ['name' => 'P1 a'], ['name' => 'P1 b', 'categories' => []]),
            $this->phaseOf($s['p2'], ['name' => 'P2 only']),
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('sales_plans', 3);

        $this->savePlan($s['user'], $s['id'], [$this->phaseOf($s['p2'], ['name' => 'P2 changed'])])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('sales_plans', 3);
        $this->assertDatabaseHas('sales_plans', ['compound_land_id' => $s['p1'], 'name' => 'P1 a']);
        $this->assertDatabaseHas('sales_plans', ['compound_land_id' => $s['p2'], 'name' => 'P2 changed']);
    }

    public function test_a_unit_type_can_be_split_between_two_plans(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);
        $b = $s['building'];

        $this->savePlan($s['user'], $s['id'], [$this->phaseOf(null,
            ['name' => 'First 8', 'unit_rows' => [$this->row120($b, 8)]],
            ['name' => 'Other 12', 'unit_rows' => [$this->row120($b, 12)]],
        )])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('sales_plans', 2);
    }

    public function test_the_preview_works_out_every_plan_and_the_total_of_the_phase(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);
        $b = $s['building'];

        $j = $this->preview($s['user'], $s['id'], $this->phaseOf(null,
            ['name' => 'First 8', 'unit_rows' => [$this->row120($b, 8)]],
            ['name' => 'Other 12', 'unit_rows' => [$this->row120($b, 12)], 'sales_start_after' => 6],
        ))->assertOk()->json();

        $this->assertCount(2, $j['plans']);
        // plan 1: 8 flats of 120 + (blank = all that is left) the 12 flats of 90; plan 2: 12 flats of 120 only
        $this->assertSame(20, $j['plans'][0]['counts']['units_sale']);
        $this->assertSame(12, $j['plans'][1]['counts']['units_sale']);
        $this->assertEqualsWithDelta(8 * 120 * 10000, $j['plans'][0]['totals']['sales_today'], 0.01);
        $this->assertEqualsWithDelta(12 * 120 * 10000, $j['plans'][1]['totals']['sales_today'], 0.01);
        $this->assertEqualsWithDelta(20 * 120 * 10000, $j['total']['totals']['sales_today'], 0.01);
        $this->assertSame(32, $j['total']['counts']['units_sale']);
        $this->assertSame(0, $j['total']['counts']['units_rent']);
        $this->assertSame(4, $j['total']['counts']['units_frozen']);
        $this->assertSame(0, $j['total']['sales_start']);      // the earliest plan
        $this->assertSame(9, $j['total']['sales_end']);        // the latest: month 6 + 4 months − 1
        $this->assertArrayNotHasKey('sales', $j['total']);
        $this->assertDatabaseCount('sales_plans', 0);
    }

    public function test_the_total_of_the_years_adds_the_plans_together(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);
        $b = $s['building'];

        $j = $this->preview($s['user'], $s['id'], $this->phaseOf(null,
            ['unit_rows' => [$this->row120($b, 10)]],
            ['unit_rows' => [$this->row120($b, 10)], 'sales_start_after' => 12],
        ))->json();

        $years = collect($j['total']['yearly'])->keyBy('year');
        $this->assertEqualsWithDelta(10 * 120 * 10000, $years[2026]['sales'], 0.01);
        $this->assertEqualsWithDelta(10 * 120 * 10000, $years[2027]['sales'], 0.01);
        $this->assertEqualsWithDelta(20 * 120 * 10000, collect($j['total']['yearly'])->sum('sales'), 0.01);
    }

    public function test_each_plan_has_its_own_start_price_rise_and_agent(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);
        $b = $s['building'];

        $j = $this->preview($s['user'], $s['id'], $this->phaseOf(null,
            ['unit_rows' => [$this->row120($b, 10)]],
            ['unit_rows' => [$this->row120($b, 10)], 'sales_start_after' => 12, 'sales_period_months' => 1, 'price_rise_percent' => 10, 'agent_percent' => 2],
        ))->json();

        $this->assertEqualsWithDelta(0, $j['plans'][0]['totals']['agent'], 0.01);
        $this->assertEqualsWithDelta(10 * 120 * 10000 * 1.1 * 0.02, $j['plans'][1]['totals']['agent'], 0.01);
        $this->assertEqualsWithDelta(10 * 120 * 10000, $j['plans'][0]['totals']['sales_booked'], 0.01);
        $this->assertEqualsWithDelta(10 * 120 * 10000 * 1.1, $j['plans'][1]['totals']['sales_booked'], 0.01);
    }

    public function test_each_plan_has_its_own_pricing_mode(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);
        $b = $s['building'];

        $j = $this->preview($s['user'], $s['id'], $this->phaseOf(null,
            ['name' => 'By unit', 'unit_rows' => [$this->row120($b, 10)]],
            ['name' => 'By area', 'pricing_mode' => 'area', 'use_rows' => [['category' => 'residential', 'sale_percent' => 50, 'price_per_sqm' => 12000]]],
        ))->json();

        $this->assertEqualsWithDelta(10 * 120 * 10000, $j['plans'][0]['totals']['sales_today'], 0.01);
        $this->assertGreaterThan(0, $j['plans'][1]['totals']['sales_today']);
    }

    public function test_more_units_than_are_free_across_the_plans_is_refused_on_each_row_that_caused_it(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);       // 20 free flats of 120
        $b = $s['building'];

        $this->savePlan($s['user'], $s['id'], [$this->phaseOf(null,
            ['unit_rows' => [$this->row120($b, 15)]],
            ['unit_rows' => [$this->row120($b, 10)]],
        )])->assertSessionHasErrors(['phases.0.plans.0.unit_rows.0.units_for_sale', 'phases.0.plans.1.unit_rows.0.units_for_sale']);
        $this->assertDatabaseCount('sales_plans', 0);

        $this->savePlan($s['user'], $s['id'], [$this->phaseOf(null,
            ['unit_rows' => [$this->row120($b, 15)]],
            ['unit_rows' => [$this->row120($b, 5)]],
        )])->assertSessionHasNoErrors();
    }

    public function test_the_message_says_how_many_units_are_left_for_that_plan(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);
        $b = $s['building'];

        $res = $this->savePlan($s['user'], $s['id'], [$this->phaseOf(null,
            ['unit_rows' => [$this->row120($b, 15)]],
            ['unit_rows' => [$this->row120($b, 10)]],
        )]);

        $errors = session('errors')->getBag('default');
        $this->assertStringContainsString('10', $errors->first('phases.0.plans.0.unit_rows.0.units_for_sale'));   // 20 − the other plan's 10
        $this->assertStringContainsString('5', $errors->first('phases.0.plans.1.unit_rows.0.units_for_sale'));     // 20 − the other plan's 15
    }

    public function test_two_plans_selling_a_share_of_the_same_property_may_not_pass_100_percent(): void
    {
        $s = $this->single();
        $row = fn ($pct) => [['building_id' => $s['building'], 'sale_percent' => $pct, 'price_per_sqm' => null, 'installment_plan_id' => null]];

        $this->savePlan($s['user'], $s['id'], [$this->phaseOf(null,
            ['pricing_mode' => 'property', 'property_rows' => $row(70)],
            ['pricing_mode' => 'property', 'property_rows' => $row(50)],
        )])->assertSessionHasErrors(['phases.0.plans.0.property_rows.0.sale_percent', 'phases.0.plans.1.property_rows.0.sale_percent']);

        $this->savePlan($s['user'], $s['id'], [$this->phaseOf(null,
            ['pricing_mode' => 'property', 'property_rows' => $row(70)],
            ['pricing_mode' => 'property', 'property_rows' => $row(30)],
        )])->assertSessionHasNoErrors();
    }

    public function test_the_same_for_a_use_in_by_area_mode(): void
    {
        $s = $this->single();
        $row = fn ($pct) => [['category' => 'residential', 'sale_percent' => $pct, 'price_per_sqm' => null, 'installment_plan_id' => null]];

        $this->savePlan($s['user'], $s['id'], [$this->phaseOf(null,
            ['pricing_mode' => 'area', 'use_rows' => $row(60)],
            ['pricing_mode' => 'area', 'use_rows' => $row(60)],
        )])->assertSessionHasErrors(['phases.0.plans.0.use_rows.0.sale_percent', 'phases.0.plans.1.use_rows.0.sale_percent']);
    }

    public function test_units_that_no_plan_sells_are_kept_for_rent(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);
        $b = $s['building'];

        $j = $this->preview($s['user'], $s['id'], $this->phaseOf(null,
            ['unit_rows' => [$this->row120($b, 12)], 'categories' => ['residential']],
            ['name' => 'Sells nothing yet', 'categories' => []],
        ))->json();

        // the plan sells the 12 flats of 90 (blank = all that is left) and 12 of the 20 flats of 120; 8 flats of 120 stay for rent
        $this->assertSame(24, $j['total']['counts']['units_sale']);
        $this->assertSame(8, $j['total']['counts']['units_rent']);
        $this->assertSame(0, $j['plans'][1]['counts']['units_sale']);
        $this->assertEqualsWithDelta(0, $j['plans'][1]['totals']['sales_today'], 0.01);
    }

    public function test_a_blank_plan_gets_what_the_typed_plans_leave_and_a_later_blank_plan_gets_nothing(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);
        $b = $s['building'];

        $j = $this->preview($s['user'], $s['id'], $this->phaseOf(null,
            ['name' => 'Typed', 'unit_rows' => [$this->row120($b, 5)]],
            ['name' => 'Blank 1'],
            ['name' => 'Blank 2'],
        ))->json();

        $this->assertSame(5 + 12, $j['plans'][0]['counts']['units_sale']);   // 5 typed + the flats of 90 (first blank plan in order)
        $this->assertSame(15, $j['plans'][1]['counts']['units_sale']);       // the 15 flats of 120 that are left
        $this->assertSame(0, $j['plans'][2]['counts']['units_sale']);
        $this->assertSame(0, $j['total']['counts']['units_rent']);
    }

    public function test_the_scope_of_a_plan_limits_what_it_sells(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);

        $other = $this->preview($s['user'], $s['id'], $this->phaseOf(null, ['building_ids' => [999999]]))->json();
        $res = $this->preview($s['user'], $s['id'], $this->phaseOf(null, ['categories' => ['commercial']]))->json();
        $all = $this->preview($s['user'], $s['id'], $this->phaseOf(null, ['categories' => ['residential'], 'building_ids' => [$s['building']]]))->json();

        $this->assertSame(0, $other['plans'][0]['counts']['units_sale']);
        $this->assertSame(0, $res['plans'][0]['counts']['units_sale']);
        $this->assertSame(32, $all['plans'][0]['counts']['units_sale']);
    }

    public function test_the_view_of_a_plan_shows_only_what_it_covers_and_what_the_others_left(): void
    {
        $s = $this->single();
        $this->freeze($s['id'], $s['building']);
        $b = $s['building'];

        $j = $this->preview($s['user'], $s['id'], $this->phaseOf(null,
            ['name' => 'Flats 120 only 8', 'unit_rows' => [$this->row120($b, 8)]],
            ['name' => 'Rest', 'unit_rows' => [$this->row120($b, null)]],
        ))->json();

        $second = collect($j['plans'][1]['view']['unit_types'])->firstWhere('unit_name', 'Flat 120');
        $this->assertSame(12, $second['free']);        // 20 − the 8 of the first plan
        $this->assertSame(20, $second['free_all']);
    }

    public function test_a_plan_needs_a_name_and_a_phase_needs_at_least_one_plan_and_no_more_than_twelve(): void
    {
        $s = $this->single();

        $this->savePlan($s['user'], $s['id'], [$this->phaseOf(null, ['name' => ''])])->assertSessionHasErrors(['phases.0.plans.0.name']);
        $this->savePlan($s['user'], $s['id'], [['phase_id' => null, 'plans' => []]])->assertSessionHasErrors(['phases.0.plans']);
        $this->savePlan($s['user'], $s['id'], [['phase_id' => null]])->assertSessionHasErrors(['phases.0.plans']);

        $thirteen = array_fill(0, 13, ['categories' => []]);
        $this->savePlan($s['user'], $s['id'], [$this->phaseOf(null, ...$thirteen)])->assertSessionHasErrors(['phases.0.plans']);
        $twelve = array_fill(0, 12, ['categories' => []]);
        $this->savePlan($s['user'], $s['id'], [$this->phaseOf(null, ...$twelve)])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('sales_plans', 12);
    }

    public function test_a_wrong_category_or_a_wrong_building_id_in_the_scope_is_refused(): void
    {
        $s = $this->single();

        $this->savePlan($s['user'], $s['id'], [$this->phaseOf(null, ['categories' => ['residential', 'bogus']])])->assertSessionHasErrors(['phases.0.plans.0.categories.1']);
        $this->savePlan($s['user'], $s['id'], [$this->phaseOf(null, ['building_ids' => ['x']])])->assertSessionHasErrors(['phases.0.plans.0.building_ids.0']);
        $this->assertDatabaseCount('sales_plans', 0);
    }

    public function test_an_error_in_the_second_plan_is_reported_on_the_second_plan_and_nothing_is_saved(): void
    {
        $s = $this->single();

        $this->savePlan($s['user'], $s['id'], [$this->phaseOf(null, ['name' => 'Fine'], ['name' => 'Wrong', 'sell_through_percent' => 101])])
            ->assertSessionHasErrors(['phases.0.plans.1.sell_through_percent'])
            ->assertSessionDoesntHaveErrors(['phases.0.plans.0.sell_through_percent']);
        $this->assertDatabaseCount('sales_plans', 0);
    }

    public function test_the_yearly_total_is_checked_for_each_plan(): void
    {
        $s = $this->single();

        $this->savePlan($s['user'], $s['id'], [$this->phaseOf(null,
            ['spread' => 'yearly', 'sales_period_months' => 36, 'yearly_percents' => [50, 30, 20]],
            ['spread' => 'yearly', 'sales_period_months' => 36, 'yearly_percents' => [50, 30]],
        )])->assertSessionHasErrors(['phases.0.plans.1.yearly_percents'])->assertSessionDoesntHaveErrors(['phases.0.plans.0.yearly_percents']);
    }

    public function test_the_preview_of_a_phase_needs_its_plans(): void
    {
        $s = $this->single();

        $this->actingAs($s['user'])->postJson("/projects/{$s['id']}/sales-plan/preview", ['phase' => ['phase_id' => null, 'plans' => []]])->assertStatus(422);
        $this->actingAs($s['user'])->postJson("/projects/{$s['id']}/sales-plan/preview", ['phase' => ['phase_id' => null]])->assertStatus(422);
    }

    public function test_a_payment_plan_of_another_company_is_refused_in_any_plan_of_the_phase(): void
    {
        $s = $this->single();
        $theirs = $this->plan($this->makeCompany(), 'Theirs');

        $this->savePlan($s['user'], $s['id'], [$this->phaseOf(null, ['name' => 'Fine'], ['name' => 'Bad', 'installment_plan_id' => $theirs])])
            ->assertSessionHasErrors(['phases.0.plans.1.installment_plan_id']);
    }

    public function test_the_phases_of_a_phased_study_each_have_their_own_plans_and_totals(): void
    {
        $s = $this->phased();

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/sales-plan/edit")->assertInertia(fn ($p) => $p
            ->has('phases.0.plans', 1)->has('phases.1.plans', 1)
            ->where('phases.0.summary.total.counts.units_sale', 400)
            ->where('phases.1.summary.total.counts.units_sale', 10));

        $j = $this->preview($s['user'], $s['id'], $this->phaseOf($s['p2'], ['name' => 'Villas now'], ['name' => 'Nothing', 'categories' => []]))->assertOk()->json();
        $this->assertSame(10, $j['total']['counts']['units_sale']);
        $this->assertCount(2, $j['plans']);
    }

    public function test_deleting_the_study_takes_all_the_plans_of_all_phases_with_it(): void
    {
        $s = $this->phased();
        $this->savePlan($s['user'], $s['id'], [
            $this->phaseOf($s['p1'], ['name' => 'a'], ['name' => 'b', 'categories' => []]),
            $this->phaseOf($s['p2'], ['name' => 'c']),
        ]);
        $this->assertDatabaseCount('sales_plans', 3);

        \App\Models\Project::find($s['id'])->forceDelete();

        $this->assertDatabaseCount('sales_plans', 0);
    }
}
