<?php

// ══════════════════════════════════════════════════════════════════
//  PhaseShares — keeps the splits between phases adding up when a phase
//  is added or deleted: the whole land's shares and each setup expense.
//  A deleted phase's share goes to the others in proportion.
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

use App\Models\CompoundLand;
use App\Models\Project;

class PhaseShares
{
    /** An expense saved before there was any phase goes wholly to the first one. */
    public static function added(Project $project, CompoundLand $phase): void
    {
        foreach ($project->setupExpenses()->get() as $expense) {
            if (empty($expense->phase_shares)) {
                $expense->update(['phase_shares' => [(string) $phase->id => 100]]);
            }
        }
    }

    public static function removing(Project $project, CompoundLand $phase): void
    {
        $gone = (string) $phase->id;
        $phase->delete();
        $left = $project->compoundLands()->get();
        $ids = $left->pluck('id')->map(fn ($i) => (string) $i)->all();

        foreach ($project->setupExpenses()->get() as $expense) {
            $shares = (array) $expense->phase_shares;
            $expense->update(['phase_shares' => $ids === [] ? null : self::without($shares, $gone, $ids)]);
        }

        if ($project->land_mode === 'whole' && $ids !== []) {
            $shares = [$gone => (float) ($phase->land_share_percent ?? 0)];
            foreach ($left as $l) {
                $shares[(string) $l->id] = (float) ($l->land_share_percent ?? 0);
            }
            if ($shares[$gone] > 0) {
                $new = self::without($shares, $gone, $ids);
                foreach ($left as $l) {
                    $l->update(['land_share_percent' => $new[(string) $l->id]]);
                }
            }
            LandSplitService::apply($project);
        }
    }

    /**
     * The shares of the remaining phases after $gone's part is handed to them in proportion (equally
     * when none of them had any). The total stays what it was; the last one takes the rounding.
     *
     * @param  list<string>  $ids  the remaining phases
     */
    public static function without(array $shares, string $gone, array $ids): array
    {
        $total = array_sum(array_map('floatval', $shares));
        $rest = array_sum(array_map(fn ($id) => (float) ($shares[$id] ?? 0), $ids));
        if ($total <= 0) {
            $total = 100.0;
        }

        $out = [];
        $given = 0.0;
        $takers = $rest > 0 ? array_values(array_filter($ids, fn ($id) => (float) ($shares[$id] ?? 0) > 0)) : $ids;
        foreach ($ids as $id) {
            $out[$id] = 0.0;
        }
        foreach ($takers as $i => $id) {
            $out[$id] = $i === count($takers) - 1 ? round($total - $given, 2)
                : round($rest > 0 ? $total * (float) $shares[$id] / $rest : $total / count($takers), 2);
            $given += $out[$id];
        }

        return $out;
    }
}
