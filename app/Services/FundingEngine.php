<?php

// ═══════════════════════════════════════════════════════════
//  FundingEngine
//
//  "How much money does the project need, and how is it covered?"
//
//  It takes the project's cash month by month BEFORE any equity or development loan
//  (what customers pay, less what the project pays out), and:
//    1. finds the PEAK NEED — the deepest the cumulative cash goes below zero;
//    2. fixes the LOAN: the user's loan % of that need (the bank's amount);
//    3. works out the EQUITY as what is left to pay: the smallest amount that keeps the cash from falling
//       below the cushion — so it also pays the loan's interest and any repayment due before the sales
//       (loan 40% -> equity = 60% + the loan's interest), and a funding gap cannot happen;
//    4. PAYS THE MONEY IN AS IT IS NEEDED, month by month:
//         - every month the cash would fall below the cushion, the EQUITY covers the shortfall,
//           until the whole equity is paid in;
//         - only then does the LOAN start: it is drawn month by month for each shortfall,
//           until the whole loan is drawn (never before the month the user chose);
//    5. every draw of the loan is a small loan of its own; the equity is found by halving the range until
//       the smallest amount with no shortfall is reached;
//    6. shows the cash left each month and any month the cash runs short.
//
//  The loan itself is worked out by a function the caller gives (in the app: LoanEngine with
//  the loan terms the user chose, like the land loan), so this class is pure arithmetic.
//
//  loan(principal, startMonth): array{
//      draw: float[], principal: float[], interest_paid: float[], interest_accrued: float[]  — months from the study start
//  }   the loan drawn in month startMonth. It is called once per start month with a big principal and scaled.
// ═══════════════════════════════════════════════════════════

namespace App\Services;

class FundingEngine
{
    private const MAX_ROUNDS = 60;
    private const TOLERANCE = 0.005;     // a shortfall under half a cent is rounding, not a gap
    private const UNIT = 1000000000.0;   // the loan is worked out once for this amount and scaled to each draw

    /**
     * @param array{
     *   months: int,
     *   operating: float[],            net cash before funding (+ in, − out)
     *   loan_pct: float,               the loan, as a % of the need before the loan (0 to 100)
     *   cushion_pct: float,            kept in the bank, as a % of the need before the loan, paid in by the owners
     *   equity_month: int,             equity can be paid in from this month
     *   loan_month?: int,              the loan can be drawn from this month (and only after the equity is used up)
     *   loan: ?callable,               fn(float $principal, int $startMonth): array  (see above); null = no loan
     *   existing_debt?: float[],       a debt already in the cash (the land loan): its balance, shown in the total debt
     * } $in
     */
    public static function compute(array $in): array
    {
        $n = max(1, (int) $in['months']);
        $op = self::fit($in['operating'] ?? [], $n);
        $loanPct = max(0.0, (float) ($in['loan_pct'] ?? 0));
        $cushionPct = max(0.0, (float) ($in['cushion_pct'] ?? 0));
        $eqMonth = max(0, min($n - 1, (int) ($in['equity_month'] ?? 0)));
        $loanMonth = max(0, min($n - 1, (int) ($in['loan_month'] ?? 0)));
        $loanFn = $in['loan'] ?? null;

        $units = [];
        $unit = function (int $start) use (&$units, $loanFn, $n) {
            if (! isset($units[$start])) {
                $raw = self::fit4($loanFn(self::UNIT, $start), $n);
                $units[$start] = array_map(fn ($a) => array_map(fn ($v) => $v / self::UNIT, $a), $raw);
            }

            return $units[$start];
        };

        // ── the loan is fixed first; the equity is what is left to pay ──
        $base = self::peak($op)['peak'];                                   // the need before any loan
        $loanAmount = $loanFn !== null ? round($base * $loanPct / 100, 2) : 0.0;
        $cushion = $base * $cushionPct / 100;
        $unitFn = $loanFn !== null ? $unit : null;
        $gapAt = fn (float $e) => self::simulate($n, $op, $e, $loanAmount, $cushion, $eqMonth, $loanMonth, $unitFn)['unfunded'];

        // the smallest equity that leaves the cash at (or above) the cushion in every month:
        // it pays the loan's interest and any repayment that falls due before the sales come in
        $lo = 0.0;
        $hi = 0.0;
        if ($gapAt(0.0) > self::TOLERANCE) {
            $hi = max(1.0, $base);
            for ($i = 0; $i < 60 && $gapAt($hi) > self::TOLERANCE; $i++) {
                $lo = $hi;
                $hi *= 2;
            }
            for ($i = 0; $i < 80 && ($hi - $lo) > 0.0005; $i++) {
                $mid = ($lo + $hi) / 2;
                if ($gapAt($mid) > self::TOLERANCE) {
                    $lo = $mid;
                } else {
                    $hi = $mid;
                }
            }
        }
        $equity = $hi > 0 ? ceil($hi * 100) / 100 : 0.0;
        $sim = self::simulate($n, $op, $equity, $loanAmount, $cushion, $eqMonth, $loanMonth, $unitFn);
        $svc = $sim['svc'];
        $converged = $sim['unfunded'] <= self::TOLERANCE;
        $rounds = 1;
        $need = max(0.0, $sim['equity_used'] - min($sim['cushion'], $sim['equity_used']) + $sim['loan_used']);
        $cushion = round($sim['cushion'], 2);
        $usedNet = $need;
        $gap = $sim['unfunded'] <= self::TOLERANCE ? 0.0 : round($sim['unfunded'], 2);

        // ── month by month ──
        $cash = [];
        $balance = [];
        $run = 0.0;
        $debt = 0.0;
        $minCash = null;
        $minMonth = null;
        $short = [];
        $existing = self::fit($in['existing_debt'] ?? [], $n);
        $totalDebt = [];
        for ($m = 0; $m < $n; $m++) {
            $run += $op[$m] - $svc['interest_paid'][$m] - $svc['principal'][$m] + $svc['draw'][$m] + $sim['equity_in'][$m];
            $debt += $svc['draw'][$m] + ($svc['interest_accrued'][$m] - $svc['interest_paid'][$m]) - $svc['principal'][$m];
            $cash[$m] = round($run, 2);
            $balance[$m] = round(max(0.0, $debt), 2);
            $totalDebt[$m] = round($balance[$m] + $existing[$m], 2);
            if ($minCash === null || $run < $minCash) {
                $minCash = $run;
                $minMonth = $m;
            }
            if ($run < -0.005) {
                $short[] = $m;
            }
        }

        $peak = self::peak($op);
        $eqMonths = array_keys(array_filter($sim['equity_in'], fn ($v) => $v > 0.005));
        $loanMonths = array_keys(array_filter($svc['draw'], fn ($v) => $v > 0.005));

        return [
            'need' => round($need, 2),
            'peak_month' => $need > 0 ? self::peakMonthAfter($op, $svc, $n) : null,
            'need_before_loan' => round($peak['peak'], 2),
            'equity' => $equity,
            'cushion' => $cushion,
            'equity_total' => round($equity + $cushion, 2),
            'loan' => $loanAmount,
            'gap' => $gap,
            'over_funded' => ($equity + $loanAmount - $usedNet) > self::TOLERANCE ? round($equity + $loanAmount - $usedNet, 2) : 0.0,
            'equity_share' => $need > 0 ? round($equity / $need * 100, 2) : 0.0,
            'loan_share' => $need > 0 ? round($loanAmount / $need * 100, 2) : 0.0,
            'rounds' => $rounds,
            'converged' => $converged,
            'equity_from' => $eqMonths ? min($eqMonths) : null,
            'equity_to' => $eqMonths ? max($eqMonths) : null,
            'loan_from' => $loanMonths ? min($loanMonths) : null,
            'loan_to' => $loanMonths ? max($loanMonths) : null,
            'interest_total' => round(array_sum($svc['interest_accrued']), 2),
            'interest_paid_total' => round(array_sum($svc['interest_paid']), 2),
            'capitalised_in_loan' => round(array_sum($svc['interest_accrued']) - array_sum($svc['interest_paid']), 2),
            'min_cash' => $minCash === null ? 0.0 : round($minCash, 2),
            'min_cash_month' => $minMonth,
            'short_months' => $short,
            'monthly' => [
                'operating' => array_map(fn ($v) => round($v, 2), $op),
                'equity_in' => array_map(fn ($v) => round($v, 2), $sim['equity_in']),
                'loan_draw' => array_map(fn ($v) => round($v, 2), $svc['draw']),
                'loan_principal' => array_map(fn ($v) => round($v, 2), $svc['principal']),
                'interest_paid' => array_map(fn ($v) => round($v, 2), $svc['interest_paid']),
                'interest_accrued' => array_map(fn ($v) => round($v, 2), $svc['interest_accrued']),
                'cash' => $cash,
                'loan_balance' => $balance,
                'total_debt' => $totalDebt,
            ],
        ];
    }

    /**
     * One pass through the months for a given need: the equity covers each shortfall until it is used up,
     * then the loan does, until it is used up. What neither can cover is left "unfunded".
     */
    private static function simulate(int $n, array $op, float $equity, float $loanTotal, float $cushion, int $eqMonth, int $loanMonth, ?callable $unit): array
    {
        $eqLeft = $equity + $cushion;
        $loanLeft = $unit !== null ? $loanTotal : 0.0;
        $eqUsed = 0.0;
        $loanUsed = 0.0;
        $svc = self::emptyLoan($n);
        $equityIn = array_fill(0, $n, 0.0);
        $cash = 0.0;
        $unfunded = 0.0;

        for ($t = 0; $t < $n; $t++) {
            $cash += $op[$t] - $svc['interest_paid'][$t] - $svc['principal'][$t];
            $short = $cushion - $cash;

            if ($short > 0.005 && $t >= $eqMonth && $eqLeft > 0.005) {
                $x = min($short, $eqLeft);
                $equityIn[$t] += $x;
                $eqLeft -= $x;
                $eqUsed += $x;
                $cash += $x;
                $short -= $x;
            }

            // the loan starts only when the equity is all paid in (or there is none)
            if ($short > 0.005 && $unit !== null && $loanLeft > 0.005 && $eqLeft <= 0.005 && $t >= $loanMonth) {
                $u = $unit($t);
                $same = $u['principal'][$t] + $u['interest_paid'][$t];      // what the new loan itself pays in the month it is drawn
                $x = min($short / max(0.01, 1 - $same), $loanLeft);
                foreach (['draw', 'principal', 'interest_paid', 'interest_accrued'] as $k) {
                    for ($i = $t; $i < $n; $i++) {
                        $svc[$k][$i] += $u[$k][$i] * $x;
                    }
                }
                // the draw is counted once, in its month (the unit already holds it at its own start)
                $cash += $x - $x * $same;
                $loanLeft -= $x;
                $loanUsed += $x;
                $short = $cushion - $cash;
            }

            if ($short > $unfunded) {
                $unfunded = $short;
            }
        }

        return ['equity_in' => $equityIn, 'svc' => $svc, 'equity_used' => $eqUsed, 'loan_used' => $loanUsed, 'unfunded' => max(0.0, $unfunded), 'cushion' => $cushion];
    }

    /** Deepest cumulative dip below zero: ['peak' => ≥0, 'month' => index|null]. */
    public static function peak(array $series): array
    {
        $run = 0.0;
        $low = 0.0;
        $at = null;
        foreach ($series as $m => $v) {
            $run += (float) $v;
            if ($run < $low) {
                $low = $run;
                $at = $m;
            }
        }

        return ['peak' => round(-$low, 2), 'month' => $at];
    }

    /** The month of the deepest dip once the loan's own payments are counted. */
    private static function peakMonthAfter(array $op, array $svc, int $n): ?int
    {
        $after = [];
        for ($m = 0; $m < $n; $m++) {
            $after[$m] = $op[$m] - $svc['interest_paid'][$m] - $svc['principal'][$m];
        }

        return self::peak($after)['month'];
    }

    private static function fit(array $a, int $n): array
    {
        $out = array_fill(0, $n, 0.0);
        foreach (array_values($a) as $i => $v) {
            if ($i < $n) {
                $out[$i] = (float) $v;
            }
        }

        return $out;
    }

    private static function emptyLoan(int $n): array
    {
        $z = array_fill(0, $n, 0.0);

        return ['draw' => $z, 'principal' => $z, 'interest_paid' => $z, 'interest_accrued' => $z];
    }

    private static function fit4(array $loan, int $n): array
    {
        return [
            'draw' => self::fit($loan['draw'] ?? [], $n),
            'principal' => self::fit($loan['principal'] ?? [], $n),
            'interest_paid' => self::fit($loan['interest_paid'] ?? [], $n),
            'interest_accrued' => self::fit($loan['interest_accrued'] ?? [], $n),
        ];
    }
}
