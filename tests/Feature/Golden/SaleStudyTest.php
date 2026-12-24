<?php

namespace Tests\Feature\Golden;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Golden\Support\SaleStudy;
use Tests\Oracle\Months;
use Tests\Support\BuildsGoldenStudy;
use Tests\Support\ReadsStatements;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  Golden study G1 — a small building, sold only, paid by the owners.
//
//  24 months from 01/2027. 10 flats of 100 m² at 10,000 = 1,000,000 each, one sold every month 0-9.
//  Each buyer pays 100,000 at signing, 100,000 after 3, 6, 9 and 12 months, 500,000 at delivery after 12.
//  Land 1,200,000 and permits 100,000 in month 0. Building 4,000,000 even over months 0-9: 800,000 down
//  in month 0, then 320,000 in months 1-10. Office 10,000 a month (24 months). Agent 2% = 20,000 a sale.
//
//    profit = 10,000,000 − 1,200,000 − 100,000 − 4,000,000 − 240,000 − 200,000 = 4,260,000
//    tax 20% = 852,000. All delivery is in 2028, so it is paid in April 2029 = month 27.
// ══════════════════════════════════════════════════════════════════
class SaleStudyTest extends TestCase
{
    use BuildsGoldenStudy, ReadsStatements, RefreshDatabase, SaleStudy;

    public function test_the_calculator_itself_gives_the_numbers_worked_out_by_hand(): void
    {
        $cash = $this->projectCash();
        $this->assertSame(4260000.0, $cash->total());
        $this->assertSame(3130000.0, $cash->peakNeed());
        $this->assertSame(8, $cash->peakMonth());
        $this->assertEqualsWithDelta(1.02868, $cash->irr(), 0.000005);
        $this->assertEqualsWithDelta(0.92340, $this->projectCash(852000)->irr(), 0.000005);
    }

    public function test_the_cash_flow_page_month_by_month(): void
    {
        $cf = $this->cashFlow($this->saleStudy(0));

        $this->assertMonths($this->collections()->take(24), $this->row($cf, 'collections'), 'collections');
        $this->assertMonths(Months::make()->at(0, -800000)->each(1, 10, -320000)->take(24), $this->row($cf, 'construction'), 'construction');
        $this->assertMonths(Months::make()->each(0, 9, -20000)->take(24), $this->row($cf, 'commission'), 'commission');
        $this->assertMonths($this->projectCash()->take(24), $this->row($cf, 'project_cash_flow'), 'project cash flow');

        $this->assertMonths(Months::make()->at(0, 2030000)->each(1, 2, 250000)->each(3, 5, 150000)->each(6, 8, 50000)->take(24),
            $this->row($cf, 'equity_in'), 'paid in by the owners');
        $this->assertEqualsWithDelta(3130000, $cf['kpis']['peak_need'], 0.01);
        $this->assertSame(8, $cf['kpis']['peak_month']);
        $bank = $this->row($cf, 'closing_cash');
        foreach ([8 => 0, 9 => 50000, 11 => 310000, 12 => 1200000, 23 => 7390000] as $m => $expected) {
            $this->assertEqualsWithDelta($expected, $bank[$m], 0.01, "cash in the bank, month $m");
        }
        $this->assertEqualsWithDelta($this->projectCash()->irr(), $cf['kpis']['project_irr'], 0.00001);
    }

    public function test_the_income_statement_recognises_each_flat_at_delivery(): void
    {
        $is = $this->income($this->saleStudy(0));

        // cost of a flat = (1,200,000 + 100,000 + 4,000,000) ÷ 10 = 530,000
        $this->assertMonths(Months::make()->each(12, 21, 1000000)->take(24), $this->row($is, 'revenue'), 'revenue');
        $this->assertMonths(Months::make()->each(12, 21, -530000)->take(24), $this->row($is, 'cost_of_sales'), 'cost of sales');
        $this->assertEqualsWithDelta(4260000, $is['kpis']['net_profit'], 0.01);
    }

    public function test_the_balance_sheet_before_the_first_delivery(): void
    {
        $bs = $this->balanceSheet($this->saleStudy(0));

        $this->assertBalances($bs);
        $expected = [
            'cash' => 310000, 'inventory' => 5300000, 'receivables' => 0, 'prepaid_costs' => 0,
            'customer_advances' => 2800000, 'unpaid_costs' => 0,
            'paid_in' => 3130000, 'kept_profit' => -(12 * 10000 + 200000),
        ];
        foreach ($expected as $key => $value) {
            $this->assertEqualsWithDelta($value, $this->row($bs, $key)[11], 0.02, "$key, month 11");
        }
    }

    public function test_the_results_page(): void
    {
        $k = $this->results($this->saleStudy(0))['kpis'];

        $this->assertEqualsWithDelta(10000000, $k['revenue'], 0.01);
        $this->assertEqualsWithDelta(5300000, $k['development_cost'], 0.01);
        $this->assertEqualsWithDelta(4260000, $k['net_profit'], 0.01);
        // the owners pay each month's shortfall (3,130,000 in months 0-8) and take 7,390,000 in month 23
        $owners = $this->projectCash()->ownersFlows(23);
        $this->assertEqualsWithDelta($owners->irr(), $k['equity_irr'], 0.00001);
        $this->assertEqualsWithDelta(0.6004, $k['equity_irr'], 0.0001);
    }

    public function test_the_tax_is_paid_the_next_april(): void
    {
        $id = $this->saleStudy(20);
        $cf = $this->cashFlow($id);

        $this->assertMonths(Months::make()->at(27, -852000)->take(28), $this->row($cf, 'tax'), 'tax paid');
        $this->assertEqualsWithDelta(6538000, $cf['kpis']['closing_cash'], 0.01);
        $this->assertEqualsWithDelta($this->projectCash(852000)->irr(), $cf['kpis']['project_irr'], 0.00001);
        $this->assertEqualsWithDelta(3408000, $this->income($id)['kpis']['net_profit'], 0.01);
        $owners = $this->projectCash(852000)->ownersFlows(27);
        $this->assertEqualsWithDelta($owners->irr(), $this->results($id)['kpis']['equity_irr'], 0.00001);
        $this->assertBalances($this->balanceSheet($id));
    }

    public function test_the_valuation_page(): void
    {
        $v = $this->valuation($this->saleStudy(20));

        $cash = $this->projectCash(852000);
        $this->assertMonths($cash->take(28), $this->row($v, 'fcfe'), 'cash to the owners');
        $this->assertEqualsWithDelta($cash->npv(0.20), $v['kpis']['npv'], 0.02);
        $this->assertEqualsWithDelta($cash->irr(), $v['kpis']['equity_irr'], 0.00001);
    }
}
