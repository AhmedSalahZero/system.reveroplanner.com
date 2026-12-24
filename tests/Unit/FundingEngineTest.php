<?php

namespace Tests\Unit;

use App\Services\FundingEngine;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FundingEngineTest — how much the project needs and how it is covered.
//
//  The money is paid in AS IT IS NEEDED: the equity covers each month's shortfall until it is all in,
//  and only then does the loan start, month by month.
//
//    A project pays 1,000 in month 0 and collects 2,000 in month 11 (a 12-month study): peak need 1,000.
//    A second project pays 100 in each of months 0, 1 and 2 and collects 1,000 in month 3 (6 months):
//    need 300; with 50% equity and 50% loan the equity pays months 0 and half of month 1, the loan the rest.
// ══════════════════════════════════════════════════════════════════
class FundingEngineTest extends TestCase
{
    private function operating(): array
    {
        $op = array_fill(0, 12, 0.0);
        $op[0] = -1000.0;
        $op[11] = 2000.0;

        return $op;
    }

    /** a loan with no interest, repaid in month 5 of a 6-month study (whatever month it is drawn) */
    private function freeLoan(): callable
    {
        return function (float $principal, int $start): array {
            $z = array_fill(0, 6, 0.0);
            $r = ['draw' => $z, 'principal' => $z, 'interest_paid' => $z, 'interest_accrued' => $z];
            $r['draw'][$start] = $principal;
            $r['principal'][5] = $principal;

            return $r;
        };
    }

    /** a loan that costs 1% a month from the month after it is drawn until month 10, all repaid in month 11 */
    private function loan(): callable
    {
        return function (float $principal, int $start): array {
            $z = array_fill(0, 12, 0.0);
            $r = ['draw' => $z, 'principal' => $z, 'interest_paid' => $z, 'interest_accrued' => $z];
            $r['draw'][$start] = $principal;
            for ($m = $start + 1; $m <= 10; $m++) {
                $r['interest_paid'][$m] = $principal * 0.01;
                $r['interest_accrued'][$m] = $principal * 0.01;
            }
            $r['principal'][11] = $principal;

            return $r;
        };
    }

    private function threeMonths(array $over = []): array
    {
        return FundingEngine::compute($over + [
            'months' => 6, 'operating' => [-100, -100, -100, 1000, 0, 0], 'loan_pct' => 50, 'cushion_pct' => 0,
            'equity_month' => 0, 'loan_month' => 0, 'loan' => $this->freeLoan(),
        ]);
    }

    private function fund(array $over = []): array
    {
        return FundingEngine::compute($over + [
            'months' => 12, 'operating' => $this->operating(), 'loan_pct' => 0, 'cushion_pct' => 0, 'equity_month' => 0, 'loan' => null,
        ]);
    }

    public function test_the_need_is_the_deepest_the_cash_goes(): void
    {
        $r = $this->fund();

        $this->assertEqualsWithDelta(1000, $r['need'], 0.01);
        $this->assertSame(0, $r['peak_month']);
        $this->assertEqualsWithDelta(1000, $r['equity'], 0.01);
        $this->assertEqualsWithDelta(0, $r['gap'], 0.01);
        $this->assertSame([], $r['short_months']);
    }

    public function test_without_a_loan_the_equity_pays_everything_so_there_is_never_a_gap(): void
    {
        $r = $this->fund(['loan_pct' => 30]);

        $this->assertEqualsWithDelta(1000, $r['equity'], 0.01);
        $this->assertEqualsWithDelta(0, $r['loan'], 0.01);
        $this->assertEqualsWithDelta(0, $r['gap'], 0.01);
        $this->assertSame([], $r['short_months']);
    }

    public function test_the_cushion_stays_in_the_bank(): void
    {
        $r = $this->fund(['cushion_pct' => 10]);

        $this->assertEqualsWithDelta(100, $r['cushion'], 0.01);
        $this->assertEqualsWithDelta(1100, $r['equity_total'], 0.01);
        $this->assertEqualsWithDelta(100, $r['min_cash'], 0.01);
        $this->assertEqualsWithDelta(1100, $r['monthly']['equity_in'][0], 0.01);
    }

    public function test_equity_is_paid_in_month_by_month_then_the_loan_starts(): void
    {
        $r = $this->threeMonths();

        $this->assertEqualsWithDelta(300, $r['need'], 0.01);
        $this->assertEqualsWithDelta(150, $r['equity'], 0.01);
        $this->assertEqualsWithDelta(150, $r['loan'], 0.01);
        $this->assertEquals([100, 50, 0, 0, 0, 0], $r['monthly']['equity_in']);
        $this->assertEquals([0, 50, 100, 0, 0, 0], $r['monthly']['loan_draw']);
        $this->assertSame(0, $r['equity_from']);
        $this->assertSame(1, $r['equity_to']);
        $this->assertSame(1, $r['loan_from']);
        $this->assertSame(2, $r['loan_to']);
        $this->assertEqualsWithDelta(0, $r['gap'], 0.01);
        $this->assertSame([], $r['short_months']);
        $this->assertEqualsWithDelta(0, $r['min_cash'], 0.01);
    }

    public function test_no_money_sits_in_the_bank_before_it_is_needed(): void
    {
        $r = $this->threeMonths();

        $this->assertEquals([0, 0, 0], array_slice($r['monthly']['cash'], 0, 3));
        $this->assertEqualsWithDelta(150, $r['monthly']['loan_balance'][2], 0.01);
        $this->assertEqualsWithDelta(0, $r['monthly']['loan_balance'][5], 0.01);
    }

    public function test_the_loan_cannot_start_before_its_month(): void
    {
        $r = $this->threeMonths(['loan_month' => 2]);

        // the loan (150) cannot be drawn in month 1, so the equity is 200: it pays months 0 and 1 and the loan starts in month 2
        $this->assertEqualsWithDelta(200, $r['equity'], 0.01);
        $this->assertSame([], $r['short_months']);
        $this->assertEqualsWithDelta(0, $r['monthly']['loan_draw'][1], 0.01);
        $this->assertEqualsWithDelta(100, $r['monthly']['loan_draw'][2], 0.01);
        $this->assertEqualsWithDelta(0, $r['gap'], 0.01);
    }

    public function test_all_loan_and_no_equity_draws_the_loan_from_the_first_need(): void
    {
        $r = $this->threeMonths(['loan_pct' => 100]);

        $this->assertEquals([100, 100, 100, 0, 0, 0], $r['monthly']['loan_draw']);
        $this->assertEquals([0, 0, 0, 0, 0, 0], $r['monthly']['equity_in']);
    }

    public function test_the_cushion_is_paid_in_with_the_equity_and_the_loan_waits_for_it(): void
    {
        $r = $this->threeMonths(['loan_pct' => 50, 'cushion_pct' => 10]);

        // need 300, equity 150, cushion 30: the first month needs 100 + the 30 kept as cash
        $this->assertEqualsWithDelta(30, $r['cushion'], 0.01);
        $this->assertEqualsWithDelta(130, $r['monthly']['equity_in'][0], 0.01);
        $this->assertEqualsWithDelta(50, $r['monthly']['equity_in'][1], 0.01);   // the equity of 180 is then all in
        $this->assertEqualsWithDelta(30, $r['min_cash'], 0.01);
        $this->assertSame([], $r['short_months']);
        $this->assertEqualsWithDelta(150, array_sum($r['monthly']['loan_draw']), 0.01);
    }

    public function test_the_loan_is_a_percentage_of_the_need_and_the_equity_pays_its_interest(): void
    {
        $r = $this->fund(['loan_pct' => 60, 'loan' => $this->loan()]);

        $this->assertTrue($r['converged']);
        $this->assertEqualsWithDelta(1000, $r['need_before_loan'], 0.01);
        $this->assertEqualsWithDelta(600, $r['loan'], 0.01);                        // 60% of the need before the loan
        $this->assertEqualsWithDelta(600, array_sum($r['monthly']['loan_draw']), 0.05);
        // equity = the 40% left + the loan's interest
        $this->assertTrue($r['equity'] > 400);
        $this->assertEqualsWithDelta(400 + $r['interest_paid_total'], $r['equity'], 0.05);
        $this->assertEqualsWithDelta($r['equity'], array_sum($r['monthly']['equity_in']), 0.05);
        $this->assertEqualsWithDelta($r['equity'] + $r['loan'], $r['need'], 0.05);
        $this->assertEqualsWithDelta(0, $r['gap'], 0.005);
        $this->assertSame([], $r['short_months']);
        $this->assertEqualsWithDelta($r['equity'] / $r['need'] * 100, $r['equity_share'], 0.01);
        // the equity is all in before the first loan draw
        $this->assertTrue($r['equity_to'] <= $r['loan_from']);
    }

    public function test_the_loan_balance_rises_when_drawn_and_falls_when_repaid(): void
    {
        $r = $this->fund(['loan_pct' => 60, 'loan' => $this->loan()]);

        $this->assertEqualsWithDelta(array_sum($r['monthly']['loan_draw']), $r['monthly']['loan_balance'][10], 0.05);
        $this->assertEqualsWithDelta(0, $r['monthly']['loan_balance'][11], 0.05);
    }

    public function test_an_equity_injection_that_comes_too_late_shows_the_months_short(): void
    {
        $r = $this->fund(['equity_month' => 5]);

        $this->assertSame([0, 1, 2, 3, 4], $r['short_months']);
        $this->assertSame(0, $r['min_cash_month']);
    }

    public function test_a_project_that_never_needs_money_needs_none(): void
    {
        $r = FundingEngine::compute(['months' => 6, 'operating' => [100, 100, 100], 'loan_pct' => 50, 'cushion_pct' => 10, 'equity_month' => 0, 'loan' => $this->loan()]);

        $this->assertEqualsWithDelta(0, $r['need'], 0.001);
        $this->assertEqualsWithDelta(0, $r['loan'], 0.001);
        $this->assertNull($r['peak_month']);
    }

    public function test_the_land_loan_is_shown_inside_the_total_debt(): void
    {
        $r = $this->fund(['equity_pct' => 40, 'loan_pct' => 60, 'loan' => $this->loan(), 'existing_debt' => array_fill(0, 12, 500.0)]);

        $this->assertEqualsWithDelta($r['loan'] + 500, $r['monthly']['total_debt'][10], 0.05);
    }

    /** a real-style loan: 6 months interest-only, then equal instalments; interest is added up month by month */
    private function bankLoan(int $n, int $term, float $yearlyRate, int $grace): callable
    {
        return function (float $principal, int $start) use ($n, $term, $yearlyRate, $grace): array {
            $z = array_fill(0, $n, 0.0);
            $r = ['draw' => $z, 'principal' => $z, 'interest_paid' => $z, 'interest_accrued' => $z];
            $r['draw'][$start] = $principal;
            $i = $yearlyRate / 12;
            $bal = $principal;
            $pay = $principal * $i / (1 - pow(1 + $i, -($term - $grace)));
            for ($m = $start + 1; $m < $n && $m <= $start + $term; $m++) {
                $int = $bal * $i;
                $r['interest_accrued'][$m] = $int;
                $r['interest_paid'][$m] = $int;
                if ($m - $start > $grace) {
                    $r['principal'][$m] = min($bal, $pay - $int);
                    $bal -= $r['principal'][$m];
                }
            }

            return $r;
        };
    }

    public function test_a_long_study_with_a_bank_loan_ends_with_no_gap_and_no_short_month(): void
    {
        $n = 120;
        $op = [];
        for ($m = 0; $m < $n; $m++) {
            $op[$m] = $m < 36 ? -90e6 - $m * 3e6 : ($m < 60 ? -60e6 + ($m - 36) * 4e6 : 40e6 + ($m % 12) * 9e6);
        }

        foreach ([[48, 0.14, 6, 40], [36, 0.18, 12, 40], [36, 0.18, 12, 50], [48, 0.14, 6, 70], [60, 0.12, 0, 100]] as [$term, $rate, $grace, $loan]) {
            $r = FundingEngine::compute([
                'months' => $n, 'operating' => $op, 'loan_pct' => $loan, 'cushion_pct' => 10,
                'equity_month' => 0, 'loan_month' => 0, 'loan' => $this->bankLoan($n, $term, $rate, $grace),
            ]);

            $this->assertTrue($r['converged']);
            $this->assertEqualsWithDelta(0, $r['gap'], 0.5);
            $this->assertSame([], $r['short_months']);
            $this->assertTrue($r["need"] > $r["need_before_loan"]);
        }
    }
}
