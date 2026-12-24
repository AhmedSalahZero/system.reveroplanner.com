<?php

namespace App\Services;

// ══════════════════════════════════════════════════════════════════
//  PaymentTermsEngine
//
//  "When does money actually move, relative to when a cost/expense/
//  charge is incurred?" — deliberately generic naming (not tied to
//  sales, buyers, or installment plans) because this is unrelated to
//  InstallmentScheduleGenerator, which answers a different question
//  ("how does a property buyer pay for their unit"). This engine is
//  for the payment side of ANY cost — expenses, fixed-asset
//  purchases, supplier terms, land payments, etc. — in this app or
//  any other.
//
//  Ported from three places in zavero-service-pro that all solved
//  this same problem slightly differently, merged into one:
//    1. BpExpensesAggregator::applyTermExpense() — cash/advance/
//       net30-60-90/quarterly-semi-annual-annual batching/custom
//       tranches, applied per-month to a recurring cost stream.
//    2. BpExpensesAggregator::buildDirectExpenses()'s inline payment
//       switch — a near-duplicate of #1 with a slightly different
//       advance-offset detail; reconciled into one implementation
//       here rather than kept as two copies.
//    3. FixedAssetPlanService::buildPaymentSchedule()'s 'installment'
//       branch — the deeper structured breakdown: reservation % (at
//       signing) + contractual % (after N months) + remainder split
//       into a count of installments at an interval, after an
//       optional grace period. This only makes sense against a
//       single lump-sum cost (a purchase), not a recurring monthly
//       stream, which is why it's only offered from applyToLumpSum().
//
//  Purely index-based (month 0, 1, 2…) — no calendar/Carbon
//  dependency. Callers resolve their own calendar-to-index mapping
//  (as ExpenseScheduleEngine and others already do) and pass plain
//  arrays/integers in. This keeps the engine itself framework-light
//  and trivially portable to any other app.
// ══════════════════════════════════════════════════════════════════

class PaymentTermsEngine
{
    /**
     * Apply payment timing to a RECURRING monthly cost stream — each
     * month's incurred amount is independently shifted/split
     * according to $terms. Returns a same-length array of paid
     * amounts (may extend past the input length for offset presets
     * unless capped by the array's own last index — see note below).
     *
     * @param float[] $monthly  0-indexed incurred amounts per month
     * @param array   $terms    { preset, advance_pct, tranches }
     */
    public static function applyToSeries(array $monthly, array $terms): array
    {
        $count  = count($monthly);
        $maxIdx = $count - 1;
        $preset = $terms['preset'] ?? 'cash';
        $payment = array_fill(0, $count, 0.0);

        // Periodic batching: the whole period's incurred cost lands
        // on that period's first month (ported from applyTermExpense).
        if (in_array($preset, ['quarterly', 'semi_annual', 'annual'], true)) {
            $periodSize = self::periodSize($preset);
            foreach ($monthly as $m => $amt) {
                $amt = (float) $amt;
                if ($amt == 0.0) continue;
                $periodStart = (int) floor($m / $periodSize) * $periodSize;
                $payment[min($periodStart, $maxIdx)] += $amt;
            }
            return self::round($payment);
        }

        foreach ($monthly as $m => $amt) {
            $amt = (float) $amt;
            if ($amt == 0.0) continue;
            foreach (self::shiftAmount($amt, $preset, $terms, $m, $maxIdx) as $idx => $portion) {
                $payment[$idx] += $portion;
            }
        }

        return self::round($payment);
    }

    /**
     * Apply payment timing to a SINGLE lump-sum cost (a purchase, a
     * one-time charge) incurred at $startIndex, across a schedule of
     * $totalMonths. Supports every preset applyToSeries() does, plus
     * 'installments' — the deeper structured breakdown ported from
     * FixedAssetPlanService::buildPaymentSchedule().
     *
     * @param array $terms {
     *   preset: 'cash'|'advance'|'net30'|'net60'|'net90'|
     *           'quarterly'|'semi_annual'|'annual'|'custom'|'installments',
     *   advance_pct: float,              // 'advance'
     *   tranches: array,                 // 'custom' — [{pct|rate, days|month_offset}]
     *   reservation_pct: float,          // 'installments' — paid at $startIndex
     *   contractual_pct: float,          // 'installments' — paid $after_months later
     *   after_months: int,               // 'installments'
     *   grace_months: int,               // 'installments' — before the count begins
     *   count: int,                      // 'installments' — number of remaining installments
     *   interval: 'monthly'|'quarterly'|'semi_annual'|'annual', // 'installments'
     * }
     */
    public static function applyToLumpSum(float $amount, array $terms, int $startIndex, int $totalMonths): array
    {
        $maxIdx = $totalMonths - 1;
        $preset = $terms['preset'] ?? 'cash';

        if ($preset === 'installments') {
            return self::applyInstallmentStructure($amount, $terms, $startIndex, $totalMonths);
        }

        // Periodic batching doesn't have a meaningful reading against
        // a single one-time cost (there's no recurring period to
        // batch against) — falls back to paying it when incurred.
        // Flag if you'd rather this behaved differently.
        if (in_array($preset, ['quarterly', 'semi_annual', 'annual'], true)) {
            $schedule = array_fill(0, $totalMonths, 0.0);
            $schedule[min($startIndex, $maxIdx)] = round($amount, 2);
            return $schedule;
        }

        $schedule = array_fill(0, $totalMonths, 0.0);
        foreach (self::shiftAmount($amount, $preset, $terms, $startIndex, $maxIdx) as $idx => $portion) {
            $schedule[$idx] += $portion;
        }

        return self::round($schedule);
    }

    // ── shared preset resolution for a single amount at index $m ───
    // returns [monthIndex => portionAmount], unrounded
    private static function shiftAmount(float $amt, string $preset, array $terms, int $m, int $maxIdx): array
    {
        switch ($preset) {
            case 'cash':
            case 'monthly':
                return [$m => $amt];

            case 'advance':
                $advancePct = (float) ($terms['advance_pct'] ?? 0);
                $advAmt     = $advancePct > 0 ? round($amt * $advancePct / 100, 2) : 0.0;
                $balance    = round($amt - $advAmt, 2);
                $out = [];
                if ($advAmt > 0)  $out[max(0, $m - 1)] = ($out[max(0, $m - 1)] ?? 0) + $advAmt;
                if ($balance > 0) $out[$m]              = ($out[$m] ?? 0) + $balance;
                return $out;

            case 'net30': return [min($m + 1, $maxIdx) => $amt];
            case 'net60': return [min($m + 2, $maxIdx) => $amt];
            case 'net90': return [min($m + 3, $maxIdx) => $amt];

            case 'custom':
                $out = [];
                foreach (($terms['tranches'] ?? []) as $tranche) {
                    $pct    = (float) ($tranche['pct'] ?? $tranche['rate'] ?? 0);
                    $days   = (int)   ($tranche['days'] ?? $tranche['month_offset'] ?? 0);
                    $offset = (int) round($days / 30);
                    $idx    = min($m + $offset, $maxIdx);
                    if ($pct > 0) $out[$idx] = ($out[$idx] ?? 0) + round($amt * $pct / 100, 2);
                }
                return $out;

            default:
                return [$m => $amt];
        }
    }

    // ── structured installment breakdown (ported from
    //    FixedAssetPlanService::buildPaymentSchedule()'s 'installment'
    //    branch) — reservation % + contractual % + remainder split
    //    into $count installments at $interval, after $grace_months ──
    private static function applyInstallmentStructure(float $amount, array $terms, int $startIndex, int $totalMonths): array
    {
        $maxIdx   = $totalMonths - 1;
        $schedule = array_fill(0, $totalMonths, 0.0);

        $reservationPct = (float) ($terms['reservation_pct'] ?? 0) / 100;
        $contractualPct = (float) ($terms['contractual_pct'] ?? 0) / 100;
        $afterMonths    = (int) ($terms['after_months'] ?? 0);
        $graceMonths    = (int) ($terms['grace_months'] ?? 0);
        $count          = max(0, (int) ($terms['count'] ?? 0));
        $intervalMonths = self::periodSize($terms['interval'] ?? 'monthly', 1);
        $remainderPct   = max(0.0, 1.0 - $reservationPct - $contractualPct);

        if ($reservationPct > 0) {
            $idx = min($startIndex, $maxIdx);
            $schedule[$idx] += round($amount * $reservationPct, 2);
        }

        if ($contractualPct > 0) {
            $idx = min($startIndex + $afterMonths, $maxIdx);
            $schedule[$idx] += round($amount * $contractualPct, 2);
        }

        if ($remainderPct > 0 && $count > 0) {
            $installmentAmt = ($amount * $remainderPct) / $count;
            $firstIdx       = $startIndex + $afterMonths + $graceMonths + $intervalMonths;
            for ($i = 0; $i < $count; $i++) {
                $idx = min($firstIdx + $i * $intervalMonths, $maxIdx);
                $schedule[$idx] += round($installmentAmt, 2);
            }
        }

        return self::round($schedule);
    }

    private static function periodSize(string $preset, int $default = 1): int
    {
        return match ($preset) {
            'quarterly'    => 3,
            'semi_annual'  => 6,
            'annual'       => 12,
            'monthly'      => 1,
            default        => $default,
        };
    }

    private static function round(array $values): array
    {
        return array_map(fn ($v) => round($v, 2), $values);
    }
}
