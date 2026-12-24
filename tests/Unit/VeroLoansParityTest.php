<?php

namespace Tests\Unit;

use App\Services\LoanEngine;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  The loan calculator gives the same schedules as Vero.
//  tests/Fixtures/vero_loans/schedules.json holds Vero's own schedules: 1,000,000 lent in March 2026 over 24 months,
//  9 loan types × paid at the end / the beginning × monthly / quarterly / semi-annual × 6 interest rate paths.
// ══════════════════════════════════════════════════════════════════
class VeroLoansParityTest extends TestCase
{
    private const TYPES = ['normal' => 'normal', 'step-up' => 'step_up', 'step-down' => 'step_down', 'grace_period_with_capitalization' => 'grace_cap',
        'grace_period_without_capitalization' => 'grace_no_cap', 'grace_step-up_with_capitalization' => 'step_up_grace',
        'grace_step-up_without_capitalization' => 'step_up_grace_no_cap', 'grace_step-down_with_capitalization' => 'step_down_grace',
        'grace_step-down_without_capitalization' => 'step_down_grace_no_cap'];
    private const INTERVALS = ['monthly' => 'monthly', 'quarterly' => 'quarterly', 'semi annually' => 'semi_annual'];
    private const STEP_INTERVALS = ['quarterly' => 'quarterly', 'semi annually' => 'semi_annual', 'annually' => 'annual'];

    public static function veroLoans(): array
    {
        $doc = json_decode((string) file_get_contents(dirname(__DIR__).'/Fixtures/vero_loans/schedules.json'), true);
        $sets = [];
        foreach ($doc['cases'] as $case) {
            $sets[$case['id']] = [$case];
        }

        return $sets;
    }

    /** the calculator's schedule of the case, by study month (calendar from 2026-01), with the parameters the Leasing page builds. */
    private function schedule(array $c): array
    {
        $base = Carbon::create(2026, 1, 1);
        $margin = $c['margin'] / 100;
        $changes = [];
        $prev = null;
        for ($m = $c['start']; $m < count($c['rates']); $m++) {
            $rate = $c['rates'][$m] / 100;
            if ($rate !== $prev) {
                $changes[] = ['date' => $base->copy()->addMonths($m)->format('Y-m-d'), 'corridor_rate' => $rate, 'margin' => $margin];
                $prev = $rate;
            }
        }
        $schedule = LoanEngine::generate([
            'principal' => $c['amount'], 'annual_rate' => $c['rates'][$c['start']] / 100 + $margin, 'term_months' => $c['tenor'],
            'disbursement_date' => $base->copy()->addMonths($c['start'])->format('Y-m-d'),
            'payment_timing' => $c['nature'] === 'fixed-at-end' ? 'end' : 'begin', 'installment_interval' => self::INTERVALS[$c['interval']],
            'schedule_type' => self::TYPES[$c['type']], 'grace_months' => $c['grace'],
            'step_pct' => ($c['step_up'] - $c['step_down']) / 100, 'step_interval' => self::STEP_INTERVALS[$c['step_interval']],
            'corridor_changes' => $changes, 'margin' => $margin,
        ])['schedule'];

        $out = ['payment' => [], 'interest' => [], 'principal' => [], 'end' => []];
        foreach ($schedule as $row) {
            $m = (int) $base->diffInMonths(Carbon::parse($row['date'])->startOfMonth());
            if (($row['row_type'] ?? '') === 'disbursement') {
                $out['end'][$m] = $row['closing_balance'];
                continue;
            }
            $out['payment'][$m] = ($out['payment'][$m] ?? 0) + $row['installment'];
            $out['interest'][$m] = ($out['interest'][$m] ?? 0) + ($c['interval'] === 'monthly' ? $row['interest'] : $row['monthly_interest']);
            $out['principal'][$m] = ($out['principal'][$m] ?? 0) + $row['principal'];
            $out['end'][$m] = $row['closing_balance'];
        }

        return $out;
    }

    #[DataProvider('veroLoans')]
    public function test_the_schedule_is_veros(array $case): void
    {
        $schedule = $this->schedule($case);
        foreach (['payment', 'interest', 'principal', 'end'] as $field) {
            $months = array_unique(array_merge(array_map('intval', array_keys($case['vero'][$field])), array_keys($schedule[$field])));
            foreach ($months as $m) {
                $vero = (float) ($case['vero'][$field][(string) $m] ?? 0);
                $fin = (float) ($schedule[$field][$m] ?? 0);
                // a capitalised grace month: Vero writes the interest added to the loan as a negative principal, the calculator
                // as a larger balance (compared on the balance)
                if ($field === 'principal' && $vero < 0 && abs((float) ($case['vero']['payment'][(string) $m] ?? 0)) < 0.005) {
                    continue;
                }
                $this->assertEqualsWithDelta($vero, $fin, 0.01 * ($m - $case['start'] + 1) + 0.01, "{$case['id']}: {$field} of month {$m}");
            }
        }
    }
}
