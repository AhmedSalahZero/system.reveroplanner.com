<?php

namespace Tests\Feature\Golden;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsGoldenStudy;
use Tests\Support\ReadsStatements;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  Single numbers that were suspected while reading the code, each settled by a small example.
// ══════════════════════════════════════════════════════════════════
class CalculatorNumbersTest extends TestCase
{
    use BuildsGoldenStudy, ReadsStatements, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->goldenAccount();
    }

    private function loan(string $type, float $stepPercent): array
    {
        return $this->postJson(route('loan-engine.calculate'), [
            'principal' => 10000000, 'annual_rate' => 25, 'term_months' => 120, 'installment_interval' => 'monthly', 'disbursement_date' => '2026-01-01',
            'grace_months' => 0, 'payment_timing' => 'end', 'schedule_type' => $type, 'step_pct' => $stepPercent, 'step_interval' => 'annual', 'day_count' => 'actual_360',
        ])->assertOk()->json('data');
    }

    // 10,000,000 over 10 years at 25%. With installments 5% bigger every year the first ones (200,805) are smaller than the
    // interest (215,278), so the debt grows for 22 months before it falls. What is repaid in the end is what was borrowed.
    public function test_the_loan_calculator_total_of_the_principal(): void
    {
        $level = $this->loan('normal', 0);
        $this->assertEqualsWithDelta(10000000, $level['summary']['total_principal_paid'], 1);

        $loan = $this->loan('step_up', 5);
        $this->assertCount(22, array_filter($loan['schedule'], fn ($r) => $r['principal'] < 0));
        $this->assertEqualsWithDelta(10000000, $loan['summary']['total_principal_paid'], 1);
        $this->assertEqualsWithDelta($loan['summary']['total_installments'], $loan['summary']['total_principal_paid'] + $loan['summary']['total_interest'], 1);
    }

    // 100 sold every month, collected after 60 days, over 4 months: only the first two are collected inside the plan.
    public function test_the_expense_planner_with_late_collections(): void
    {
        $calculate = fn (string $terms) => $this->postJson(route('expense-planner.calculate'), [
            'months' => 4, 'start_month' => '2026-01', 'monthly_revenue' => [100, 100, 100, 100], 'collection_terms' => ['preset' => $terms],
            'rows' => [['label' => 'Fees', 'type' => 'percentage_collection', 'rate' => 10]],
        ])->assertOk()->json('data');

        $cash = $calculate('cash');
        $this->assertEquals([100, 100, 100, 100], $cash['monthly_collection']);
        $this->assertEquals([0, 40], [$cash['collected_after'], $cash['annual_total']]);

        // the other 200 come after the plan: on their own line, and the 10% is charged on the 200 collected inside it
        $late = $calculate('net60');
        $this->assertEquals([0, 0, 100, 100], $late['monthly_collection']);
        $this->assertEquals([200, 20], [$late['collected_after'], $late['annual_total']]);
    }

    /** The dates of the forecast of a series with 5 points, 100 to 140. */
    private function forecastDates(string $frequency, array $dates): array
    {
        $series = $this->insertRow('statistica_series', ['company_id' => \App\Models\Company::query()->max('id'), 'name' => 'Cement', 'frequency' => $frequency]);
        foreach ($dates as $i => $date) {
            $this->insertRow('statistica_entries', ['series_id' => $series, 'entry_date' => $date, 'value' => 100 + 10 * $i]);
        }
        $forecast = $this->get(route('statistica.show', $series))->assertOk()->viewData('page')['props']['forecast'];
        $this->assertEqualsWithDelta(150, $forecast[0]['value'], 0.01);     // the control: the value itself is right

        return array_column($forecast, 'date');
    }

    public function test_the_dates_of_a_monthly_forecast(): void
    {
        $this->assertSame(['2026-04-01', '2026-05-01', '2026-06-01', '2026-07-01', '2026-08-01', '2026-09-01'],
            $this->forecastDates('monthly', ['2025-11-01', '2025-12-01', '2026-01-01', '2026-02-01', '2026-03-01']));
        // month ends: February is short, March is back on the 31st
        $this->assertSame(['2026-02-28', '2026-03-31', '2026-04-30', '2026-05-31', '2026-06-30', '2026-07-31'],
            $this->forecastDates('monthly', ['2025-09-30', '2025-10-31', '2025-11-30', '2025-12-31', '2026-01-31']));
        $this->assertSame(['2026-04-01', '2026-07-01', '2026-10-01', '2027-01-01'],
            $this->forecastDates('quarterly', ['2025-01-01', '2025-04-01', '2025-07-01', '2025-10-01', '2026-01-01']));
    }

    // Half of 3 flats: the money is that of 1.5 flats. (The Sales Plan page counts them as 2: a question, see the plan.)
    public function test_half_of_three_flats(): void
    {
        $id = $this->saveStudy(['start_month' => '2026-01', 'duration_years' => 1, 'corporate_tax_rate' => 0]);
        $building = $this->saveProperty($id, [['Flat', 3, 100]]);
        $this->savePrice($id, 'Flat', 100, 10000);
        $this->saveSales($id, ['pricing_mode' => 'property', 'property_rows' => [['building_id' => $building, 'sale_percent' => 50, 'price_per_sqm' => 10000]]]);

        $this->assertEqualsWithDelta(1500000, $this->row($this->cashFlow($id), 'collections')[0], 0.01);
    }

    // Quick Study: 30% down, then 70% 60 days after the work. (The page asks for no days next to the down payment.)
    public function test_how_the_contractor_is_paid_in_a_quick_study(): void
    {
        $plan = $this->saveInstallmentPlan(['signing_pct' => 100, 'signing_month' => 0, 'installment_rows' => []]);
        $this->submit('post', 'quick-studies.store', [], ['name' => 'Quick']);
        $p = Project::query()->latest('id')->first();
        $q = json_decode(json_encode($this->get(route('quick-studies.edit', $p))->viewData('page')['props']['inputs']), true);
        foreach ($q['uses'] as $k => $u) {
            $q['uses'][$k]['plan_id'] = $plan;
            $q['uses'][$k]['area'] = $k === 'res' ? 1000 : 0;
            $q['uses'][$k]['cons'] = ['built' => 1000, 'rate' => 1000, 'cont' => 0, 'infl' => 0, 'start' => 1, 'months' => 1, 'pay' => [['p' => 30, 'days' => 0], ['p' => 70, 'days' => 60]]] + $u['cons'];
        }
        $this->submit('put', 'quick-studies.update', [$p], ['inputs' => $q]);
        $rows = json_decode(json_encode($this->get(route('quick-studies.results', [$p, 'view' => 'monthly']))->viewData('page')['props']['tables']['cash_flow']['rows']), true);

        $this->assertMonths([0, -300000, 0, -700000], array_map('floatval', collect($rows)->firstWhere('key', 'construction')['values']), 'paid to the contractor');
    }

    // 12 flats sold over the 12 months from month 595 of a 50-year study: 7 of the 12 months are after month 599.
    public function test_money_after_month_600(): void
    {
        $id = $this->saveStudy(['start_month' => '2026-01', 'duration_years' => 50, 'corporate_tax_rate' => 0]);
        $this->saveProperty($id, [['Flat', 12, 100]]);
        $this->savePrice($id, 'Flat', 100, 10000);
        $this->saveSales($id, ['sales_start_after' => 580, 'sales_period_months' => 12]);
        $this->assertEqualsWithDelta(12000000, array_sum($this->row($this->cashFlow($id), 'collections')), 0.1);     // the control
        $this->assertEqualsWithDelta(0, $this->results($id)['kpis']['collected_after_limit'], 0.001);

        $this->saveSales($id, ['id' => \App\Models\SalesPlan::query()->max('id'), 'sales_start_after' => 595, 'sales_period_months' => 12]);
        $this->assertEqualsWithDelta(5000000, array_sum($this->row($this->cashFlow($id), 'collections')), 0.1);
        // the calculation stops at month 600; the page says how much of the customers' money is left out
        $this->assertEqualsWithDelta(7000000, $this->results($id)['kpis']['collected_after_limit'], 0.1);
    }

    // A 40-year study: one flat of 1,000,000 sold in month 470, half paid then and half 140 months later, in month 610.
    public function test_a_payment_after_month_600_of_a_shorter_study(): void
    {
        foreach ([[140, 500000], [100, 0]] as [$later, $missing]) {
            $plan = $this->saveInstallmentPlan(['signing_pct' => 50, 'signing_month' => 0, 'installment_rows' => [['pct' => 50, 'count' => 1, 'start_month' => $later, 'interval' => 'monthly']]]);
            $id = $this->saveStudy(['start_month' => '2026-01', 'duration_years' => 40, 'corporate_tax_rate' => 0]);
            $this->saveProperty($id, [['Flat', 1, 100]]);
            $this->savePrice($id, 'Flat', 100, 10000);
            $this->saveSales($id, ['sales_start_after' => 470, 'unit_rows' => [['key' => $this->unitKey($id, 'Flat'), 'units_for_sale' => 1, 'installment_plan_id' => $plan]]]);

            $this->assertEqualsWithDelta(1000000 - $missing, array_sum($this->row($this->cashFlow($id), 'collections')), 0.1);
            $this->assertEqualsWithDelta($missing, $this->results($id)['kpis']['collected_after_limit'], 0.1);
        }
    }

    // 10 shops at 10,000 a month for 600 months: from month 36 the last 36 months are after month 600 = 3,600,000; from month 200
    // the last 200 are = 20,000,000.
    public function test_rent_after_month_600(): void
    {
        $id = $this->saveStudy(['start_month' => '2026-01', 'duration_years' => 50, 'corporate_tax_rate' => 0, 'project_types' => ['commercial']]);
        $this->saveProperty($id, [['Shop', 10, 60]], 'commercial');
        $this->savePrice($id, 'Shop', 60, 30000, 'commercial');
        $shop = $this->unitKey($id, 'Shop');
        $this->saveSales($id, ['unit_rows' => [['key' => $shop, 'units_for_sale' => 0]]]);
        $rent = [];
        foreach ([0 => 0, 36 => 3600000, 200 => 20000000] as $from => $missing) {
            $this->saveRent($id, $rent + ['rent_start_after' => $from, 'rent_duration_months' => 600, 'unit_rows' => [['key' => $shop, 'units_for_rent' => 10, 'rent_per_unit' => 10000]]]);
            $rent = ['id' => \App\Models\RentPlan::query()->max('id')];
            $k = $this->results($id)['kpis'];
            $this->assertEqualsWithDelta(60000000 - $missing, $k['rent'], 0.5, "from month $from");
            $this->assertEqualsWithDelta($missing, $k['collected_after_limit'], 0.5, "from month $from");
        }
    }
}
