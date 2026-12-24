<?php

// ══════════════════════════════════════════════════════════════════
//  LandSplitService
//
//  When a project with phases buys ONE land as a whole (land_mode
//  'whole'), each phase gets a share of it: area = whole area x share,
//  cost = whole cost x share — so every phase has the same cost per m².
//  The last phase takes what is left, so the phases add up to the land.
//  Call apply() after the whole land or any share changes.
//
//  Switching the land mode is allowed only while nothing depends on it:
//  no land use & permits entered, and no phase has been given a share.
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

use App\Models\Project;

class LandSplitService
{
    public const MODES = ['per_phase', 'whole'];

    public static function apply(Project $project): void
    {
        if ($project->land_mode !== 'whole') {
            return;
        }
        $land = $project->land()->first();
        if (!$land) {
            return;
        }
        $phases = $project->compoundLands()->get()->values();
        $shares = $phases->map(fn ($phase) => (float) ($phase->land_share_percent ?? 0))->all();
        $areas = self::parts((float) $land->land_area_sqm, $shares);
        $costs = self::parts((float) $land->total_land_cost, $shares);
        foreach ($phases as $i => $phase) {
            $phase->update(['land_area_sqm' => $areas[$i], 'total_land_cost' => $costs[$i]]);
        }
    }

    /**
     * $whole shared by percent. When the shares cover the whole land (100%, as the shares form accepts it) the last phase
     * that has a share takes what the others leave. Same as splitBetween() in Utils/landSplit.js.
     *
     * @param  list<float|int>  $shares
     * @return list<float>
     */
    public static function parts(float $whole, array $shares): array
    {
        $parts = array_map(fn ($share) => round($whole * $share / 100, 2), $shares);
        $taking = array_keys(array_filter($shares, fn ($share) => $share > 0));
        if ($taking !== [] && self::coversAll($shares)) {
            $last = end($taking);
            $parts[$last] = 0.0;
            $parts[$last] = round($whole - array_sum($parts), 2);
        }

        return $parts;
    }

    /** @param  array<float|int>  $shares  percents; 33.333 three times counts as the whole land */
    public static function coversAll(array $shares): bool
    {
        return abs(array_sum($shares) - 100) <= 0.01;
    }

    /** null when the mode may be changed, else the reason (an English key for the page). */
    public static function lockReason(Project $project): ?string
    {
        if ($project->landUses()->exists()) {
            return 'land_use';
        }
        if ($project->land_mode === 'whole' && $project->compoundLands()->where('land_share_percent', '>', 0)->exists()) {
            return 'shares';
        }

        return null;
    }
}
