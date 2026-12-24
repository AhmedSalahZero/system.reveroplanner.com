<?php

namespace Tests\Feature;

use App\Models\InstallmentCollectionPlan;
use App\Models\Project;
use App\Services\LandCostService;
use App\Services\StudyCopyService;
use App\Services\StudyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  StudyFixesTest — land paid as % of sales, corporate tax paid in the next year, the full copy
//  of a study, and the protection of payment plans that are in use.
//
//  The base study: 60 months from 01/2026, 24 flats sold for 28,800,000 (20% at the sale in months 0-3,
//  80% six months later), a land of 10,000,000 paid in cash in month 0, funded by equity only.
// ══════════════════════════════════════════════════════════════════
class StudyFixesTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private function study(array $projectValues = []): array
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->insertRow('projects', $projectValues + [
            'company_id' => $company->id, 'name' => 'Palm', 'project_types' => json_encode(['residential']),
            'setup_type' => 'single_building', 'start_month' => '2026-01-01', 'duration_months' => 60, 'currency' => 'EGP',
            'land_pay_cash' => 1, 'land_pay_units' => 0, 'land_pay_sales' => 0,
        ]);
        $b = $this->insertRow('project_buildings', [
            'project_id' => $id, 'name' => 'Tower', 'plot_area_sqm' => 500, 'count' => 2, 'permitted_construction_percent' => 50, 'selling_structure' => 'per_floor',
        ]);
        $f = $this->insertRow('project_building_floors', [
            'project_building_id' => $b, 'count' => 3, 'construction_percent' => 100, 'saleable_conversion_value' => 1.2, 'project_type' => 'residential',
        ]);
        $this->insertRow('project_building_units', [
            'project_building_floor_id' => $f, 'name' => 'Flat 120', 'count' => 4, 'saleable_area_sqm' => 120, 'sort_order' => 0,
        ]);
        $this->insertRow('price_cards', [
            'project_id' => $id, 'unit_name' => 'Flat 120', 'project_type' => 'residential', 'saleable_area_sqm' => 120,
            'selling_structure' => 'per_floor', 'pricing_method' => 'direct', 'manual_price_per_sqm' => 10000,
        ]);
        $plan = $this->insertRow('installment_collection_plans', [
            'company_id' => $company->id, 'name' => 'Std', 'signing_pct' => 20, 'signing_month' => 0,
            'has_delivery' => 1, 'delivery_pct' => 80, 'delivery_start_month' => 6, 'delivery_count' => 1, 'delivery_interval' => 'monthly',
        ]);
        $this->insertRow('sales_plans', [
            'project_id' => $id, 'compound_land_id' => null, 'name' => 'Sales plan 1', 'pricing_mode' => 'unit', 'launch_mode' => 'date',
            'sales_start_after' => 0, 'sales_period_months' => 4, 'spread' => 'even', 'sell_through_percent' => 100, 'installment_plan_id' => $plan,
        ]);
        $this->insertRow('project_lands', [
            'project_id' => $id, 'land_area_sqm' => 5000, 'total_land_cost' => 10000000,
            'land_purchase_month_offset' => 0, 'payment_mode' => 'cash', 'cash_month_offset' => 0,
        ]);
        $this->insertRow('project_funding', [
            'project_id' => $id, 'equity_percent' => 100, 'loan_percent' => 0, 'cushion_percent' => 0, 'equity_month_offset' => 0,
            'loan_annual_rate' => 0, 'loan_term_months' => 12, 'loan_installment_interval' => 'monthly', 'loan_disbursement_month_offset' => 0,
            'loan_schedule_type' => 'normal', 'loan_grace_months' => 0, 'loan_step_interval' => 'annual', 'loan_payment_timing' => 'end',
        ]);

        return ['company' => $company, 'user' => $user, 'id' => $id, 'plan' => $plan, 'project' => Project::findOrFail($id)];
    }

    private function row(array $statement, string $key): array
    {
        foreach ($statement['rows'] as $r) {
            if ($r['key'] === $key) {
                return $r['values'];
            }
        }
        $this->fail("no row $key");
    }

    private function shareLand(array $s, float $percent): Project
    {
        DB::table('projects')->where('id', $s['id'])->update(['land_pay_cash' => 0, 'land_pay_sales' => 1]);
        $this->insertRow('project_land_sales_shares', ['project_id' => $s['id'], 'phase_id' => null, 'percent' => $percent, 'sort_order' => 0]);

        return Project::findOrFail($s['id']);
    }

    // ── land paid as % of sales ─────────────────────────────────

    public function test_the_landowner_gets_his_share_of_every_collection(): void
    {
        $p = $this->shareLand($this->study(), 30);
        $cf = StudyService::cashFlow($p);

        $this->assertEqualsWithDelta(-432000, $this->row($cf, 'land_share')[0], 0.01);       // 30% of 1,440,000
        $this->assertEqualsWithDelta(-8640000, array_sum($this->row($cf, 'land_share')), 0.01);
        $this->assertEqualsWithDelta(8640000, $cf['kpis']['cash_out'], 0.01);
        $this->assertEqualsWithDelta(0, $cf['check_gap'], 0.01);
    }

    public function test_the_share_is_a_cost_in_the_statements_and_they_still_agree(): void
    {
        $p = $this->shareLand($this->study(), 30);

        $results = StudyService::resultsStatement($p);
        $this->assertEqualsWithDelta(28800000 - 8640000, $results['kpis']['net_profit'], 0.01);
        $this->assertEqualsWithDelta(0, $results['check_gap'], 0.5);

        $income = StudyService::incomeStatement($p);
        $this->assertEqualsWithDelta(20160000, $income['kpis']['profit_before_tax'], 0.01);
        $this->assertEqualsWithDelta(0, $income['bridge']['check_gap'], 0.5);

        $this->assertEqualsWithDelta(0, StudyService::balanceSheet($p)['check_gap'], 0.5);
        $this->assertEqualsWithDelta(20160000, StudyService::valuation($p)['kpis']['net_fcfe'], 1);
    }

    public function test_no_share_is_taken_when_percent_of_sales_is_switched_off(): void
    {
        $s = $this->study();
        $this->insertRow('project_land_sales_shares', ['project_id' => $s['id'], 'phase_id' => null, 'percent' => 30, 'sort_order' => 0]);

        $this->assertEqualsWithDelta(10000000, StudyService::cashFlow($s['project'])['kpis']['cash_out'], 0.01);
    }

    // ── corporate tax ───────────────────────────────────────────

    public function test_tax_is_paid_in_april_of_the_next_year_by_default(): void
    {
        $s = $this->study(['corporate_tax_rate' => 20]);
        $cf = StudyService::cashFlow($s['project']);

        $this->assertEqualsWithDelta(-3760000, $this->row($cf, 'tax')[15], 0.01);      // April 2027
        $this->assertEqualsWithDelta(-3760000, array_sum($this->row($cf, 'tax')), 0.01);
        $this->assertEqualsWithDelta(27360000 - 3760000, $cf['kpis']['closing_cash'], 0.01);
        $results = StudyService::resultsStatement($s['project']);
        $this->assertEqualsWithDelta(0, $results['check_gap'], 0.5);
    }

    public function test_the_payment_month_can_be_changed(): void
    {
        $s = $this->study(['corporate_tax_rate' => 20, 'tax_payment_month' => 9]);

        $this->assertEqualsWithDelta(-3760000, $this->row(StudyService::cashFlow($s['project']), 'tax')[20], 0.01);      // September 2027
    }

    public function test_a_tax_payment_after_the_study_end_is_shown_in_its_own_month(): void
    {
        $s = $this->study(['corporate_tax_rate' => 20, 'duration_months' => 12]);
        $cf = StudyService::cashFlow($s['project']);

        $this->assertSame(16, $cf['months']);                                                  // runs on to April 2027
        $this->assertEqualsWithDelta(-3760000, $this->row($cf, 'tax')[15], 0.01);
        $this->assertEqualsWithDelta(0, StudyService::balanceSheet($s['project'])['check_gap'], 0.5);
    }

    public function test_every_sale_and_payment_counts_when_the_study_is_shorter_than_the_payments(): void
    {
        $long = StudyService::valuation($this->study()['project'], ['cost_of_equity' => 0, 'cap_rate' => 9]);
        $p = $this->study(['duration_months' => 6])['project'];               // the land is paid and most money comes in later

        $short = StudyService::valuation($p, ['cost_of_equity' => 0, 'cap_rate' => 9]);
        $cf = StudyService::cashFlow($p);
        $results = StudyService::resultsStatement($p);

        $this->assertEqualsWithDelta($long['kpis']['net_fcfe'], $short['kpis']['net_fcfe'], 0.05);
        $this->assertEqualsWithDelta(StudyService::cashFlow($this->study()['project'])['kpis']['closing_cash'], $cf['kpis']['closing_cash'], 0.05);
        $this->assertEqualsWithDelta(0, $short['kpis']['terminal_value'] ?? 0, 0.01);          // sales need no terminal value
        $this->assertEqualsWithDelta(0, $results['check_gap'], 0.5);
        $this->assertEqualsWithDelta(0, StudyService::balanceSheet($p)['check_gap'], 0.5);
    }

    public function test_the_terminal_value_uses_a_full_year_of_rent_even_when_rent_starts_late(): void
    {
        foreach ([30, 48] as $startAfter) {          // near the end of a 36-month study, and after it
            $s = $this->study(['duration_months' => 36]);
            $building = (int) \DB::table('project_buildings')->where('project_id', $s['project']->id)->value('id');
            $key = \App\Services\LandCostService::optionKey(null, $building, 'Flat 120', null, 'residential', 120.0);
            \DB::table('sales_plans')->where('project_id', $s['project']->id)->update([        // half the flats are sold
                'unit_rows' => json_encode([['key' => $key, 'units_for_sale' => 12, 'price_per_sqm' => 10000, 'installment_plan_id' => null]]),
            ]);
            $this->insertRow('rent_plans', [
                'project_id' => $s['project']->id, 'compound_land_id' => null, 'rent_start_after' => $startAfter, 'leasing_period_months' => 1,
                'spread' => 'even', 'collection' => 'monthly', 'lease_years' => 1, 'insurance_months' => 0, 'rent_increase_percent' => 0,
                'unit_rows' => json_encode([[
                    'key' => $key,
                    'units_for_rent' => null, 'rent_per_unit' => 10000, 'rent_per_sqm' => null,
                ]]),
            ]);

            $v = StudyService::valuation($s['project'], ['cost_of_equity' => 0, 'cap_rate' => 9]);

            $this->assertEqualsWithDelta(16000000, $v['kpis']['terminal_value'], 1);      // 12 flats × 10,000 × 12 ÷ 9%
            $this->assertSame($startAfter + 36, $v['months']);      // the rent runs for the study duration
        }
    }

    public function test_a_later_payment_elsewhere_does_not_change_the_rent_or_its_value(): void
    {
        $p = $this->withRentAndPercent('sold');
        $value = fn () => StudyService::valuation($p->fresh(), ['cost_of_equity' => 0, 'cap_rate' => 9]);
        $rent = fn () => array_sum($this->row(StudyService::resultsStatement($p->fresh()), 'rent'));
        [$before, $rentBefore] = [$value(), $rent()];

        // an expense far after the rent ends makes the study run much longer
        $this->insertRow('soft_cost_plans', [
            'project_id' => $p->id, 'category' => 'marketing', 'amount_type' => 'lump_sum', 'amount' => 1000, 'start_month' => 150, 'duration_months' => 1,
            'applies_to' => 'sold', 'scope' => 'phase', 'allocation_base' => 'bua', 'payment_mode' => 'monthly',
        ]);
        $after = $value();

        $this->assertGreaterThan($before['months'], $after['months']);
        $this->assertEqualsWithDelta($rentBefore, $rent(), 1);
        $this->assertEqualsWithDelta($before['kpis']['terminal_value'], $after['kpis']['terminal_value'], 1);
    }

    public function test_the_timeline_is_not_changed_when_everything_falls_inside_the_study(): void
    {
        $p = $this->study()['project'];

        $this->assertSame(60, StudyService::funding($p)['months']);
    }

    public function test_tax_is_part_of_the_funding(): void
    {
        $s = $this->study(['corporate_tax_rate' => 20]);
        $f = StudyService::funding($s['project']);

        $this->assertEqualsWithDelta(-3760000, $f['monthly']['operating'][15], 0.01);
        $this->assertEqualsWithDelta(3760000, array_sum($f['tax_charge']), 0.01);
    }

    public function test_with_a_loan_the_tax_and_the_interest_agree(): void
    {
        $s = $this->study(['corporate_tax_rate' => 22.5]);
        DB::table('project_funding')->where('project_id', $s['id'])->update(['equity_percent' => 40, 'loan_percent' => 60, 'loan_annual_rate' => 24, 'loan_term_months' => 36]);
        $p = Project::findOrFail($s['id']);

        foreach (['capitalise', 'expense'] as $way) {
            $this->assertEqualsWithDelta(0, StudyService::balanceSheet($p, null, $way)['check_gap'], 0.5, $way);
        }
        $income = StudyService::incomeStatement($p);
        $this->assertEqualsWithDelta($income['kpis']['tax'], -array_sum($this->row(StudyService::cashFlow($p), 'tax')), 1);
        // tax of each year on its own profit, a loss carried forward (never back)
        $expected = 0.0;
        $loss = 0.0;
        foreach (array_chunk($this->row($income, 'profit_before_tax'), 12) as $months) {
            $year = array_sum($months);
            $expected += 0.225 * max(0.0, $year - $loss);
            $loss = max(0.0, $loss - $year);
        }
        $this->assertEqualsWithDelta($expected, $income['kpis']['tax'], 1);
    }

    public function test_study_info_saves_the_tax_payment_month(): void
    {
        $s = $this->study();
        $payload = $this->projectPayload(['tax_payment_month' => 6]);

        $this->actingAs($s['user'])->put("/projects/{$s['id']}", $payload)->assertSessionHasNoErrors();
        $this->assertSame(6, Project::findOrFail($s['id'])->tax_payment_month);

        $this->actingAs($s['user'])->put("/projects/{$s['id']}", ['tax_payment_month' => 13] + $payload)->assertSessionHasErrors('tax_payment_month');
    }

    // ── payment plans in use ────────────────────────────────────

    public function test_a_payment_plan_used_by_a_study_cannot_be_deleted(): void
    {
        $s = $this->study();

        $this->actingAs($s['user'])->delete("/settings/installment-plans/{$s['plan']}")
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Palm'));
        $this->assertNotNull(InstallmentCollectionPlan::find($s['plan']));
    }

    public function test_a_plan_used_by_one_row_or_by_the_land_is_also_protected(): void
    {
        $s = $this->study();
        $other = $this->insertRow('installment_collection_plans', ['company_id' => $s['company']->id, 'name' => 'Row plan']);
        DB::table('sales_plans')->where('project_id', $s['id'])->update(['unit_rows' => json_encode([['key' => 'x', 'installment_plan_id' => $other]])]);
        $this->actingAs($s['user'])->delete("/settings/installment-plans/{$other}")->assertSessionHas('error');

        $land = $this->insertRow('installment_collection_plans', ['company_id' => $s['company']->id, 'name' => 'Land plan']);
        DB::table('project_lands')->where('project_id', $s['id'])->update(['payment_mode' => 'installments', 'installment_plan_id' => $land]);
        $this->actingAs($s['user'])->delete("/settings/installment-plans/{$land}")->assertSessionHas('error');
    }

    public function test_an_unused_plan_and_a_plan_of_a_deleted_study_can_be_deleted(): void
    {
        $s = $this->study();
        Project::findOrFail($s['id'])->delete();

        $this->actingAs($s['user'])->delete("/settings/installment-plans/{$s['plan']}")->assertSessionHas('success');
        $this->assertNull(InstallmentCollectionPlan::find($s['plan']));
    }

    // ── duplicate ───────────────────────────────────────────────

    public function test_the_copy_gives_the_same_results_as_the_study(): void
    {
        $s = $this->study(['corporate_tax_rate' => 22.5]);

        $this->actingAs($s['user'])->post("/projects/{$s['id']}/duplicate")->assertRedirect();
        $copy = Project::where('id', '!=', $s['id'])->latest('id')->firstOrFail();

        $this->assertEquals(StudyService::cashFlow($s['project'])['rows'], StudyService::cashFlow($copy)['rows']);
        $this->assertEqualsWithDelta(28800000, StudyService::resultsStatement($copy)['kpis']['revenue'], 0.01);
    }

    public function test_the_copy_of_a_phased_study_points_at_its_own_phases_and_properties(): void
    {
        $company = $this->makeCompany();
        $id = $this->insertRow('projects', [
            'company_id' => $company->id, 'name' => 'City', 'project_types' => json_encode(['residential']), 'setup_type' => 'compound',
            'land_mode' => 'per_phase', 'start_month' => '2026-01-01', 'duration_months' => 60, 'currency' => 'EGP',
            'land_pay_cash' => 1, 'land_pay_units' => 1, 'land_pay_sales' => 1, 'corporate_tax_rate' => 22.5,
        ]);
        $plan = $this->insertRow('installment_collection_plans', ['company_id' => $company->id, 'name' => 'Std', 'signing_pct' => 100, 'signing_month' => 0]);
        $factor = $this->insertRow('price_adjustment_factors', ['project_id' => $id, 'company_id' => $company->id, 'name' => 'Steel', 'base_price' => 100, 'base_date' => '2026-01-01']);
        $phases = [];
        $buildings = [];
        foreach (['A', 'B'] as $i => $name) {
            $phase = $this->insertRow('compound_lands', ['project_id' => $id, 'name' => $name, 'land_area_sqm' => 4000, 'total_land_cost' => 3000000,
                'payment_mode' => 'cash', 'land_purchase_month_offset' => 0, 'cash_month_offset' => 0, 'sort_order' => $i]);
            $b = $this->insertRow('compound_buildings', ['compound_land_id' => $phase, 'name' => "Block $name", 'plot_area_sqm' => 500, 'count' => 1,
                'permitted_construction_percent' => 50, 'selling_structure' => 'per_floor']);
            $f = $this->insertRow('compound_building_floors', ['compound_building_id' => $b, 'count' => 4, 'construction_percent' => 100, 'saleable_conversion_value' => 1.2, 'project_type' => 'residential']);
            $this->insertRow('compound_building_units', ['compound_building_floor_id' => $f, 'name' => 'Flat', 'count' => 4, 'saleable_area_sqm' => 100]);
            $key = LandCostService::optionKey($phase, $b, 'Flat', null, 'residential', 100.0);
            $this->insertRow('sales_plans', ['project_id' => $id, 'compound_land_id' => $phase, 'name' => 'P', 'pricing_mode' => 'unit', 'launch_mode' => 'date',
                'sales_start_after' => 0, 'sales_period_months' => 6, 'spread' => 'even', 'sell_through_percent' => 100, 'installment_plan_id' => $plan,
                'building_ids' => json_encode([$b]), 'unit_rows' => json_encode([['key' => $key, 'units_for_sale' => 8, 'price_per_sqm' => 12000]])]);
            $this->insertRow('rent_plans', ['project_id' => $id, 'compound_land_id' => $phase, 'unit_rows' => json_encode([['key' => $key, 'units_for_rent' => 1]])]);
            $phases[] = $phase;
            $buildings[] = $b;
        }
        $this->insertRow('price_cards', ['project_id' => $id, 'unit_name' => 'Flat', 'project_type' => 'residential', 'saleable_area_sqm' => 100,
            'selling_structure' => 'per_floor', 'pricing_method' => 'direct', 'manual_price_per_sqm' => 12000]);
        $this->insertRow('project_land_sales_shares', ['project_id' => $id, 'phase_id' => $phases[1], 'percent' => 20]);
        $this->insertRow('project_land_unit_swaps', ['project_id' => $id, 'phase_id' => $phases[0], 'building_id' => $buildings[0], 'unit_name' => 'Flat',
            'project_type' => 'residential', 'saleable_area_sqm' => 100, 'units' => 2]);
        $this->insertRow('construction_plans', ['project_id' => $id, 'activity_name' => 'Structure', 'scope' => 'project', 'allocation_base' => 'manual',
            'manual_split' => json_encode([$phases[0] => 70, $phases[1] => 30]), 'cost_mode' => 'lump_sum', 'rate' => 5000000, 'start_month' => 2, 'duration_months' => 18,
            'curve' => 'even', 'down_percent' => 20, 'balance_rows' => json_encode([['percent' => 80, 'days' => 30]]),
            'adjust_weights' => json_encode([['factor_id' => $factor, 'weight' => 10]])]);
        $this->insertRow('construction_plans', ['project_id' => $id, 'activity_name' => 'Finishing', 'scope' => 'property', 'compound_land_id' => $phases[1],
            'building_id' => $buildings[1], 'cost_mode' => 'lump_sum', 'rate' => 1000000, 'start_month' => 6, 'duration_months' => 6, 'curve' => 'even']);

        $original = Project::findOrFail($id);
        $copy = StudyCopyService::copy($original, ['name' => 'City copy']);

        $a = StudyService::cashFlow($original);
        $b = StudyService::cashFlow($copy);
        $this->assertGreaterThan(0, $a['kpis']['cash_in']);
        $this->assertEquals($a['rows'], $b['rows']);
        $this->assertEquals(StudyService::resultsStatement($original)['kpis'], StudyService::resultsStatement($copy)['kpis']);

        $mine = DB::table('compound_lands')->where('project_id', $copy->id)->pluck('id')->all();
        foreach (['sales_plans', 'rent_plans'] as $table) {
            $this->assertEqualsCanonicalizing($mine, DB::table($table)->where('project_id', $copy->id)->pluck('compound_land_id')->all(), $table);
        }
        $split = json_decode(DB::table('construction_plans')->where('project_id', $copy->id)->where('scope', 'project')->value('manual_split'), true);
        $this->assertEqualsCanonicalizing($mine, array_keys($split));
        $this->assertNotContains($buildings[0], DB::table('project_land_unit_swaps')->where('project_id', $copy->id)->pluck('building_id')->all());

        // deleting the original must not change the copy
        DB::table('construction_plans')->where('project_id', $id)->delete();
        DB::table('projects')->where('id', $id)->delete();
        $this->assertEquals($b['rows'], StudyService::cashFlow(Project::findOrFail($copy->id))['rows']);
    }

    public function test_every_table_of_a_study_is_copied(): void
    {
        $tables = collect(Schema::getTables(DB::getDatabaseName()))->pluck('name')
            ->filter(fn ($t) => Schema::hasColumn($t, 'project_id'))->values()->all();

        $this->assertNotEmpty($tables);
        $this->assertEqualsCanonicalizing($tables, StudyCopyService::TABLES);
    }

    public function test_net_profit_is_after_tax_and_both_statements_agree(): void
    {
        $p = $this->study(['corporate_tax_rate' => 20])['project'];
        $rs = StudyService::resultsStatement($p);
        $is = StudyService::incomeStatement($p);

        $this->assertEqualsWithDelta($rs['kpis']['profit_before_tax'] - 3760000, $rs['kpis']['net_profit'], 0.01);
        $this->assertEqualsWithDelta($is['kpis']['net_profit'], $rs['kpis']['net_profit'], 0.01);
        $this->assertEqualsWithDelta($rs['kpis']['net_profit'], array_sum($this->row($rs, 'net_profit')), 0.05);
        $this->assertEqualsWithDelta(0, $is['bridge']['check_gap'], 0.05);
    }

    public function test_a_failed_save_of_setup_expenses_keeps_the_old_rows(): void
    {
        $s = $this->study();
        $id = $s['project']->id;
        $expense = fn (string $name) => ['name' => $name, 'month_offset' => 0, 'amount' => 1000, 'payment_mode' => 'cash', 'cash_month_offset' => 0];
        $this->actingAs($s['user'])->put("/projects/{$id}/setup-expenses", ['expenses' => [$expense('Old')]])->assertSessionHasNoErrors();

        // the second new row fails while it is being written
        \App\Models\ProjectSetupExpense::creating(function ($row) {
            if ($row->name === 'Boom') {
                throw new \RuntimeException('the save fails halfway');
            }
        });
        $this->actingAs($s['user'])->put("/projects/{$id}/setup-expenses", ['expenses' => [$expense('New'), $expense('Boom')]])->assertStatus(500);

        $this->assertSame(['Old'], \DB::table('project_setup_expenses')->where('project_id', $id)->pluck('name')->all());
    }

    /** Half the flats sold (12 × 1,200,000 = 14,400,000), half rented (12 × 10,000 a month) from month 12, and a 5% expense. */
    private function withRentAndPercent(string $appliesTo, string $type = 'pct_sales', int $sold = 12, string $category = 'general_expense'): Project
    {
        $p = $this->study()['project'];
        $building = (int) DB::table('project_buildings')->where('project_id', $p->id)->value('id');
        $key = LandCostService::optionKey(null, $building, 'Flat 120', null, 'residential', 120.0);
        DB::table('sales_plans')->where('project_id', $p->id)->update([
            'unit_rows' => json_encode([['key' => $key, 'units_for_sale' => $sold, 'price_per_sqm' => 10000, 'installment_plan_id' => null]]),
        ]);
        $this->insertRow('rent_plans', [
            'project_id' => $p->id, 'compound_land_id' => null, 'rent_start_after' => 12, 'leasing_period_months' => 1, 'spread' => 'even',
            'collection' => 'monthly', 'lease_years' => 1, 'insurance_months' => 2, 'rent_increase_percent' => 0,
            'unit_rows' => json_encode([['key' => $key, 'units_for_rent' => null, 'rent_per_unit' => 10000, 'rent_per_sqm' => null]]),
        ]);
        $this->insertRow('soft_cost_plans', [
            'project_id' => $p->id, 'category' => $category, 'amount_type' => $type, 'amount' => 5, 'start_month' => 0, 'duration_months' => 60,
            'applies_to' => $appliesTo, 'scope' => 'phase', 'allocation_base' => 'bua', 'payment_mode' => $category === 'cost_of_service' ? 'cash' : 'monthly',
        ]);

        return $p;
    }

    private function expense(Project $p): array
    {
        $plans = $p->softCostPlans()->get()->map(fn ($x) => $x->toArray())->all();

        return \App\Services\SoftCostService::compute($p, $plans)['plans'][0];
    }

    public function test_a_percentage_for_rented_units_is_charged_on_the_rent(): void
    {
        $p = $this->withRentAndPercent('rented');
        $e = $this->expense($p);

        $this->assertEqualsWithDelta(0, $e['sales_total'], 0.01);
        $this->assertEqualsWithDelta(120000 * 60 * 0.05, $e['rent_total'], 0.01);        // months 12 to 71
        $v = StudyService::valuation($p, ['cost_of_equity' => 0, 'cap_rate' => 9]);
        $this->assertEqualsWithDelta(1440000 * 0.95, $v['kpis']['net_rent_last_year'], 1);
    }

    public function test_a_percentage_for_both_is_charged_on_sales_and_on_rent(): void
    {
        foreach (['pct_sales', 'pct_collection'] as $type) {
            $p = $this->withRentAndPercent('both', $type);
            $e = $this->expense($p);

            $this->assertEqualsWithDelta(720000, $e['sales_total'], 1);
            $this->assertEqualsWithDelta(360000, $e['rent_total'], 1);
            $this->assertEqualsWithDelta(1080000, $e['total'], 1);
            $this->assertEqualsWithDelta(1440000 * 0.95, StudyService::valuation($p, ['cost_of_equity' => 0, 'cap_rate' => 9])['kpis']['net_rent_last_year'], 1);
            $this->assertEqualsWithDelta(0, StudyService::resultsStatement($p)['check_gap'], 0.5);
            $this->assertEqualsWithDelta(0, StudyService::balanceSheet($p)['check_gap'], 0.5);
        }
    }

    public function test_a_percentage_for_sold_units_is_charged_on_sales_only(): void
    {
        $e = $this->expense($this->withRentAndPercent('sold'));

        $this->assertEqualsWithDelta(720000, $e['total'], 1);
        $this->assertEqualsWithDelta(0, $e['rent_total'], 0.01);
    }

    public function test_the_percentage_of_rent_works_with_no_sales_and_is_never_part_of_the_building_cost(): void
    {
        $p = $this->withRentAndPercent('rented', 'pct_sales', 0, 'cost_of_service');
        $results = StudyService::resultsStatement($p);

        $this->assertSame(72, StudyService::funding($p)['months']);                        // rent from month 12 for 60 months
        $this->assertEqualsWithDelta(0, array_sum($this->row($results, 'soft_cost')), 0.01);
        $this->assertEqualsWithDelta(-240000 * 60 * 0.05, array_sum($this->row($results, 'expenses')), 1);
        $this->assertEqualsWithDelta(0, StudyService::balanceSheet($p)['check_gap'], 0.5);
    }

    // ── tax losses last 5 years ──────────────────────────────────
    public function test_a_tax_loss_can_be_used_for_five_years_only(): void
    {
        $p = $this->study()['project'];
        $p->corporate_tax_rate = 10;
        $charge = new \ReflectionMethod(StudyService::class, 'taxCharge');
        $tax = function (int $profitYear) use ($p, $charge) {
            $pbt = array_fill(0, 12 * ($profitYear + 1), 0.0);
            $pbt[0] = -1000.0;                        // a loss in the first year
            $pbt[12 * $profitYear] = 1000.0;          // a profit some years later

            return array_sum($charge->invoke(null, $p, $pbt));
        };

        $this->assertEqualsWithDelta(0, $tax(5), 0.01);      // year 5 after the loss: still covered
        $this->assertEqualsWithDelta(100, $tax(6), 0.01);    // year 6: the loss has expired
    }

    // ── rent is revenue when earned, not when collected ──────────
    public function test_rent_collected_quarterly_is_still_revenue_every_month_and_the_balance_sheet_balances(): void
    {
        $p = $this->withRentAndPercent('rented');
        $monthly = StudyService::resultsStatement($p->fresh());
        DB::table('rent_plans')->where('project_id', $p->id)->update(['collection' => 'quarterly']);
        $quarterly = StudyService::resultsStatement($p->fresh());

        $this->assertEqualsWithDelta($this->row($monthly, 'rent'), $this->row($quarterly, 'rent'), 0.01);
        $this->assertEqualsWithDelta(0, StudyService::balanceSheet($p->fresh())['check_gap'], 1);
    }

    public function test_customized_setup_expense_payments_must_add_up(): void
    {
        $s = $this->study();
        $expense = fn (float $paid) => ['name' => 'Permits', 'month_offset' => 0, 'amount' => 1000, 'payment_mode' => 'customized',
            'customized_rows' => [['month_offset' => 1, 'amount' => $paid, 'percent' => $paid / 10]]];
        $url = "/projects/{$s['project']->id}/setup-expenses";

        $this->actingAs($s['user'])->put($url, ['expenses' => [$expense(400)]])->assertSessionHasErrors('expenses.0.customized_rows');
        $this->actingAs($s['user'])->put($url, ['expenses' => [$expense(1000)]])->assertSessionHasNoErrors();
    }
}
