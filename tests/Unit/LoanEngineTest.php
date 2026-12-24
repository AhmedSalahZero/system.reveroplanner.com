<?php

namespace Tests\Unit;

use App\Services\LoanEngine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  LoanEngineTest
//
//  Protects the Loan Calculator maths (app/Services/LoanEngine.php).
//
//  1. The 12 scenarios in tests/Fixtures/loan_scenarios.json hold the
//     exact answer of the corrected engine (number of rows, every date,
//     total interest, first and last installment). If someone changes the
//     engine and a number moves, the matching scenario fails and says which.
//  2. "Rules that must always hold" check every schedule type: the loan
//     ends at zero, nothing negative, dates in order, no jumbo last
//     installment, grace only where it belongs.
//
//  Needs no database — pure calculation.
// ══════════════════════════════════════════════════════════════════
class LoanEngineTest extends TestCase
{
    private const BASE = [
        'principal' => 1000000, 'annual_rate' => 0.20, 'term_months' => 36,
        'disbursement_date' => '2026-01-01', 'payment_timing' => 'end',
        'installment_interval' => 'monthly', 'schedule_type' => 'normal',
        'grace_months' => 0, 'step_pct' => 0, 'step_interval' => 'annual', 'corridor_changes' => [],
    ];

    private static function fixtures(): array
    {
        return json_decode(file_get_contents(__DIR__ . '/../Fixtures/loan_scenarios.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    public static function scenarios(): array
    {
        $out = [];
        foreach (self::fixtures() as $name => $s) {
            $out[$name] = [$name];
        }

        return $out;
    }

    /** Payment rows only (the first "disbursement" row is not an installment). */
    private function rows(array $result): array
    {
        return array_values(array_filter($result['schedule'], fn ($r) => $r['row_type'] !== 'disbursement'));
    }

    private function schedule(array $override = []): array
    {
        return LoanEngine::generate(array_merge(self::BASE, $override));
    }

    // ── 1. Exact answers ───────────────────────────────────────────

    #[DataProvider('scenarios')]
    public function test_scenario_matches_the_saved_answer(string $name): void
    {
        $s = self::fixtures()[$name];
        $e = $s['expected'];
        $result = LoanEngine::generate($s['input']);
        $rows = $this->rows($result);

        $this->assertCount($e['rows'], $rows, "$name: number of rows");
        $this->assertSame($e['dates'], array_map(fn ($r) => $r['date'], $rows), "$name: dates");
        $this->assertEqualsWithDelta($e['pmt_base'], $result['params']['pmt_base'], 0.01, "$name: base installment");
        $this->assertEqualsWithDelta($e['total_interest'], $result['summary']['total_interest'], 0.01, "$name: total interest");
        $this->assertEqualsWithDelta($e['total_principal_paid'], $result['summary']['total_principal_paid'], 0.01, "$name: principal paid");
        $this->assertEqualsWithDelta($e['total_installments'], $result['summary']['total_installments'], 0.01, "$name: total installments");
        $this->assertEqualsWithDelta($e['first_installment'], $rows[0]['installment'], 0.01, "$name: first installment");
        $this->assertEqualsWithDelta($e['last_installment'], end($rows)['installment'], 0.01, "$name: last installment");
    }

    public function test_the_well_known_annuity_figure(): void
    {
        // 1,000,000 at 20% over 36 months, Actual/360 day count.
        $r = $this->schedule();
        $this->assertEqualsWithDelta(37293.77, $r['params']['pmt_base'], 0.01);
        $this->assertEqualsWithDelta(342575.61, $r['summary']['total_interest'], 0.01);
        $this->assertSame(37, $r['summary']['periods']); // 36 payments + the disbursement row
    }

    // ── 2. Rules that must always hold ─────────────────────────────

    public static function everyType(): array
    {
        $cases = [];
        foreach (['normal', 'variable', 'step_up', 'step_down', 'grace_no_cap', 'grace_cap', 'step_up_grace', 'step_down_grace', 'step_up_grace_no_cap', 'step_down_grace_no_cap'] as $type) {
            foreach (['monthly', 'quarterly', 'semi_annual'] as $interval) {
                foreach (['end', 'begin'] as $timing) {
                    foreach (['2026-01-01', '2026-01-31'] as $date) {
                        $cases["$type|$interval|$timing|$date"] = [$type, $interval, $timing, $date];
                    }
                }
            }
        }

        return $cases;
    }

    #[DataProvider('everyType')]
    public function test_every_schedule_pays_the_loan_off_cleanly(string $type, string $interval, string $timing, string $date): void
    {
        $hasGrace = str_contains($type, 'grace');
        $r = $this->schedule([
            'schedule_type' => $type, 'installment_interval' => $interval, 'payment_timing' => $timing,
            'disbursement_date' => $date, 'term_months' => 36,
            'grace_months' => $hasGrace ? 6 : 0,
            'step_pct' => str_starts_with($type, 'step') ? 0.05 : 0,
            'step_interval' => 'annual',
        ]);
        $rows = $this->rows($r);
        $label = "$type/$interval/$timing/$date";

        $this->assertNotEmpty($rows, $label);
        $this->assertEqualsWithDelta(0.0, end($rows)['closing_balance'], 0.01, "$label: balance at the end");
        // When grace interest is added to the loan (capitalised), more than the original
        // 1,000,000 is repaid as principal — never less.
        $capitalised = $type === 'grace_cap' || ($hasGrace && ! str_ends_with($type, 'no_cap'));
        if ($capitalised) {
            $this->assertGreaterThan(1000000, $r['summary']['total_principal_paid'], "$label: capitalised interest added to the loan");
        } else {
            $this->assertEqualsWithDelta(1000000, $r['summary']['total_principal_paid'], 0.05, "$label: principal repaid");
        }

        $previous = null;
        $sumInstallments = 0;
        foreach ($rows as $row) {
            $this->assertGreaterThanOrEqual(-0.005, $row['principal'], "$label: negative principal on {$row['date']}");
            $this->assertGreaterThanOrEqual(-0.005, $row['closing_balance'], "$label: negative balance on {$row['date']}");
            if ($previous !== null) {
                $this->assertGreaterThan($previous, $row['date'], "$label: dates must go forward ({$row['date']})");
            }
            $previous = $row['date'];
            $sumInstallments += $row['installment'];
        }
        // Interest is whatever was paid above the loan itself.
        $this->assertEqualsWithDelta($sumInstallments, $r['summary']['total_installments'], 0.1, "$label: total installments = sum of rows");
        $this->assertEqualsWithDelta($sumInstallments - 1000000, $r['summary']['total_interest'], 0.1, "$label: interest = installments - original loan (capitalised grace interest counts as interest)");
    }

    public function test_a_31st_disbursement_never_repeats_or_skips_a_month(): void
    {
        $r = $this->schedule(['disbursement_date' => '2026-01-31', 'term_months' => 12]);
        $months = array_map(fn ($row) => substr($row['date'], 0, 7), $this->rows($r));
        $this->assertSame($months, array_values(array_unique($months)), 'a month appears twice');
        $this->assertSame(
            ['2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12', '2027-01'],
            $months
        );
    }

    public function test_last_installment_is_a_normal_size_not_a_lump(): void
    {
        $r = $this->schedule();
        $rows = $this->rows($r);
        $this->assertEqualsWithDelta($rows[0]['installment'], end($rows)['installment'], 1.0);
    }

    public function test_monthly_interest_is_balance_times_rate_times_days_over_360(): void
    {
        $rows = $this->rows($this->schedule());
        $first = $rows[0];
        $this->assertSame(31, $first['days_in_period']);
        $this->assertEqualsWithDelta(1000000 * 0.20 * 31 / 360, $first['interest'], 0.01); // 17,222.22
        $this->assertEqualsWithDelta(17222.22, $first['interest'], 0.01);
    }

    public function test_quarterly_first_payment_pays_90_days_of_interest(): void
    {
        $r = $this->schedule(['installment_interval' => 'quarterly', 'annual_rate' => 0.22, 'term_months' => 24]);
        $rows = $this->rows($r);
        // Jan, Feb are accrual rows (nothing paid); the first payment is on 1 April and
        // pays the 90 days (31 + 28 + 31) of interest at once: 1,000,000 × 22% × 90/360.
        $this->assertSame('accrual', $rows[0]['row_type']);
        $this->assertSame('payment', $rows[2]['row_type']);
        $this->assertSame('2026-04-01', $rows[2]['date']);
        $this->assertEqualsWithDelta(55000.00, $rows[2]['interest_payment'], 0.01);
    }

    public function test_begin_timing_pays_on_the_first_day(): void
    {
        $r = $this->schedule(['payment_timing' => 'begin', 'installment_interval' => 'quarterly', 'term_months' => 24]);
        $this->assertSame('2026-01-01', $this->rows($r)[0]['date']);
    }

    // ── 3. Grace and steps ─────────────────────────────────────────

    public function test_grace_capitalised_has_no_payments_during_grace_and_a_bigger_balance_after(): void
    {
        $r = $this->schedule(['schedule_type' => 'grace_cap', 'grace_months' => 6]);
        $rows = $this->rows($r);
        $this->assertSame(6, $r['params']['grace_periods']);
        foreach (array_slice($rows, 0, 6) as $row) {
            $this->assertTrue($row['is_grace']);
            $this->assertEqualsWithDelta(0.0, $row['installment'], 0.01);
        }
        $this->assertGreaterThan(1000000, $rows[5]['closing_balance']); // interest was added to the loan
        $this->assertFalse($rows[6]['is_grace']);
    }

    public function test_grace_with_interest_paid_pays_only_interest_during_grace(): void
    {
        $r = $this->schedule(['schedule_type' => 'grace_no_cap', 'grace_months' => 6]);
        $rows = $this->rows($r);
        $this->assertEqualsWithDelta(17222.22, $rows[0]['installment'], 0.01);
        $this->assertEqualsWithDelta(1000000, $rows[5]['closing_balance'], 0.01); // balance does not grow
    }

    public function test_a_plain_loan_has_no_grace_rows(): void
    {
        $this->assertSame(0, $this->schedule()['params']['grace_periods']);
        foreach ($this->rows($this->schedule()) as $row) {
            $this->assertFalse($row['is_grace']);
        }
    }

    public function test_step_up_installments_rise_every_year_by_the_step(): void
    {
        $rows = $this->rows($this->schedule(['schedule_type' => 'step_up', 'step_pct' => 0.05]));
        $this->assertEqualsWithDelta($rows[0]['installment'] * 1.05, $rows[12]['installment'], 0.02);
        $this->assertEqualsWithDelta($rows[0]['installment'] * 1.05 * 1.05, $rows[24]['installment'], 0.05);
    }

    public function test_step_down_with_quarterly_interval_changes_every_three_months(): void
    {
        $rows = $this->rows($this->schedule(['schedule_type' => 'step_down', 'step_pct' => 0.04, 'step_interval' => 'quarterly']));
        $this->assertEqualsWithDelta($rows[0]['installment'], $rows[2]['installment'], 0.01);
        $this->assertEqualsWithDelta($rows[0]['installment'] * 0.96, $rows[3]['installment'], 0.02);
    }

    public function test_variable_type_repays_equal_principal(): void
    {
        $rows = $this->rows($this->schedule(['schedule_type' => 'variable']));
        $this->assertEqualsWithDelta(1000000 / 36, $rows[0]['principal'], 0.02);
        $this->assertEqualsWithDelta($rows[0]['principal'], $rows[10]['principal'], 0.02);
    }

    // ── 4. Interest-rate (corridor) changes ───────────────────────

    public function test_a_corridor_change_raises_the_rate_from_its_date_and_still_ends_at_zero(): void
    {
        $change = [['date' => '2027-01-01', 'corridor_rate' => 0.22, 'margin' => 0.01]];
        $plain = $this->schedule();
        $changed = $this->schedule(['corridor_changes' => $change]);

        $this->assertGreaterThan($plain['summary']['total_interest'], $changed['summary']['total_interest']);
        $this->assertEqualsWithDelta(0.0, end($changed['schedule'])['closing_balance'], 0.01);

        $rows = $this->rows($changed);
        $before = array_values(array_filter($rows, fn ($r) => $r['date'] < '2027-01-01'));
        $this->assertEqualsWithDelta(0.20, end($before)['annual_rate_raw'], 0.0001);
        $after = array_values(array_filter($rows, fn ($r) => $r['date'] > '2027-02-01'));
        $this->assertEqualsWithDelta(0.23, $after[0]['annual_rate_raw'], 0.0001);
    }

    public function test_a_zero_rate_loan_is_a_straight_line(): void
    {
        $r = $this->schedule(['annual_rate' => 0.0, 'term_months' => 12]);
        $this->assertEqualsWithDelta(0.0, $r['summary']['total_interest'], 0.01);
        $this->assertEqualsWithDelta(1000000 / 12, $this->rows($r)[0]['installment'], 0.02);
    }
}
