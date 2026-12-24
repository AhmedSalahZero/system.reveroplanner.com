<?php

namespace Tests\Unit;

use App\Services\SalesPlanEngine;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  SalesPlanCohortsTest — the Sales Plan can hand over every month's sale with its payment events,
//  which the accounting (delivery, advances) needs.
//
//    1,200,000 sold evenly over 4 months from month 2 = 4 sales of 300,000 (months 2, 3, 4, 5),
//    paid 20% at the sale and 80% with the delivery payment 6 months later.
// ══════════════════════════════════════════════════════════════════
class SalesPlanCohortsTest extends TestCase
{
    private function input(array $over = []): array
    {
        return array_merge([
            'start_month' => '2026-01', 'duration_months' => 60, 'sales_start' => 2, 'period' => 4, 'spread' => 'even',
            'yearly' => [], 'sell_through' => 100, 'rise_percent' => 0, 'rise_every' => 12,
            'agent_percent' => 0, 'agent_base' => 'sales', 'agent_pay' => 'monthly',
            'lines' => [[
                'label' => 'A', 'value' => 1200000, 'delivery_offset' => 6,
                'events' => [['pct' => 20, 'month' => 0, 'type' => 'signing'], ['pct' => 80, 'month' => 6, 'type' => 'delivery']],
            ]],
        ], $over);
    }

    public function test_without_the_flag_nothing_changes(): void
    {
        $r = SalesPlanEngine::compute($this->input());

        $this->assertArrayNotHasKey('cohorts', $r);
        $this->assertEqualsWithDelta(1200000, $r['totals']['sales_booked'], 0.001);
    }

    public function test_every_month_of_selling_is_one_sale_with_its_events(): void
    {
        $r = SalesPlanEngine::compute($this->input(['with_cohorts' => true]));

        $this->assertCount(4, $r['cohorts']);
        $this->assertSame([2, 3, 4, 5], array_column($r['cohorts'], 'sale_month'));
        $this->assertEqualsWithDelta(300000, $r['cohorts'][0]['value'], 0.001);
        $this->assertSame(6, $r['cohorts'][0]['delivery_offset']);
        $this->assertSame(['signing', 'delivery'], array_column($r['cohorts'][0]['events'], 'type'));
        $this->assertEqualsWithDelta(1200000, array_sum(array_column($r['cohorts'], 'value')), 0.001);
    }

    public function test_a_price_rise_is_in_the_value_of_each_sale(): void
    {
        $r = SalesPlanEngine::compute($this->input(['with_cohorts' => true, 'rise_percent' => 10, 'rise_every' => 3]));

        // months 2 is in the first block (factor 1), months 3, 4, 5 are in the second (factor 1.1)
        $this->assertEqualsWithDelta(300000, $r['cohorts'][0]['value'], 0.001);
        $this->assertEqualsWithDelta(330000, $r['cohorts'][1]['value'], 0.001);
        $this->assertEqualsWithDelta(array_sum(array_column($r['cohorts'], 'value')), $r['totals']['sales_booked'], 0.01);
    }

    public function test_each_sale_also_carries_its_value_at_todays_prices(): void
    {
        $r = SalesPlanEngine::compute($this->input(['with_cohorts' => true, 'rise_percent' => 10, 'rise_every' => 3]));

        // the price rise lifts the value, not the units sold: 300,000 of today's units every month
        $this->assertEqualsWithDelta(300000, $r['cohorts'][1]['value_today'], 0.001);
        $this->assertEqualsWithDelta(330000, $r['cohorts'][1]['value'], 0.001);
        $this->assertEqualsWithDelta(1200000, $r['cohorts'][0]['line_potential'], 0.001);
    }

    public function test_a_line_without_a_delivery_payment_has_no_delivery_offset(): void
    {
        $r = SalesPlanEngine::compute($this->input([
            'with_cohorts' => true,
            'lines' => [['label' => 'B', 'value' => 400000, 'events' => [['pct' => 100, 'month' => 0]]]],
        ]));

        $this->assertNull($r['cohorts'][0]['delivery_offset']);
    }

    public function test_typed_events_keep_their_kind_and_the_plain_ones_do_not(): void
    {
        $in = [['type' => 'maintenance', 'pct' => 10, 'month' => 12], ['type' => 'signing', 'pct' => 90, 'month' => 0], ['type' => 'x', 'pct' => 0, 'month' => 3]];

        $this->assertSame([['pct' => 90.0, 'month' => 0, 'type' => 'signing'], ['pct' => 10.0, 'month' => 12, 'type' => 'maintenance']], SalesPlanEngine::normaliseTypedEvents($in));
        $this->assertSame([['pct' => 90.0, 'month' => 0], ['pct' => 10.0, 'month' => 12]], SalesPlanEngine::normaliseEvents($in));
    }
}
