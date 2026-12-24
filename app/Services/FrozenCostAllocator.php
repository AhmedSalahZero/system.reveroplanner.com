<?php

// ═══════════════════════════════════════════════════════════
//  FrozenCostAllocator
//
//  Units given to the land owner bring no revenue. Their construction cost is the price
//  of the land, so it is spread over the m² of the OTHER units of the SAME phase,
//  sold and rented together, by saleable m² (agreed with the owner).
//
//  Pure arithmetic on plain arrays.
// ═══════════════════════════════════════════════════════════

namespace App\Services;

class FrozenCostAllocator
{
    /**
     * @param  float|array  $frozenCost  the total cost of the frozen units, or that cost month by month
     * @param  array  $groups  [{key, area (saleable m² of all units in the group), use: 'sale'|'rent'}]
     * @return array{per_sqm: float|array, shares: array, sale: float|array, rent: float|array, unallocated: float, total_area: float, warning: ?string}
     */
    public static function allocate(float|array $frozenCost, array $groups): array
    {
        $isMonthly = is_array($frozenCost);
        $total = $isMonthly ? array_sum($frozenCost) : $frozenCost;
        $area = 0.0;
        foreach ($groups as $g) {
            $area += max(0.0, (float) ($g['area'] ?? 0));
        }

        $scale = fn (float $part) => $isMonthly
            ? array_map(fn ($v) => round($v * $part, 2), $frozenCost)
            : round($frozenCost * $part, 2);

        if ($area <= 0.0) {
            return [
                'per_sqm' => 0.0, 'shares' => [], 'sale' => $scale(0.0), 'rent' => $scale(0.0),
                'unallocated' => round($total, 2), 'total_area' => 0.0,
                'warning' => $total > 0 ? 'no_area_to_allocate' : null,
            ];
        }

        $shares = [];
        $saleShare = 0.0;
        $rentShare = 0.0;
        foreach ($groups as $g) {
            $part = max(0.0, (float) ($g['area'] ?? 0)) / $area;
            $shares[$g['key']] = ['share' => $part, 'cost' => round($total * $part, 2)];
            if (($g['use'] ?? 'sale') === 'rent') {
                $rentShare += $part;
            } else {
                $saleShare += $part;
            }
        }

        return [
            'per_sqm' => round($total / $area, 4),
            'shares' => $shares,
            'sale' => $scale($saleShare),
            'rent' => $scale($rentShare),
            'unallocated' => 0.0,
            'total_area' => round($area, 2),
            'warning' => null,
        ];
    }
}
