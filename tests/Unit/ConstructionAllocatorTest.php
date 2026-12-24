<?php

namespace Tests\Unit;

use App\Services\ConstructionAllocator;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  ConstructionAllocatorTest — sharing one cost between phases or properties (no database).
//  Worked example: 10,000,000 shared between Phase 1 (built area 30,000 m², 328 units)
//  and Phase 2 (built area 10,000 m², 100 units).
// ══════════════════════════════════════════════════════════════════
class ConstructionAllocatorTest extends TestCase
{
    private function targets(): array
    {
        return [
            1 => ['bua' => 30000, 'sellable' => 24000, 'land' => 60000, 'units' => 328, 'sales' => 1700000000],
            2 => ['bua' => 10000, 'sellable' => 8000, 'land' => 30000, 'units' => 100, 'sales' => 1200000000],
        ];
    }

    public function test_each_base_shares_by_its_own_numbers_and_always_adds_up(): void
    {
        $r = ConstructionAllocator::allocate(10000000, $this->targets(), 'bua');
        $this->assertEqualsWithDelta(7500000, $r['shares'][1], 0.01);
        $this->assertEqualsWithDelta(2500000, $r['shares'][2], 0.01);
        $this->assertFalse($r['fallback']);
        $land = ConstructionAllocator::allocate(10000000, $this->targets(), 'land');
        $this->assertEqualsWithDelta(6666666.67, $land['shares'][1], 0.01);
        $this->assertEqualsWithDelta(10000000, array_sum($land['shares']), 1e-6);
        foreach (['sellable', 'units', 'sales'] as $base) {
            $this->assertEqualsWithDelta(10000000, array_sum(ConstructionAllocator::allocate(10000000, $this->targets(), $base)['shares']), 1e-6, $base);
        }
    }

    public function test_equal_and_manual(): void
    {
        $e = ConstructionAllocator::allocate(10000000, $this->targets(), 'equal');
        $this->assertEqualsWithDelta(5000000, $e['shares'][1], 0.01);
        $m = ConstructionAllocator::allocate(10000000, $this->targets(), 'manual', [1 => 60, 2 => 40]);
        $this->assertEqualsWithDelta(6000000, $m['shares'][1], 0.01);
        $this->assertEqualsWithDelta(4000000, $m['shares'][2], 0.01);
    }

    public function test_a_base_that_is_zero_falls_back_to_built_area_and_says_so(): void
    {
        $t = $this->targets();
        $t[1]['sales'] = 0;
        $t[2]['sales'] = 0;                      // no Sales Plan yet
        $r = ConstructionAllocator::allocate(10000000, $t, 'sales');
        $this->assertTrue($r['fallback']);
        $this->assertSame('bua', $r['base_used']);
        $this->assertEqualsWithDelta(7500000, $r['shares'][1], 0.01);
        $none = ConstructionAllocator::allocate(1000, [1 => ['bua' => 0], 2 => ['bua' => 0]], 'bua');
        $this->assertSame('equal', $none['base_used']);
        $this->assertEqualsWithDelta(500, $none['shares'][1], 0.01);
        $this->assertSame(['shares' => [], 'base_used' => 'bua', 'fallback' => false], ConstructionAllocator::allocate(1000, [], 'bua'));
    }

    public function test_three_ways_to_enter_a_cost(): void
    {
        $this->assertEqualsWithDelta(16000 * 30000, ConstructionAllocator::baseCost('per_m2', 16000, 30000, 328), 0.01);
        $this->assertEqualsWithDelta(5000000, ConstructionAllocator::baseCost('lump_sum', 5000000, 30000, 328), 0.01);
        $this->assertEqualsWithDelta(150000 * 328, ConstructionAllocator::baseCost('per_unit', 150000, 30000, 328), 0.01);
    }
}
