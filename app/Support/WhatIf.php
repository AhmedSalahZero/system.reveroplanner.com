<?php

// ═══════════════════════════════════════════════════════════
//  WhatIf — "what if prices rise 10% and construction costs rise 5%?"
//
//  While WhatIf::run() is working, every selling price is multiplied by (1 + price%) and every construction
//  rate by (1 + cost%). Because it acts at the source (the unit price and the construction rate), everything
//  that depends on them follows by itself: collections, commissions, the maintenance deposit, soft costs that
//  are a % of construction or of sales, the funding need, the loan, the equity, the interest and the profit.
//  Nothing is saved. When the work is done (even after an error) the factors go back to 1.
// ═══════════════════════════════════════════════════════════

namespace App\Support;

class WhatIf
{
    private static float $price = 1.0;
    private static float $cost = 1.0;

    /** Selling prices × this. */
    public static function price(): float
    {
        return self::$price;
    }

    /** Construction rates × this. */
    public static function cost(): float
    {
        return self::$cost;
    }

    /** Work out $fn with the prices and the construction cost changed by the given percentages (−90 to +500). */
    public static function run(float $pricePercent, float $costPercent, callable $fn): mixed
    {
        $before = [self::$price, self::$cost];
        self::$price = 1 + max(-90.0, min(500.0, $pricePercent)) / 100;
        self::$cost = 1 + max(-90.0, min(500.0, $costPercent)) / 100;

        try {
            return $fn();
        } finally {
            [self::$price, self::$cost] = $before;
        }
    }
}
