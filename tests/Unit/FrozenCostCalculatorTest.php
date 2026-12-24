<?php

namespace Tests\Unit;

use App\Services\FrozenCostAllocator;
use App\Services\FrozenCostCalculator;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FrozenCostCalculatorTest — the construction cost of the land owner's units.
//
//    Tower costs 10,000,000. It has 24 flats of 120 m² (4 frozen) and 12 flats of 90 m².
//    Its area is 24 × 120 + 12 × 90 = 3,960 m²; the frozen flats are 4 × 120 = 480 m².
//    Frozen cost = 10,000,000 × 480 ÷ 3,960 = 1,212,121.21
// ══════════════════════════════════════════════════════════════════
class FrozenCostCalculatorTest extends TestCase
{
    private function types(): array
    {
        return [
            ['building_id' => 1, 'total' => 24, 'frozen' => 4, 'saleable_area_sqm' => 120.0],
            ['building_id' => 1, 'total' => 12, 'frozen' => 0, 'saleable_area_sqm' => 90.0],
            ['building_id' => 2, 'total' => 10, 'frozen' => 0, 'saleable_area_sqm' => 100.0],
        ];
    }

    public function test_the_cost_of_the_frozen_flats_is_their_share_of_the_property(): void
    {
        $r = FrozenCostCalculator::cost([['id' => 1, 'total' => 10000000], ['id' => 2, 'total' => 4000000]], $this->types());

        $this->assertEqualsWithDelta(1212121.21, $r['cost'], 0.01);
        $this->assertEqualsWithDelta(1212121.21, $r['by_property'][1], 0.01);
        $this->assertArrayNotHasKey(2, $r['by_property']);
    }

    public function test_nothing_frozen_costs_nothing(): void
    {
        $r = FrozenCostCalculator::cost([['id' => 2, 'total' => 4000000]], $this->types());

        $this->assertEqualsWithDelta(0, $r['cost'], 0.001);
        $this->assertSame([], $r['by_property']);
    }

    public function test_a_property_with_no_area_is_skipped_not_divided_by_zero(): void
    {
        $r = FrozenCostCalculator::cost([['id' => 9, 'total' => 1000000]], [['building_id' => 9, 'total' => 5, 'frozen' => 5, 'saleable_area_sqm' => 0.0]]);

        $this->assertEqualsWithDelta(0, $r['cost'], 0.001);
    }

    public function test_the_monthly_cost_follows_the_work_of_the_phase(): void
    {
        $m = FrozenCostCalculator::monthly([4000000, 10000000], 1212121.21, 14000000);

        $this->assertEqualsWithDelta(346320.35, $m[0], 0.01);
        $this->assertEqualsWithDelta(865800.86, $m[1], 0.01);
        $this->assertEqualsWithDelta(1212121.21, array_sum($m), 0.02);
        $this->assertSame([0.0, 0.0], FrozenCostCalculator::monthly([1, 2], 0.0, 0.0));
    }

    public function test_the_groups_are_the_sold_and_the_rented_area(): void
    {
        $g = FrozenCostCalculator::groups([
            ['key' => 'a', 'saleable_area_sqm' => 120.0, 'sold' => 20, 'for_rent' => 0],
            ['key' => 'b', 'saleable_area_sqm' => 90.0, 'sold' => 5, 'for_rent' => 7],
        ]);

        $this->assertSame(['a|sale', 'b|sale', 'b|rent'], array_column($g, 'key'));
        $this->assertEqualsWithDelta(2400, $g[0]['area'], 0.001);
        $this->assertEqualsWithDelta(630, $g[2]['area'], 0.001);
        $this->assertSame('rent', $g[2]['use']);
    }

    public function test_the_cost_then_lands_on_the_sold_and_rented_units_by_area(): void
    {
        $groups = FrozenCostCalculator::groups([['key' => 'b', 'saleable_area_sqm' => 100.0, 'sold' => 70, 'for_rent' => 20]]);
        $r = FrozenCostAllocator::allocate(9000000.0, $groups);

        $this->assertEqualsWithDelta(7000000, $r['sale'], 0.01);
        $this->assertEqualsWithDelta(2000000, $r['rent'], 0.01);
    }
}
