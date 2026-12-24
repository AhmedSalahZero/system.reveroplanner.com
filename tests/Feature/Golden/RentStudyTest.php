<?php

namespace Tests\Feature\Golden;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Oracle\Months;
use Tests\Support\BuildsGoldenStudy;
use Tests\Support\ReadsStatements;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  Golden study G7 — a building kept for rent: 10 shops at 10,000 a month, running cost 10,000 a month, cap rate 9%.
//
//  Built in month 0 for 6,000,000; the rent starts in month 1 and is counted for 24 months.
//  Its value at the end = (12 × 100,000 − 12 × 10,000) ÷ 9% = 12,000,000, however the rent is collected.
// ══════════════════════════════════════════════════════════════════
class RentStudyTest extends TestCase
{
    use BuildsGoldenStudy, ReadsStatements, RefreshDatabase;

    /** @param list<array> $plans rent plans; each names its shops: 'shops' => count */
    private function study(array $plans, float $cost = 10000): int
    {
        $this->goldenAccount();
        $id = $this->saveStudy(['start_month' => '2026-01', 'duration_years' => 2, 'corporate_tax_rate' => 0, 'project_types' => ['commercial']]);
        $this->saveProperty($id, [['Shop', 10, 60]], 'commercial');
        $this->savePrice($id, 'Shop', 60, 30000, 'commercial');
        $shop = $this->unitKey($id, 'Shop');
        $this->saveSales($id, ['unit_rows' => [['key' => $shop, 'units_for_sale' => 0]]]);
        $this->saveConstruction($id, ['rate' => 6000000, 'duration_months' => 1, 'down_percent' => 100, 'balance_rows' => []]);
        if ($cost > 0) {
            $this->saveSoftCosts($id, ['category' => 'general_expense', 'amount_type' => 'monthly', 'amount' => $cost, 'start_month' => 1, 'duration_months' => 24, 'applies_to' => 'rented']);
        }
        foreach ($plans as $p) {
            $this->saveRent($id, array_diff_key($p, ['shops' => 1]) + [
                'name' => 'Rent plan ' . $p['shops'], 'rent_start_after' => 1,
                'unit_rows' => [['key' => $shop, 'units_for_rent' => $p['shops'], 'rent_per_unit' => 10000]],
            ]);
        }
        $this->saveFunding($id);
        $this->saveValuation($id, 20, 9);

        return $id;
    }

    public function test_the_value_with_the_rent_collected_every_month(): void
    {
        $id = $this->study([['shops' => 10]]);

        $this->assertMonths(Months::make()->each(1, 24, 100000)->take(25), $this->row($this->cashFlow($id), 'rent'), 'rent');
        $v = $this->valuation($id);
        $this->assertEqualsWithDelta(12000000, $v['kpis']['terminal_value'], 0.01);
        $cash = Months::make()->at(0, -6000000)->each(1, 24, 90000)->at(24, 12000000);
        $this->assertEqualsWithDelta($cash->npv(0.20), $v['kpis']['npv'], 0.02);
        $this->assertBalances($this->balanceSheet($id));
    }

    public function test_the_value_with_the_rent_collected_every_three_months(): void
    {
        $id = $this->study([['shops' => 10, 'collection' => 'quarterly']]);
        $cash = Months::make();
        foreach (range(1, 22, 3) as $m) {
            $cash->at($m, 300000);
        }
        $this->assertMonths($cash->take(25), $this->row($this->cashFlow($id), 'rent'), 'rent collected');
        $this->assertMonths(Months::make()->each(1, 24, 100000)->take(25), $this->row($this->income($id), 'rent'), 'rent earned');
        $this->assertBalances($this->balanceSheet($id));

        // (12 × 100,000 − 12 × 10,000) ÷ 9%, as with monthly rent
        $this->assertEqualsWithDelta(12000000, $this->valuation($id)['kpis']['terminal_value'], 0.01);
    }

    // 6 shops pay every month for 24 months and 4 pay every three months for 36. The running cost of 10,000 stops after month 24.
    // The first are worth (12 × 60,000 − 12 × 10,000 × 60%) ÷ 9% = 7,200,000 in month 24, the others 12 × 40,000 ÷ 9% in month 36.
    public function test_a_monthly_and_a_quarterly_plan_share_the_running_cost_by_their_rent(): void
    {
        $id = $this->study([['shops' => 6], ['shops' => 4, 'collection' => 'quarterly', 'rent_duration_months' => 36]]);

        $this->assertMonths(Months::make()->at(24, 7200000)->at(36, 480000 / 0.09)->take(37), $this->row($this->valuation($id), 'terminal_value'), 'value');
        $this->assertBalances($this->balanceSheet($id));
    }

    public function test_the_quarterly_value_without_running_costs(): void
    {
        // the control: without a cost the two ways of collecting give the same value
        $this->assertEqualsWithDelta(1200000 / 0.09, $this->valuation($this->study([['shops' => 10, 'collection' => 'quarterly']], 0))['kpis']['terminal_value'], 0.01);
    }

    public static function collections(): array
    {
        return ['monthly' => ['monthly'], 'quarterly' => ['quarterly']];
    }

    // 10 shops leased 2 a month over months 1-5, 10% more after every 12 months of a lease, a lease of 1 year,
    // 2 months of rent as a deposit: paid back when the lease ends and taken again at the new rent.
    #[DataProvider('collections')]
    public function test_shops_leased_one_after_the_other_with_a_yearly_rise_and_deposits(string $collection): void
    {
        $id = $this->study([['shops' => 10, 'leasing_period_months' => 5, 'rent_increase_percent' => 10, 'insurance_months' => 2, 'collection' => $collection]], 0);
        $last = 24;
        [$earned, $cash, $deposits] = [Months::make(), Months::make(), Months::make()];
        foreach (range(1, 5) as $leased) {
            for ($m = $leased; $m <= $last; $m++) {
                $rent = 20000 * ($m - $leased >= 12 ? 1.10 : 1);
                $earned->at($m, $rent);
                $cash->at($collection === 'monthly' ? $m : $m - ($m - $leased) % 3, $rent);
            }
            $deposits->at($leased, 40000)->at($leased + 12, 44000 - 40000);
        }
        $cf = $this->cashFlow($id);
        $this->assertMonths($cash->take(25), $this->row($cf, 'rent'), 'rent collected');
        $this->assertMonths($deposits->take(25), $this->row($cf, 'deposits'), 'deposits');
        $this->assertMonths($earned->take(25), $this->row($this->income($id), 'rent'), 'rent earned');
        $this->assertEqualsWithDelta(array_sum(array_slice($earned->take(25), 13)) / 0.09, $this->valuation($id)['kpis']['terminal_value'], 0.1);
        $bs = $this->balanceSheet($id);
        $this->assertBalances($bs);
        $this->assertEqualsWithDelta(5 * 44000, $this->row($bs, 'deposits_held')[24], 0.01);
    }

    // 6 shops on a plan of 24 months and 4 on one of 36: each is valued where its own rent ends.
    public function test_two_rent_plans_are_valued_where_each_ends(): void
    {
        $id = $this->study([['shops' => 6], ['shops' => 4, 'rent_duration_months' => 36]], 0);
        $value = Months::make()->at(24, 60000 * 12 / 0.09)->at(36, 40000 * 12 / 0.09);

        $this->assertMonths(Months::make()->each(1, 24, 60000)->each(1, 36, 40000)->take(37), $this->row($this->cashFlow($id), 'rent'), 'rent');
        $this->assertMonths($value->take(37), $this->row($this->valuation($id), 'terminal_value'), 'value');
    }

    // The building borrows half of what it costs over 60 months: what is still owed at the end is taken off the value.
    public function test_the_loan_still_owed_at_the_end_is_taken_off(): void
    {
        $id = $this->study([['shops' => 10]]);
        $this->saveFunding($id, ['loan_percent' => 50, 'loan_annual_rate' => 24, 'loan_term_months' => 60]);
        $f = new \Tests\Oracle\Funding(Months::make()->at(0, -6000000)->each(1, 24, 90000)->take(25), 0.5, 0.24, 60, '2026-01');

        $this->assertGreaterThan(1000000, $f->months['debt'][24]);
        $v = $this->valuation($id);
        $this->assertEqualsWithDelta(-$f->months['debt'][24], $this->row($v, 'debt_at_end')[24], 1);
        $fcfe = Months::make()->at(0, -6000000)->each(1, 24, 90000)->at(24, 12000000 - $f->months['debt'][24]);
        foreach ($f->months['draw'] as $m => $draw) {
            $fcfe->at($m, $draw - $f->months['principal'][$m] - $f->months['interest'][$m]);
        }
        $this->assertEqualsWithDelta($fcfe->npv(0.20), $v['kpis']['npv'], 2);
    }
}
