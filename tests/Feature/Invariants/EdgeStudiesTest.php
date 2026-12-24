<?php

namespace Tests\Feature\Invariants;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\BuildsGoldenStudy;
use Tests\Support\ChecksStudyRules;
use Tests\Support\ReadsStatements;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  Studies at the limits. The usual study: 10 flats of 100 m² at 10,000 = 10,000,000, land 1,000,000,
//  building 4,000,000, everything paid at once, no tax and no loan: a profit of 5,000,000.
// ══════════════════════════════════════════════════════════════════
class EdgeStudiesTest extends TestCase
{
    use BuildsGoldenStudy, ChecksStudyRules, ReadsStatements, RefreshDatabase;

    private const AT_ONCE = ['down_percent' => 0, 'balance_rows' => [['percent' => 100, 'days' => 0]]];

    private function study(array $info = [], array $sales = [], array $funding = [], array $building = []): int
    {
        $this->goldenAccount();
        $id = $this->saveStudy($info + ['start_month' => '2026-01', 'duration_years' => 2, 'corporate_tax_rate' => 0]);
        $this->saveLand($id, 1000, 1000000);
        $this->saveProperty($id, [['Flat', 10, 100]]);
        $this->savePrice($id, 'Flat', 100, 10000);
        $this->saveSales($id, $sales);
        $this->saveConstruction($id, $building + self::AT_ONCE + ['rate' => 4000000, 'duration_months' => 1]);
        $this->saveFunding($id, $funding);

        return $id;
    }

    private function total(array $statement, string $row): float
    {
        return array_sum($this->row($statement, $row));
    }

    public function test_nothing_is_sold(): void
    {
        $id = $this->study([], ['sell_through_percent' => 0]);
        $this->assertStudyHolds($id, 'nothing sold');

        [$cf, $rs, $income, $sheet] = [$this->cashFlow($id), $this->results($id), $this->income($id), $this->balanceSheet($id)];
        $this->assertSame(0.0, $this->total($cf, 'collections'));
        $this->assertEqualsWithDelta(5000000, $cf['kpis']['peak_need'], 0.01);
        $this->assertNull($cf['kpis']['project_irr']);
        $this->assertNull($cf['kpis']['project_payback']);
        $this->assertEqualsWithDelta(-5000000, $rs['kpis']['net_profit'], 0.01);
        $this->assertNull($rs['kpis']['net_margin']);
        // the flats are still there: no loss yet, their cost is what the project has
        $this->assertEqualsWithDelta(0, $income['kpis']['net_profit'], 0.01);
        $this->assertEqualsWithDelta(5000000, $sheet['kpis']['inventory'], 0.01);
    }

    // 10 flats at 10,000 a month for 24 months = 2,400,000. One year's rent, 1,200,000, at a 10% cap rate = 12,000,000.
    public function test_everything_is_rented(): void
    {
        $this->goldenAccount();
        $id = $this->saveStudy(['start_month' => '2026-01', 'duration_years' => 2, 'corporate_tax_rate' => 0]);
        $this->saveLand($id, 1000, 1000000);
        $this->saveProperty($id, [['Flat', 10, 100]]);
        $this->savePrice($id, 'Flat', 100, 10000);
        $flat = $this->unitKey($id, 'Flat');
        $this->saveSales($id, ['unit_rows' => [['key' => $flat, 'units_for_sale' => 0]]]);
        $this->saveRent($id, ['unit_rows' => [['key' => $flat, 'units_for_rent' => 10, 'rent_per_unit' => 10000]]]);
        $this->saveConstruction($id, self::AT_ONCE + ['rate' => 4000000, 'duration_months' => 1]);
        $this->saveFunding($id);
        $this->saveValuation($id, 0, 10);
        $this->assertStudyHolds($id, 'all rented');

        $this->assertEqualsWithDelta(2400000, $this->total($this->cashFlow($id), 'rent'), 0.01);
        $this->assertEqualsWithDelta(2400000, $this->income($id)['kpis']['net_profit'], 0.01);
        $property = $this->row($this->balanceSheet($id), 'investment_property');
        $this->assertEqualsWithDelta(5000000, end($property), 0.01);
        $value = $this->valuation($id)['kpis'];
        $this->assertEqualsWithDelta(12000000, $value['terminal_value'], 0.01);
        $this->assertEqualsWithDelta(12000000 + 2400000 - 5000000, $value['npv'], 0.01);
    }

    public function test_a_study_of_one_month(): void
    {
        $id = $this->study(['duration_years' => 0.1]);
        $this->assertStudyHolds($id, 'one month');

        $cf = $this->cashFlow($id);
        $this->assertSame(1, $cf['months']);
        $this->assertSame([5000000.0], $this->row($cf, 'closing_cash'));
        $this->assertEqualsWithDelta(5000000, $this->income($id)['kpis']['net_profit'], 0.01);
        $this->assertEqualsWithDelta(5000000, $this->results($id)['kpis']['net_profit'], 0.01);
    }

    // 50 years is the longest calculation, and the longest study the page accepts.
    public function test_the_longest_study(): void
    {
        $id = $this->study(['duration_years' => 50], ['sales_start_after' => 598, 'sales_period_months' => 2], [], ['start_month' => 590]);
        $this->assertDatabaseHas('projects', ['id' => $id, 'duration_months' => 600]);
        $this->assertStudyHolds($id, '600 months');

        $cf = $this->cashFlow($id);
        $this->assertEqualsWithDelta(5000000, $this->row($cf, 'collections')[598], 0.01);
        $this->assertEqualsWithDelta(5000000, $this->row($cf, 'collections')[599], 0.01);
        $this->assertEqualsWithDelta(10000000, $cf['kpis']['closing_cash'], 0.01);        // the 5,000,000 of the owners and the profit
        $this->assertEqualsWithDelta(0, $this->results($id)['kpis']['collected_after_limit'], 0.01);
    }

    // 2 of the 10 flats are never sold: 1,000,000 of cost must stay in the balance sheet to the last month.
    public function test_unsold_flats_in_the_longest_study(): void
    {
        $id = $this->study(['duration_years' => 50], ['sell_through_percent' => 80]);
        $inventory = $this->row($this->balanceSheet($id), 'inventory');
        $this->assertCount(600, $inventory);
        $this->assertEqualsWithDelta(1000000, end($inventory), 0.01);
    }

    // Starts in 11/2026 and sells one flat in each of the first 10 months: 2 flats in 2026 and 8 in 2027, 500,000 profit each.
    // 20% tax: 200,000 paid in 04/2027 (month 5) and 800,000 in 04/2028 (month 17).
    public function test_a_study_that_starts_in_november(): void
    {
        $id = $this->study(['start_month' => '2026-11', 'corporate_tax_rate' => 20], ['sales_period_months' => 10]);
        $this->assertStudyHolds($id, 'starts in November');

        $tax = array_filter($this->row($this->cashFlow($id), 'tax'), fn ($v) => abs($v) > 0.004);
        $this->assertEqualsWithDelta([5 => -200000.0, 17 => -800000.0], $tax, 0.01);
    }

    // February 2028 has 29 days. The land, 900,000, is a loan of 3 equal parts at 36% a year = 0.1% a day:
    // 31 × 900 + 29 × 600 + 31 × 300 = 27,900 + 17,400 + 9,300.
    #[TestWith(['2027-01', 16800])]
    #[TestWith(['2028-01', 17400])]
    public function test_february_of_a_leap_year(string $start, float $february): void
    {
        $id = $this->study(['start_month' => $start]);
        $this->saveLand($id, 1000, 900000, ['payment_mode' => 'loan', 'cash_month_offset' => null, 'loan_down_payment_percent' => 0, 'loan_annual_rate' => 36,
            'loan_term_months' => 3, 'loan_installment_interval' => 'monthly', 'loan_disbursement_month_offset' => 0, 'loan_schedule_type' => 'variable',
            'loan_grace_months' => 0, 'loan_step_pct' => 0, 'loan_step_interval' => 'annual', 'loan_payment_timing' => 'end', 'loan_rate_changes' => []]);
        $this->assertStudyHolds($id, $start);

        $this->assertMonths([0, -27900, -$february, -9300], $this->row($this->cashFlow($id), 'land_loan_interest'), 'interest');
    }

    // The sales start in month 6, so the 5,000,000 of month 0 must be paid by the owners or by the bank.
    // With a 100% loan the owners still pay what the bank asks for before the first sale (the funding rule of the scope document).
    public function test_no_loan_and_only_a_loan(): void
    {
        $sales = ['sales_start_after' => 6, 'sales_period_months' => 6];
        $id = $this->study([], $sales, ['loan_percent' => 0, 'loan_annual_rate' => 24]);
        $this->assertStudyHolds($id, 'no loan');
        $cf = $this->cashFlow($id);
        $this->assertEqualsWithDelta(5000000, $this->total($cf, 'equity_in'), 0.01);
        $this->assertSame(0.0, abs($this->total($cf, 'loan_draw')) + abs($this->total($cf, 'loan_interest')));

        $id = $this->study([], $sales, ['loan_percent' => 100, 'loan_annual_rate' => 24, 'loan_term_months' => 12]);
        $this->assertStudyHolds($id, 'only a loan');
        $cf = $this->cashFlow($id);
        $this->assertEqualsWithDelta(5000000, $this->total($cf, 'loan_draw'), 0.05);
        $this->assertEqualsWithDelta(-5000000, $this->total($cf, 'loan_principal'), 0.05);
        $before = fn (string $row) => -array_sum(array_slice($this->row($cf, $row), 0, 6));
        $equity = $this->total($cf, 'equity_in');
        $this->assertGreaterThan(1000000, $equity);
        $this->assertEqualsWithDelta($before('loan_principal') + $before('loan_interest'), $equity, 0.05);
        $this->assertEqualsWithDelta($equity + 5000000 + $this->total($cf, 'loan_interest'), $cf['kpis']['closing_cash'], 0.05);
    }

    // Three equal phases that share the permits, the design and the roads 33.33 / 33.33 / 33.34: nothing is lost or counted twice.
    public function test_shares_that_do_not_divide_evenly(): void
    {
        $this->goldenAccount();
        $id = $this->saveStudy(['setup_type' => 'compound', 'start_month' => '2026-01', 'duration_years' => 2, 'corporate_tax_rate' => 0]);
        $phases = $sales = $lands = $building = [];
        foreach ([1, 2, 3] as $n) {
            $phases[] = $phase = $this->savePhase($id, "Phase $n", 1000);
            $this->savePhaseProperty($id, $phase, [["Flat $n", 10, 100]]);
            $this->savePrice($id, "Flat $n", 100, 10000);
            $sales[$phase] = [['sales_period_months' => 3]];
            $lands[] = ['key' => "phase-$phase", 'total_land_cost' => 1000000, 'land_purchase_month_offset' => 0, 'payment_mode' => 'cash', 'cash_month_offset' => 0];
            $building[] = self::AT_ONCE + ['compound_land_id' => $phase, 'rate' => 4000000, 'duration_months' => 1];
        }
        $this->submit('put', 'projects.land-cost.update', [$id], ['pay_cash' => true, 'pay_units' => false, 'pay_sales' => false, 'lands' => $lands]);
        $split = [33.33, 33.33, 33.34];
        $this->saveSetup($id, ['amount' => 1000000.01, 'phase_shares' => array_map(fn ($p, $s) => ['id' => $p, 'share' => $s], $phases, $split)]);
        $this->savePhaseSales($id, $sales);
        $this->saveConstruction($id, ...$building, ...[self::AT_ONCE + ['kind' => 'service', 'service_name' => 'Roads', 'scope' => 'project', 'allocation_base' => 'manual',
            'manual_split' => array_combine($phases, $split), 'rate' => 700000, 'duration_months' => 3]]);
        $this->saveSoftCosts($id, ['category' => 'cost_of_service', 'scope' => 'project', 'allocation_base' => 'manual', 'manual_split' => array_combine($phases, $split),
            'amount_type' => 'lump_sum', 'amount' => 100000, 'duration_months' => 7]);
        $this->saveFunding($id);
        $this->assertStudyHolds($id, 'thirds');

        $rs = $this->results($id);
        // every month of every phase is rounded to the cent: at most half a cent × 3 phases × the months of the cost
        $cents = fn (int $months) => 3 * $months * 0.005 + 0.001;
        $this->assertEqualsWithDelta(-1000000.01, $this->total($rs, 'setup'), $cents(1));
        $this->assertEqualsWithDelta(-12700000, $this->total($rs, 'construction'), $cents(4));
        $this->assertEqualsWithDelta(-100000, $this->total($rs, 'soft_cost'), $cents(7));
        $this->assertEqualsWithDelta(30000000 - 3000000 - 1000000.01 - 12700000 - 100000, $rs['kpis']['net_profit'], $cents(12));
        $this->assertEqualsWithDelta($rs['kpis']['net_profit'], $this->income($id)['kpis']['net_profit'], $cents(12));
    }
}
