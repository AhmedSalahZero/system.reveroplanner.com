<?php

namespace Tests\Unit;

use App\Services\PaymentModeSchedule;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  PaymentModeScheduleTest — when the money for a land or an expense is paid.
//  A cost of 100,000 starting in month 3 of a 12-month study:
//    cash 2 months later → month 5;  a plan paying 20% then 80% six months later, starting 2 months in → months 5 and 11.
// ══════════════════════════════════════════════════════════════════
class PaymentModeScheduleTest extends TestCase
{
    public function test_cash_is_paid_in_one_month(): void
    {
        $r = PaymentModeSchedule::compute(['payment_mode' => 'cash', 'cash_month_offset' => 2], 100000, 3, 12);

        $this->assertEqualsWithDelta(100000, $r['cash'][5], 0.001);
        $this->assertEqualsWithDelta(100000, array_sum($r['cash']), 0.001);
    }

    public function test_installments_follow_the_plan_from_where_it_starts(): void
    {
        $events = [['pct' => 20, 'month' => 0], ['pct' => 80, 'month' => 6]];
        $r = PaymentModeSchedule::compute(['payment_mode' => 'installments', 'installment_start_month_offset' => 2], 100000, 3, 12, $events);

        $this->assertEqualsWithDelta(20000, $r['cash'][5], 0.001);
        $this->assertEqualsWithDelta(80000, $r['cash'][11], 0.001);
        $this->assertEqualsWithDelta(0, $r['after_study'], 0.001);
    }

    public function test_customized_rows_are_paid_in_their_own_months(): void
    {
        $rows = [['month_offset' => 0, 'amount' => 30000], ['month_offset' => 5, 'amount' => 70000]];
        $r = PaymentModeSchedule::compute(['payment_mode' => 'customized', 'customized_rows' => $rows], 100000, 1, 12);

        $this->assertEqualsWithDelta(30000, $r['cash'][1], 0.001);
        $this->assertEqualsWithDelta(70000, $r['cash'][6], 0.001);
    }

    public function test_money_paid_after_the_study_is_counted_apart(): void
    {
        $r = PaymentModeSchedule::compute(['payment_mode' => 'cash', 'cash_month_offset' => 20], 100000, 0, 12);

        $this->assertEqualsWithDelta(0, array_sum($r['cash']), 0.001);
        $this->assertEqualsWithDelta(100000, $r['after_study'], 0.001);
    }

    public function test_a_plan_that_is_not_chosen_pays_nothing(): void
    {
        $r = PaymentModeSchedule::compute(['payment_mode' => 'installments'], 100000, 0, 12, null);

        $this->assertEqualsWithDelta(0, array_sum($r['cash']), 0.001);
    }

    public function test_a_loan_pays_the_seller_in_full_when_it_is_drawn(): void
    {
        // without the study start the bank repayments cannot be dated: only the purchase is shown
        $r = PaymentModeSchedule::compute([
            'payment_mode' => 'loan', 'loan_down_payment_percent' => 20, 'loan_term_months' => 4, 'loan_disbursement_month_offset' => 1,
        ], 1000000, 2, 12);

        $this->assertEqualsWithDelta(1000000, $r['cash'][3], 0.001);
        $this->assertEqualsWithDelta(0, array_sum($r['loan_draw']), 0.001);
    }
}
