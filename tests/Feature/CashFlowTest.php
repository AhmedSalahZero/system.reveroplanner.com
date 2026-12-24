<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Services\StudyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  CashFlowTest — the Project Cash Flow statement.
//
//  The same study as FundingTest: 60 months from 01/2026, 24 flats sold for 28,800,000 (20% at the sale in
//  months 0-3, 80% six months later in months 6-9), a land of 10,000,000 paid in cash in month 0.
//  Funded by equity only (100%, no cushion): the equity is the peak need, 8,560,000, paid in month 0.
//
//    cash in 28,800,000, cash out 10,000,000, project cash flow 18,800,000
//    cash in the bank at the end 8,560,000 + 18,800,000 = 27,360,000
//    the owners put in 8,560,000 and take out 27,360,000: 3.1963 times
//    the money is back in month 6 (the running total of the project turns positive)
// ══════════════════════════════════════════════════════════════════
class CashFlowTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private function study(): array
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

        return ['user' => $user, 'project' => Project::findOrFail($id), 'id' => $id];
    }

    private function row(array $cf, string $key): array
    {
        foreach ($cf['rows'] as $r) {
            if ($r['key'] === $key) {
                return $r['values'];
            }
        }
        $this->fail("no row $key");
    }

    public function test_the_statement_adds_up_to_the_cash_in_the_bank(): void
    {
        $cf = StudyService::cashFlow($this->study()['project']);

        $this->assertEqualsWithDelta(28800000, $cf['kpis']['cash_in'], 0.01);
        $this->assertEqualsWithDelta(10000000, $cf['kpis']['cash_out'], 0.01);
        $this->assertEqualsWithDelta(18800000, $cf['kpis']['project_cash_flow'], 0.01);
        $this->assertEqualsWithDelta(27360000, $cf['kpis']['closing_cash'], 0.01);
        $this->assertEqualsWithDelta(0, $cf['check_gap'], 0.01);
        $this->assertEqualsWithDelta(27360000, array_sum($this->row($cf, 'net_cash_flow')), 0.01);
        $this->assertEqualsWithDelta(27360000, $this->row($cf, 'closing_cash')[59], 0.01);
    }

    public function test_each_month_follows_from_the_one_before(): void
    {
        $cf = StudyService::cashFlow($this->study()['project']);
        $net = $this->row($cf, 'net_cash_flow');
        $open = $this->row($cf, 'opening_cash');
        $close = $this->row($cf, 'closing_cash');

        for ($m = 0; $m < 60; $m++) {
            $this->assertEqualsWithDelta($open[$m] + $net[$m], $close[$m], 0.02, "month $m");
        }
        $this->assertEqualsWithDelta(0, $open[0], 0.01);
        $this->assertEqualsWithDelta(8560000 - 8560000, $close[0], 0.02);
    }

    public function test_the_first_month_is_the_land_less_the_first_collection(): void
    {
        $cf = StudyService::cashFlow($this->study()['project']);

        $this->assertEqualsWithDelta(1440000, $this->row($cf, 'collections')[0], 0.01);
        $this->assertEqualsWithDelta(-10000000, $this->row($cf, 'land')[0], 0.01);
        $this->assertEqualsWithDelta(-8560000, $this->row($cf, 'project_cash_flow')[0], 0.01);
        $this->assertEqualsWithDelta(8560000, $this->row($cf, 'equity_in')[0], 0.01);
    }

    public function test_return_and_payback(): void
    {
        $k = StudyService::cashFlow($this->study()['project'])['kpis'];

        $this->assertSame(6, $k['project_payback']);
        $this->assertNotNull($k['project_irr']);
        $this->assertGreaterThan(0, $k['project_irr']);
        $this->assertEqualsWithDelta(3.1963, $k['owners_multiple'], 0.0001);
        $this->assertEqualsWithDelta(18800000, $k['owners_profit'], 0.01);
        $this->assertEqualsWithDelta(8560000, $k['peak_need'], 0.01);
        $this->assertSame([], $k['short_months']);
    }

    public function test_the_page_opens_for_the_owner_only(): void
    {
        $s = $this->study();
        $stranger = $this->makeUser('company_admin', $this->makeCompany());

        $this->get("/projects/{$s['id']}/cash-flow")->assertRedirect('/login');
        $this->actingAs($stranger)->get("/projects/{$s['id']}/cash-flow")->assertNotFound();
        $this->actingAs($s['user'])->get("/projects/{$s['id']}/cash-flow")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Projects/CashFlow/Edit')
                ->where('fundingSaved', true)
                ->has('cashFlow.rows')
                ->has('cashFlow.kpis.project_irr'));
    }
}
