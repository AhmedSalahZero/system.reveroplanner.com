<?php

// ══════════════════════════════════════════════════════════════════
//  QuickStudyTarget
//
//  "The price needed for your target": the profit you want (a margin on the selling price, or a mark-up on the
//  full cost) and by how much ALL the selling prices would have to change to reach it.
//
//  It is solved with the real calculations: the prices are moved, the Project Results are recalculated (so the
//  sales commission, the marketing % of sales, the loan and its interest all follow the new prices), and the move
//  that gives the target is found by bisection. The prices of the study are put back at the end: nothing is saved.
//  The margin is the net profit (after tax) of the Project Results over the sales, as on the results page.
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

use App\Models\Project;
use Illuminate\Support\Facades\DB;

class QuickStudyTarget
{
    public const LOW = -70.0;
    public const HIGH = 300.0;

    /** A mark-up on the full cost, as the margin on the selling price it equals. */
    public static function marginOf(string $basis, float $pct): float
    {
        return $basis === 'markup' ? $pct / (100 + $pct) : $pct / 100;
    }

    /**
     * @return array{shift: ?float, margin_now: ?float, goal: float}  shift = the % change of every price (null: the target cannot be reached by prices)
     */
    public static function solve(Project $project, string $basis, float $pct): array
    {
        $goal = self::marginOf($basis, $pct);

        DB::beginTransaction();
        try {
            $base = DB::table('price_cards')->where('project_id', $project->id)->pluck('manual_price_per_sqm', 'id')->all();
            $margin = function (float $x) use ($project, $base): float {
                foreach ($base as $id => $price) {
                    DB::table('price_cards')->where('id', $id)->update(['manual_price_per_sqm' => round((float) $price * (1 + $x / 100), 4)]);
                }

                return (float) (StudyService::resultsStatement($project)['kpis']['net_margin'] ?? -1.0);
            };

            $now = $margin(0.0);
            $shift = self::bisect($margin, $goal, $now);
        } finally {
            DB::rollBack();                                               // the prices of the study are never changed here
        }

        return ['shift' => $shift, 'margin_now' => $now, 'goal' => $goal];
    }

    /** Finds x between LOW and HIGH where $f(x) reaches $goal ($f rises with x); null when even HIGH is not enough. */
    public static function bisect(callable $f, float $goal, ?float $at0 = null): ?float
    {
        if ($at0 !== null && abs($at0 - $goal) < 0.00005) {
            return 0.0;
        }
        $lo = self::LOW;
        $hi = self::HIGH;
        $fl = $f($lo);
        $fh = $f($hi);
        if ($fh < $goal) {
            return null;
        }
        if ($fl > $goal) {
            return $lo;
        }
        for ($i = 0; $i < 14; $i++) {
            $mid = ($lo + $hi) / 2;
            $fm = $f($mid);
            if ($fm < $goal) {
                $lo = $mid;
                $fl = $fm;
            } else {
                $hi = $mid;
                $fh = $fm;
            }
        }
        // the last step: along the straight line between the two ends (the margin is smooth in the price)
        $x = $fh > $fl ? $lo + ($goal - $fl) / ($fh - $fl) * ($hi - $lo) : ($lo + $hi) / 2;

        return round($x, 2);
    }
}
