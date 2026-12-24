<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Services\StudyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use App\Support\WhatIf;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  ResultsStatementTest — the Project Results Statement (contract basis, whole project life).
//
//  The same study as FundingTest / CashFlowTest: 60 months from 01/2026, 24 flats sold for 28,800,000
//  (20% at the sale in months 0-3, 80% six months later), a land of 10,000,000 paid in cash in month 0,
//  funded by equity only (the peak need, 8,560,000, paid in month 0).
//
//    revenue 28,800,000 (booked when sold)   development cost 10,000,000   gross profit 18,800,000
//    no expenses, no finance cost            net profit 18,800,000        margin 65.28%
//    profit on cost 188%                     return on equity 18,800,000 / 8,560,000 = 219.63%
//    sources: customers 28,800,000 + equity 8,560,000 = 37,360,000
//    uses:    land 10,000,000 + cash left 27,360,000  = 37,360,000
//  With a 2% agent commission paid as sales are booked: 576,000 of expenses, profit 18,224,000.
// ══════════════════════════════════════════════════════════════════
class ResultsStatementTest extends TestCase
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

    private function source(array $s, string $key, string $list = 'sources'): float
    {
        foreach ($s[$list] as $r) {
            if ($r['key'] === $key) {
                return $r['amount'];
            }
        }

        return 0.0;
    }

    public function test_revenue_is_booked_when_sold_and_costs_when_incurred(): void
    {
        $s = StudyService::resultsStatement($this->study()['project']);

        $this->assertEqualsWithDelta(7200000, $this->row($s, 'unit_sales')[0], 0.01);
        $this->assertEqualsWithDelta(7200000, $this->row($s, 'unit_sales')[3], 0.01);
        $this->assertEqualsWithDelta(0, $this->row($s, 'unit_sales')[4], 0.01);
        $this->assertEqualsWithDelta(-10000000, $this->row($s, 'land')[0], 0.01);
        $this->assertEqualsWithDelta(28800000, $s['kpis']['revenue'], 0.01);
        $this->assertEqualsWithDelta(10000000, $s['kpis']['development_cost'], 0.01);
    }

    public function test_the_profit_and_the_margins(): void
    {
        $k = StudyService::resultsStatement($this->study()['project'])['kpis'];

        $this->assertEqualsWithDelta(18800000, $k['gross_profit'], 0.01);
        $this->assertEqualsWithDelta(0.6528, $k['gross_margin'], 0.0001);
        $this->assertEqualsWithDelta(18800000, $k['operating_profit'], 0.01);
        $this->assertEqualsWithDelta(0, $k['finance_cost'], 0.01);
        $this->assertEqualsWithDelta(18800000, $k['net_profit'], 0.01);
        $this->assertEqualsWithDelta(0.6528, $k['net_margin'], 0.0001);
        $this->assertEqualsWithDelta(10000000, $k['total_cost'], 0.01);
        $this->assertEqualsWithDelta(1.88, $k['profit_on_cost'], 0.0001);
    }

    public function test_the_return_to_the_owners(): void
    {
        $k = StudyService::resultsStatement($this->study()['project'])['kpis'];

        $this->assertEqualsWithDelta(8560000, $k['equity'], 0.01);
        $this->assertEqualsWithDelta(2.1963, $k['return_on_equity'], 0.0001);
        $this->assertEqualsWithDelta(3.1963, $k['equity_multiple'], 0.0001);
        $this->assertNotNull($k['equity_irr']);
        $this->assertEqualsWithDelta(8560000, $k['peak_need'], 0.01);
    }

    public function test_sources_and_uses_are_the_same_amount(): void
    {
        $s = StudyService::resultsStatement($this->study()['project']);

        $this->assertEqualsWithDelta(28800000, $this->source($s, 'customers'), 0.01);
        $this->assertEqualsWithDelta(8560000, $this->source($s, 'equity'), 0.01);
        $this->assertEqualsWithDelta(10000000, $this->source($s, 'land', 'uses'), 0.01);
        $this->assertEqualsWithDelta(27360000, $this->source($s, 'cash_left', 'uses'), 0.01);
        $this->assertEqualsWithDelta(37360000, $s['sources_total'], 0.01);
        $this->assertEqualsWithDelta(37360000, $s['uses_total'], 0.01);
        $this->assertEqualsWithDelta(0, $s['check_gap'], 0.01);
        $this->assertEqualsWithDelta(1.0, array_sum(array_column($s['sources'], 'share')), 0.001);
    }

    public function test_a_sales_commission_is_an_expense_and_a_cash_out_when_paid(): void
    {
        $study = $this->study(2);
        $s = StudyService::resultsStatement($study['project']);
        $cf = StudyService::cashFlow($study['project']);

        $this->assertEqualsWithDelta(-144000, $this->row($s, 'commission')[0], 0.01);
        $this->assertEqualsWithDelta(-576000, array_sum($this->row($s, 'commission')), 0.01);
        $this->assertEqualsWithDelta(18224000, $s['kpis']['net_profit'], 0.01);
        $this->assertEqualsWithDelta(0, $s['check_gap'], 0.01);

        $cash = collect($cf['rows'])->firstWhere('key', 'commission')['values'];
        $this->assertEqualsWithDelta(-144000, $cash[0], 0.01);
        $this->assertEqualsWithDelta(0, $cf['check_gap'], 0.01);
        $this->assertEqualsWithDelta(8560000 + 144000, $cf['kpis']['peak_need'], 0.01);
    }

    public function test_the_loan_interest_is_a_finance_cost_in_full(): void
    {
        $study = $this->study();
        $s = StudyService::resultsStatement($study['project'], [
            'equity_percent' => 40, 'loan_percent' => 60, 'cushion_percent' => 0, 'equity_month_offset' => 0,
            'loan_annual_rate' => 12, 'loan_term_months' => 12, 'loan_installment_interval' => 'monthly', 'loan_disbursement_month_offset' => 0,
            'loan_schedule_type' => 'normal', 'loan_grace_months' => 0, 'loan_step_interval' => 'annual', 'loan_payment_timing' => 'end',
        ]);

        $interest = -array_sum($this->row($s, 'loan_interest'));
        $this->assertGreaterThan(0, $interest);
        $this->assertEqualsWithDelta($interest, $s['kpis']['finance_cost'], 0.01);
        $this->assertEqualsWithDelta(18800000 - $interest, $s['kpis']['net_profit'], 0.05);
        $this->assertEqualsWithDelta(0, $s['check_gap'], 0.05);
    }

    public function test_the_page_opens_for_the_owner_only(): void
    {
        $s = $this->study();
        $stranger = $this->makeUser('company_admin', $this->makeCompany());

        $this->get("/projects/{$s['id']}/results-statement")->assertRedirect('/login');
        $this->actingAs($stranger)->get("/projects/{$s['id']}/results-statement")->assertNotFound();
        $this->actingAs($s['user'])->get("/projects/{$s['id']}/results-statement")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Projects/ResultsStatement/Edit')
                ->where('fundingSaved', true)
                ->has('statement.rows')
                ->has('statement.kpis.net_profit')
                ->has('statement.sources'));
    }

    // ── what-if: prices and construction cost changed by a % (nothing saved) ──

    private function whatIf(array $s, float $price, float $cost)
    {
        return $this->actingAs($s['user'])->postJson("/projects/{$s['id']}/results-statement/what-if", ['price_percent' => $price, 'cost_percent' => $cost]);
    }

    private function constructionPlan(array $s, float $lump): void
    {
        $activity = $this->insertRow('construction_activities', ['company_id' => $s['company']->id, 'name' => 'Structure']);
        $this->insertRow('construction_plans', [
            'project_id' => $s['id'], 'construction_activity_id' => $activity, 'activity_name' => 'Structure', 'scope' => 'phase',
            'cost_mode' => 'lump_sum', 'rate' => $lump, 'start_month' => 0, 'duration_months' => 10, 'curve' => 'even', 'down_percent' => 100,
            'balance_rows' => json_encode([]),
        ]);
    }

    public function test_what_if_prices_up_10_percent_raises_revenue_profit_and_lowers_the_equity_needed(): void
    {
        $s = $this->study();

        $r = $this->whatIf($s, 10, 0)->assertOk()->json();

        $this->assertEqualsWithDelta(31680000, $r['kpis']['revenue'], 0.01);
        $this->assertEqualsWithDelta(10000000, $r['kpis']['development_cost'], 0.01);
        $this->assertEqualsWithDelta(21680000, $r['kpis']['net_profit'], 0.01);
        $this->assertEqualsWithDelta(8416000, $r['kpis']['equity'], 0.01);   // 10,000,000 land less the 20% x 7,920,000 collected in month 0
        $this->assertEqualsWithDelta(0, $r['check_gap'], 0.05);
    }

    public function test_what_if_prices_down_lowers_the_profit(): void
    {
        $r = $this->whatIf($this->study(), -20, 0)->assertOk()->json();

        $this->assertEqualsWithDelta(23040000, $r['kpis']['revenue'], 0.01);
        $this->assertEqualsWithDelta(13040000, $r['kpis']['net_profit'], 0.01);
    }

    public function test_what_if_changes_nothing_that_is_saved(): void
    {
        $s = $this->study();

        $this->whatIf($s, 25, 40)->assertOk();

        $this->assertSame(1.0, WhatIf::price());
        $this->assertSame(1.0, WhatIf::cost());
        $this->assertEqualsWithDelta(28800000, StudyService::resultsStatement($s['project'])['kpis']['revenue'], 0.01);
        $this->actingAs($s['user'])->get("/projects/{$s['id']}/results-statement")->assertInertia(fn ($page) => $page->where('statement.kpis.revenue', 28800000));
    }

    public function test_what_if_construction_cost_changes_the_construction_line_only(): void
    {
        $s = $this->study();
        $this->constructionPlan($s, 2000000);

        $base = StudyService::resultsStatement($s['project']);
        $up = $this->whatIf($s, 0, 50)->assertOk()->json();

        $this->assertEqualsWithDelta(12000000, $base['kpis']['development_cost'], 0.01);
        $this->assertEqualsWithDelta(-2000000, array_sum($this->row($base, 'construction')), 0.01);
        $this->assertEqualsWithDelta(-3000000, array_sum($this->row($up, 'construction')), 0.01);
        $this->assertEqualsWithDelta(13000000, $up['kpis']['development_cost'], 0.01);
        $this->assertEqualsWithDelta(28800000, $up['kpis']['revenue'], 0.01);        // the prices did not move
        $this->assertEqualsWithDelta(-10000000, array_sum($this->row($up, 'land')), 0.01);   // the land did not move
        $this->assertEqualsWithDelta($base['kpis']['net_profit'] - 1000000, $up['kpis']['net_profit'], 0.01);
    }

    public function test_a_what_if_with_a_commission_moves_the_commission_with_the_price(): void
    {
        $s = $this->study(2);

        $r = $this->whatIf($s, 10, 0)->assertOk()->json();

        $this->assertEqualsWithDelta(-576000 * 1.10, array_sum($this->row($r, 'commission')), 0.01);
    }

    public function test_the_what_if_refuses_silly_numbers_and_strangers(): void
    {
        $s = $this->study();
        $stranger = $this->makeUser('company_admin', $this->makeCompany());

        $this->whatIf($s, 1000, 0)->assertStatus(422)->assertJsonValidationErrors(['price_percent']);
        $this->whatIf($s, 0, -100)->assertStatus(422)->assertJsonValidationErrors(['cost_percent']);
        $this->actingAs($stranger)->postJson("/projects/{$s['id']}/results-statement/what-if", ['price_percent' => 5, 'cost_percent' => 5])->assertNotFound();
    }

    public function test_the_what_if_needs_a_signed_in_user(): void
    {
        $s = $this->study();
        auth()->logout();

        $this->postJson("/projects/{$s['id']}/results-statement/what-if", ['price_percent' => 5, 'cost_percent' => 5])->assertUnauthorized();
    }
}
