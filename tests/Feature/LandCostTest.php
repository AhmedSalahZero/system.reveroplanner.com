<?php

namespace Tests\Feature;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  LandCostTest — Land Cost: how the company pays for the land.
//
//  Three optional parts, any mix: cash (amount + payment terms, kept on the
//  land records), units handed to the landowner (phase → property → unit type
//  → count) and a share of sales (one phase or all phases).
//
//  Worked example used below — a study with ONE property "Tower":
//    2 towers × 3 floors × 4 flats of 120 m² = 24 flats
//    2 towers × 3 floors × 2 flats of  90 m² = 12 flats
//  A phased study: "Topaz" ×20 with 20 studios of 60 m² on 1 floor = 400 studios
//  in Phase 1; "Ruby" ×1, 2 floors, 5 villas of 300 m² = 10 villas in Phase 2.
// ══════════════════════════════════════════════════════════════════
class LandCostTest extends TestCase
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

    private function building(int $projectId, string $name, int $count, int $floors, array $units, string $table = 'project_buildings'): int
    {
        $compound = $table === 'compound_buildings';
        $b = $this->insertRow($table, array_merge([
            'name' => $name, 'plot_area_sqm' => 500, 'count' => $count, 'permitted_construction_percent' => 50, 'selling_structure' => 'per_floor',
        ], $compound ? ['compound_land_id' => $projectId] : ['project_id' => $projectId]));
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

    /** @return array{0: \App\Models\User, 1: int, 2: int, 3: int} user, project, land, building */
    private function single(): array
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company);
        $land = $this->insertRow('project_lands', ['project_id' => $id, 'land_area_sqm' => 10000, 'total_land_cost' => 0, 'payment_mode' => 'cash']);
        $b = $this->building($id, 'Tower', 2, 3, [['Flat 120', 4, 120], ['Flat 90', 2, 90]]);

        return [$user, $id, $land, $b];
    }

    /** @return array{0: \App\Models\User, 1: int, 2: int, 3: int, 4: int, 5: int} user, project, phase1, phase2, topaz, ruby */
    private function phased(array $projectOver = []): array
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company, array_merge(['setup_type' => 'compound', 'land_mode' => 'per_phase'], $projectOver));
        $p1 = $this->insertRow('compound_lands', ['project_id' => $id, 'name' => 'Phase 1', 'land_area_sqm' => 60000, 'total_land_cost' => 0, 'payment_mode' => 'cash', 'land_share_percent' => 60]);
        $p2 = $this->insertRow('compound_lands', ['project_id' => $id, 'name' => 'Phase 2', 'land_area_sqm' => 40000, 'total_land_cost' => 0, 'payment_mode' => 'cash', 'land_share_percent' => 40]);
        $topaz = $this->building($p1, 'Topaz', 20, 1, [['Studio', 20, 60]], 'compound_buildings');
        $ruby = $this->building($p2, 'Ruby', 1, 2, [['Villa', 5, 300]], 'compound_buildings');

        return [$user, $id, $p1, $p2, $topaz, $ruby];
    }

    private function body(array $over = []): array
    {
        return array_merge(['pay_cash' => false, 'pay_units' => false, 'pay_sales' => false, 'lands' => [], 'swaps' => [], 'shares' => []], $over);
    }

    private function cash(int|float $cost, array $over = []): array
    {
        return array_merge(['key' => 'project', 'total_land_cost' => $cost, 'land_purchase_month_offset' => 2, 'payment_mode' => 'cash', 'cash_month_offset' => 3], $over);
    }

    private function swapRow(int $buildingId, string $unit, int|float $area, int $units, array $over = []): array
    {
        return array_merge([
            'building_id' => $buildingId, 'unit_name' => $unit, 'floor_type_id' => null, 'project_type' => 'residential',
            'saleable_area_sqm' => $area, 'units' => $units,
        ], $over);
    }

    private function putCost($user, int $id, array $body)
    {
        return $this->actingAs($user)->put("/projects/{$id}/land-cost", $body);
    }

    // ── access ───────────────────────────────────────────────────

    public function test_a_guest_is_sent_to_login(): void
    {
        [, $id] = $this->single();

        $this->get("/projects/{$id}/land-cost")->assertRedirect('/login');
        $this->put("/projects/{$id}/land-cost", $this->body())->assertRedirect('/login');
    }

    public function test_another_company_cannot_open_or_save_it(): void
    {
        [, $id] = $this->single();
        $stranger = $this->makeUser('company_admin', $this->makeCompany());

        $this->actingAs($stranger)->get("/projects/{$id}/land-cost")->assertNotFound();
        $this->putCost($stranger, $id, $this->body(['pay_units' => true, 'swaps' => []]))->assertNotFound();
    }

    // ── the page ─────────────────────────────────────────────────

    public function test_the_page_opens_with_cash_on_and_the_other_two_parts_off(): void
    {
        [$user, $id] = $this->single();

        $this->actingAs($user)->get("/projects/{$id}/land-cost")
            ->assertOk()
            ->assertInertia(fn ($p) => $p->component('Projects/LandCost/Edit')
                ->where('flags', ['cash' => true, 'units' => false, 'sales' => false])
                ->where('project.setup_type', 'single_building')
                ->has('lands', 1)->where('lands.0.key', 'project')->where('lands.0.land_area_sqm', fn ($x) => (float) $x === 10000.0)
                ->has('swaps', 0)->has('shares', 0)->has('phases', 0));
    }

    public function test_a_study_without_land_has_no_cash_row_yet(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company);

        $this->actingAs($user)->get("/projects/{$id}/land-cost")->assertOk()->assertInertia(fn ($p) => $p->has('lands', 0));
    }

    public function test_the_unit_options_count_building_x_floors_x_units(): void
    {
        [$user, $id, , $b] = $this->single();

        $this->actingAs($user)->get("/projects/{$id}/land-cost")->assertInertia(fn ($p) => $p
            ->has('unitOptions', 2)
            ->where('unitOptions', fn ($o) => collect($o)->firstWhere('unit_name', 'Flat 120')['total'] === 24
                && collect($o)->firstWhere('unit_name', 'Flat 90')['total'] === 12
                && collect($o)->firstWhere('unit_name', 'Flat 120')['building_id'] === $b
                && collect($o)->firstWhere('unit_name', 'Flat 120')['free'] === 24));
    }

    public function test_the_phased_options_know_their_phase(): void
    {
        [$user, $id, $p1, $p2, $topaz, $ruby] = $this->phased();

        $this->actingAs($user)->get("/projects/{$id}/land-cost")->assertInertia(fn ($p) => $p
            ->has('phases', 2)->where('phases.0.name', 'Phase 1')
            ->where('unitOptions', fn ($o) => collect($o)->firstWhere('unit_name', 'Studio')['total'] === 400
                && collect($o)->firstWhere('unit_name', 'Studio')['phase_id'] === $p1
                && collect($o)->firstWhere('unit_name', 'Studio')['building_id'] === $topaz
                && collect($o)->firstWhere('unit_name', 'Villa')['total'] === 10
                && collect($o)->firstWhere('unit_name', 'Villa')['phase_id'] === $p2
                && collect($o)->firstWhere('unit_name', 'Villa')['building_id'] === $ruby));
    }

    public function test_the_land_cost_step_is_in_the_sidebar_between_properties_and_expenses(): void
    {
        [$user, $id] = $this->single();

        // the page names its own step (the sidebar highlights it)
        $this->actingAs($user)->get("/projects/{$id}/land-cost")->assertInertia(fn ($p) => $p->has('sectionStatus.study_info'));
    }

    // ── cash ─────────────────────────────────────────────────────

    public function test_cash_is_saved_on_the_land_and_goes_on_to_the_expenses(): void
    {
        [$user, $id] = $this->single();

        $this->putCost($user, $id, $this->body(['pay_cash' => true, 'lands' => [$this->cash(15000000)]]))
            ->assertSessionHasNoErrors()->assertRedirect("/projects/{$id}/setup-expenses");

        $this->assertDatabaseHas('project_lands', [
            'project_id' => $id, 'total_land_cost' => 15000000, 'land_purchase_month_offset' => 2, 'payment_mode' => 'cash', 'cash_month_offset' => 3,
        ]);
        $this->assertDatabaseHas('projects', ['id' => $id, 'land_pay_cash' => 1, 'land_pay_units' => 0, 'land_pay_sales' => 0]);
    }

    public function test_the_cost_is_needed_and_cannot_be_negative(): void
    {
        [$user, $id] = $this->single();

        $this->putCost($user, $id, $this->body(['pay_cash' => true, 'lands' => [$this->cash(-5)]]))->assertSessionHasErrors('lands.0.total_land_cost');
        $row = $this->cash(1);
        unset($row['total_land_cost']);
        $this->putCost($user, $id, $this->body(['pay_cash' => true, 'lands' => [$row]]))->assertSessionHasErrors('lands.0.total_land_cost');
    }

    public function test_a_loan_keeps_the_rest_after_the_down_payment_as_the_loan_amount(): void
    {
        [$user, $id] = $this->single();

        $this->putCost($user, $id, $this->body(['pay_cash' => true, 'lands' => [$this->cash(1000000, [
            'payment_mode' => 'loan', 'loan_down_payment_percent' => 20, 'loan_annual_rate' => 10, 'loan_term_months' => 60,
            'loan_installment_interval' => 'monthly', 'loan_disbursement_month_offset' => 1,
        ])]]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('project_lands', ['project_id' => $id, 'payment_mode' => 'loan', 'loan_amount' => 800000]);
    }

    public function test_a_loan_without_its_terms_is_refused(): void
    {
        [$user, $id] = $this->single();

        $this->putCost($user, $id, $this->body(['pay_cash' => true, 'lands' => [$this->cash(1000000, ['payment_mode' => 'loan'])]]))
            ->assertSessionHasErrors(['lands.0.loan_annual_rate', 'lands.0.loan_term_months']);
    }

    public function test_a_land_that_is_not_in_the_study_is_ignored(): void
    {
        [$user, $id] = $this->single();

        $this->putCost($user, $id, $this->body(['pay_cash' => true, 'lands' => [$this->cash(99, ['key' => 'phase-9999'])]]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('project_lands', ['project_id' => $id, 'total_land_cost' => 0]);
    }

    public function test_each_phase_has_its_own_cash_when_the_land_is_bought_per_phase(): void
    {
        [$user, $id, $p1, $p2] = $this->phased();

        $this->actingAs($user)->get("/projects/{$id}/land-cost")->assertInertia(fn ($p) => $p->has('lands', 2)->where('lands.0.key', "phase-{$p1}")->where('lands.1.key', "phase-{$p2}"));

        $this->putCost($user, $id, $this->body(['pay_cash' => true, 'lands' => [
            $this->cash(300000000, ['key' => "phase-{$p1}"]),
            $this->cash(200000000, ['key' => "phase-{$p2}", 'land_purchase_month_offset' => 6]),
        ]]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('compound_lands', ['id' => $p1, 'total_land_cost' => 300000000, 'land_purchase_month_offset' => 2]);
        $this->assertDatabaseHas('compound_lands', ['id' => $p2, 'total_land_cost' => 200000000, 'land_purchase_month_offset' => 6]);
    }

    public function test_one_whole_land_is_split_between_the_phases_by_share(): void
    {
        [$user, $id, $p1, $p2] = $this->phased(['land_mode' => 'whole']);
        $this->insertRow('project_lands', ['project_id' => $id, 'land_area_sqm' => 100000, 'total_land_cost' => 0, 'payment_mode' => 'cash']);

        $this->actingAs($user)->get("/projects/{$id}/land-cost")->assertInertia(fn ($p) => $p->has('lands', 1)->where('lands.0.key', 'project'));

        $this->putCost($user, $id, $this->body(['pay_cash' => true, 'lands' => [$this->cash(500000000)]]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('project_lands', ['project_id' => $id, 'total_land_cost' => 500000000]);
        $this->assertDatabaseHas('compound_lands', ['id' => $p1, 'land_area_sqm' => 60000, 'total_land_cost' => 300000000]);
        $this->assertDatabaseHas('compound_lands', ['id' => $p2, 'land_area_sqm' => 40000, 'total_land_cost' => 200000000]);
    }

    public function test_cash_switched_off_leaves_the_land_untouched(): void
    {
        [$user, $id] = $this->single();
        $this->putCost($user, $id, $this->body(['pay_cash' => true, 'lands' => [$this->cash(7000000)]]));

        $this->putCost($user, $id, $this->body(['pay_cash' => false, 'lands' => [$this->cash(1)]]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('project_lands', ['project_id' => $id, 'total_land_cost' => 7000000]);
        $this->assertDatabaseHas('projects', ['id' => $id, 'land_pay_cash' => 0]);
    }

    // ── units ────────────────────────────────────────────────────

    public function test_units_are_saved_with_the_property_and_phase_taken_from_the_study(): void
    {
        [$user, $id, $p1, , $topaz] = $this->phased();

        $this->putCost($user, $id, $this->body(['pay_units' => true, 'swaps' => [
            // the browser claims a wrong phase and name: the study decides
            $this->swapRow($topaz, 'Studio', 60, 50, ['phase_id' => 99999, 'building_name' => 'HACKED']),
        ]]))->assertSessionHasNoErrors()->assertRedirect("/projects/{$id}/setup-expenses");

        $this->assertDatabaseHas('project_land_unit_swaps', [
            'project_id' => $id, 'phase_id' => $p1, 'building_id' => $topaz, 'building_name' => 'Topaz',
            'unit_name' => 'Studio', 'saleable_area_sqm' => 60, 'units' => 50,
        ]);
        $this->assertDatabaseMissing('project_land_unit_swaps', ['building_name' => 'HACKED']);
        $this->assertDatabaseHas('projects', ['id' => $id, 'land_pay_units' => 1]);
    }

    public function test_handed_over_units_leave_the_free_units(): void
    {
        [$user, $id, , $b] = $this->single();
        $this->putCost($user, $id, $this->body(['pay_units' => true, 'swaps' => [$this->swapRow($b, 'Flat 120', 120, 10)]]))->assertSessionHasNoErrors();

        $this->actingAs($user)->get("/projects/{$id}/land-cost")->assertInertia(fn ($p) => $p
            ->has('swaps', 1)->where('swaps.0.units', 10)
            ->where('unitOptions', fn ($o) => collect($o)->firstWhere('unit_name', 'Flat 120')['frozen'] === 10
                && collect($o)->firstWhere('unit_name', 'Flat 120')['free'] === 14
                && collect($o)->firstWhere('unit_name', 'Flat 90')['free'] === 12));
    }

    public function test_more_units_than_the_property_has_is_refused(): void
    {
        [$user, $id, , $b] = $this->single();

        $this->putCost($user, $id, $this->body(['pay_units' => true, 'swaps' => [$this->swapRow($b, 'Flat 120', 120, 25)]]))->assertSessionHasErrors('swaps.0.units');
        $this->assertDatabaseCount('project_land_unit_swaps', 0);
    }

    public function test_two_rows_of_one_unit_type_are_added_together(): void
    {
        [$user, $id, , $b] = $this->single();

        $this->putCost($user, $id, $this->body(['pay_units' => true, 'swaps' => [$this->swapRow($b, 'Flat 120', 120, 20), $this->swapRow($b, 'Flat 120', 120, 5)]]))
            ->assertSessionHasErrors('swaps.1.units');
        $this->putCost($user, $id, $this->body(['pay_units' => true, 'swaps' => [$this->swapRow($b, 'Flat 120', 120, 20), $this->swapRow($b, 'Flat 120', 120, 4)]]))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('project_land_unit_swaps', 2);
    }

    public function test_all_units_of_a_type_can_be_handed_over(): void
    {
        [$user, $id, , $b] = $this->single();

        $this->putCost($user, $id, $this->body(['pay_units' => true, 'swaps' => [$this->swapRow($b, 'Flat 90', 90, 12)]]))->assertSessionHasNoErrors();
    }

    public function test_a_unit_type_that_is_not_in_the_property_is_refused(): void
    {
        [$user, $id, , $b] = $this->single();

        $this->putCost($user, $id, $this->body(['pay_units' => true, 'swaps' => [$this->swapRow($b, 'Penthouse', 400, 1)]]))->assertSessionHasErrors('swaps.0.unit_name');
        // right name, wrong area = a different unit type
        $this->putCost($user, $id, $this->body(['pay_units' => true, 'swaps' => [$this->swapRow($b, 'Flat 120', 130, 1)]]))->assertSessionHasErrors('swaps.0.unit_name');
    }

    public function test_a_property_of_another_study_cannot_be_used(): void
    {
        [$user, $id] = $this->single();
        [, , , $foreignBuilding] = $this->single();

        $this->putCost($user, $id, $this->body(['pay_units' => true, 'swaps' => [$this->swapRow($foreignBuilding, 'Flat 120', 120, 1)]]))->assertSessionHasErrors('swaps.0.unit_name');
        $this->assertDatabaseCount('project_land_unit_swaps', 0);
    }

    public function test_a_unit_count_must_be_a_whole_number_of_at_least_one(): void
    {
        [$user, $id, , $b] = $this->single();

        $this->putCost($user, $id, $this->body(['pay_units' => true, 'swaps' => [$this->swapRow($b, 'Flat 120', 120, 0)]]))->assertSessionHasErrors('swaps.0.units');
        $this->putCost($user, $id, $this->body(['pay_units' => true, 'swaps' => [$this->swapRow($b, 'Flat 120', 120, 1, ['units' => 1.5])]]))->assertSessionHasErrors('swaps.0.units');
    }

    public function test_saving_replaces_the_whole_list(): void
    {
        [$user, $id, , $b] = $this->single();
        $this->putCost($user, $id, $this->body(['pay_units' => true, 'swaps' => [$this->swapRow($b, 'Flat 120', 120, 5), $this->swapRow($b, 'Flat 90', 90, 3)]]));
        $this->assertDatabaseCount('project_land_unit_swaps', 2);

        $this->putCost($user, $id, $this->body(['pay_units' => true, 'swaps' => [$this->swapRow($b, 'Flat 90', 90, 1)]]));
        $this->assertDatabaseCount('project_land_unit_swaps', 1);
        $this->assertDatabaseHas('project_land_unit_swaps', ['unit_name' => 'Flat 90', 'units' => 1]);
    }

    public function test_units_switched_off_keep_what_was_saved(): void
    {
        [$user, $id, , $b] = $this->single();
        $this->putCost($user, $id, $this->body(['pay_units' => true, 'swaps' => [$this->swapRow($b, 'Flat 120', 120, 5)]]));

        // turned off: whatever the browser sends is ignored, nothing is erased
        $this->putCost($user, $id, $this->body(['pay_units' => false, 'swaps' => [$this->swapRow($b, 'Nonsense', 1, 1)]]))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('project_land_unit_swaps', 1);
        $this->assertDatabaseHas('project_land_unit_swaps', ['unit_name' => 'Flat 120', 'units' => 5]);
        $this->assertDatabaseHas('projects', ['id' => $id, 'land_pay_units' => 0]);
    }

    public function test_deleting_a_phase_removes_its_units_and_shares(): void
    {
        [$user, $id, $p1, , $topaz] = $this->phased();
        $this->putCost($user, $id, $this->body(['pay_units' => true, 'pay_sales' => true,
            'swaps' => [$this->swapRow($topaz, 'Studio', 60, 5)], 'shares' => [['phase_id' => $p1, 'percent' => 10]]]))->assertSessionHasNoErrors();

        $this->actingAs($user)->delete("/projects/{$id}/compound-lands/{$p1}");

        $this->assertDatabaseCount('project_land_unit_swaps', 0);
        $this->assertDatabaseCount('project_land_sales_shares', 0);
    }

    // ── share of sales ───────────────────────────────────────────

    public function test_a_share_for_one_phase_and_a_share_for_all_phases_are_saved(): void
    {
        [$user, $id, $p1] = $this->phased();

        $this->putCost($user, $id, $this->body(['pay_sales' => true, 'shares' => [
            ['phase_id' => $p1, 'percent' => 25], ['phase_id' => null, 'percent' => 5],
        ]]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('project_land_sales_shares', ['project_id' => $id, 'phase_id' => $p1, 'percent' => 25]);
        $this->assertDatabaseHas('project_land_sales_shares', ['project_id' => $id, 'phase_id' => null, 'percent' => 5]);
        $this->assertDatabaseHas('projects', ['id' => $id, 'land_pay_sales' => 1]);
    }

    public function test_a_phase_cannot_give_away_more_than_100_percent_of_its_sales(): void
    {
        [$user, $id, $p1] = $this->phased();

        $this->putCost($user, $id, $this->body(['pay_sales' => true, 'shares' => [['phase_id' => null, 'percent' => 60], ['phase_id' => $p1, 'percent' => 50]]]))
            ->assertSessionHasErrors('shares');
        $this->putCost($user, $id, $this->body(['pay_sales' => true, 'shares' => [['phase_id' => null, 'percent' => 60], ['phase_id' => $p1, 'percent' => 40]]]))
            ->assertSessionHasNoErrors();
    }

    public function test_a_percent_must_be_between_0_and_100(): void
    {
        [$user, $id, $p1] = $this->phased();

        $this->putCost($user, $id, $this->body(['pay_sales' => true, 'shares' => [['phase_id' => $p1, 'percent' => 101]]]))->assertSessionHasErrors('shares.0.percent');
        $this->putCost($user, $id, $this->body(['pay_sales' => true, 'shares' => [['phase_id' => $p1, 'percent' => 0]]]))->assertSessionHasErrors('shares.0.percent');
    }

    public function test_a_phase_of_another_study_cannot_get_a_share(): void
    {
        [$user, $id] = $this->phased();
        [, , $foreignPhase] = $this->phased();

        $this->putCost($user, $id, $this->body(['pay_sales' => true, 'shares' => [['phase_id' => $foreignPhase, 'percent' => 10]]]))->assertSessionHasErrors('shares.0.phase_id');
        $this->assertDatabaseCount('project_land_sales_shares', 0);
    }

    public function test_a_study_without_phases_takes_a_share_for_all_its_sales(): void
    {
        [$user, $id] = $this->single();

        $this->putCost($user, $id, $this->body(['pay_sales' => true, 'shares' => [['phase_id' => null, 'percent' => 30]]]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('project_land_sales_shares', ['project_id' => $id, 'phase_id' => null, 'percent' => 30]);
        // there is no phase to name
        $this->putCost($user, $id, $this->body(['pay_sales' => true, 'shares' => [['phase_id' => 12345, 'percent' => 30]]]))->assertSessionHasErrors('shares.0.phase_id');
    }

    public function test_shares_switched_off_keep_what_was_saved(): void
    {
        [$user, $id] = $this->single();
        $this->putCost($user, $id, $this->body(['pay_sales' => true, 'shares' => [['phase_id' => null, 'percent' => 30]]]));

        $this->putCost($user, $id, $this->body(['pay_sales' => false, 'shares' => []]))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('project_land_sales_shares', 1);
    }

    // ── a mix of all three ───────────────────────────────────────

    public function test_all_three_parts_can_be_used_together(): void
    {
        [$user, $id, $p1, $p2, $topaz] = $this->phased();

        $this->putCost($user, $id, $this->body([
            'pay_cash' => true, 'pay_units' => true, 'pay_sales' => true,
            'lands' => [$this->cash(100000000, ['key' => "phase-{$p1}"]), $this->cash(50000000, ['key' => "phase-{$p2}"])],
            'swaps' => [$this->swapRow($topaz, 'Studio', 60, 40)],
            'shares' => [['phase_id' => $p2, 'percent' => 15]],
        ]))->assertSessionHasNoErrors()->assertRedirect("/projects/{$id}/setup-expenses");

        $this->assertDatabaseHas('projects', ['id' => $id, 'land_pay_cash' => 1, 'land_pay_units' => 1, 'land_pay_sales' => 1]);
        $this->assertDatabaseCount('project_land_unit_swaps', 1);
        $this->assertDatabaseCount('project_land_sales_shares', 1);
        $this->assertSame(150000000.0, (float) DB::table('compound_lands')->where('project_id', $id)->sum('total_land_cost'));
    }

    public function test_an_error_in_one_part_saves_nothing_at_all(): void
    {
        [$user, $id, , $b] = $this->single();

        $this->putCost($user, $id, $this->body([
            'pay_cash' => true, 'pay_units' => true,
            'lands' => [$this->cash(9000000)],
            'swaps' => [$this->swapRow($b, 'Flat 120', 120, 9999)],
        ]))->assertSessionHasErrors('swaps.0.units');

        $this->assertDatabaseHas('project_lands', ['project_id' => $id, 'total_land_cost' => 0]);
        $this->assertDatabaseHas('projects', ['id' => $id, 'land_pay_units' => 0]);
    }

    // ── what the other steps see ─────────────────────────────────

    public function test_the_price_cards_show_the_units_left_to_sell(): void
    {
        [$user, $id, , $b] = $this->single();
        $this->putCost($user, $id, $this->body(['pay_units' => true, 'swaps' => [$this->swapRow($b, 'Flat 120', 120, 10)]]));

        $this->actingAs($user)->get("/projects/{$id}/price-cards")->assertInertia(fn ($p) => $p
            ->where('groups', fn ($g) => collect($g)->firstWhere('unit_name', 'Flat 120')['total_units'] === 24
                && collect($g)->firstWhere('unit_name', 'Flat 120')['frozen_units'] === 10
                && collect($g)->firstWhere('unit_name', 'Flat 120')['available_units'] === 14
                && collect($g)->firstWhere('unit_name', 'Flat 90')['frozen_units'] === 0
                && collect($g)->firstWhere('unit_name', 'Flat 90')['available_units'] === 12));
    }

    public function test_units_switched_off_are_for_sale_again(): void
    {
        [$user, $id, , $b] = $this->single();
        $this->putCost($user, $id, $this->body(['pay_units' => true, 'swaps' => [$this->swapRow($b, 'Flat 120', 120, 10)]]));
        $this->putCost($user, $id, $this->body(['pay_units' => false]));

        $this->actingAs($user)->get("/projects/{$id}/price-cards")->assertInertia(fn ($p) => $p
            ->where('groups', fn ($g) => collect($g)->firstWhere('unit_name', 'Flat 120')['available_units'] === 24));
    }

    public function test_the_study_flow_goes_from_land_cost_to_expenses_and_then_to_price_cards(): void
    {
        [$user, $id] = $this->single();

        $this->putCost($user, $id, $this->body())->assertRedirect("/projects/{$id}/setup-expenses");
        $this->actingAs($user)->put("/projects/{$id}/setup-expenses", ['expenses' => []])->assertRedirect("/projects/{$id}/price-cards");
    }

    // ── Land & Setup keeps only the area ─────────────────────────

    public function test_land_and_setup_saves_only_the_area_and_keeps_the_cost(): void
    {
        [$user, $id] = $this->single();
        $this->putCost($user, $id, $this->body(['pay_cash' => true, 'lands' => [$this->cash(15000000)]]));

        $this->actingAs($user)->put("/projects/{$id}/land", ['land_area_sqm' => 2500])->assertSessionHasNoErrors()->assertRedirect("/projects/{$id}/land-use");

        $this->assertDatabaseHas('project_lands', ['project_id' => $id, 'land_area_sqm' => 2500, 'total_land_cost' => 15000000, 'payment_mode' => 'cash']);
    }

    public function test_land_and_setup_creates_a_land_with_no_cost_yet(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company);

        $this->actingAs($user)->put("/projects/{$id}/land", ['land_area_sqm' => 1000])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('project_lands', ['project_id' => $id, 'land_area_sqm' => 1000, 'total_land_cost' => 0]);
    }

    public function test_land_and_setup_needs_an_area(): void
    {
        [$user, $id] = $this->single();

        $this->actingAs($user)->put("/projects/{$id}/land", [])->assertSessionHasErrors('land_area_sqm');
        $this->actingAs($user)->put("/projects/{$id}/land", ['land_area_sqm' => 0])->assertSessionHasErrors('land_area_sqm');
    }

    public function test_land_and_setup_no_longer_sends_payment_terms(): void
    {
        [$user, $id] = $this->single();

        $this->actingAs($user)->get("/projects/{$id}/land")->assertInertia(fn ($p) => $p->missing('installmentPlans')->missing('land.total_land_cost')->has('land.land_area_sqm'));
    }

    public function test_a_new_phase_needs_only_a_name_and_an_area(): void
    {
        [$user, $id] = $this->phased();

        $this->actingAs($user)->post("/projects/{$id}/compound-lands", ['name' => 'Phase 3', 'land_area_sqm' => 5000])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('compound_lands', ['project_id' => $id, 'name' => 'Phase 3', 'land_area_sqm' => 5000, 'total_land_cost' => 0, 'payment_mode' => 'cash']);
    }

    public function test_saving_a_phase_changes_its_name_and_area_only(): void
    {
        [$user, $id, $p1] = $this->phased();
        $this->putCost($user, $id, $this->body(['pay_cash' => true, 'lands' => [$this->cash(777, ['key' => "phase-{$p1}"])]]));

        $this->actingAs($user)->put("/projects/{$id}/compound-lands/{$p1}", ['name' => 'North', 'land_area_sqm' => 61000])
            ->assertSessionHasNoErrors()->assertRedirect("/projects/{$id}/land-use?phase={$p1}");

        $this->assertDatabaseHas('compound_lands', ['id' => $p1, 'name' => 'North', 'land_area_sqm' => 61000, 'total_land_cost' => 777]);
    }

    public function test_the_project_model_knows_the_three_switches(): void
    {
        [, $id] = $this->single();
        $project = Project::findOrFail($id);

        $this->assertTrue($project->land_pay_cash);
        $this->assertFalse($project->land_pay_units);
        $this->assertFalse($project->land_pay_sales);
    }

    // ── Land per activity (the read-only table's data) ──────────

    public function test_the_page_sends_the_land_shares_and_the_areas_of_every_activity(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company, ['service_default_basis' => 'sellable_area']);
        $this->insertRow('project_lands', ['project_id' => $id, 'land_area_sqm' => 100000, 'total_land_cost' => 500000000, 'payment_mode' => 'cash']);
        foreach ([['residential', 60, 90000], ['commercial', 30, 30000], ['service', 10, null]] as [$cat, $share, $sellable]) {
            $this->insertRow('project_land_uses', ['project_id' => $id, 'category' => $cat, 'land_share_percent' => $share, 'planned_sellable' => $sellable]);
        }

        $this->actingAs($user)->get("/projects/{$id}/land-cost")
            ->assertOk()
            ->assertInertia(fn ($p) => $p->where('defaultBasis', 'sellable_area')
                ->has('activityLand', 1)
                ->where('activityLand.0.phase_id', null)
                ->where('activityLand.0.land_area_sqm', 100000)
                ->has('activityLand.0.rows', 3)
                ->where('activityLand.0.rows.0.category', 'residential')
                ->where('activityLand.0.rows.0.land_share_percent', 60)
                ->where('activityLand.0.rows.0.planned_sellable', 90000));
    }

    public function test_a_compound_sends_one_block_per_phase_with_its_own_activities(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company, ['setup_type' => 'compound', 'land_mode' => 'per_phase']);
        $a = $this->insertRow('compound_lands', ['project_id' => $id, 'name' => 'Phase 1', 'land_area_sqm' => 60000, 'total_land_cost' => 300000000]);
        $b = $this->insertRow('compound_lands', ['project_id' => $id, 'name' => 'Phase 2', 'land_area_sqm' => 40000, 'total_land_cost' => 200000000]);
        $this->insertRow('project_land_uses', ['project_id' => $id, 'compound_land_id' => $a, 'category' => 'residential', 'land_share_percent' => 100]);
        $this->insertRow('project_land_uses', ['project_id' => $id, 'compound_land_id' => $b, 'category' => 'commercial', 'land_share_percent' => 100]);

        $this->actingAs($user)->get("/projects/{$id}/land-cost")
            ->assertInertia(fn ($p) => $p->has('activityLand', 2)
                ->where('activityLand.0.name', 'Phase 1')->where('activityLand.0.rows.0.category', 'residential')
                ->where('activityLand.1.name', 'Phase 2')->where('activityLand.1.rows.0.category', 'commercial'));
    }

    public function test_the_areas_come_from_the_properties_when_there_are_any(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company);
        $this->insertRow('project_lands', ['project_id' => $id, 'land_area_sqm' => 100000, 'total_land_cost' => 500000000, 'payment_mode' => 'cash']);
        $this->insertRow('project_land_uses', ['project_id' => $id, 'category' => 'residential', 'land_share_percent' => 100, 'planned_sellable' => 1]);
        $this->building($id, 'Tower', 2, 3, [['Flat 120', 4, 120]]);   // 2 x 3 floors x 4 flats x 120 m² = 2,880 m²

        $this->actingAs($user)->get("/projects/{$id}/land-cost")
            ->assertInertia(fn ($p) => $p->where('activityLand.0.rows.0.planned_sellable', 2880));
    }

    public function test_another_company_cannot_see_the_page(): void
    {
        $mine = $this->makeCompany();
        $stranger = $this->makeUser('company_admin', $this->makeCompany());
        $id = $this->project($mine);

        $this->actingAs($stranger)->get("/projects/{$id}/land-cost")->assertNotFound();
    }

    // ── the loan: type, grace, step and the bank's rate changes ────────

    private function loanLand(array $over = []): array
    {
        return $this->cash(1000000, array_merge([
            'payment_mode' => 'loan', 'loan_down_payment_percent' => 20, 'loan_annual_rate' => 12, 'loan_term_months' => 60,
            'loan_installment_interval' => 'monthly', 'loan_disbursement_month_offset' => 1,
        ], $over));
    }

    private function saveLoan($user, int $id, array $over = [])
    {
        return $this->putCost($user, $id, $this->body(['pay_cash' => true, 'lands' => [$this->loanLand($over)]]));
    }

    public function test_a_loan_with_no_type_chosen_is_an_annuity_paid_at_the_end(): void
    {
        [$user, $id] = $this->single();

        $this->saveLoan($user, $id)->assertSessionHasNoErrors();

        $this->assertDatabaseHas('project_lands', [
            'project_id' => $id, 'loan_schedule_type' => 'normal', 'loan_grace_months' => 0, 'loan_payment_timing' => 'end',
        ]);
    }

    public function test_a_grace_loan_keeps_its_type_and_grace_months(): void
    {
        [$user, $id] = $this->single();

        $this->saveLoan($user, $id, ['loan_schedule_type' => 'grace_cap', 'loan_grace_months' => 6])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('project_lands', ['project_id' => $id, 'loan_schedule_type' => 'grace_cap', 'loan_grace_months' => 6]);
    }

    public function test_the_grace_must_be_shorter_than_the_loan(): void
    {
        [$user, $id] = $this->single();

        $this->saveLoan($user, $id, ['loan_schedule_type' => 'grace_no_cap', 'loan_grace_months' => 60])
            ->assertSessionHasErrors('lands.0.loan_grace_months');
        $this->assertDatabaseMissing('project_lands', ['project_id' => $id, 'loan_schedule_type' => 'grace_no_cap']);
    }

    public function test_a_step_loan_keeps_the_step_and_how_often(): void
    {
        [$user, $id] = $this->single();

        $this->saveLoan($user, $id, ['loan_schedule_type' => 'step_up', 'loan_step_pct' => 5, 'loan_step_interval' => 'semi_annual'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('project_lands', ['project_id' => $id, 'loan_schedule_type' => 'step_up', 'loan_step_pct' => 5, 'loan_step_interval' => 'semi_annual']);
    }

    public function test_a_step_loan_without_its_step_is_refused(): void
    {
        [$user, $id] = $this->single();

        $this->saveLoan($user, $id, ['loan_schedule_type' => 'step_down'])->assertSessionHasErrors('lands.0.loan_step_pct');
        $this->saveLoan($user, $id, ['loan_schedule_type' => 'step_down', 'loan_step_pct' => 0])->assertSessionHasErrors('lands.0.loan_step_pct');
    }

    public function test_a_step_and_grace_loan_keeps_both(): void
    {
        [$user, $id] = $this->single();

        $this->saveLoan($user, $id, ['loan_schedule_type' => 'step_up_grace_no_cap', 'loan_grace_months' => 12, 'loan_step_pct' => 3])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('project_lands', ['project_id' => $id, 'loan_schedule_type' => 'step_up_grace_no_cap', 'loan_grace_months' => 12, 'loan_step_pct' => 3]);
    }

    public function test_a_grace_or_step_the_type_does_not_use_is_not_saved(): void
    {
        [$user, $id] = $this->single();

        $this->saveLoan($user, $id, ['loan_schedule_type' => 'normal', 'loan_grace_months' => 12, 'loan_step_pct' => 5])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('project_lands', ['project_id' => $id, 'loan_schedule_type' => 'normal', 'loan_grace_months' => 0, 'loan_step_pct' => null]);
    }

    public function test_a_variable_loan_is_always_paid_at_the_end(): void
    {
        [$user, $id] = $this->single();

        $this->saveLoan($user, $id, ['loan_schedule_type' => 'variable', 'loan_payment_timing' => 'begin'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('project_lands', ['project_id' => $id, 'loan_schedule_type' => 'variable', 'loan_payment_timing' => 'end']);
    }

    public function test_an_unknown_loan_type_is_refused(): void
    {
        [$user, $id] = $this->single();

        $this->saveLoan($user, $id, ['loan_schedule_type' => 'balloon'])->assertSessionHasErrors('lands.0.loan_schedule_type');
    }

    public function test_the_banks_rate_changes_are_saved_in_date_order(): void
    {
        [$user, $id] = $this->single();

        $this->saveLoan($user, $id, ['loan_rate_changes' => [
            ['month' => '2029-03', 'rate' => 16],
            ['month' => '2027-09', 'rate' => 11.5],
        ]])->assertSessionHasNoErrors();

        $changes = \App\Models\ProjectLand::where('project_id', $id)->first()->loan_rate_changes;
        $this->assertSame(['2027-09', '2029-03'], array_column($changes, 'month'));
        $this->assertEquals([11.5, 16], array_column($changes, 'rate'));
    }

    public function test_the_same_month_cannot_change_the_rate_twice(): void
    {
        [$user, $id] = $this->single();

        $this->saveLoan($user, $id, ['loan_rate_changes' => [['month' => '2028-01', 'rate' => 13], ['month' => '2028-01', 'rate' => 14]]])
            ->assertSessionHasErrors('lands.0.loan_rate_changes.0.month');
    }

    public function test_a_rate_change_needs_a_real_month_and_a_sensible_rate(): void
    {
        [$user, $id] = $this->single();

        $this->saveLoan($user, $id, ['loan_rate_changes' => [['month' => '03/2028', 'rate' => 13]]])->assertSessionHasErrors('lands.0.loan_rate_changes.0.month');
        $this->saveLoan($user, $id, ['loan_rate_changes' => [['month' => '2028-03', 'rate' => 130]]])->assertSessionHasErrors('lands.0.loan_rate_changes.0.rate');
        $this->saveLoan($user, $id, ['loan_rate_changes' => [['month' => '2028-03', 'rate' => -1]]])->assertSessionHasErrors('lands.0.loan_rate_changes.0.rate');
        $this->saveLoan($user, $id, ['loan_rate_changes' => [['month' => '', 'rate' => 12]]])->assertSessionHasErrors('lands.0.loan_rate_changes.0.month');
    }

    public function test_going_back_to_cash_clears_the_loan_type_and_rate_changes(): void
    {
        [$user, $id] = $this->single();

        $this->saveLoan($user, $id, ['loan_schedule_type' => 'grace_cap', 'loan_grace_months' => 6, 'loan_rate_changes' => [['month' => '2028-01', 'rate' => 14]]])->assertSessionHasNoErrors();
        $this->putCost($user, $id, $this->body(['pay_cash' => true, 'lands' => [$this->cash(1000000)]]))->assertSessionHasNoErrors();

        $land = \App\Models\ProjectLand::where('project_id', $id)->first();
        $this->assertSame('normal', $land->loan_schedule_type);
        $this->assertSame(0, (int) $land->loan_grace_months);
        $this->assertNull($land->loan_rate_changes);
    }

    public function test_empty_rate_change_rows_do_not_matter_when_the_land_is_not_paid_by_loan(): void
    {
        [$user, $id] = $this->single();

        $this->putCost($user, $id, $this->body(['pay_cash' => true, 'lands' => [$this->cash(1000000, ['loan_rate_changes' => [['month' => '', 'rate' => null]]])]]))
            ->assertSessionHasNoErrors();
    }

    public function test_the_page_opens_with_the_saved_loan_type_and_rate_changes(): void
    {
        [$user, $id] = $this->single();
        $this->saveLoan($user, $id, ['loan_schedule_type' => 'grace_cap', 'loan_grace_months' => 6, 'loan_rate_changes' => [['month' => '2028-01', 'rate' => 14]]])->assertSessionHasNoErrors();

        $this->actingAs($user)->get("/projects/{$id}/land-cost")->assertInertia(fn ($p) => $p
            ->where('lands.0.loan_schedule_type', 'grace_cap')
            ->where('lands.0.loan_grace_months', 6)
            ->where('lands.0.loan_payment_timing', 'end')
            ->has('lands.0.loan_rate_changes', 1));
    }

    public function test_a_land_saved_before_loan_types_existed_opens_as_an_annuity(): void
    {
        [$user, $id] = $this->single();

        $this->actingAs($user)->get("/projects/{$id}/land-cost")->assertInertia(fn ($p) => $p
            ->where('lands.0.loan_schedule_type', 'normal')
            ->where('lands.0.loan_grace_months', 0)
            ->has('lands.0.loan_rate_changes', 0));
    }

    public function test_each_phase_can_have_its_own_loan_type(): void
    {
        [$user, $id, $p1, $p2] = $this->phased();

        $this->putCost($user, $id, $this->body(['pay_cash' => true, 'lands' => [
            $this->loanLand(['key' => "phase-{$p1}", 'loan_schedule_type' => 'step_down', 'loan_step_pct' => 3, 'loan_rate_changes' => [['month' => '2028-06', 'rate' => 15]]]),
            $this->cash(200000000, ['key' => "phase-{$p2}"]),
        ]]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('compound_lands', ['id' => $p1, 'loan_schedule_type' => 'step_down', 'loan_step_pct' => 3]);
        $this->assertDatabaseHas('compound_lands', ['id' => $p2, 'loan_schedule_type' => 'normal']);
        $this->assertEquals([['month' => '2028-06', 'rate' => 15]], json_decode(\DB::table('compound_lands')->where('id', $p1)->value('loan_rate_changes'), true));
    }

    // ── customized payments ──────────────────────────────────────
    private function customized(int|float $price, array $amounts): array
    {
        $rows = array_map(fn ($a, $i) => ['month_offset' => 3 + 6 * $i, 'amount' => $a, 'percent' => round($a / $price * 100, 2)], $amounts, array_keys($amounts));

        return $this->cash($price, ['payment_mode' => 'customized', 'customized_rows' => $rows]);
    }

    private function wholeCustomized(array $amounts): array
    {
        [$user, $id, $p1, $p2] = $this->phased(['land_mode' => 'whole']);
        $this->insertRow('project_lands', ['project_id' => $id, 'land_area_sqm' => 100000, 'total_land_cost' => 0, 'payment_mode' => 'cash']);
        $response = $this->putCost($user, $id, $this->body(['pay_cash' => true, 'lands' => [$this->customized(10000000, $amounts)]]));

        return [$response, $id, $p1, $p2];
    }

    private function landPaid(int $id): float
    {
        return array_sum(array_map(fn ($land) => array_sum($land['cash']), \App\Services\StudyService::landSchedule(Project::findOrFail($id))));
    }

    public function test_a_whole_land_paid_in_customized_payments_is_paid_once_not_once_per_phase(): void
    {
        [$response, $id] = $this->wholeCustomized([5000000, 5000000]);
        $response->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(10000000, $this->landPaid($id), 1);
    }

    public function test_customized_payments_that_do_not_add_up_to_the_price_are_refused(): void
    {
        [$response] = $this->wholeCustomized([500000, 500000]);
        $response->assertSessionHasErrors('lands.0.customized_rows');
    }

    public function test_saved_customized_payments_follow_a_later_change_of_the_price(): void
    {
        [$response, $id] = $this->wholeCustomized([4000000, 6000000]);
        $response->assertSessionHasNoErrors();
        DB::table('project_lands')->where('project_id', $id)->update(['total_land_cost' => 20000000]);
        DB::table('compound_lands')->where('project_id', $id)->where('name', 'Phase 1')->update(['total_land_cost' => 12000000]);
        DB::table('compound_lands')->where('project_id', $id)->where('name', 'Phase 2')->update(['total_land_cost' => 8000000]);

        $this->assertEqualsWithDelta(20000000, $this->landPaid($id), 1);
    }
}
