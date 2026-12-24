<?php

namespace Tests\Unit;

use App\Support\LandLoanTerms;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  LandLoanTermsTest — the loan type, grace, step and rate changes of a land bought by loan (no database).
// ══════════════════════════════════════════════════════════════════
class LandLoanTermsTest extends TestCase
{
    public function test_all_ten_types_of_the_loan_calculator_are_offered(): void
    {
        $this->assertCount(10, LandLoanTerms::TYPES);
        $this->assertSame('normal', LandLoanTerms::TYPES[0], 'annuity comes first — it is the default');
    }

    public function test_which_types_take_a_grace_period(): void
    {
        foreach (['grace_no_cap', 'grace_cap', 'step_up_grace', 'step_down_grace', 'step_up_grace_no_cap', 'step_down_grace_no_cap'] as $type) {
            $this->assertTrue(LandLoanTerms::hasGrace($type), $type);
        }
        foreach (['normal', 'variable', 'step_up', 'step_down'] as $type) {
            $this->assertFalse(LandLoanTerms::hasGrace($type), $type);
        }
    }

    public function test_which_types_take_a_step(): void
    {
        foreach (['step_up', 'step_down', 'step_up_grace', 'step_down_grace', 'step_up_grace_no_cap', 'step_down_grace_no_cap'] as $type) {
            $this->assertTrue(LandLoanTerms::hasSteps($type), $type);
        }
        foreach (['normal', 'variable', 'grace_no_cap', 'grace_cap'] as $type) {
            $this->assertFalse(LandLoanTerms::hasSteps($type), $type);
        }
    }

    public function test_a_loan_with_nothing_chosen_is_an_annuity_paid_at_the_end(): void
    {
        $c = LandLoanTerms::clean([]);

        $this->assertSame('normal', $c['loan_schedule_type']);
        $this->assertSame(0, $c['loan_grace_months']);
        $this->assertNull($c['loan_step_pct']);
        $this->assertSame('annual', $c['loan_step_interval']);
        $this->assertSame('end', $c['loan_payment_timing']);
        $this->assertNull($c['loan_rate_changes']);
    }

    public function test_a_grace_or_step_the_type_does_not_use_is_not_kept(): void
    {
        $c = LandLoanTerms::clean(['loan_schedule_type' => 'normal', 'loan_grace_months' => 12, 'loan_step_pct' => 5, 'loan_step_interval' => 'quarterly']);

        $this->assertSame(0, $c['loan_grace_months']);
        $this->assertNull($c['loan_step_pct']);
        $this->assertSame('annual', $c['loan_step_interval']);
    }

    public function test_a_grace_type_keeps_its_grace_and_a_step_type_keeps_its_step(): void
    {
        $g = LandLoanTerms::clean(['loan_schedule_type' => 'grace_cap', 'loan_grace_months' => 6, 'loan_step_pct' => 5]);
        $this->assertSame(6, $g['loan_grace_months']);
        $this->assertNull($g['loan_step_pct'], 'a grace loan has no step');

        $s = LandLoanTerms::clean(['loan_schedule_type' => 'step_up', 'loan_grace_months' => 6, 'loan_step_pct' => 5, 'loan_step_interval' => 'semi_annual']);
        $this->assertSame(0, $s['loan_grace_months'], 'a step loan has no grace');
        $this->assertEquals(5, $s['loan_step_pct']);
        $this->assertSame('semi_annual', $s['loan_step_interval']);

        $both = LandLoanTerms::clean(['loan_schedule_type' => 'step_down_grace', 'loan_grace_months' => 3, 'loan_step_pct' => 2]);
        $this->assertSame(3, $both['loan_grace_months']);
        $this->assertEquals(2, $both['loan_step_pct']);
    }

    public function test_a_variable_loan_is_always_paid_at_the_end(): void
    {
        $this->assertSame('end', LandLoanTerms::clean(['loan_schedule_type' => 'variable', 'loan_payment_timing' => 'begin'])['loan_payment_timing']);
        $this->assertSame('begin', LandLoanTerms::clean(['loan_schedule_type' => 'normal', 'loan_payment_timing' => 'begin'])['loan_payment_timing']);
    }

    public function test_rate_changes_are_kept_in_date_order(): void
    {
        $c = LandLoanTerms::clean(['loan_rate_changes' => [
            ['month' => '2029-01', 'rate' => 15],
            ['month' => '2027-06', 'rate' => 11.5],
        ]]);

        $this->assertSame(['2027-06', '2029-01'], array_column($c['loan_rate_changes'], 'month'));
        $this->assertEquals([11.5, 15], array_column($c['loan_rate_changes'], 'rate'));
    }

    public function test_none_is_the_plain_default_loan(): void
    {
        $n = LandLoanTerms::none();

        $this->assertSame('normal', $n['loan_schedule_type']);
        $this->assertSame(0, $n['loan_grace_months']);
        $this->assertNull($n['loan_rate_changes']);
        $this->assertSame(['loan_schedule_type', 'loan_grace_months', 'loan_step_pct', 'loan_step_interval', 'loan_payment_timing', 'loan_rate_changes'], array_keys($n));
        $this->assertSame(LandLoanTerms::COLUMNS, array_keys($n));
    }
}
