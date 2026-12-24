<?php

namespace Tests\Unit;

use App\Services\PhaseRevenueBuilder;
use App\Services\SalesPlanEngine;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  PhaseRevenueBuilderTest — a phase's sales plans + its construction progress → revenue at delivery.
//
//    1,200,000 sold in 4 sales of 300,000 (months 2 to 5), paid 20% at the sale and 80% six months later.
//    Construction reaches 100% in month 12.
//      each unit would be delivered in months 8 to 11 by its plan, but cannot be before month 12:
//      all 1,200,000 of revenue falls in month 12; until then everything paid is a customer advance.
// ══════════════════════════════════════════════════════════════════
class PhaseRevenueBuilderTest extends TestCase
{
    private function phase(): array
    {
        $sales = SalesPlanEngine::compute([
            'start_month' => '2026-01', 'duration_months' => 60, 'sales_start' => 2, 'period' => 4, 'spread' => 'even',
            'yearly' => [], 'sell_through' => 100, 'rise_percent' => 0, 'rise_every' => 12,
            'agent_percent' => 0, 'agent_base' => 'sales', 'agent_pay' => 'monthly', 'with_cohorts' => true,
            'lines' => [[
                'label' => 'A', 'value' => 1200000, 'delivery_offset' => 6,
                'events' => [['pct' => 20, 'month' => 0, 'type' => 'signing'], ['pct' => 80, 'month' => 6, 'type' => 'delivery']],
            ]],
        ]);

        return ['plans' => [$sales]];
    }

    /** cumulative construction % that reaches 100 in month 12 */
    private function progress(): array
    {
        return array_map(fn ($m) => min(100.0, $m * 100 / 12), range(0, 30));
    }

    public function test_units_are_delivered_when_construction_ends(): void
    {
        $r = PhaseRevenueBuilder::build($this->phase(), $this->progress(), 60);

        $this->assertSame(12, $r['construction_end']);
        $this->assertTrue($r['construction_linked']);
        $this->assertEqualsWithDelta(1200000, $r['revenue'][12], 0.001);
        $this->assertEqualsWithDelta(0, $r['revenue'][11], 0.001);
        $this->assertSame(4, $r['warnings']['delivery_moved_to_construction_end']);
    }

    public function test_everything_paid_before_delivery_is_an_advance(): void
    {
        $r = PhaseRevenueBuilder::build($this->phase(), $this->progress(), 60);

        // the 20% at the sale is 60,000 in each of months 2 to 5; the 80% is 240,000 in each of months 8 to 11
        $this->assertEqualsWithDelta(240000, $r['advances'][5], 0.001);
        $this->assertEqualsWithDelta(240000 + 240000, $r['advances'][8], 0.001);
        $this->assertEqualsWithDelta(1200000, $r['advances'][11], 0.001);
        $this->assertEqualsWithDelta(0, $r['advances'][12], 0.001);
        $this->assertEqualsWithDelta(0, $r['receivables'][12], 0.001);
        $this->assertEqualsWithDelta(1200000, $r['totals']['collections'], 0.001);
    }

    public function test_without_construction_the_plan_delivery_month_is_used_and_flagged(): void
    {
        $r = PhaseRevenueBuilder::build($this->phase(), null, 60);

        $this->assertNull($r['construction_end']);
        $this->assertFalse($r['construction_linked']);
        $this->assertEqualsWithDelta(300000, $r['revenue'][8], 0.001);
        $this->assertEqualsWithDelta(300000, $r['revenue'][11], 0.001);
        $this->assertSame(4, $r['warnings']['no_construction_end']);
    }

    public function test_the_delivered_share_climbs_to_one_when_everything_is_delivered(): void
    {
        $r = PhaseRevenueBuilder::build($this->phase(), $this->progress(), 60);

        $this->assertEqualsWithDelta(1200000, $r['potential_today'], 0.01);
        $this->assertEqualsWithDelta(0, $r['delivered_share'][11], 1e-9);
        $this->assertEqualsWithDelta(1.0, $r['delivered_share'][12], 1e-9);
        $this->assertEqualsWithDelta(1.0, $r['delivered_share'][59], 1e-9);
    }

    public function test_the_delivered_share_follows_each_sale_when_there_is_no_construction(): void
    {
        $r = PhaseRevenueBuilder::build($this->phase(), null, 60);

        // four equal sales delivered in months 8, 9, 10 and 11
        $this->assertEqualsWithDelta(0.25, $r['delivered_share'][8], 1e-9);
        $this->assertEqualsWithDelta(0.5, $r['delivered_share'][9], 1e-9);
        $this->assertEqualsWithDelta(1.0, $r['delivered_share'][11], 1e-9);
    }

    public function test_units_that_never_sell_keep_the_share_below_one(): void
    {
        $sales = SalesPlanEngine::compute([
            'start_month' => '2026-01', 'duration_months' => 60, 'sales_start' => 0, 'period' => 2, 'spread' => 'even',
            'yearly' => [], 'sell_through' => 80, 'rise_percent' => 0, 'rise_every' => 12,
            'agent_percent' => 0, 'agent_base' => 'sales', 'agent_pay' => 'monthly', 'with_cohorts' => true,
            'lines' => [['label' => 'A', 'value' => 1000000, 'delivery_offset' => null, 'events' => [['pct' => 100, 'month' => 0]]]],
        ]);
        $r = PhaseRevenueBuilder::build(['plans' => [$sales]], $this->progress(), 60);

        $this->assertEqualsWithDelta(0.8, $r['delivered_share'][59], 1e-9);
    }

    public function test_a_phase_without_sales_gives_zeros(): void
    {
        $r = PhaseRevenueBuilder::build(['plans' => []], $this->progress(), 24);

        $this->assertSame(24, count($r['revenue']));
        $this->assertEqualsWithDelta(0, array_sum($r['revenue']), 0.001);
    }

    public function test_the_agent_commission_of_every_plan_is_added_up_by_month(): void
    {
        $plan = fn (float $pct) => SalesPlanEngine::compute([
            'start_month' => '2026-01', 'duration_months' => 60, 'sales_start' => 2, 'period' => 4, 'spread' => 'even',
            'yearly' => [], 'sell_through' => 100, 'rise_percent' => 0, 'rise_every' => 12,
            'agent_percent' => $pct, 'agent_base' => 'sales', 'agent_pay' => 'monthly', 'with_cohorts' => true,
            'lines' => [['label' => 'A', 'value' => 1200000, 'delivery_offset' => 6, 'events' => [['pct' => 100, 'month' => 0, 'type' => 'signing']]]],
        ]);

        $r = PhaseRevenueBuilder::build(['plans' => [$plan(2), $plan(1)]], $this->progress(), 60);

        // 300,000 sold in each of months 2 to 5: 2% + 1% = 9,000 a month
        $this->assertEqualsWithDelta(9000, $r['commission'][2], 0.001);
        $this->assertEqualsWithDelta(9000, $r['commission'][5], 0.001);
        $this->assertEqualsWithDelta(0, $r['commission'][6], 0.001);
        $this->assertCount(60, $r['commission']);
        $this->assertEqualsWithDelta(36000, array_sum($r['commission']), 0.001);
    }
}
