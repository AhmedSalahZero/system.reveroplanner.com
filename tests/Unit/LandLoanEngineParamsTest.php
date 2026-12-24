<?php

namespace Tests\Unit;

use App\Support\LandLoanTerms;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  LandLoanEngineParamsTest — what the land loan hands to LoanEngine: percentages typed as 12 become 0.12,
//  a rate change is the FULL new rate from its month (no margin), and unused grace / step are left out.
// ══════════════════════════════════════════════════════════════════
class LandLoanEngineParamsTest extends TestCase
{
    private function terms(array $over = []): array
    {
        return $over + [
            'loan_annual_rate' => 12, 'loan_term_months' => 60, 'loan_installment_interval' => 'quarterly',
            'loan_schedule_type' => 'normal', 'loan_payment_timing' => 'end',
        ];
    }

    private function params(array $over = []): array
    {
        return LandLoanTerms::engineParams($this->terms($over), 800000.0, Carbon::parse('2027-02-01'));
    }

    public function test_the_rate_is_typed_in_percent_and_given_to_the_engine_as_a_decimal(): void
    {
        $p = $this->params();

        $this->assertEqualsWithDelta(0.12, $p['annual_rate'], 0.0000001);
        $this->assertSame(60, $p['term_months']);
        $this->assertSame('2027-02-01', $p['disbursement_date']);
        $this->assertSame('quarterly', $p['installment_interval']);
        $this->assertSame('normal', $p['schedule_type']);
        $this->assertSame([], $p['corridor_changes']);
    }

    public function test_a_rate_change_is_the_full_new_rate_from_its_month_with_no_margin(): void
    {
        $p = $this->params(['loan_rate_changes' => [
            ['month' => '2029-03', 'rate' => 16],
            ['month' => '2028-01', 'rate' => 14.5],
        ]]);

        $this->assertCount(2, $p['corridor_changes']);
        $this->assertSame('2028-01-01', $p['corridor_changes'][0]['date'], 'in date order');
        $this->assertEqualsWithDelta(0.145, $p['corridor_changes'][0]['corridor_rate'], 0.0000001);
        $this->assertEqualsWithDelta(0.0, $p['corridor_changes'][0]['margin'], 0.0000001);
        $this->assertSame('2029-03-01', $p['corridor_changes'][1]['date']);
        $this->assertEqualsWithDelta(0.16, $p['corridor_changes'][1]['corridor_rate'], 0.0000001);
    }

    public function test_a_half_filled_rate_change_is_left_out(): void
    {
        $p = $this->params(['loan_rate_changes' => [['month' => '', 'rate' => 14], ['month' => '2028-01', 'rate' => '']]]);

        $this->assertSame([], $p['corridor_changes']);
    }

    public function test_grace_and_step_are_only_given_to_a_type_that_uses_them(): void
    {
        $plain = $this->params(['loan_grace_months' => 12, 'loan_step_pct' => 5]);
        $this->assertSame(0, $plain['grace_months']);
        $this->assertEqualsWithDelta(0.0, $plain['step_pct'], 0.0000001);

        $both = $this->params(['loan_schedule_type' => 'step_up_grace', 'loan_grace_months' => 6, 'loan_step_pct' => 5, 'loan_step_interval' => 'semi_annual']);
        $this->assertSame(6, $both['grace_months']);
        $this->assertEqualsWithDelta(0.05, $both['step_pct'], 0.0000001);
        $this->assertSame('semi_annual', $both['step_interval']);
    }

    public function test_a_variable_loan_is_paid_at_the_end_whatever_was_chosen(): void
    {
        $this->assertSame('end', $this->params(['loan_schedule_type' => 'variable', 'loan_payment_timing' => 'begin'])['payment_timing']);
        $this->assertSame('begin', $this->params(['loan_payment_timing' => 'begin'])['payment_timing']);
    }
}
