<?php

namespace Tests\Feature\SameNumber;

use App\Models\Company;
use App\Models\CompoundLand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Oracle\Loan;
use Tests\Support\BuildsGoldenStudy;
use Tests\Support\ReadsStatements;
use Tests\Support\ReportsKnownIssues;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  The calculators outside a study, and a few single numbers, each against an amount worked out by hand or by the
//  separate loan calculator (tests/Oracle). The working is written next to each number.
// ══════════════════════════════════════════════════════════════════
class CalculatorsTest extends TestCase
{
    use BuildsGoldenStudy, ReadsStatements, RefreshDatabase, ReportsKnownIssues;

    protected function setUp(): void
    {
        parent::setUp();
        $this->goldenAccount();
    }

    // ── Loan Calculator ──

    public function test_the_loan_summary_is_the_sum_of_its_rows_and_what_the_bank_would_say(): void
    {
        $every = ['monthly' => 1, 'quarterly' => 3, 'semi_annual' => 6];
        foreach (['normal', 'variable', 'step_up', 'step_down', 'grace_no_cap', 'grace_cap', 'step_up_grace'] as $type) {
            foreach ($every as $interval => $months) {
                $r = $this->postJson(route('loan-engine.calculate'), [
                    'principal' => 5000000, 'annual_rate' => 24, 'term_months' => 36, 'installment_interval' => $interval, 'disbursement_date' => '2026-01-01',
                    'grace_months' => str_contains($type, 'grace') ? 6 : 0, 'payment_timing' => 'end', 'schedule_type' => $type,
                    'step_pct' => str_starts_with($type, 'step') ? 10 : 0, 'step_interval' => 'annual',
                ])->assertOk()->json('data');
                $bank = new Loan(5000000, 0.24, 36, '2026-01', 0, ['type' => $type, 'every' => $months, 'grace' => 6, 'step' => 0.10]);
                $sum = fn (string $column) => array_sum(array_column($r['schedule'], $column));
                $s = $r['summary'];
                $name = "$type $interval";

                $this->assertEqualsWithDelta($bank->interestEarned->total(), $s['total_interest'], 1, "$name: interest");
                $this->assertEqualsWithDelta(5000000 + $bank->interestEarned->total(), $s['total_installments'], 1, "$name: paid in all");
                $this->assertEqualsWithDelta($sum('installment'), $s['total_installments'], 0.01, "$name: the rows, paid");
                $this->assertEqualsWithDelta($sum('principal'), $s['total_principal_paid'], 0.01, "$name: the rows, principal");
                $this->assertEqualsWithDelta(0, end($r['schedule'])['closing_balance'], 0.01, "$name: left owed");
            }
        }
    }

    // ── Price Test ──

    /** @param list<array{0: string, 1: int, 2: float}> $rows type, month, amount */
    private function assertPriceTest(int $plan, float $cash, float $rate, float $price, float $uplift, array $rows): void
    {
        $r = $this->postJson(route('price-test.calculate'), ['plan_id' => $plan, 'cash_price' => $cash, 'annual_rate' => $rate])->assertOk()->json();
        $this->assertEqualsWithDelta([$price, $uplift], [$r['pricing']['recommended_price'], $r['pricing']['uplift_pct']], 0.005);
        $this->assertSame(array_map(fn ($x) => [$x[0], $x[1]], $rows), array_map(fn ($x) => [$x['due_type'], $x['month']], $r['rows']));
        $this->assertEqualsWithDelta(array_column($rows, 2), array_column($r['rows'], 'amount'), 0.005);
        $this->assertEqualsWithDelta($price, array_sum(array_column($r['rows'], 'amount')), 0.10, 'the payments add up to the price');
    }

    public function test_the_price_test(): void
    {
        // 10% now and 90% after a year at 12%: 1,000,000 ÷ (0.10 + 0.90 ÷ 1.12) = 1,106,719.37
        $plan = $this->saveInstallmentPlan(['signing_pct' => 10, 'signing_month' => 0, 'installment_rows' => [['pct' => 90, 'count' => 1, 'start_month' => 12, 'interval' => 'monthly']]]);
        $this->assertPriceTest($plan, 1000000, 12, 1106719.37, 10.67, [['signing', 0, 110671.94], ['installment', 12, 996047.43]]);
        // no interest: the price is the cash price
        $this->assertPriceTest($plan, 1000000, 0, 1000000, 0, [['signing', 0, 100000], ['installment', 12, 900000]]);

        // 10% now, 5% after a month, 12 × 5% every 3 months from month 3, 20% on delivery in month 24, 5% maintenance in month 24, at 18%:
        // each payment ÷ 1.18^(month ÷ 12), added up = 0.7920568; 8,500,000 ÷ 0.7920568 = 10,731,553.39
        $plan = $this->saveInstallmentPlan([
            'signing_pct' => 10, 'signing_month' => 0, 'reservation_pct' => 5, 'reservation_month' => 1,
            'installment_rows' => [['pct' => 5, 'count' => 12, 'start_month' => 3, 'interval' => 'quarterly']],
            'has_delivery' => true, 'delivery_pct' => 20, 'delivery_count' => 1, 'delivery_start_month' => 24, 'delivery_interval' => 'monthly',
            'has_maintenance' => true, 'maintenance_pct' => 5, 'maintenance_count' => 1, 'maintenance_start_month' => 24, 'maintenance_interval' => 'monthly',
        ]);
        $r = $this->postJson(route('price-test.calculate'), ['plan_id' => $plan, 'cash_price' => 8500000, 'annual_rate' => 18])->assertOk()->json();
        $this->assertEqualsWithDelta(10731553.39, $r['pricing']['recommended_price'], 0.005);
        $months = [];
        foreach ($r['rows'] as $row) {
            $months[$row['month']] = round(($months[$row['month']] ?? 0) + $row['amount'], 2);
        }
        $this->assertSame([0, 1, 3, 6, 9, 12, 15, 18, 21, 24, 27, 30, 33, 36], array_keys($months));
        $this->assertEqualsWithDelta([1073155.34, 536577.67, 536577.67, 3219466.02], [$months[0], $months[1], $months[36], $months[24]], 0.02);
    }

    // ── Installment Calculator ──

    public function test_the_installment_calculator(): void
    {
        $rows = $this->postJson(route('installment-calculator.calculate'), [
            'signing_amount' => 250000, 'signing_date' => '2026-11', 'reservation_amount' => 50000, 'reservation_date' => '2026-10',
            'installment_rows' => [
                ['amount' => 75000, 'count' => 4, 'start_date' => '2026-12', 'interval' => 'quarterly'],
                ['amount' => 20000, 'count' => 3, 'start_date' => '2027-12', 'interval' => 'monthly'],
                ['amount' => 99000, 'count' => 0, 'start_date' => '2027-12', 'interval' => 'monthly'],
            ],
            'has_annual' => true, 'annual_start_date' => '2027-06', 'annual_amount' => 100000, 'annual_count' => 2,
            'has_delivery' => true, 'delivery_start_date' => '2028-08', 'delivery_amount' => 300000, 'delivery_count' => 2, 'delivery_interval' => 'semi_annually',
            'has_maintenance' => false, 'maintenance_start_date' => '2028-08', 'maintenance_amount' => 80000, 'maintenance_count' => 1,
        ])->assertOk()->json('rows');

        $this->assertSame([
            ['signing', '2026-11-01', 250000], ['reservation', '2026-10-01', 50000],
            ['installment', '2026-12-01', 75000], ['installment', '2027-03-01', 75000], ['installment', '2027-06-01', 75000], ['installment', '2027-09-01', 75000],
            ['installment', '2027-12-01', 20000], ['installment', '2028-01-01', 20000], ['installment', '2028-02-01', 20000],
            ['annual', '2027-06-01', 100000], ['annual', '2028-06-01', 100000],
            ['delivery', '2028-08-01', 300000], ['delivery', '2029-02-01', 300000],
        ], array_map(fn ($r) => [$r['due_type'], $r['due_date'], (int) $r['amount']], $rows));
    }

    // ── Expense Planner ──

    private function plan(array $data): array
    {
        return $this->postJson(route('expense-planner.calculate'), $data)->assertOk()->json('data');
    }

    public function test_when_the_expense_planner_collects(): void
    {
        $revenue = [100000, 200000, 300000, 400000, 500000, 600000, 700000];
        $collected = function (array $terms) use ($revenue) {
            $r = $this->plan(['months' => 7, 'start_month' => '2026-10', 'monthly_revenue' => $revenue, 'collection_terms' => $terms]);

            return [$r['monthly_collection'], $r['collected_after']];
        };
        foreach ([
            'net30' => [[0, 100000, 200000, 300000, 400000, 500000, 600000], 700000],
            'net90' => [[0, 0, 0, 100000, 200000, 300000, 400000], 1800000],
            // the money of a period comes on its first month: Oct-Dec in October, Jan-Mar in January, April alone
            'quarterly' => [[600000, 0, 0, 1500000, 0, 0, 700000], 0],
            'semi_annual' => [[2100000, 0, 0, 0, 0, 0, 700000], 0],
            'annual' => [[2800000, 0, 0, 0, 0, 0, 0], 0],
        ] as $preset => [$months, $after]) {
            [$got, $gotAfter] = $collected(['preset' => $preset]);
            $this->assertEquals($months, $got, $preset);
            $this->assertEquals($after, $gotAfter, $preset);
        }
        // 40% a month before, the rest in the month; the first month has no month before it
        $this->assertEquals([[180000, 240000, 340000, 440000, 540000, 640000, 420000], 0], $collected(['preset' => 'advance', 'advance_pct' => 40]));
        // 50% at once, 30% after 60 days, 20% after 90: the last three months leave 0.2 × 500,000 + 0.5 × 600,000 + 0.5 × 700,000
        $this->assertEquals([[50000, 100000, 180000, 280000, 380000, 480000, 580000], 750000],
            $collected(['preset' => 'custom', 'tranches' => [['pct' => 50, 'days' => 0], ['pct' => 30, 'days' => 60], ['pct' => 20, 'days' => 90]]]));
    }

    public function test_the_lines_of_the_expense_planner(): void
    {
        $r = $this->plan([
            'months' => 14, 'start_month' => '2026-11', 'monthly_revenue' => array_fill(0, 14, 1000000), 'collection_terms' => ['preset' => 'net30'],
            'rows' => [
                ['label' => 'Commission', 'type' => 'percentage_revenue', 'rate' => 2.5],
                ['label' => 'Collection fees', 'type' => 'percentage_collection', 'rate' => 1],
                ['label' => 'Rent', 'type' => 'fixed_recurring', 'amount' => 60000, 'frequency' => 'quarterly', 'start_month' => '2026-12', 'annual_increase_pct' => 10],
                ['label' => 'Old contract', 'type' => 'fixed_recurring', 'amount' => 10000, 'frequency' => 'monthly', 'start_month' => '2026-01', 'end_month' => '2027-02', 'annual_increase_pct' => 20],
                ['label' => 'Launch', 'type' => 'one_time', 'amount' => 240000, 'amortization_months' => 4, 'start_month' => '2027-01'],
                ['label' => 'Sales team', 'type' => 'per_employee', 'amount' => 12000, 'headcount' => 5, 'annual_increase_pct' => 10],
                ['label' => 'Brochures', 'type' => 'cost_per_unit', 'amount' => 35, 'quantity' => 400, 'start_month' => '2027-10', 'end_month' => '2027-11'],
            ],
        ]);
        $expected = [
            array_fill(0, 14, 25000),
            [0, ...array_fill(0, 13, 10000)],
            [0, 60000, 0, 0, 60000, 0, 0, 60000, 0, 0, 60000, 0, 0, 66000],             // Dec, Mar, Jun, Sep, then Dec a year later +10%
            [10000, 10000, 12000, 12000, ...array_fill(0, 10, 0)],                      // its second year starts in January
            [0, 0, 60000, 60000, 60000, 60000, ...array_fill(0, 8, 0)],
            [...array_fill(0, 12, 60000), 66000, 66000],
            [...array_fill(0, 11, 0), 14000, 14000, 0],
        ];
        foreach ($expected as $i => $months) {
            $this->assertEqualsWithDelta($months, $r['lines'][$i]['monthly'], 0.005, $r['lines'][$i]['label']);
            $this->assertEqualsWithDelta(array_sum($months), $r['lines'][$i]['annual'], 0.005, $r['lines'][$i]['label']);
        }
        $this->assertEqualsWithDelta(array_map(fn (...$column) => array_sum($column), ...$expected), $r['grand_total'], 0.005);
        // 350,000 + 130,000 + 306,000 + 44,000 + 240,000 + 852,000 + 28,000
        $this->assertEqualsWithDelta(1950000, $r['annual_total'], 0.005);
        $this->assertSame(['Nov 2026', 'Dec 2027'], [$r['month_labels'][0], $r['month_labels'][13]]);
    }

    public function test_a_one_time_expense_spread_over_months_keeps_its_amount(): void
    {
        $annual = fn (float $amount, int $months) => $this->plan(['months' => 12, 'start_month' => '2026-01',
            'rows' => [['label' => 'Launch', 'type' => 'one_time', 'amount' => $amount, 'amortization_months' => $months]]])['annual_total'];
        $this->assertEqualsWithDelta(120000, $annual(120000, 3), 0.001);        // the control: it divides exactly
        $this->assertEqualsWithDelta(100000, $annual(100000, 3), 0.001);
        $this->assertEqualsWithDelta(250000, $annual(250000, 7), 0.001);
    }

    // ── Price cards ──

    public function test_a_price_card(): void
    {
        $id = $this->saveStudy(['corporate_tax_rate' => 22.5]);
        $this->saveProperty($id, [['Flat', 10, 120]]);
        $card = function (array $data) use ($id) {
            \App\Models\PriceCard::query()->delete();
            $this->savePrice($id, 'Flat', 120, 0, 'residential', $data + ['construction_cost_per_sqm' => 20000, 'marketing_percent' => 2, 'sales_percent' => 3, 'admin_percent' => 1]);

            return $this->page('projects.price-cards.edit', $id, 'priceCard', ['priceCard' => \App\Models\PriceCard::query()->max('id')]);
        };
        // 20,000 + 400 + 600 + 200 = 21,200; + 30% = 27,560; a unique unit + 10% = 30,316; the market at 30,000 is 8.85% above
        $plus = $card(['pricing_method' => 'cost_plus', 'markup_percent' => 30, 'unique_rate_percent' => 10, 'market_price_per_sqm' => 30000]);
        $this->assertEqualsWithDelta([27560, 30316, 8.85], [$plus['standard_price_per_sqm'], $plus['unique_price_per_sqm'], $plus['variance_percent']], 0.005);
        // 20% after a 22.5% tax is 25.8065% before it: 20,000 ÷ (1 − 6% − 25.8065%) = 29,328.31
        $margin = $card(['pricing_method' => 'margin_on_price', 'margin_percent' => 20, 'tax_adjust_margin' => true]);
        $this->assertEqualsWithDelta(29328.31, $margin['standard_price_per_sqm'], 0.005);
    }

    // ── Statistica ──

    private function series(string $name, array $values, string $from = '2026-01-01', ?array $dates = null): int
    {
        $id = $this->insertRow('statistica_series', ['company_id' => Company::query()->max('id'), 'name' => $name, 'frequency' => 'monthly', 'is_active' => 1]);
        foreach ($values as $i => $value) {
            $this->insertRow('statistica_entries', ['series_id' => $id, 'entry_date' => $dates[$i] ?? date('Y-m-d', strtotime("$from +$i month")), 'value' => $value]);
        }

        return $id;
    }

    private const USD = [48.2, 49.05, 48.7, 50.1, 50.9, 50.35, 51.6, 52.4];

    private const CEMENT = [2900, 3010, 2985, 3120, 3190, 3175, 3260, 3345];

    // Worked out with Python: level = 0.3 × value + 0.7 × (level + trend), trend = 0.1 × (change of level) + 0.9 × trend, starting from
    // the average step of the first 3; the range is 1.96 × the spread of the values × √(2h ÷ 8 + 0.1).
    public function test_the_forecast_of_a_series(): void
    {
        $forecast = $this->get(route('statistica.show', $this->series('USD', self::USD)))->assertOk()->viewData('page')['props']['forecast'];
        $this->assertSame(['2026-09-01', '2026-10-01', '2026-11-01', '2026-12-01', '2027-01-01', '2027-02-01'], array_column($forecast, 'date'));
        foreach (['value' => [52.8775, 53.4839, 54.0902, 54.6966, 55.3029, 55.9093], 'lower' => [51.2959, 51.413, 51.6254, 51.8927, 52.1967, 52.5276],
            'upper' => [54.4591, 55.5547, 56.555, 57.5005, 58.4092, 59.2909]] as $key => $values) {
            $this->assertEqualsWithDelta($values, array_column($forecast, $key), 0.0002, $key);
        }
    }

    // Least squares and the same forecast, worked out with numpy.
    public function test_the_forecast_with_an_influencing_series(): void
    {
        $r = $this->get(route('statistica.multivariate', ['target' => $this->series('Cement', self::CEMENT), 'predictors' => $this->series('USD', self::USD)]))
            ->assertOk()->viewData('page')['props']['result'];
        $this->assertEqualsWithDelta(102.00302343, $r['coefficients'][0]['coefficient'], 0.001);
        $this->assertEqualsWithDelta(0.9876454, $r['r_squared'], 0.0001);
        $this->assertEqualsWithDelta([3423.71, 3492.14, 3560.57, 3629.0, 3697.43, 3765.86], array_column($r['target']['forecast'], 'baseline'), 0.01);
        $this->assertEqualsWithDelta([3472.42, 3602.70, 3732.98, 3863.25, 3993.53, 4123.81], array_column($r['target']['forecast'], 'value'), 0.01);
    }

    public function test_the_changes_of_a_series(): void
    {
        // 14 months from 100, up 10 a month: the last change is 220 → 230 = 4.55%; a year before it was 110 = 109.09%
        $id = $this->series('Steel', array_map(fn ($i) => 100 + 10 * $i, range(0, 13)));
        $list = collect($this->get(route('statistica.index'))->assertOk()->viewData('page')['props']['series'])->firstWhere('id', $id);
        $this->assertEqualsWithDelta([230, 10, 4.55], [$list['latest_value'], $list['change'], $list['change_pct']], 0.001);

        $growth = $this->get(route('statistica.show', $id))->viewData('page')['props']['growth'];
        $this->assertCount(13, $growth['pop']);
        $this->assertEqualsWithDelta([10, 4.55], [end($growth['pop'])['change'], end($growth['pop'])['pct']], 0.001);
        $this->assertSame(['2027-01-01', '2027-02-01'], array_column($growth['yoy'], 'date'));
        $this->assertEqualsWithDelta([120, 109.09], array_column($growth['yoy'], 'pct'), 0.001);
    }

    // Values dated on the last day of each month, 26 months from January 2027. February 2028 has 29 days.
    public function test_year_on_year_of_the_last_day_of_february(): void
    {
        $dates = array_map(fn ($i) => date('Y-m-t', strtotime("2027-01-01 +$i month")), range(0, 25));
        $yoy = $this->get(route('statistica.show', $this->series('Steel', range(100, 125), dates: $dates)))->viewData('page')['props']['growth']['yoy'];
        $this->assertContains('2028-01-31', array_column($yoy, 'date'));        // the control: the other months are there
        $this->knownIssue('N32', 14, 12, count($yoy), '28 February and 29 February are not matched, so that month has no year-on-year change', 0.1);
    }

    // ── Valuation and land ──

    // Land of 1,000,000 in month 0 and 12 flats of 100,000, one sold for cash every month: −900,000, then 100,000 a month.
    // Without interest the money is back in month 9. At 20% a year month 9 still misses 65,196 and month 10 is 20,708 above.
    public function test_the_discounted_payback(): void
    {
        $id = $this->saveStudy(['start_month' => '2026-01', 'duration_years' => 2, 'corporate_tax_rate' => 0]);
        $this->saveLand($id, 1000, 1000000);
        $this->saveProperty($id, [['Flat', 12, 100]]);
        $this->savePrice($id, 'Flat', 100, 1000);
        $this->saveSales($id, ['sales_start_after' => 0, 'sales_period_months' => 12]);
        $this->saveFunding($id);
        foreach ([0 => 9, 20 => 10] as $rate => $month) {
            $this->saveValuation($id, $rate, 9);
            $v = $this->valuation($id);
            $this->assertMonths([-900000, 100000, 100000], array_slice($this->row($v, 'fcfe'), 0, 3), 'owners');
            $this->assertSame($month, $v['kpis']['discounted_payback'], "at $rate%");
        }
    }

    /** One land for the whole project, shared between phases. @return array{0: float, 1: float, 2: list<float>} land paid in the Cash Flow, area of the phases, cost of each */
    private function sharedLand(float $cost, float $area, array $shares): array
    {
        $id = $this->saveStudy(['start_month' => '2026-01', 'duration_years' => 2, 'setup_type' => 'compound']);
        $this->submit('put', 'projects.compound-lands.mode', [$id], ['land_mode' => 'whole']);
        foreach ($shares as $i => $share) {
            $this->submit('post', 'projects.compound-lands.store', [$id], ['name' => "Phase $i"]);
        }
        $this->submit('put', 'projects.compound-lands.whole', [$id], ['land_area_sqm' => $area]);
        $phases = CompoundLand::query()->where('project_id', $id)->orderBy('id')->pluck('id');
        $this->submit('put', 'projects.compound-lands.split', [$id], ['shares' => array_map(fn ($i) => ['id' => $phases[$i], 'share' => $shares[$i]], array_keys($shares))]);
        $this->submit('put', 'projects.land-cost.update', [$id], ['pay_cash' => true, 'pay_units' => false, 'pay_sales' => false, 'lands' => [[
            'key' => 'project', 'total_land_cost' => $cost, 'land_purchase_month_offset' => 0, 'payment_mode' => 'cash', 'cash_month_offset' => 0]]]);
        $saved = CompoundLand::query()->where('project_id', $id)->orderBy('id')->get();

        return [-array_sum($this->row($this->cashFlow($id), 'land')), (float) $saved->sum('land_area_sqm'), $saved->map(fn ($p) => (float) $p->total_land_cost)->all()];
    }

    public function test_one_land_shared_between_phases(): void
    {
        [$paid, $area, $each] = $this->sharedLand(100000000, 10000, [40, 35, 25]);
        $this->assertEqualsWithDelta([100000000, 10000], [$paid, $area], 0.001);
        $this->assertEqualsWithDelta([40000000, 35000000, 25000000], $each, 0.005);
    }

    // Three equal phases, typed as 33.333% each. The page says the whole land is shared (99.999% is shown as 100%).
    public function test_one_land_shared_between_three_equal_phases_keeps_its_cost(): void
    {
        [$paid, , $each] = $this->sharedLand(100000000, 10000, [33.333, 33.333, 33.333]);
        $this->assertEqualsWithDelta(100000000, $paid, 0.005);
        $this->assertEqualsWithDelta([33333000, 33333000, 33334000], $each, 0.005);        // the last phase takes what is left
    }

    // 40% + 35% + 25% of 9,999.99 m²: rounded one by one the parts would be 10,000.
    public function test_one_land_shared_between_phases_keeps_its_area(): void
    {
        [, $area] = $this->sharedLand(100000000, 9999.99, [40, 35, 25]);
        $this->assertEqualsWithDelta(9999.99, $area, 0.001);
    }
}
