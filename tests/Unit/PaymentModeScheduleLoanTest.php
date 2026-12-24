<?php

namespace Tests\Unit;

use App\Services\PaymentModeSchedule;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  PaymentModeScheduleLoanTest — a land bought with a bank loan.
//    1,000,000 land, 20% paid by the company (200,000), 800,000 from the bank at 0% over 4 monthly installments.
//    The seller is paid 1,000,000 when the loan is drawn; the bank gets 800,000 back in 4 payments.
// ══════════════════════════════════════════════════════════════════
class PaymentModeScheduleLoanTest extends TestCase
{
    private function terms(array $over = []): array
    {
        return array_merge([
            'payment_mode' => 'loan', 'loan_down_payment_percent' => 20, 'loan_annual_rate' => 0, 'loan_term_months' => 4,
            'loan_installment_interval' => 'monthly', 'loan_disbursement_month_offset' => 0, 'loan_schedule_type' => 'normal',
        ], $over);
    }

    public function test_the_seller_is_paid_in_full_and_the_bank_repaid_in_installments(): void
    {
        $r = PaymentModeSchedule::compute($this->terms(), 1000000, 2, 24, null, '2026-01');

        $this->assertEqualsWithDelta(1000000, $r['cash'][2], 0.001);
        $this->assertEqualsWithDelta(800000, $r['loan_draw'][2], 0.001);
        $this->assertEqualsWithDelta(800000, array_sum($r['loan_principal']), 0.05);
        $this->assertCount(4, array_filter($r['loan_principal'], fn ($v) => $v > 0));
        $this->assertEqualsWithDelta(0, array_sum($r['loan_interest_paid']), 0.001);
    }

    public function test_a_loan_with_interest_costs_interest(): void
    {
        $r = PaymentModeSchedule::compute($this->terms(['loan_annual_rate' => 12]), 1000000, 0, 24, null, '2026-01');

        $this->assertGreaterThan(0, array_sum($r['loan_interest_paid']));
        $this->assertEqualsWithDelta(800000, array_sum($r['loan_principal']), 0.05);
        $this->assertGreaterThan(0, array_sum($r['loan_interest_accrued']));
    }
}
