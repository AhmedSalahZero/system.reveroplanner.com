<?php

namespace Tests\Feature\Golden;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Oracle\Months;
use Tests\Support\BuildsGoldenStudy;
use Tests\Support\ReadsStatements;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  Golden study G2 — 20 flats of 100 m² at 20,000 (2,000,000 each): 16 sold, 4 kept for rent.
//
//  36 months from 01/2026, tax 22.5%, cost of equity 20%, cap rate 9%. 4 flats (8,000,000) sold in each of
//  months 2-5: 20% at signing, 30% after 6 months, 50% at delivery after 12. Agent 2% = 160,000 a month.
//  Land 6,000,000 month 0. Permits 400,000 due in month 0, paid in month 1. Building 12,000,000 even over
//  months 3-12: 2,400,000 down in month 3, then 960,000 in months 4-13. Design 600,000 even over months 0-5.
//  Office 50,000 in months 0-23. Rent 4 × 15,000 = 60,000 a month for 24 months, 4 months after the building ends.
//
//    cost 19,000,000 ÷ 20 flats = 950,000 a flat: 15,200,000 for the sold ones, 3,800,000 for the rented ones
//    profit before tax = 32,000,000 + 1,440,000 − 15,200,000 − 1,200,000 − 640,000 = 16,400,000
//    2026: loss 1,240,000 (office 600,000 + agent 640,000)
//    2027: 32,000,000 − 15,200,000 − 600,000 + rent 480,000 = 16,680,000, less the loss 15,440,000 → tax 3,474,000
//    2028: rent 720,000 → 162,000.   2029: rent 240,000 → 54,000.   Each is paid the next April.
// ══════════════════════════════════════════════════════════════════
class SaleAndRentStudyTest extends TestCase
{
    use BuildsGoldenStudy, ReadsStatements, RefreshDatabase;

    private const RENT_START = 16;

    private const RENT_END = 39;

    private function study(float $costOfEquity = 20): int
    {
        $this->goldenAccount();
        $id = $this->saveStudy(['start_month' => '2026-01', 'duration_years' => 3, 'corporate_tax_rate' => 22.5]);
        $this->saveLand($id, 2000, 6000000);
        $this->saveProperty($id, [['Flat', 20, 100]]);
        $this->saveSetup($id, ['amount' => 400000, 'cash_month_offset' => 1]);
        $this->savePrice($id, 'Flat', 100, 20000);
        $plan = $this->saveInstallmentPlan([
            'signing_pct' => 20, 'signing_month' => 0,
            'installment_rows' => [['pct' => 30, 'count' => 1, 'start_month' => 6, 'interval' => 'monthly']],
            'has_delivery' => true, 'delivery_pct' => 50, 'delivery_start_month' => 12, 'delivery_count' => 1, 'delivery_interval' => 'monthly',
        ]);
        $flat = $this->unitKey($id, 'Flat');
        $this->saveSales($id, ['sales_start_after' => 2, 'sales_period_months' => 4, 'installment_plan_id' => $plan, 'agent_percent' => 2,
            'unit_rows' => [['key' => $flat, 'units_for_sale' => 16]]]);
        $this->saveConstruction($id, ['rate' => 12000000, 'start_month' => 3, 'duration_months' => 10]);
        $this->saveSoftCosts($id,
            ['category' => 'cost_of_service', 'amount_type' => 'lump_sum', 'amount' => 600000, 'duration_months' => 6],
            ['category' => 'general_expense', 'amount_type' => 'monthly', 'amount' => 50000, 'duration_months' => 24, 'applies_to' => 'sold'],
        );
        $this->saveRent($id, ['rent_start_after' => 4, 'unit_rows' => [['key' => $flat, 'units_for_rent' => 4, 'rent_per_unit' => 15000]]]);
        $this->saveFunding($id);
        $this->saveValuation($id, $costOfEquity, 9);

        return $id;
    }

    private function projectCash(): Months
    {
        $cash = Months::make();
        foreach ([2, 3, 4, 5] as $sale) {
            $cash->at($sale, 1600000)->at($sale + 6, 2400000)->at($sale + 12, 4000000)->at($sale, -160000);
        }

        return $cash->at(0, -6000000)->at(1, -400000)
            ->at(3, -2400000)->each(4, 13, -960000)
            ->each(0, 5, -100000)->each(0, 23, -50000)
            ->each(self::RENT_START, self::RENT_END, 60000)
            ->at(27, -3474000)->at(39, -162000)->at(51, -54000);
    }

    public function test_the_calculator_itself_gives_the_numbers_worked_out_by_hand(): void
    {
        $cash = $this->projectCash();
        $this->assertSame(7880000.0, $cash->peakNeed());
        $this->assertSame(7, $cash->peakMonth());
        $this->assertSame(8910000.0, $cash->total());
        $value = (clone $cash)->at(self::RENT_END, 8000000);
        $this->assertEqualsWithDelta(16910000, $value->npv(0), 0.01);
        $this->assertEqualsWithDelta(10652367.18, $value->npv(0.20), 0.01);
        $this->assertEqualsWithDelta(9563226.43, $value->npv(0.25), 0.01);
    }

    public function test_the_cash_flow_page(): void
    {
        $cf = $this->cashFlow($this->study());

        $this->assertMonths(Months::make()->each(self::RENT_START, self::RENT_END, 60000)->take(40), $this->row($cf, 'rent'), 'rent');
        $this->assertMonths(Months::make()->at(27, -3474000)->at(39, -162000)->at(51, -54000)->take(52), $this->row($cf, 'tax'), 'tax paid');
        $this->assertMonths($this->projectCash()->take(52), $this->row($cf, 'project_cash_flow'), 'project cash flow');
        $this->assertEqualsWithDelta(7880000, $cf['kpis']['peak_need'], 0.01);
        $this->assertSame(7, $cf['kpis']['peak_month']);
        $this->assertEqualsWithDelta(16790000, $cf['kpis']['closing_cash'], 0.01);
        $this->assertEqualsWithDelta($this->projectCash()->irr(), $cf['kpis']['project_irr'], 0.00001);
    }

    public function test_the_income_statement_and_the_rented_flats_kept_as_an_asset(): void
    {
        $id = $this->study();
        $is = $this->income($id);

        $this->assertMonths(Months::make()->each(14, 17, 8000000)->take(40), $this->row($is, 'unit_sales'), 'unit sales');
        $this->assertMonths(Months::make()->each(14, 17, -3800000)->take(40), $this->row($is, 'cost_of_sales'), 'cost of sales');
        $this->assertEqualsWithDelta(16400000, $is['kpis']['profit_before_tax'], 0.01);
        $this->assertEqualsWithDelta(12710000, $is['kpis']['net_profit'], 0.01);
        $this->assertEqualsWithDelta(3800000, $is['kpis']['kept_as_assets'], 0.01);

        $bs = $this->balanceSheet($id);
        $this->assertBalances($bs);
        $property = $this->row($bs, 'investment_property');
        $this->assertEqualsWithDelta(3800000, end($property), 0.02);
    }

    public function test_the_results_page(): void
    {
        $k = $this->results($this->study())['kpis'];

        $this->assertEqualsWithDelta(33440000, $k['revenue'], 0.01);
        $this->assertEqualsWithDelta(8910000, $k['net_profit'], 0.01);
        $owners = $this->projectCash()->ownersFlows(51);
        $this->assertEqualsWithDelta($owners->irr(), $k['equity_irr'], 0.00001);
    }

    public function test_the_valuation_adds_the_rented_flats_at_the_cap_rate(): void
    {
        $id = $this->study();
        $value = $this->projectCash()->at(self::RENT_END, 720000 / 0.09);

        foreach ([0, 20, 25] as $rate) {
            $this->saveValuation($id, $rate, 9);
            $v = $this->valuation($id);
            $this->assertEqualsWithDelta(8000000, $v['kpis']['terminal_value'], 0.01);
            $this->assertEqualsWithDelta($value->npv($rate / 100), $v['kpis']['npv'], 0.02, "npv at $rate%");
        }
        $this->assertEqualsWithDelta($value->irr(), $v['kpis']['equity_irr'], 0.00001);
    }
}
