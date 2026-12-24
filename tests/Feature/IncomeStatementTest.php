<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Services\StudyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  IncomeStatementTest — the accounting view (revenue at delivery, cost of sales, tax).
//
//  The same study as ResultsStatementTest: 60 months from 01/2026, 24 flats sold for 28,800,000 (20% at the sale in
//  months 0-3, 80% six months later), land 10,000,000 paid in month 0, no construction, funded by equity only.
//
//    revenue 28,800,000 (all delivered inside the study)   cost of sales 10,000,000   gross profit 18,800,000
//    profit before tax 18,800,000      tax at 20%: 3,760,000      net profit 15,040,000
//    nothing is left unsold, so the Results Statement profit and this one are the same.
//  With a 2% agent commission paid in months 0-3 (576,000), before any revenue: the early loss is carried forward,
//  so no tax is charged until the profit has caught up: profit 18,224,000, tax 3,644,800.
// ══════════════════════════════════════════════════════════════════
class IncomeStatementTest extends TestCase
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

    private function row(array $s, string $key): array
    {
        foreach ($s['rows'] as $r) {
            if ($r['key'] === $key) {
                return $r['values'];
            }
        }
        $this->fail("no row $key");
    }

    private function taxRate(array $s, float $rate): Project
    {
        Project::where('id', $s['id'])->update(['corporate_tax_rate' => $rate]);

        return Project::findOrFail($s['id']);
    }

    public function test_revenue_is_booked_when_the_units_are_delivered_not_when_sold(): void
    {
        $s = $this->study();

        $is = StudyService::incomeStatement($s['project']);
        $sales = $this->row($is, 'unit_sales');

        $this->assertEqualsWithDelta(0, $sales[0], 0.01);            // sold in month 0, not delivered yet
        $this->assertEqualsWithDelta(0, $sales[5], 0.01);
        $this->assertEqualsWithDelta(28800000, array_sum($sales), 0.01);
        $this->assertEqualsWithDelta(28800000, $is['kpis']['revenue'], 0.01);
    }

    public function test_the_cost_of_the_units_leaves_inventory_with_the_delivery(): void
    {
        $s = $this->study();

        $is = StudyService::incomeStatement($s['project']);
        $cos = $this->row($is, 'cost_of_sales');

        $this->assertEqualsWithDelta(0, $cos[0], 0.01);              // the land is paid in month 0 but is not a cost until the units are delivered
        $this->assertEqualsWithDelta(-10000000, array_sum($cos), 0.01);
        $this->assertEqualsWithDelta(10000000, $is['kpis']['cost_of_sales'], 0.01);
        $this->assertEqualsWithDelta(18800000, $is['kpis']['gross_profit'], 0.01);
        $this->assertEqualsWithDelta(0.6528, $is['kpis']['gross_margin'], 0.0001);
        // each month's cost is the delivered share of the cost: the profit in a month follows the sales of that month
        foreach ($this->row($is, 'unit_sales') as $m => $v) {
            $this->assertEqualsWithDelta($v * 10000000 / 28800000, -$cos[$m], 0.5);
        }
    }

    public function test_tax_is_the_studys_rate_on_the_profit(): void
    {
        $s = $this->study();
        $project = $this->taxRate($s, 20);

        $is = StudyService::incomeStatement($project);

        $this->assertEqualsWithDelta(18800000, $is['kpis']['profit_before_tax'], 0.01);
        $this->assertEqualsWithDelta(3760000, $is['kpis']['tax'], 0.01);
        $this->assertEqualsWithDelta(15040000, $is['kpis']['net_profit'], 0.01);
        $this->assertEqualsWithDelta(0.5222, $is['kpis']['net_margin'], 0.0001);
        $this->assertEqualsWithDelta(20.0, $is['tax_rate'], 0.001);
    }

    public function test_no_rate_means_no_tax(): void
    {
        $s = $this->study();

        $is = StudyService::incomeStatement($this->taxRate($s, 0));

        $this->assertEqualsWithDelta(0, $is['kpis']['tax'], 0.01);
        $this->assertEqualsWithDelta(18800000, $is['kpis']['net_profit'], 0.01);
    }

    public function test_an_early_loss_is_carried_forward_before_any_tax_is_charged(): void
    {
        $s = $this->study(2);
        $project = $this->taxRate($s, 20);

        $is = StudyService::incomeStatement($project);
        $tax = $this->row($is, 'tax');

        $this->assertEqualsWithDelta(-144000, $this->row($is, 'commission')[0], 0.01);
        $this->assertEqualsWithDelta(18224000, $is['kpis']['profit_before_tax'], 0.01);
        foreach (range(0, 5) as $m) {
            $this->assertEqualsWithDelta(0, $tax[$m], 0.01);        // no profit yet
        }
        $this->assertEqualsWithDelta(3644800, $is['kpis']['tax'], 0.01);
        $this->assertEqualsWithDelta(14579200, $is['kpis']['net_profit'], 0.01);
    }

    public function test_the_bridge_to_the_results_statement_is_nil_when_everything_is_delivered(): void
    {
        $s = $this->study();

        $b = StudyService::incomeStatement($s['project'])['bridge'];

        $this->assertEqualsWithDelta(18800000, $b['results_profit'], 0.01);
        $this->assertEqualsWithDelta(0, $b['not_delivered'], 0.01);
        $this->assertEqualsWithDelta(0, $b['kept_as_assets'], 0.01);
        $this->assertEqualsWithDelta(18800000, $b['income_profit'], 0.01);
        $this->assertEqualsWithDelta(0, $b['check_gap'], 0.05);
    }

    public function test_units_delivered_after_the_study_duration_are_still_revenue(): void
    {
        $s = $this->study();
        Project::where('id', $s['id'])->update(['duration_months' => 8]);       // the last deliveries come later

        $is = StudyService::incomeStatement(Project::findOrFail($s['id']));

        $this->assertEqualsWithDelta(28800000, $is['kpis']['revenue'], 0.01);
        $this->assertEqualsWithDelta(0, $is['bridge']['not_delivered'], 0.01);
        $this->assertEqualsWithDelta(0, $is['bridge']['check_gap'], 0.05);
    }

    public function test_the_loan_interest_goes_into_the_cost_of_the_units_or_is_charged_at_once(): void
    {
        $s = $this->study();
        $loan = [
            'loan_percent' => 60, 'cushion_percent' => 0, 'equity_month_offset' => 0,
            'loan_annual_rate' => 12, 'loan_term_months' => 12, 'loan_installment_interval' => 'monthly', 'loan_disbursement_month_offset' => 0,
            'loan_schedule_type' => 'normal', 'loan_grace_months' => 0, 'loan_step_interval' => 'annual', 'loan_payment_timing' => 'end',
        ];

        $cap = StudyService::incomeStatement($s['project'], $loan, 'capitalise');
        $exp = StudyService::incomeStatement($s['project'], $loan, 'expense');

        $interest = -array_sum($this->row($exp, 'loan_interest'));
        $this->assertGreaterThan(0, $interest);
        $this->assertEqualsWithDelta(0, $exp['kpis']['interest_capitalised'], 0.01);
        $this->assertEqualsWithDelta($interest, $exp['kpis']['finance_cost'], 0.01);
        $this->assertGreaterThan(0, $cap['kpis']['interest_capitalised']);
        // the cost of the units carries the interest that was added to it
        $this->assertEqualsWithDelta($exp['kpis']['cost_of_sales'] + $cap['kpis']['interest_capitalised'], $cap['kpis']['cost_of_sales'], 0.05);
        $this->assertEqualsWithDelta($exp['kpis']['gross_profit'] - $cap['kpis']['interest_capitalised'], $cap['kpis']['gross_profit'], 0.05);
        // the profit before tax is the same in the end: only the line it falls on changes
        $this->assertEqualsWithDelta($exp['kpis']['profit_before_tax'], $cap['kpis']['profit_before_tax'], 0.05);
        $this->assertEqualsWithDelta(0, $cap['bridge']['check_gap'], 0.1);
        $this->assertEqualsWithDelta(0, $exp['bridge']['check_gap'], 0.1);
    }

    public function test_the_page_opens_for_the_owner_only(): void
    {
        $s = $this->study();
        $stranger = $this->makeUser('company_admin', $this->makeCompany());

        $this->get("/projects/{$s['id']}/income-statement")->assertRedirect('/login');
        $this->actingAs($stranger)->get("/projects/{$s['id']}/income-statement")->assertNotFound();
        $this->actingAs($s['user'])->get("/projects/{$s['id']}/income-statement")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Projects/IncomeStatement/Edit')
                ->where('fundingSaved', true)
                ->where('statement.interest', 'capitalise')
                ->has('statement.rows')
                ->has('statement.kpis.net_profit')
                ->has('statement.bridge.check_gap'));
        $this->actingAs($s['user'])->get("/projects/{$s['id']}/income-statement?interest=expense")
            ->assertInertia(fn ($page) => $page->where('statement.interest', 'expense'));
    }
}
