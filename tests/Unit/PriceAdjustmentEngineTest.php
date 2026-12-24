<?php

namespace Tests\Unit;

use App\Services\PriceAdjustmentEngine;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  PriceAdjustmentEngineTest — the price-change rule (no database).
//  Official example: 100 m3 at 200 EGP, 40% cement, index 162.1 -> 179.4 = 853.79 EGP.
// ══════════════════════════════════════════════════════════════════
class PriceAdjustmentEngineTest extends TestCase
{
    public function test_the_official_worked_example(): void
    {
        $this->assertEqualsWithDelta(853.79, PriceAdjustmentEngine::amount(20000, 40, 179.4, 162.1), 0.005);
        $this->assertEqualsWithDelta(0.0, PriceAdjustmentEngine::amount(20000, 40, 100, 0), 1e-9);
        $this->assertTrue(PriceAdjustmentEngine::amount(20000, 40, 150, 162.1) < 0, 'a price fall lowers the cost');
    }

    public function test_inside_the_band_nothing_changes_and_outside_the_full_change_counts(): void
    {
        $c = PriceAdjustmentEngine::changes([0 => 103.0, 1 => 106.0, 2 => 94.0, 3 => 105.0], 100.0, 5.0);
        $this->assertEqualsWithDelta(0.0, $c[0], 1e-9);          // +3%: inside
        $this->assertEqualsWithDelta(0.06, $c[1], 1e-9);         // +6%: the FULL 6%, not the 1% above the band
        $this->assertEqualsWithDelta(-0.06, $c[2], 1e-9);        // -6%: outside the band on the way down
        $this->assertEqualsWithDelta(0.0, $c[3], 1e-9);          // exactly +5%: still inside
    }

    public function test_a_price_with_no_base_price_never_adjusts(): void
    {
        $this->assertSame([0 => 0.0, 1 => 0.0], PriceAdjustmentEngine::changes([0 => 50.0, 1 => 60.0], 0.0, 5.0));
    }

    public function test_months_use_the_last_price_typed_and_hold_it(): void
    {
        $entries = [['date' => '2027-06-10', 'value' => 120.0], ['date' => '2027-03-15', 'value' => 110.0]];
        $p = PriceAdjustmentEngine::monthlyPrices($entries, 100.0, '2027-01-01', 9);
        $this->assertSame(100.0, $p[0]);   // before the first typed price the base holds
        $this->assertSame(100.0, $p[1]);
        $this->assertSame(110.0, $p[2]);   // March: typed on the 15th
        $this->assertSame(110.0, $p[4]);   // no entry: the last one holds
        $this->assertSame(120.0, $p[5]);   // June
        $this->assertSame(120.0, $p[8]);   // after the last entry it stays flat
    }

    public function test_months_before_the_base_date_are_never_adjusted(): void
    {
        $prices = [0 => 130.0, 1 => 130.0, 2 => 130.0, 3 => 130.0];
        $c = PriceAdjustmentEngine::changes($prices, 100.0, 5.0, '2027-03-01', '2027-01-01');
        $this->assertEqualsWithDelta(0.0, $c[0], 1e-9);
        $this->assertEqualsWithDelta(0.0, $c[1], 1e-9);
        $this->assertEqualsWithDelta(0.3, $c[2], 1e-9);
        $this->assertEqualsWithDelta(0.3, $c[3], 1e-9);
    }
}
