<?php

namespace Tests\Unit;

use App\Services\FinanceMath;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinanceMathTest — IRR, payback and NPV of monthly cash flows.
//    Pay 100 now and get 110 twelve months later: the yearly return is exactly 10%.
// ══════════════════════════════════════════════════════════════════
class FinanceMathTest extends TestCase
{
    private function oneYear(): array
    {
        $f = array_fill(0, 13, 0.0);
        $f[0] = -100.0;
        $f[12] = 110.0;

        return $f;
    }

    public function test_pay_100_get_110_a_year_later_is_a_10_percent_return(): void
    {
        $this->assertEqualsWithDelta(0.10, FinanceMath::irr($this->oneYear()), 0.0001);
    }

    public function test_a_loss_is_a_negative_return(): void
    {
        $f = array_fill(0, 13, 0.0);
        $f[0] = -100.0;
        $f[12] = 90.0;

        $this->assertEqualsWithDelta(-0.10, FinanceMath::irr($f), 0.0001);
    }

    public function test_a_small_payment_long_after_the_income_does_not_hide_the_return(): void
    {
        // pay 100, get 130 after a year, pay a last 1 of tax twelve years later
        $f = array_fill(0, 157, 0.0);
        $f[0] = -100.0;
        $f[12] = 130.0;
        $f[156] = -1.0;

        $irr = FinanceMath::irr($f);
        $this->assertNotNull($irr);
        $this->assertEqualsWithDelta(0.29, $irr, 0.01);
        $this->assertEqualsWithDelta(0, FinanceMath::npv($f, $irr), 0.01);
    }

    public function test_flows_that_never_change_sign_have_no_return(): void
    {
        $this->assertNull(FinanceMath::irr([-100, -50, 0]));
        $this->assertNull(FinanceMath::irr([100, 50]));
        $this->assertNull(FinanceMath::irr([]));
    }

    public function test_payback_is_the_month_the_total_is_back_to_zero(): void
    {
        $this->assertSame(3, FinanceMath::payback([-100, 50, 40, 20]));
        $this->assertSame(2, FinanceMath::payback([-100, 40, 60, 10]));
    }

    public function test_no_payback_when_it_never_recovers_or_never_goes_below_zero(): void
    {
        $this->assertNull(FinanceMath::payback([-100, 10, 10]));
        $this->assertNull(FinanceMath::payback([100, 10]));
    }

    public function test_npv_at_the_irr_is_nothing(): void
    {
        $this->assertEqualsWithDelta(0, FinanceMath::npv($this->oneYear(), 0.10), 0.01);
        $this->assertEqualsWithDelta(100 - 100, FinanceMath::npv([100, 0, 0], 0.5) - 100, 0.01);
    }
}
