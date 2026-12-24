<?php

// ═══════════════════════════════════════════════════════════
//  FrozenCostCalculator
//
//  Units handed to the land owner are still BUILT by the developer: that construction cost is
//  the price of the land (agreed: never counted twice, no revenue). This works out how much it is.
//
//  A property's construction cost is shared inside the property by saleable m², so the cost of its
//  frozen units = the property's cost × (frozen m² ÷ all m² of the property).
//  FrozenCostAllocator then spreads that cost over the other units of the phase.
//
//  Pure arithmetic on plain arrays — no database.
// ═══════════════════════════════════════════════════════════

namespace App\Services;

class FrozenCostCalculator
{
    /**
     * @param  array  $properties  [{id, total}] the construction cost of each property of the phase
     * @param  array  $unitTypes   SalesPlanInventory unit types: {building_id, total, frozen, saleable_area_sqm}
     * @return array{cost: float, by_property: array<int, float>}
     */
    public static function cost(array $properties, array $unitTypes): array
    {
        $all = [];
        $frozen = [];
        foreach ($unitTypes as $t) {
            $b = (int) ($t['building_id'] ?? 0);
            $area = (float) ($t['saleable_area_sqm'] ?? 0);
            $all[$b] = ($all[$b] ?? 0.0) + (int) ($t['total'] ?? 0) * $area;
            $frozen[$b] = ($frozen[$b] ?? 0.0) + min((int) ($t['frozen'] ?? 0), (int) ($t['total'] ?? 0)) * $area;
        }

        $by = [];
        $sum = 0.0;
        foreach ($properties as $p) {
            $id = (int) ($p['id'] ?? 0);
            if (($all[$id] ?? 0.0) <= 0.0 || ($frozen[$id] ?? 0.0) <= 0.0) {
                continue;
            }
            $c = (float) ($p['total'] ?? 0) * $frozen[$id] / $all[$id];
            $by[$id] = round($c, 2);
            $sum += $c;
        }

        return ['cost' => round($sum, 2), 'by_property' => $by];
    }

    /** The phase's monthly work cost, scaled to the part that belongs to the frozen units. */
    public static function monthly(array $phaseWork, float $frozenCost, float $phaseTotal): array
    {
        $share = $phaseTotal > 0 ? $frozenCost / $phaseTotal : 0.0;

        return array_map(fn ($v) => round((float) $v * $share, 2), $phaseWork);
    }

    /**
     * The groups FrozenCostAllocator spreads the cost over: what is sold and what is rented, by m².
     *
     * @param  array  $rentTypes  RentPlanService::inventory() unit types: {key, saleable_area_sqm, sold, for_rent}
     */
    public static function groups(array $rentTypes): array
    {
        $out = [];
        foreach ($rentTypes as $t) {
            $area = (float) ($t['saleable_area_sqm'] ?? 0);
            if ((int) ($t['sold'] ?? 0) > 0) {
                $out[] = ['key' => $t['key'] . '|sale', 'area' => (int) $t['sold'] * $area, 'use' => 'sale'];
            }
            if ((int) ($t['for_rent'] ?? 0) > 0) {
                $out[] = ['key' => $t['key'] . '|rent', 'area' => (int) $t['for_rent'] * $area, 'use' => 'rent'];
            }
        }

        return $out;
    }
}
