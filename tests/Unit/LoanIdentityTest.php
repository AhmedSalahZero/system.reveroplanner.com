<?php

namespace Tests\Unit;

use App\Services\LoanEngine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\Oracle\Loan;

// ══════════════════════════════════════════════════════════════════
//  Rules of every loan, on random real-size loans (1 to 80 million, 1 to 10 years, 8% to 32% a year),
//  and the same loan worked out by the separate calculator. The same seed always gives the same loans.
// ══════════════════════════════════════════════════════════════════
class LoanIdentityTest extends TestCase
{
    private const EVERY = ['monthly' => 1, 'quarterly' => 3, 'semi_annual' => 6];

    private const TYPES = ['normal', 'variable', 'step_up', 'step_down', 'grace_no_cap', 'grace_cap',
        'step_up_grace', 'step_down_grace', 'step_up_grace_no_cap', 'step_down_grace_no_cap'];

    public static function types(): iterable
    {
        foreach (self::TYPES as $i => $type) {
            yield $type => [$type, 100 + $i];
        }
    }

    /** @return list<array> 30 loans of one type */
    private function loans(string $type, int $seed): array
    {
        $dice = new Randomizer(new Mt19937($seed));
        $pick = fn (array $of) => $of[$dice->getInt(0, count($of) - 1)];
        $loans = [];
        for ($k = 0; $k < 30; $k++) {
            $loans[] = [
                'principal' => $dice->getInt(10, 800) * 100000, 'annual_rate' => $dice->getInt(80, 320) / 1000, 'term_months' => 12 * $dice->getInt(1, 10),
                'disbursement_date' => sprintf('%d-%02d-01', $dice->getInt(2026, 2028), $dice->getInt(1, 12)),
                'payment_timing' => $type === 'variable' ? 'end' : $pick(['end', 'begin']), 'installment_interval' => $pick(array_keys(self::EVERY)), 'schedule_type' => $type,
                'grace_months' => str_contains($type, 'grace') ? 6 : 0, 'step_pct' => str_starts_with($type, 'step') ? $pick([0.03, 0.05, 0.10]) : 0,
                'step_interval' => 'annual', 'corridor_changes' => [],
            ];
        }

        return $loans;
    }

    private function sum(array $loan): array
    {
        $r = LoanEngine::generate($loan);
        $rows = $r['schedule'];

        return ['left' => end($rows)['closing_balance'], 'paid' => array_sum(array_column($rows, 'installment')), 'principal' => array_sum(array_column($rows, 'principal')),
            'interest' => $r['summary']['total_interest'], 'summary' => $r['summary']];
    }

    #[DataProvider('types')]
    public function test_the_loan_is_repaid_exactly(string $type, int $seed): void
    {
        foreach ($this->loans($type, $seed) as $loan) {
            $says = json_encode($loan);
            $sum = $this->sum($loan);
            $oracle = new Loan($loan['principal'], $loan['annual_rate'], $loan['term_months'], substr($loan['disbursement_date'], 0, 7), 0, [
                'type' => $type, 'timing' => $loan['payment_timing'], 'every' => self::EVERY[$loan['installment_interval']],
                'grace' => $loan['grace_months'], 'step' => $loan['step_pct'], 'step_every' => 12,
            ]);

            $this->assertEqualsWithDelta(0, $sum['left'], 0.01, "$says: left at the end");
            $this->assertEqualsWithDelta($loan['principal'] + $sum['interest'], $sum['paid'], 0.5, "$says: paid = lent + interest");
            $this->assertEqualsWithDelta($loan['principal'] + $oracle->capitalised, $sum['principal'], 0.5, "$says: principal = lent + the interest added to it");
            $this->assertEqualsWithDelta($sum['principal'], $sum['summary']['total_principal_paid'], 0.05, "$says: the summary adds up the rows");
            // the installment is rounded to the cent; over 120 months the two calculators may differ by a few pounds
            $this->assertEqualsWithDelta($oracle->interestEarned->total(), $sum['interest'], 5, "$says: interest of the separate calculator");
        }
    }

    #[DataProvider('types')]
    public function test_what_makes_a_loan_dearer(string $type, int $seed): void
    {
        foreach (array_slice($this->loans($type, $seed), 0, 10) as $loan) {
            $says = json_encode($loan);
            $interest = $this->sum($loan)['interest'];
            $of = fn (array $change) => $this->sum($change + $loan)['interest'];

            $this->assertEqualsWithDelta(2 * $interest, $of(['principal' => 2 * $loan['principal']]), 10, "$says: twice the loan");
            $this->assertGreaterThan($interest, $of(['annual_rate' => $loan['annual_rate'] + 0.01]), "$says: a higher rate");
            $this->assertGreaterThan($interest, $of(['term_months' => $loan['term_months'] + 12]), "$says: a longer loan");
            $this->assertEqualsWithDelta(0, $of(['annual_rate' => 0]), 0.01, "$says: no interest");
        }
    }

    /** 900,000 over 3 months at 36% (0.1% a day): 31 × 900 + February × 600 + 31 × 300. */
    #[DataProvider('years')]
    public function test_the_29th_of_february(int $year, float $february): void
    {
        $rows = LoanEngine::generate(['principal' => 900000, 'annual_rate' => 0.36, 'term_months' => 3, 'disbursement_date' => "$year-01-01", 'payment_timing' => 'end',
            'installment_interval' => 'monthly', 'schedule_type' => 'variable', 'grace_months' => 0, 'step_pct' => 0, 'step_interval' => 'annual', 'corridor_changes' => []])['schedule'];

        $this->assertEqualsWithDelta([0, 27900, $february, 9300], array_column($rows, 'interest'), 0.01);
    }

    public static function years(): array
    {
        return ['2027 has 28 days' => [2027, 16800], '2028 has 29 days' => [2028, 17400]];
    }
}
