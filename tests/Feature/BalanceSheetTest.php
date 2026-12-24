<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Services\StudyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  BalanceSheetTest — what the project owns and owes at the end of each month.
//
//  The same study as ResultsStatementTest: 24 flats sold for 28,800,000 (20% at the sale in months 0-3, 80% six
//  months later, so delivered in months 6-9), land 10,000,000 paid in month 0, no construction, equity only (8,560,000).
//
//  End of month 2 (three sales made, nothing delivered):
//     cash 8,560,000 + 3 x 1,440,000 - 10,000,000 = 2,880,000      inventory (the land) 10,000,000
//     customer advances 4,320,000                                   equity paid in 8,560,000 (no profit yet)
//     assets 12,880,000 = liabilities 4,320,000 + equity 8,560,000
//  End of the study (everything delivered and paid): cash 27,360,000 = equity 8,560,000 + profit 18,800,000.
//  Whatever the funding, tax or construction lag: assets = liabilities + equity in every month.
// ══════════════════════════════════════════════════════════════════
class BalanceSheetTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private function study(float $agent = 0): array
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->insertRow('projects', [
            'company_id' => $company->id, 'name' => 'Palm', 'project_types' => json_encode(['residential']),
            'setup_type' => 'single_building', 'start_month' => '2026-01-01', 'duration_months' => 60, 'currency' => 'EGP',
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
            'sales_start_after' => 0, 'sales_period_months' => 4, 'spread' => 'even', 'sell_through_percent' => 100, 'installment_plan_id' => $plan, 'agent_percent' => $agent, 'agent_base' => 'sales', 'agent_pay' => 'monthly',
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

        return ['user' => $user, 'project' => Project::findOrFail($id), 'id' => $id, 'company' => $company];
    }

    private function at(array $s, string $key, int $month): float
    {
        foreach ($s['rows'] as $r) {
            if ($r['key'] === $key) {
                return $r['values'][$month];
            }
        }
        $this->fail("no row $key");
    }

    private function last(array $s, string $key): float
    {
        return $this->at($s, $key, $s['months'] - 1);
    }

    private function constructionPlan(array $s, float $lump): void
    {
        $activity = $this->insertRow('construction_activities', ['company_id' => $s['company']->id, 'name' => 'Structure']);
        $this->insertRow('construction_plans', [
            'project_id' => $s['id'], 'construction_activity_id' => $activity, 'activity_name' => 'Structure', 'scope' => 'phase',
            'cost_mode' => 'lump_sum', 'rate' => $lump, 'start_month' => 0, 'duration_months' => 10, 'curve' => 'even', 'down_percent' => 20,
            'balance_rows' => json_encode([['percent' => 40, 'days' => 30], ['percent' => 40, 'days' => 60]]),
        ]);
    }

    public function test_the_end_of_the_study_is_cash_equal_to_the_equity_and_the_profit(): void
    {
        $b = StudyService::balanceSheet($this->study()['project']);

        $this->assertEqualsWithDelta(27360000, $this->last($b, 'cash'), 0.01);
        $this->assertEqualsWithDelta(0, $this->last($b, 'receivables'), 0.01);
        $this->assertEqualsWithDelta(0, $this->last($b, 'inventory'), 0.01);
        $this->assertEqualsWithDelta(27360000, $this->last($b, 'total_assets'), 0.01);
        $this->assertEqualsWithDelta(0, $this->last($b, 'total_liabilities'), 0.01);
        $this->assertEqualsWithDelta(8560000, $this->last($b, 'paid_in'), 0.01);
        $this->assertEqualsWithDelta(18800000, $this->last($b, 'kept_profit'), 0.01);
        $this->assertEqualsWithDelta(27360000, $this->last($b, 'total_equity'), 0.01);
        $this->assertEqualsWithDelta(27360000, $b['kpis']['total_assets'], 0.01);
        $this->assertEqualsWithDelta(1.0, $b['kpis']['equity_ratio'], 0.0001);
        $this->assertEqualsWithDelta(0, $b['check_gap'], 0.5);
    }

    public function test_money_taken_before_delivery_is_a_customer_advance_and_the_land_is_inventory(): void
    {
        $b = StudyService::balanceSheet($this->study()['project']);

        $this->assertEqualsWithDelta(2880000, $this->at($b, 'cash', 2), 0.01);
        $this->assertEqualsWithDelta(10000000, $this->at($b, 'inventory', 2), 0.01);
        $this->assertEqualsWithDelta(4320000, $this->at($b, 'customer_advances', 2), 0.01);
        $this->assertEqualsWithDelta(8560000, $this->at($b, 'paid_in', 2), 0.01);
        $this->assertEqualsWithDelta(0, $this->at($b, 'kept_profit', 2), 0.01);
        $this->assertEqualsWithDelta(12880000, $this->at($b, 'total_assets', 2), 0.01);
        $this->assertEqualsWithDelta(12880000, $this->at($b, 'liabilities_and_equity', 2), 0.01);
    }

    public function test_the_tax_is_owed_until_it_is_paid_in_april_of_the_next_year(): void
    {
        $s = $this->study();
        Project::where('id', $s['id'])->update(['corporate_tax_rate' => 20]);

        $b = StudyService::balanceSheet(Project::findOrFail($s['id']));

        // all the profit is made in 2026: owed until March 2027 (month 14), paid in April 2027 (month 15)
        $this->assertEqualsWithDelta(3760000, $this->at($b, 'tax_payable', 14), 0.01);
        $this->assertEqualsWithDelta(0, $this->at($b, 'tax_payable', 15), 0.01);
        $this->assertEqualsWithDelta(0, $this->last($b, 'tax_payable'), 0.01);
        $this->assertEqualsWithDelta(15040000, $this->last($b, 'kept_profit'), 0.01);
        $this->assertEqualsWithDelta(27360000 - 3760000, $this->last($b, 'total_assets'), 0.01);
        $this->assertEqualsWithDelta(0, $b['check_gap'], 0.5);
    }

    public function test_it_balances_every_month_with_a_loan_whichever_way_the_interest_is_treated(): void
    {
        $s = $this->study();
        $loan = [
            'loan_percent' => 60, 'cushion_percent' => 5, 'equity_month_offset' => 0,
            'loan_annual_rate' => 12, 'loan_term_months' => 12, 'loan_installment_interval' => 'monthly', 'loan_disbursement_month_offset' => 0,
            'loan_schedule_type' => 'normal', 'loan_grace_months' => 0, 'loan_step_interval' => 'annual', 'loan_payment_timing' => 'end',
        ];

        foreach (['capitalise', 'expense'] as $way) {
            $b = StudyService::balanceSheet($s['project'], $loan, $way);

            $this->assertEqualsWithDelta(0, $b['check_gap'], 0.5, $way);
            $this->assertGreaterThan(0, $b['kpis']['peak_debt']);
            $this->assertEqualsWithDelta(0, $b['kpis']['debt'], 0.05);            // repaid before the study ends
            $this->assertEqualsWithDelta($this->last($b, 'total_assets'), $this->last($b, 'liabilities_and_equity'), 0.5);
        }
    }

    public function test_it_balances_every_month_when_the_contractor_is_paid_after_the_work(): void
    {
        $s = $this->study(2);
        $this->constructionPlan($s, 2000000);

        $b = StudyService::balanceSheet($s['project']);

        $maxUnpaid = max(array_map(fn ($m) => $this->at($b, 'unpaid_costs', $m), range(0, 20)));
        $this->assertGreaterThan(0, $maxUnpaid);                                   // the work is done before it is paid
        $this->assertEqualsWithDelta(0, $this->last($b, 'unpaid_costs'), 0.01);    // all paid in the end
        $this->assertEqualsWithDelta(0, $b['check_gap'], 0.5);
    }

    public function test_what_is_owed_and_what_is_paid_in_advance_are_shown_side_by_side(): void
    {
        $s = $this->study();
        // the land (10,000,000) is paid six months after it is bought; the contractor gets 20% before the work is done
        \DB::table('project_lands')->where('project_id', $s['id'])->update(['cash_month_offset' => 6]);
        $this->constructionPlan($s, 2000000);

        $b = StudyService::balanceSheet(Project::findOrFail($s['id']));

        // month 0: land owed 10,000,000; contractor paid 400,000 against 200,000 of work
        $this->assertEqualsWithDelta(10000000, $this->at($b, 'unpaid_costs', 0), 0.01);
        $this->assertEqualsWithDelta(200000, $this->at($b, 'prepaid_costs', 0), 0.01);
        $this->assertEqualsWithDelta(0, $b['check_gap'], 0.5);
        $this->assertEqualsWithDelta(0, $this->last($b, 'unpaid_costs'), 0.01);
        $this->assertEqualsWithDelta(0, $this->last($b, 'prepaid_costs'), 0.01);
    }

    public function test_units_delivered_after_the_study_duration_are_still_handed_over(): void
    {
        $s = $this->study();
        Project::where('id', $s['id'])->update(['duration_months' => 8]);

        $b = StudyService::balanceSheet(Project::findOrFail($s['id']));

        $this->assertEqualsWithDelta(0, $this->last($b, 'inventory'), 0.5);
        $this->assertEqualsWithDelta(0, $this->last($b, 'customer_advances'), 0.5);
        $this->assertEqualsWithDelta(0, $b['check_gap'], 0.5);
    }

    public function test_the_page_opens_for_the_owner_only(): void
    {
        $s = $this->study();
        $stranger = $this->makeUser('company_admin', $this->makeCompany());

        $this->get("/projects/{$s['id']}/balance-sheet")->assertRedirect('/login');
        $this->actingAs($stranger)->get("/projects/{$s['id']}/balance-sheet")->assertNotFound();
        $this->actingAs($s['user'])->get("/projects/{$s['id']}/balance-sheet")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Projects/BalanceSheet/Edit')
                ->where('fundingSaved', true)
                ->where('statement.interest', 'capitalise')
                ->has('statement.rows')
                ->has('statement.kpis.total_assets')
                ->where('statement.check_gap', fn ($v) => abs($v) < 1));
        $this->actingAs($s['user'])->get("/projects/{$s['id']}/balance-sheet?interest=expense")
            ->assertInertia(fn ($page) => $page->where('statement.interest', 'expense'));
    }
}
