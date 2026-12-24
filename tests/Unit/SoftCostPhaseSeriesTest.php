<?php

namespace Tests\Unit;

use App\Services\SoftCostPhaseSeries;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  SoftCostPhaseSeriesTest — soft cost and expenses split by phase.
//    A design fee of 1,000 (100 a month for 10 months) is shared 60% Phase 1, 40% Phase 2.
//    A marketing plan of 200 (20 a month) is all Phase 1.
// ══════════════════════════════════════════════════════════════════
class SoftCostPhaseSeriesTest extends TestCase
{
    private function softResult(): array
    {
        return ['plans' => [
            ['category' => 'cost_of_service', 'total' => 1000, 'expense' => array_fill(0, 10, 100.0), 'cash' => array_fill(0, 10, 100.0),
                'slices' => [['phase' => '1', 'amount' => 600], ['phase' => '2', 'amount' => 400]]],
            ['category' => 'marketing_expenses', 'total' => 200, 'expense' => array_fill(0, 10, 20.0), 'cash' => array_fill(0, 10, 20.0),
                'slices' => [['phase' => '1', 'amount' => 200]]],
        ]];
    }

    public function test_the_service_cost_is_shared_by_the_phases_of_its_slices(): void
    {
        $r = SoftCostPhaseSeries::build($this->softResult(), 12);

        $this->assertEqualsWithDelta(60, $r['1']['service_expense'][0], 0.001);
        $this->assertEqualsWithDelta(40, $r['2']['service_expense'][0], 0.001);
        $this->assertEqualsWithDelta(600, array_sum($r['1']['service_cash']), 0.001);
        $this->assertEqualsWithDelta(0, $r['1']['service_expense'][11], 0.001);
    }

    public function test_marketing_is_kept_apart_as_an_expense(): void
    {
        $r = SoftCostPhaseSeries::build($this->softResult(), 12);

        $this->assertEqualsWithDelta(200, array_sum($r['1']['sga_expense']), 0.001);
        $this->assertEqualsWithDelta(0, array_sum($r['2']['sga_expense']), 0.001);
    }

    public function test_a_plan_with_nothing_in_it_is_skipped(): void
    {
        $r = SoftCostPhaseSeries::build(['plans' => [['category' => 'cost_of_service', 'total' => 0, 'expense' => [], 'cash' => [], 'slices' => []]]], 6);

        $this->assertSame([], $r);
    }
}
