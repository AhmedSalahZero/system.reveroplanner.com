<?php

// ═══════════════════════════════════════════════════════════
//  FinanceMath
//
//  The few return measures the statements and the Valuation share. Pure arithmetic on a
//  list of monthly cash flows (month 0 first; money in is +, money out is −).
//    • irr()      the yearly return that makes the cash flows worth nothing today
//    • payback()  the first month the running total is back to zero or above
//    • npv()      the cash flows brought back to today at a yearly rate
// ═══════════════════════════════════════════════════════════

namespace App\Services;

class FinanceMath
{
    /** Yearly IRR as a decimal (0.18 = 18%), or null when the flows never change sign or no answer is found. */
    public static function irr(array $flows): ?float
    {
        $f = array_values(array_map('floatval', $flows));
        $hasIn = false;
        $hasOut = false;
        foreach ($f as $v) {
            $hasIn = $hasIn || $v > 0.005;
            $hasOut = $hasOut || $v < -0.005;
        }
        if (! $hasIn || ! $hasOut) {
            return null;
        }

        $value = function (float $r) use ($f): float {
            $s = 0.0;
            foreach ($f as $i => $v) {
                $s += $v / pow(1 + $r, $i);
            }

            return $s;
        };

        // A payment after the last income (for example a tax paid the following April) can give a second, meaningless answer
        // on the other side of zero. So start at 0% and walk towards the side the money says: up when more comes back than
        // was paid, down when less does. The first change of sign met is the return. When that side has none there is no return:
        // the answer on the other side would show a profit as a loss, or a loss as a profit.
        $up = [0.0, 0.005, 0.01, 0.02, 0.03, 0.05, 0.07, 0.1, 0.15, 0.2, 0.3, 0.5, 1.0];
        $down = [0.0, -0.005, -0.01, -0.02, -0.03, -0.05, -0.07, -0.1, -0.15, -0.2, -0.3, -0.4, -0.5];
        $steps = array_sum($f) >= 0 ? $up : $down;
        $best = null;
        $prev = $value($steps[0]);
        for ($k = 1; $k < count($steps) && $best === null; $k++) {
            $next = $value($steps[$k]);
            if ($prev * $next <= 0) {
                $best = [$steps[$k - 1], $steps[$k], $prev];
            }
            $prev = $next;
        }
        if ($best === null) {
            return null;
        }
        [$lo, $hi, $flo] = $best;
        for ($k = 0; $k < 100; $k++) {
            $mid = ($lo + $hi) / 2;
            $fm = $value($mid);
            if ($flo * $fm <= 0) {
                $hi = $mid;
            } else {
                $lo = $mid;
                $flo = $fm;
            }
        }
        $monthly = ($lo + $hi) / 2;

        return round(pow(1 + $monthly, 12) - 1, 6);
    }

    /** The first month the running total is zero or above after it has been below zero; null if it never was or never recovers. */
    public static function payback(array $flows): ?int
    {
        $run = 0.0;
        $below = false;
        foreach (array_values($flows) as $m => $v) {
            $run += (float) $v;
            if ($run < -0.005) {
                $below = true;
            } elseif ($below && $run >= -0.005) {
                return $m;
            }
        }

        return null;
    }

    /** Present value at a yearly rate (a decimal); month 0 is not discounted. */
    public static function npv(array $flows, float $yearlyRate): float
    {
        $m = pow(1 + $yearlyRate, 1 / 12) - 1;
        $s = 0.0;
        foreach (array_values($flows) as $i => $v) {
            $s += (float) $v / pow(1 + $m, $i);
        }

        return round($s, 2);
    }
}
