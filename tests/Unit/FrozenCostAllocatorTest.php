<?php

namespace Tests\Unit;

use App\Services\FrozenCostAllocator;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FrozenCostAllocatorTest — the cost of the land owner's units is spread over the other
//  units of the same phase, sold and rented together, by saleable m².
//
//    10,000,000 over 7,000 m² sold + 2,000 m² rented = 9,000 m²  →  1,111.11 a m²
//    sold part   7,000 × 1,111.11 = 7,777,777.78
//    rented part 2,000 × 1,111.11 = 2,222,222.22
// ══════════════════════════════════════════════════════════════════
class FrozenCostAllocatorTest extends TestCase
{
    private function areaGroups(): array
    {
        return [
            ['key' => 'flat', 'area' => 5000, 'use' => 'sale'],
            ['key' => 'villa', 'area' => 2000, 'use' => 'sale'],
            ['key' => 'shop', 'area' => 2000, 'use' => 'rent'],
        ];
    }

    public function test_cost_is_spread_over_sold_and_rented_area(): void
    {
        $r = FrozenCostAllocator::allocate(10000000, $this->areaGroups());

        $this->assertEqualsWithDelta(1111.1111, $r['per_sqm'], 0.0001);
        $this->assertEqualsWithDelta(7777777.78, $r['sale'], 0.01);
        $this->assertEqualsWithDelta(2222222.22, $r['rent'], 0.01);
        $this->assertEqualsWithDelta(10000000, $r['sale'] + $r['rent'], 0.01);
        $this->assertEqualsWithDelta(5555555.56, $r['shares']['flat']['cost'], 0.01);
        $this->assertEqualsWithDelta(9000, $r['total_area'], 0.001);
        $this->assertNull($r['warning']);
    }

    public function test_a_phase_without_rent_puts_it_all_on_the_sold_units(): void
    {
        $r = FrozenCostAllocator::allocate(10000000, [['key' => 'flat', 'area' => 7000, 'use' => 'sale']]);

        $this->assertEqualsWithDelta(10000000, $r['sale'], 0.01);
        $this->assertEqualsWithDelta(0, $r['rent'], 0.01);
    }

    public function test_a_monthly_cost_stays_monthly_and_adds_up(): void
    {
        $r = FrozenCostAllocator::allocate([6000000, 4000000], $this->areaGroups());

        $this->assertEqualsWithDelta(4666666.67, $r['sale'][0], 0.01);
        $this->assertEqualsWithDelta(3111111.11, $r['sale'][1], 0.01);
        $this->assertEqualsWithDelta(1333333.33, $r['rent'][0], 0.01);
        $this->assertEqualsWithDelta(888888.89, $r['rent'][1], 0.01);
    }

    public function test_nothing_to_spread_over_is_reported_not_divided_by_zero(): void
    {
        $r = FrozenCostAllocator::allocate(10000000, []);

        $this->assertSame('no_area_to_allocate', $r['warning']);
        $this->assertEqualsWithDelta(10000000, $r['unallocated'], 0.01);
        $this->assertEqualsWithDelta(0, $r['per_sqm'], 0.001);
    }

    public function test_no_frozen_cost_is_quiet(): void
    {
        $r = FrozenCostAllocator::allocate(0.0, []);

        $this->assertNull($r['warning']);
        $this->assertEqualsWithDelta(0, $r['unallocated'], 0.001);
    }
}
