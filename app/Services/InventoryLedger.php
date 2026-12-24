<?php

// ═══════════════════════════════════════════════════════════
//  InventoryLedger  (التكوين السلعي)
//
//  A developer's costs do not hit the income statement when they are spent: they build up
//  in INVENTORY (units for sale) or in INVESTMENT PROPERTY (units for rent) and leave inventory
//  as COST OF SALES when the unit is delivered (agreed with the owner).
//
//    cost into the phase  = construction + land + setup expenses + soft cost + capitalised interest,
//                           month by month (what is incurred, not what is paid)
//    sold units' part     = the sold area ÷ (sold + rented area)       (frozen units' cost is already inside:
//                           it is spread over the other units, Option A)
//    cost of sales        = delivered share × the sold part of the cost so far
//                           (a cost that comes after a delivery is released the same month)
//    rented units' part   = inventory until the rent starts, then investment property
//
//  By month, for every month:
//    cost so far = inventory (sold part) + inventory (rented part) + investment property + cost of sales so far
//
//  Pure arithmetic on plain arrays — no database.
// ═══════════════════════════════════════════════════════════

namespace App\Services;

class InventoryLedger
{
    /**
     * @param  array{
     *   months: int,
     *   cost_in: float[],               development cost incurred per month
     *   interest_in?: float[],          interest capitalised per month
     *   sold_share: float,              0 to 1: the part of the cost that belongs to the units for sale
     *   delivered_share: float[],       0 to 1: share of the units for sale delivered by the end of each month
     *   rent_transfer_month?: ?int      the month the rented units open (null = not known)
     * }  $in
     */
    public static function compute(array $in): array
    {
        $months = max(1, min(600, (int) ($in['months'] ?? 1)));
        $sold = max(0.0, min(1.0, (float) ($in['sold_share'] ?? 1)));
        $transfer = isset($in['rent_transfer_month']) && $in['rent_transfer_month'] !== null ? max(0, (int) $in['rent_transfer_month']) : null;

        $invSold = $invRent = $property = $cos = $cumCost = $interestSoFar = [];
        $cum = 0.0;
        $cumInterest = 0.0;
        $prevCos = 0.0;

        for ($m = 0; $m < $months; $m++) {
            $interest = (float) ($in['interest_in'][$m] ?? 0);
            $cum += (float) ($in['cost_in'][$m] ?? 0) + $interest;
            $cumInterest += $interest;
            $d = max(0.0, min(1.0, (float) ($in['delivered_share'][$m] ?? 0)));

            $poolSold = $sold * $cum;
            $poolRent = (1 - $sold) * $cum;
            $cosSoFar = $d * $poolSold;

            $cos[$m] = max(0.0, $cosSoFar - $prevCos);
            $prevCos = max($prevCos, $cosSoFar);
            $invSold[$m] = $poolSold - $cosSoFar;
            if ($transfer !== null && $m >= $transfer) {
                $invRent[$m] = 0.0;
                $property[$m] = $poolRent;
            } else {
                $invRent[$m] = $poolRent;
                $property[$m] = 0.0;
            }
            $cumCost[$m] = $cum;
            $interestSoFar[$m] = $cumInterest;
        }

        $r = fn (array $a) => array_map(fn ($v) => round($v, 2), $a);
        $inventory = [];
        foreach ($invSold as $m => $v) {
            $inventory[$m] = $v + $invRent[$m];
        }

        return [
            'months' => $months,
            'inventory' => $r($inventory),
            'inventory_sold' => $r($invSold),
            'inventory_rent' => $r($invRent),
            'investment_property' => $r($property),
            'cost_of_sales' => $r($cos),
            'cost_so_far' => $r($cumCost),
            'capitalised_interest_so_far' => $r($interestSoFar),
            'totals' => [
                'cost' => round($cum, 2),
                'cost_of_sales' => round(array_sum($cos), 2),
                'inventory_end' => round($inventory[$months - 1], 2),
                'investment_property_end' => round($property[$months - 1], 2),
            ],
        ];
    }

    /** The part of the cost that belongs to the units for sale, from the sold and the rented area. */
    public static function soldShare(float $soldArea, float $rentArea): float
    {
        $all = $soldArea + $rentArea;

        return $all > 0 ? max(0.0, $soldArea) / $all : 1.0;
    }
}
