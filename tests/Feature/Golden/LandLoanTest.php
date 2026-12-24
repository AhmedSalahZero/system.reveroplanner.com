<?php

namespace Tests\Feature\Golden;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Oracle\Loan;
use Tests\Support\BuildsGoldenStudy;
use Tests\Support\ReadsStatements;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  Golden study G3 — a land of 1,250,000 bought in month 2: 20% down, 1,000,000 from the bank
//  at 24% for 24 months. Every loan type × every interval × paid at the end / the beginning.
//
//  Whatever the type, the bank must get back exactly what it lent, plus the interest it earned:
//    principal repaid = 1,000,000 + the interest that was added to the balance
//    interest paid + interest added = interest earned
// ══════════════════════════════════════════════════════════════════
class LandLoanTest extends TestCase
{
    use BuildsGoldenStudy, ReadsStatements, RefreshDatabase;

    private const EVERY = ['monthly' => 1, 'quarterly' => 3, 'semi_annual' => 6];

    private const TYPES = ['normal', 'variable', 'step_up', 'step_down', 'grace_no_cap', 'grace_cap',
        'step_up_grace', 'step_down_grace', 'step_up_grace_no_cap', 'step_down_grace_no_cap'];

    /** The types that add the interest of the grace period to the balance. */
    private const ADDS_INTEREST = ['grace_cap', 'step_up_grace', 'step_down_grace'];

    public static function loans(): iterable
    {
        foreach (self::TYPES as $type) {
            foreach (array_keys(self::EVERY) as $interval) {
                foreach (['end', 'begin'] as $timing) {
                    yield "$type, $interval, $timing" => [$type, $interval, $timing, []];
                }
            }
        }
        // the bank raises the rate to 30% in month 11 (12/2026)
        foreach (['normal', 'variable', 'step_up', 'grace_no_cap'] as $type) {
            foreach (['monthly', 'quarterly'] as $interval) {
                yield "$type, $interval, new rate" => [$type, $interval, 'end', [11 => 0.30]];
            }
        }
    }

    #[DataProvider('loans')]
    public function test_the_loan_in_the_statements(string $type, string $interval, string $timing, array $rates): void
    {
        $this->goldenAccount();
        $id = $this->saveStudy(['start_month' => '2026-01', 'duration_years' => 3, 'corporate_tax_rate' => 0]);
        $this->saveLand($id, 1000, 1250000, [
            'land_purchase_month_offset' => 2, 'payment_mode' => 'loan', 'cash_month_offset' => null, 'loan_down_payment_percent' => 20,
            'loan_annual_rate' => 24, 'loan_term_months' => 24, 'loan_installment_interval' => $interval, 'loan_disbursement_month_offset' => 0,
            'loan_schedule_type' => $type, 'loan_grace_months' => 6, 'loan_step_pct' => 10, 'loan_step_interval' => 'annual', 'loan_payment_timing' => $timing,
            'loan_rate_changes' => $rates ? [['month' => '2026-12', 'rate' => 30]] : [],
        ]);
        $loan = new Loan(1000000, 0.24, 24, '2026-01', 2, [
            'type' => $type, 'timing' => $timing, 'every' => self::EVERY[$interval], 'grace' => 6, 'step' => 0.10, 'step_every' => 12, 'rates' => $rates,
        ]);
        // the calculator itself: nothing is left owed
        $this->assertEqualsWithDelta(1000000 + $loan->capitalised, $loan->principal->total(), 0.01);
        $this->assertEqualsWithDelta($loan->interestEarned->total(), $loan->interestPaid->total() + $loan->capitalised, 0.01);

        $cf = $this->cashFlow($id);
        $minus = fn (array $row) => array_map(fn ($v) => -$v, $row);
        $this->assertEqualsWithDelta(1000000, $this->row($cf, 'land_loan_draw')[2], 0.01);
        $this->assertMonths($loan->principal->take(27), $minus($this->row($cf, 'land_loan_principal')), 'principal repaid');
        $this->assertMonths($loan->interestEarned->take(27), $minus($this->row($this->results($id), 'land_loan_interest')), 'interest earned');

        $this->assertMonths($loan->interestPaid->take(27), $minus($this->row($cf, 'land_loan_interest')), 'interest paid');
        if ($interval === 'monthly' && $timing === 'end') {
            $this->assertBalances($this->balanceSheet($id));
        }
    }
}
