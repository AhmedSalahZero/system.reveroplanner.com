<?php

namespace App\Support;

use Illuminate\Support\Collection;

// ══════════════════════════════════════════════════════════════════
//  PropertyMeasures
//
//  What the properties of one land really add up to, per use
//  (residential, commercial, ...):
//   - bua       : building area = for every floor row,
//                 plot x construction% (of the property) x floor's construction%
//                 x number of floors x number of identical properties
//   - sellable  : every unit's saleable area x its count x number of
//                 identical properties (a whole-building unit counts its own area)
//
//  A floor may offer several uses. Every unit carries its own use, so:
//   - the saleable area of a unit goes to the unit's use;
//   - the floor's building area is shared between the uses of its units
//     in proportion to their saleable area (a floor with no units yet
//     goes to the floor's first use).
//  Works for project properties and compound (phase) properties: it only
//  needs the floors / units / wholeUnit relations. A figure that cannot
//  be known (a whole-building sale has no floors, so no BUA) is left out
//  rather than guessed.
// ══════════════════════════════════════════════════════════════════
class PropertyMeasures
{
    /** The use of a unit: its own, or (older rows) the one its floor had. */
    public static function unitUse($unit, $floor = null): ?string
    {
        $use = $unit->project_type ?? null;

        return $use ?: ($floor->project_type ?? null);
    }

    /** The first use a floor offers (used when it has no unit yet). */
    public static function floorFirstUse($floor): ?string
    {
        $cats = $floor->categories ?? null;

        return (is_array($cats) && $cats !== []) ? array_values($cats)[0] : ($floor->project_type ?? null);
    }

    /**
     * Every floor cut into one slice per use.
     *
     * @param  Collection  $buildings  buildings with floors.units (and floors.floorType when the kind is needed) and wholeUnit loaded
     * @return list<array{building:mixed, floor:mixed, category:?string, bua:float, sellable:float}>
     */
    public static function slices(Collection $buildings): array
    {
        $out = [];
        foreach ($buildings as $b) {
            $copies    = max(1, (int) $b->count);
            $footprint = ($b->plot_area_sqm ?? 0) * ($b->permitted_construction_percent ?? 0) / 100;

            foreach ($b->floors as $floor) {
                $floorBua = $footprint * $floor->construction_percent / 100 * $floor->count * $copies;

                $sellable = [];
                foreach ($floor->units as $u) {
                    $use = self::unitUse($u, $floor);
                    // units are counted PER FLOOR: a floor card repeated 6 times has 6 of them
                    $sellable[$use] = ($sellable[$use] ?? 0) + $u->count * $u->saleable_area_sqm * $floor->count * $copies;
                }

                $total = array_sum($sellable);
                if ($sellable === []) {
                    $out[] = ['building' => $b, 'floor' => $floor, 'category' => self::floorFirstUse($floor), 'bua' => $floorBua, 'sellable' => 0.0];
                    continue;
                }
                foreach ($sellable as $use => $area) {
                    $share = $total > 0 ? $area / $total : 1 / count($sellable);
                    $out[] = ['building' => $b, 'floor' => $floor, 'category' => $use, 'bua' => $floorBua * $share, 'sellable' => (float) $area];
                }
            }

            if ($b->selling_structure === 'whole_building' && $b->wholeUnit) {
                $out[] = [
                    'building' => $b, 'floor' => null, 'category' => $b->wholeUnit->project_type,
                    'bua' => 0.0, 'sellable' => (float) ($b->wholeUnit->saleable_area_sqm * $copies),
                ];
            }
        }

        return $out;
    }

    /**
     * @param  Collection  $buildings  buildings with floors.units and wholeUnit loaded
     * @return array<string, array{bua: float, sellable: float}>  keyed by category
     */
    public static function byCategory(Collection $buildings): array
    {
        $out = [];
        foreach (self::slices($buildings) as $s) {
            $cat = $s['category'];
            $out[$cat] ??= ['bua' => 0.0, 'sellable' => 0.0];
            $out[$cat]['bua'] += $s['bua'];
            $out[$cat]['sellable'] += $s['sellable'];
        }

        foreach ($out as $cat => $m) {
            $out[$cat] = ['bua' => round($m['bua'], 2), 'sellable' => round($m['sellable'], 2)];
        }

        return $out;
    }

    /** The use a property mainly belongs to: the one with the most saleable area (first floor's as a fallback). */
    public static function mainCategory($building): ?string
    {
        $by = self::byCategory(collect([$building]));
        if ($by === []) {
            return null;
        }
        uasort($by, fn ($a, $b) => $b['sellable'] <=> $a['sellable']);

        return array_key_first($by);
    }
}
