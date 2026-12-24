<?php

namespace App\Services;

// ══════════════════════════════════════════════════════════════════
//  ConstructionPlanEngine — one construction plan, month by month (no database).
//
//  The user's inputs for ONE plan (already allocated to its scope):
//    base          cost at today's prices, before contingency (rate × area, lump sum or rate × units)
//    contingency   % added on top
//    inflation     % per year, compounding from the STUDY start (month 0)
//    start, months the first month of work (0 = study start) and how many months it lasts
//    curve         s_curve | even | front | back  — how the work is spread over the months
//    payment       down % of the whole cost paid at the plan's first month, and balance rows
//                  [{percent, days}] — each pays that % of every month's work, days/30 months later
//    retention     {percent, release_after}  % held back from every balance payment, paid out
//                  release_after months after the LAST month of work
//    factors       price-adjustment rows [{weight, change}] where change[m] is the price change
//                  of that factor in month m (0.08 = +8%), already zero while inside its tolerance
//
//  WORK (cost incurred) is what the sales plan, Land Cost and the lenders read.
//  CASH is what is paid to the contractor. Both come out as arrays from month 0.
//
//  Price adjustment (official formula): the share of the work that follows a factor
//  (its weight) changes by that factor's price change. Only the REST of the work follows
//  general inflation, so the same rise is never counted twice.
//
//    work(m) = contract work(m) × [ (1 − W) × inflation(m) + Σ weight × (1 + change(m)) ]
// ══════════════════════════════════════════════════════════════════
class ConstructionPlanEngine
{
    public const CURVES = ['s_curve', 'even', 'front', 'back'];

    /** What a new plan starts with. */
    public const DEFAULTS = [
        'kind' => 'building', 'quantity_sqm' => null, 'activity_name' => '',
        'sub_activity' => '', 'scope' => 'phase', 'compound_land_id' => null, 'building_id' => null,
        'allocation_base' => 'bua', 'manual_split' => [],
        'cost_mode' => 'per_m2', 'rate' => 0.0, 'contingency_percent' => 5.0, 'inflation_percent' => 0.0,
        'start_month' => 0, 'duration_months' => 12, 'curve' => 's_curve',
        'down_percent' => 20.0, 'balance_rows' => [['percent' => 40.0, 'days' => 30], ['percent' => 40.0, 'days' => 60]],
        'retention_percent' => 0.0, 'retention_release_months' => 12,
        'adjust_prices' => false, 'adjust_weights' => [], 'notes' => '',
    ];

    /** Share of the work done in each of `$months` months (sums to 1). */
    public static function weights(string $curve, int $months): array
    {
        $months = max(1, $months);
        if ($curve === 'even' || ! in_array($curve, self::CURVES, true)) {
            return array_fill(0, $months, 1 / $months);
        }
        $shape = ['s_curve' => 'symmetric', 'front' => 'front_loaded', 'back' => 'back_loaded'][$curve];
        [$alpha, $beta] = SCurveEngine::resolveShape(['shape' => $shape]);

        return SCurveEngine::weights($months, $alpha, $beta);
    }

    /** Months between the work and the payment: 30 days = 1 month. */
    public static function lagMonths($days): int
    {
        return max(0, (int) round(((float) $days) / 30));
    }

    /**
     * @return array{
     *   work: float[], cash: float[], adjustment: float[], held: float[], released: float[], cumulative_percent: float[],
     *   totals: array<string, float>, first_month: int, last_work_month: int, last_month: int
     * }
     */
    public static function schedule(array $plan): array
    {
        $base        = max(0.0, (float) ($plan['base'] ?? 0));
        $contingency = max(0.0, (float) ($plan['contingency'] ?? 0));
        $inflation   = (float) ($plan['inflation'] ?? 0);
        $start       = max(0, (int) ($plan['start'] ?? 0));
        $months      = max(1, (int) ($plan['months'] ?? 1));
        $factors     = array_values($plan['factors'] ?? []);
        $down        = min(100.0, max(0.0, (float) ($plan['payment']['down'] ?? 0)));
        $rows        = array_values($plan['payment']['balance'] ?? []);
        $retPct      = min(100.0, max(0.0, (float) ($plan['retention']['percent'] ?? 0)));
        $releaseAfter = max(0, (int) ($plan['retention']['release_after'] ?? 0));

        $contract = $base * (1 + $contingency / 100);
        $w        = self::weights((string) ($plan['curve'] ?? 's_curve'), $months);
        $linked   = min(1.0, array_sum(array_map(fn ($f) => max(0.0, (float) ($f['weight'] ?? 0)), $factors)));

        $lastWork = $start + $months - 1;
        $work = $adjustment = [];
        $totalWork = 0.0;
        $totalAdj = 0.0;
        $totalInflation = 0.0;
        for ($i = 0; $i < $months; $i++) {
            $m        = $start + $i;
            $cw       = $contract * $w[$i];
            $infl     = pow(1 + $inflation / 100, $m / 12);
            $factored = 0.0;
            foreach ($factors as $f) {
                $factored += max(0.0, (float) $f['weight']) * (1 + (float) ($f['change'][$m] ?? 0));
            }
            $withAdj    = $cw * ((1 - $linked) * $infl + $factored);
            $withoutAdj = $cw * $infl;
            $work[$m]       = $withAdj;
            $adjustment[$m] = $withAdj - $withoutAdj;
            $totalWork += $withAdj;
            $totalAdj += $withAdj - $withoutAdj;
            $totalInflation += $withoutAdj - $cw;
        }

        // Cash. Down payment: % of the whole cost, at the plan's first month.
        $cash = $held = $released = [];
        $add = function (array &$arr, int $m, float $v) { $arr[$m] = ($arr[$m] ?? 0.0) + $v; };
        $add($cash, $start, $totalWork * $down / 100);

        $balancePct = 0.0;
        foreach ($rows as $r) {
            $pct = max(0.0, (float) ($r['percent'] ?? 0));
            if ($pct <= 0) {
                continue;
            }
            $balancePct += $pct;
            $lag = self::lagMonths($r['days'] ?? 0);
            foreach ($work as $m => $v) {
                $gross = $v * $pct / 100;
                $hold  = $gross * $retPct / 100;
                $add($cash, $m + $lag, $gross - $hold);
                $add($held, $m + $lag, $hold);
            }
        }
        $totalHeld = $totalWork * $balancePct / 100 * $retPct / 100;
        if ($totalHeld > 0) {
            $add($cash, $lastWork + $releaseAfter, $totalHeld);
            $add($released, $lastWork + $releaseAfter, $totalHeld);
        }

        $last = max($lastWork, $cash === [] ? 0 : max(array_keys($cash)));
        $dense = function (array $a) use ($last) {
            $o = [];
            for ($m = 0; $m <= $last; $m++) {
                $o[] = round($a[$m] ?? 0.0, 2);
            }

            return $o;
        };
        $cum = [];
        $run = 0.0;
        for ($m = 0; $m <= $last; $m++) {
            $run += $work[$m] ?? 0.0;
            $cum[] = $totalWork > 0 ? round($run / $totalWork * 100, 4) : 0.0;
        }

        return [
            'work' => $dense($work), 'cash' => $dense($cash), 'adjustment' => $dense($adjustment),
            'held' => $dense($held), 'released' => $dense($released), 'cumulative_percent' => $cum,
            'totals' => [
                'base' => round($base, 2), 'contingency' => round($contract - $base, 2), 'inflation' => round($totalInflation, 2),
                'adjustment' => round($totalAdj, 2), 'total' => round($totalWork, 2), 'retention' => round($totalHeld, 2),
            ],
            'first_month' => $start, 'last_work_month' => $lastWork, 'last_month' => $last,
        ];
    }

    /** The first month in which `$percent`% of the work is done (null if never). Used for "sales start by construction progress". */
    public static function monthReaching(array $cumulativePercent, float $percent): ?int
    {
        foreach ($cumulativePercent as $m => $p) {
            if ($p + 1e-9 >= $percent) {
                return (int) $m;
            }
        }

        return null;
    }

    /** The payment rows are valid only when they add up to exactly 100%. */
    public static function paymentTotal(array $payment): float
    {
        return round((float) ($payment['down'] ?? 0) + array_sum(array_map(fn ($r) => (float) ($r['percent'] ?? 0), $payment['balance'] ?? [])), 4);
    }
}
