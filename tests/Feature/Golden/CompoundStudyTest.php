<?php

namespace Tests\Feature\Golden;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Oracle\Funding;
use Tests\Oracle\Months;
use Tests\Support\BuildsGoldenStudy;
use Tests\Support\ReadsStatements;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  Golden study G5 — a compound of two phases; the landowner takes money, flats and a % of the sales.
//
//  24 months from 01/2026, no tax.
//    phase A  10 flats of 100 m² at 10,000 and 10 studios of 50 m² at 16,000. The landowner gets 2 flats:
//             8 flats + 10 studios are left = 8,000,000 + 8,000,000. Sold in cash, 4,000,000 in each of months 2-5.
//             Land 3,000,000 month 0. Building 3,000,000 over months 0-4.
//    phase B  10 flats of 100 m² at 12,000 = 12,000,000, 4,000,000 in each of months 8-10.
//             Land 2,000,000 month 6. Building 2,000,000 over months 6-11.
//    both     roads 1,000,000 over months 0-4, half each. Permits 300,000 month 0: 60% A, 40% B.
//             The landowner's part of the sales: 10% of everything + 5% more of phase B.
//
//  Cost A = 3,000,000 + 3,000,000 + 500,000 + 180,000 = 6,680,000. Cost B = 2,000,000 + 2,000,000 + 500,000 + 120,000 = 4,620,000.
//  A is delivered when its building ends (month 4): three months of sales, 12,000,000, then 4,000,000 in month 5.
//  B is delivered in month 11: 12,000,000.
//  Profit = 28,000,000 − 11,300,000 − the landowner's 1,600,000 + 1,800,000 = 13,300,000.
// ══════════════════════════════════════════════════════════════════
class CompoundStudyTest extends TestCase
{
    use BuildsGoldenStudy, ReadsStatements, RefreshDatabase;

    private function study(array $funding = []): int
    {
        $this->goldenAccount();
        $id = $this->saveStudy(['setup_type' => 'compound', 'start_month' => '2026-01', 'duration_years' => 2, 'corporate_tax_rate' => 0]);
        $a = $this->savePhase($id, 'Phase A', 2000);
        $b = $this->savePhase($id, 'Phase B', 1000);
        $towerA = $this->savePhaseProperty($id, $a, [['Flat', 10, 100], ['Studio', 10, 50]]);
        $this->savePhaseProperty($id, $b, [['Large flat', 10, 100]]);

        $cash = ['payment_mode' => 'cash', 'cash_month_offset' => 0];
        $this->submit('put', 'projects.land-cost.update', [$id], [
            'pay_cash' => true, 'pay_units' => true, 'pay_sales' => true,
            'lands' => [
                ['key' => "phase-$a", 'total_land_cost' => 3000000, 'land_purchase_month_offset' => 0] + $cash,
                ['key' => "phase-$b", 'total_land_cost' => 2000000, 'land_purchase_month_offset' => 6] + $cash,
            ],
            'swaps' => [['building_id' => $towerA, 'unit_name' => 'Flat', 'floor_type_id' => $this->lists['floor'], 'project_type' => 'residential', 'saleable_area_sqm' => 100, 'units' => 2]],
            'shares' => [['phase_id' => null, 'percent' => 10], ['phase_id' => $b, 'percent' => 5]],
        ]);
        $this->saveSetup($id, ['amount' => 300000, 'phase_shares' => [['id' => $a, 'share' => 60], ['id' => $b, 'share' => 40]]]);
        $this->savePrice($id, 'Flat', 100, 10000);
        $this->savePrice($id, 'Studio', 50, 16000);
        $this->savePrice($id, 'Large flat', 100, 12000);
        $this->savePhaseSales($id, [
            $a => [['sales_start_after' => 2, 'sales_period_months' => 4]],
            $b => [['sales_start_after' => 8, 'sales_period_months' => 3]],
        ]);
        $paidAtOnce = ['down_percent' => 0, 'balance_rows' => [['percent' => 100, 'days' => 0]]];
        $this->saveConstruction($id,
            $paidAtOnce + ['compound_land_id' => $a, 'rate' => 3000000, 'duration_months' => 5],
            $paidAtOnce + ['compound_land_id' => $b, 'rate' => 2000000, 'start_month' => 6, 'duration_months' => 6],
            $paidAtOnce + ['kind' => 'service', 'service_name' => 'Roads', 'scope' => 'project', 'allocation_base' => 'equal', 'rate' => 1000000, 'duration_months' => 5],
        );
        $this->saveFunding($id, $funding);

        return $id;
    }

    private function projectCash(): Months
    {
        return Months::make()->at(0, -3000000)->at(6, -2000000)->at(0, -300000)
            ->each(0, 4, -600000)->each(6, 11, -2000000 / 6)->each(0, 4, -200000)
            ->each(2, 5, 4000000 * 0.90)->each(8, 10, 4000000 * 0.85);
    }

    public function test_the_cash_of_the_two_phases_together(): void
    {
        $cf = $this->cashFlow($this->study());

        $this->assertMonths(Months::make()->each(2, 5, 4000000)->each(8, 10, 4000000)->take(24), $this->row($cf, 'collections'), 'collections');
        $this->assertMonths(Months::make()->each(2, 5, -400000)->each(8, 10, -600000)->take(24), $this->row($cf, 'land_share'), 'the landowner\'s part of the sales');
        $this->assertMonths($this->projectCash()->take(24), $this->row($cf, 'project_cash_flow'), 'project cash flow', 0.05);
        // months 0-1 cost 4,900,000 before the first sale; the owners pay it and it stays in the bank with the profit
        $this->assertEqualsWithDelta(4900000, $cf['kpis']['peak_need'], 0.05);
        $this->assertEqualsWithDelta(13300000 + 4900000, $cf['kpis']['closing_cash'], 0.1);
    }

    public function test_each_phase_carries_its_own_cost_and_is_delivered_when_its_own_building_ends(): void
    {
        $id = $this->study();
        $is = $this->income($id);

        $this->assertMonths(Months::make()->at(4, 12000000)->at(5, 4000000)->at(11, 12000000)->take(24), $this->row($is, 'unit_sales'), 'unit sales');
        $this->assertMonths(Months::make()->at(4, -5010000)->at(5, -1670000)->at(11, -4620000)->take(24), $this->row($is, 'cost_of_sales'), 'cost of sales', 0.1);
        $this->assertMonths(Months::make()->at(4, -1200000)->at(5, -400000)->at(11, -1800000)->take(24), $this->row($is, 'land_share'), 'the landowner\'s part');
        $this->assertEqualsWithDelta(13300000, $is['kpis']['net_profit'], 0.1);
        $this->assertEqualsWithDelta(13300000, $this->results($id)['kpis']['net_profit'], 0.1);
        $this->assertBalances($this->balanceSheet($id), 0.1);
    }

    // Phase A ends in month 4 and B in month 11, so their shares of the interest stop joining the cost at different months.
    public function test_the_interest_is_shared_by_the_cost_of_the_phases(): void
    {
        $id = $this->study(['loan_percent' => 50, 'loan_annual_rate' => 24, 'loan_term_months' => 12]);
        $interest = (new Funding($this->projectCash()->take(24), 0.5, 0.24, 12, '2026-01'))->months['interest'];
        $a = 6680000 / 11300000;
        $inCost = $a * array_sum(array_slice($interest, 0, 5)) + (1 - $a) * array_sum(array_slice($interest, 0, 12));

        $is = $this->income($id);
        $this->assertGreaterThan(1000, $inCost);
        $this->assertEqualsWithDelta($inCost, $is['kpis']['interest_capitalised'], 0.5);
        $this->assertEqualsWithDelta(13300000 - array_sum($interest), $is['kpis']['net_profit'], 0.5);
        $this->assertBalances($this->balanceSheet($id), 0.2);
        $this->assertBalances($this->balanceSheet($id, 'expense'), 0.2);
    }
}
