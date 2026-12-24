<?php

namespace Tests\Feature\Golden;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Golden\Support\SaleStudy;
use Tests\Oracle\Funding;
use Tests\Oracle\Months;
use Tests\Support\BuildsGoldenStudy;
use Tests\Support\ReadsStatements;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  Golden study G4 — the study of G1 (need 3,130,000 before any loan), part of it borrowed at 24%.
//
//  The loan is a % of the need; the owners pay first, then the bank. The interest and the first
//  installments fall due while money is still short, so the owners pay more than "the rest":
//  how much more is found by the separate calculator, by trying.
// ══════════════════════════════════════════════════════════════════
class DevelopmentLoanTest extends TestCase
{
    use BuildsGoldenStudy, ReadsStatements, RefreshDatabase, SaleStudy;

    public static function terms(): array
    {
        return [
            'half borrowed, 12 months' => [50, 12, 0, 0],
            'half borrowed, 12 months, 10% kept in the bank' => [50, 12, 10, 0],
            'most of it borrowed, 24 months' => [80, 24, 5, 0],
            'the bank pays from month 6 only' => [80, 24, 0, 6],
        ];
    }

    #[DataProvider('terms')]
    public function test_who_pays_what_and_when(int $percent, int $term, int $cushion, int $from): void
    {
        $id = $this->saleStudy(0, ['loan_percent' => $percent, 'cushion_percent' => $cushion, 'loan_annual_rate' => 24, 'loan_term_months' => $term, 'loan_disbursement_month_offset' => $from]);
        $cf = $this->cashFlow($id);
        $n = $cf['months'];
        $f = new Funding($this->projectCash()->take($n), $percent / 100, 0.24, $term, '2027-01', $cushion / 100, $from);
        $minus = fn (array $row) => array_map(fn ($v) => -$v, $row);

        $this->assertEqualsWithDelta(3130000 * $percent / 100, $f->loan, 0.01);
        $this->assertEqualsWithDelta($f->loan, $cf['funding']['loan'], 0.01);
        $this->assertEqualsWithDelta($f->equity, $cf['funding']['equity'], 0.05, 'the owners\' money');
        $this->assertEqualsWithDelta($f->cushion, $cf['funding']['cushion'], 0.01);

        $this->assertMonths($f->months['paid_in'], $this->row($cf, 'equity_in'), 'paid in by the owners', 0.05);
        $this->assertMonths($f->months['draw'], $this->row($cf, 'loan_draw'), 'drawn from the bank', 0.05);
        $this->assertMonths($f->months['principal'], $minus($this->row($cf, 'loan_principal')), 'principal repaid', 0.05);
        $this->assertMonths($f->months['interest'], $minus($this->row($cf, 'loan_interest')), 'interest paid', 0.05);
        $this->assertMonths($f->months['bank'], $this->row($cf, 'closing_cash'), 'cash in the bank', 0.2);
        $this->assertMonths($f->months['debt'], $this->row($cf, 'debt'), 'debt', 0.2);
        $this->assertGreaterThanOrEqual($f->cushion - 0.05, min($this->row($cf, 'closing_cash')));
        $this->assertBalances($this->balanceSheet($id));
    }

    // Interest until the building ends (month 9) is part of the cost of the flats, later it is an expense.
    // The interest a month earns is dated in the month after, as in the loan schedule.
    public function test_interest_in_the_cost_of_the_flats_and_the_tax_on_what_is_left(): void
    {
        $id = $this->saleStudy(20, ['loan_percent' => 50, 'loan_annual_rate' => 24, 'loan_term_months' => 12]);
        $cash = $this->projectCash()->take(28);
        $f = new Funding($cash, 0.5, 0.24, 12, '2027-01');
        $interest = $f->months['interest'];
        $inCost = array_sum(array_slice($interest, 0, 10));
        $first = 120000 + 200000 + array_sum(array_slice($interest, 10, 2));       // the loss of 2027
        $second = 10000000 - 5300000 - $inCost - 120000 - array_sum(array_slice($interest, 12, 12));
        $tax = 0.20 * ($second - $first);

        $is = $this->income($id);
        $this->assertEqualsWithDelta($inCost, $is['kpis']['interest_capitalised'], 0.1);
        $this->assertMonths(Months::make()->each(12, 21, -(5300000 + $inCost) / 10)->take(28), $this->row($is, 'cost_of_sales'), 'cost of sales', 0.1);
        $this->assertEqualsWithDelta($second - $first, $is['kpis']['profit_before_tax'], 0.2);
        $this->assertEqualsWithDelta($tax, $is['kpis']['tax'], 0.1);
        $this->assertMonths(Months::make()->at(27, -$tax)->take(28), $this->row($this->cashFlow($id), 'tax'), 'tax paid', 0.1);

        // the cash to the owners: the project, the bank, and the tax
        $fcfe = Months::make();
        foreach ($cash as $m => $v) {
            $fcfe->at($m, $v + $f->months['draw'][$m] - $f->months['principal'][$m] - $interest[$m]);
        }
        $fcfe->at(27, -$tax);
        $v = $this->valuation($id);
        $this->assertMonths($fcfe->take(28), $this->row($v, 'fcfe'), 'cash to the owners', 0.2);
        $this->assertEqualsWithDelta($fcfe->npv(0.20), $v['kpis']['npv'], 1);
        $this->assertBalances($this->balanceSheet($id));
        $this->assertBalances($this->balanceSheet($id, 'expense'));
    }

    // The owners can pay from month 3 only: the bank account is overdrawn until then, and the page says in which months.
    public function test_the_months_that_run_short_when_the_owners_pay_late(): void
    {
        $cf = $this->cashFlow($this->saleStudy(0, ['equity_month_offset' => 3]));
        [$account, $expected, $paidIn, $short] = [0.0, [], [], []];
        foreach ($this->projectCash()->take(24) as $m => $v) {
            $account += $v;
            $paidIn[$m] = $m >= 3 && $account < 0 ? -$account : 0.0;
            $account += $paidIn[$m];
            $expected[$m] = $account;
            if ($account < -0.005) {
                $short[] = $m;
            }
        }
        $this->assertSame([0, 1, 2], $short);
        $this->assertSame($short, $cf['kpis']['short_months']);
        $this->assertMonths($expected, $this->row($cf, 'closing_cash'), 'cash in the bank');
        $this->assertMonths($paidIn, $this->row($cf, 'equity_in'), 'paid in by the owners');
    }

    public static function graceLoans(): array
    {
        return ['quarterly' => ['quarterly', 3], 'monthly' => ['monthly', 1]];
    }

    // 6 months of grace whose interest is added to the loan: the bank gets back what it lent plus that interest,
    // and the interest paid in cash is only what falls due after the grace.
    #[DataProvider('graceLoans')]
    public function test_a_loan_with_grace_interest_added_to_it(string $interval, int $every): void
    {
        $terms = ['type' => 'grace_cap', 'every' => $every, 'grace' => 6];
        $id = $this->saleStudy(0, ['loan_percent' => 50, 'loan_annual_rate' => 24, 'loan_term_months' => 24, 'loan_installment_interval' => $interval,
            'loan_schedule_type' => 'grace_cap', 'loan_grace_months' => 6]);
        $cf = $this->cashFlow($id);
        $f = new Funding($this->projectCash()->take($cf['months']), 0.5, 0.24, 24, '2027-01', 0, 0, $terms);
        $paid = -array_sum($this->row($cf, 'loan_interest'));

        $this->assertEqualsWithDelta($f->equity, $cf['funding']['equity'], 0.05);
        $this->assertMonths($f->months['principal'], array_map(fn ($v) => -$v, $this->row($cf, 'loan_principal')), 'principal repaid', 0.05);
        $this->assertEqualsWithDelta(array_sum($f->months['interest']), $paid, 0.1);
        $this->assertBalances($this->balanceSheet($id));
    }
}
