<?php

// ═══════════════════════════════════════════════════════════
//  PaymentModeSchedule
//
//  "When does the money for this land / expense actually leave?" — in the four ways the
//  Payment Terms picker offers: cash (one month), installments (a payment plan), loan
//  (the seller is paid at once, the bank is repaid), customized (typed rows).
//
//  It reads the SAME fields the picker saves (payment_mode, cash_month_offset,
//  installment_start_month_offset, loan_*, customized_rows) and gives months counted from the
//  study start. The cost itself is incurred when it is bought; this only says when it is paid.
//
//  Pure arithmetic on plain arrays; only a loan uses LoanEngine (and needs the study start).
// ═══════════════════════════════════════════════════════════

namespace App\Services;

use App\Support\LandLoanTerms;
use Carbon\Carbon;

class PaymentModeSchedule
{
    /**
     * @param  array   $terms       the saved payment terms (see above)
     * @param  float   $total       the amount to pay
     * @param  int     $baseMonth   the month the cost starts from (the purchase / the expense month)
     * @param  int     $months      length of the study
     * @param  ?array  $planEvents  for installments: the plan's events [{pct, month}] (InstallmentCollectionPlanScheduler)
     * @param  ?string $studyStart  'YYYY-MM', only needed for a loan
     * @return array{cash: float[], loan_draw: float[], loan_principal: float[], loan_interest_accrued: float[], loan_interest_paid: float[], after_study: float}
     */
    public static function compute(array $terms, float $total, int $baseMonth, int $months, ?array $planEvents = null, ?string $studyStart = null): array
    {
        $months = max(1, min(600, $months));
        $z = fn () => array_fill(0, $months, 0.0);
        $out = ['cash' => $z(), 'loan_draw' => $z(), 'loan_principal' => $z(), 'loan_interest_accrued' => $z(), 'loan_interest_paid' => $z(), 'after_study' => 0.0];

        $put = function (string $k, int $m, float $v) use (&$out, $months) {
            if ($m < 0) {
                $m = 0;
            }
            if ($m < $months) {
                $out[$k][$m] += $v;
            } elseif ($k === 'cash') {
                $out['after_study'] += $v;
            }
        };

        $mode = (string) ($terms['payment_mode'] ?? 'cash');
        $base = max(0, $baseMonth);

        if ($mode === 'cash') {
            $put('cash', $base + (int) ($terms['cash_month_offset'] ?? 0), $total);
        } elseif ($mode === 'installments') {
            $start = $base + (int) ($terms['installment_start_month_offset'] ?? 0);
            foreach ($planEvents ?? [] as $e) {
                $put('cash', $start + (int) ($e['month'] ?? 0), $total * (float) ($e['pct'] ?? 0) / 100);
            }
        } elseif ($mode === 'customized') {
            foreach ($terms['customized_rows'] ?? [] as $row) {
                $put('cash', $base + (int) ($row['month_offset'] ?? 0), (float) ($row['amount'] ?? 0));
            }
        } elseif ($mode === 'loan') {
            self::loan($terms, $total, $base, $months, $studyStart, $put);
        }

        return array_map(fn ($v) => is_array($v) ? array_map(fn ($x) => round($x, 2), $v) : round($v, 2), $out);
    }

    /**
     * A loan of $principal taken at the month in its terms, month by month (no seller to pay, no down payment):
     * what the bank pays out, what is repaid, and the interest (earned and paid) — used by the Funding.
     *
     * @return array{draw: float[], principal: float[], interest_paid: float[], interest_accrued: float[]}
     */
    public static function loanSeries(array $terms, float $principal, int $months, string $studyStart): array
    {
        $r = self::compute(['payment_mode' => 'loan', 'loan_down_payment_percent' => 0] + $terms, $principal, 0, $months, null, $studyStart);

        return ['draw' => $r['loan_draw'], 'principal' => $r['loan_principal'], 'interest_paid' => $r['loan_interest_paid'], 'interest_accrued' => $r['loan_interest_accrued']];
    }

    /**
     * Customized terms: the typed amounts are the SHAPE of the payments. They are always brought to the amount
     * really being paid (one phase's share of a whole land, or a price changed after the rows were typed).
     */
    public static function fitCustomized(array $terms, float $total): array
    {
        if (($terms['payment_mode'] ?? null) !== 'customized') {
            return $terms;
        }
        $typed = array_sum(array_map(fn ($r) => (float) ($r['amount'] ?? 0), $terms['customized_rows'] ?? []));
        if ($typed <= 0) {
            return $terms;
        }
        $terms['customized_rows'] = array_map(
            fn ($r) => ['amount' => (float) ($r['amount'] ?? 0) * $total / $typed] + $r,
            $terms['customized_rows'],
        );

        return $terms;
    }

    /** Customized rows must add up to the amount (one currency unit of rounding is allowed). */
    public static function customizedMatches(array $rows, float $total): bool
    {
        return abs(array_sum(array_map(fn ($r) => (float) ($r['amount'] ?? 0), $rows)) - $total) <= 1.0;
    }

    private static function loan(array $terms, float $total, int $base, int $months, ?string $studyStart, callable $put): void
    {
        $down = max(0.0, min(100.0, (float) ($terms['loan_down_payment_percent'] ?? 0)));
        $principal = round($total * (1 - $down / 100), 2);
        $d = $base + (int) ($terms['loan_disbursement_month_offset'] ?? 0);

        // the seller is paid in full when the loan is drawn: the down payment from the company, the rest from the bank
        $put('cash', $d, $total);
        if ($principal <= 0 || (int) ($terms['loan_term_months'] ?? 0) <= 0 || $studyStart === null) {
            return;
        }
        $put('loan_draw', $d, $principal);

        $start = Carbon::parse($studyStart . '-01');
        $result = LoanEngine::generate(LandLoanTerms::engineParams($terms, $principal, $start->copy()->addMonths($d)));

        foreach ($result['schedule'] as $row) {
            if (($row['row_type'] ?? '') === 'disbursement' || empty($row['date'])) {
                continue;
            }
            $date = Carbon::parse($row['date']);
            $m = ($date->year - $start->year) * 12 + ($date->month - $start->month);
            $accrued = (float) ($row['monthly_interest'] ?? 0) > 0 ? (float) $row['monthly_interest'] : (float) ($row['interest'] ?? 0);
            $put('loan_interest_accrued', $m, $accrued);
            // no installment, nothing is paid: the interest of a grace month that is added to the loan is repaid with the principal
            if (($row['row_type'] ?? '') === 'accrual' || (float) ($row['installment'] ?? 0) <= 0) {
                continue;
            }
            $paid = (float) ($row['interest_payment'] ?? 0) > 0 ? (float) $row['interest_payment'] : (float) ($row['interest'] ?? 0);
            $put('loan_interest_paid', $m, $paid);
            $put('loan_principal', $m, (float) ($row['principal'] ?? 0));
        }
    }
}
