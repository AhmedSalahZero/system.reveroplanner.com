<?php

namespace Tests\Unit;

use App\Services\SalesPlanEngine;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  SalesPlanEngineTest — the arithmetic of the Sales Plan (no database).
//  Every expected number below can be worked out by hand:
//
//    1,200,000 sold evenly over 4 months from month 2 = 300,000 a month;
//    a plan paying 20% at the sale and 80% six months later turns each
//    300,000 into 60,000 at once and 240,000 six months after.
// ══════════════════════════════════════════════════════════════════
class SalesPlanEngineTest extends TestCase
{
    private function input(array $over = []): array
    {
        return array_merge([
            'start_month' => '2026-01', 'duration_months' => 60, 'sales_start' => 2, 'period' => 4, 'spread' => 'even',
            'yearly' => [], 'sell_through' => 100, 'rise_percent' => 0, 'rise_every' => 12,
            'agent_percent' => 0, 'agent_base' => 'sales', 'agent_pay' => 'monthly',
            'lines' => [['label' => 'A', 'value' => 1200000, 'events' => [['pct' => 20, 'month' => 0], ['pct' => 80, 'month' => 6]]]],
        ], $over);
    }

    // ── weights ──────────────────────────────────────────────────

    public function test_even_weights_are_the_same_every_month(): void
    {
        $this->assertEqualsWithDelta(0.25, SalesPlanEngine::weights('even', 4)[0], 1e-9);
        $this->assertCount(4, SalesPlanEngine::weights('even', 4));
    }

    public function test_front_loaded_is_70_30_and_back_loaded_30_70_over_two_months(): void
    {
        $front = SalesPlanEngine::weights('front', 2);
        $back = SalesPlanEngine::weights('back', 2);
        $this->assertEqualsWithDelta(0.7, $front[0], 1e-9);
        $this->assertEqualsWithDelta(0.3, $front[1], 1e-9);
        $this->assertEqualsWithDelta(0.3, $back[0], 1e-9);
        $this->assertEqualsWithDelta(0.7, $back[1], 1e-9);
    }

    public function test_the_s_curve_starts_slow_peaks_in_the_middle_and_adds_up_to_one(): void
    {
        $w = SalesPlanEngine::weights('s_curve', 36);
        $this->assertEqualsWithDelta(1.0, array_sum($w), 1e-9);
        $this->assertLessThan($w[18], $w[0]);
        $this->assertLessThan($w[18], $w[35]);
        $this->assertEqualsWithDelta(0.004215377559367, $w[0], 1e-9);
    }

    public function test_percent_per_year_spreads_each_year_evenly_over_its_months(): void
    {
        $w = SalesPlanEngine::weights('yearly', 18, [60, 40]);
        $this->assertEqualsWithDelta(0.05, $w[0], 1e-9);
        $this->assertEqualsWithDelta(0.05, $w[11], 1e-9);
        $this->assertEqualsWithDelta(0.4 / 6, $w[12], 1e-9);
        $this->assertEqualsWithDelta(1.0, array_sum($w), 1e-9);
    }

    public function test_yearly_shares_that_do_not_add_to_100_are_scaled_and_empty_ones_fall_back_to_even(): void
    {
        $w = SalesPlanEngine::weights('yearly', 24, [30, 30]);
        $this->assertEqualsWithDelta(1.0, array_sum($w), 1e-9);
        $this->assertEqualsWithDelta(0.5 / 12, $w[0], 1e-9);
        $this->assertEqualsWithDelta(1 / 3, SalesPlanEngine::weights('yearly', 3, [0, 0])[0], 1e-9);
        $this->assertSame([], SalesPlanEngine::weights('even', 0));
    }

    // ── price rise ───────────────────────────────────────────────

    public function test_prices_rise_in_steps_counted_from_the_study_start(): void
    {
        $this->assertEqualsWithDelta(1.21, SalesPlanEngine::priceFactor(24, 10, 12), 1e-9);
        $this->assertEqualsWithDelta(1.0, SalesPlanEngine::priceFactor(11, 10, 12), 1e-9);
        $this->assertEqualsWithDelta(1.06 ** 5, SalesPlanEngine::priceFactor(30, 6, 6), 1e-9);
        $this->assertSame(1.0, SalesPlanEngine::priceFactor(24, 0, 12));
        $this->assertSame(1.0, SalesPlanEngine::priceFactor(24, 10, 0));
    }

    // ── sales and cash ───────────────────────────────────────────

    public function test_sales_follow_the_weights_and_cash_follows_the_payment_plan(): void
    {
        $r = SalesPlanEngine::compute($this->input());

        $this->assertEqualsWithDelta(300000, $r['sales'][2], 0.01);
        $this->assertEqualsWithDelta(300000, $r['sales'][5], 0.01);
        $this->assertEqualsWithDelta(0, $r['sales'][6], 0.01);
        $this->assertEqualsWithDelta(60000, $r['collections'][2], 0.01);   // 20% at the sale
        $this->assertEqualsWithDelta(240000, $r['collections'][8], 0.01);  // 80% six months later
        $this->assertEqualsWithDelta(240000, $r['collections'][11], 0.01);
        $this->assertEqualsWithDelta(1200000, $r['totals']['collected'], 0.01);
        $this->assertSame(2, $r['sales_start']);
        $this->assertSame(5, $r['sales_end']);
        $this->assertSame(11, $r['last_cash_month']);
    }

    public function test_a_line_without_a_plan_is_paid_in_full_in_the_month_of_the_sale(): void
    {
        $r = SalesPlanEngine::compute($this->input(['lines' => [['label' => '', 'value' => 400, 'events' => []]], 'period' => 4]));
        $this->assertEqualsWithDelta(100, $r['collections'][2], 0.01);
        $this->assertEqualsWithDelta(400, $r['totals']['collected'], 0.01);
    }

    public function test_sell_through_and_the_price_rise_change_the_sales(): void
    {
        $r = SalesPlanEngine::compute($this->input([
            'sales_start' => 12, 'period' => 1, 'sell_through' => 50, 'rise_percent' => 10, 'rise_every' => 12,
            'lines' => [['label' => 'A', 'value' => 1000, 'events' => []]],
        ]));
        $this->assertEqualsWithDelta(550, $r['sales'][12], 0.01);     // 1000 × 50% × 1.10
        $this->assertEqualsWithDelta(500, $r['totals']['sales_today'], 0.01);
        $this->assertEqualsWithDelta(550, $r['totals']['sales_booked'], 0.01);
        $this->assertEqualsWithDelta(1.1, $r['totals']['price_factor_at_start'], 1e-9);
    }

    public function test_cash_after_the_study_ends_is_counted_apart(): void
    {
        $r = SalesPlanEngine::compute($this->input([
            'duration_months' => 10, 'sales_start' => 12, 'period' => 1,
            'lines' => [['label' => 'A', 'value' => 1000, 'events' => [['pct' => 50, 'month' => 0], ['pct' => 50, 'month' => 3]]]],
        ]));
        $this->assertEqualsWithDelta(0, $r['totals']['collected_in_study'], 0.01);
        $this->assertEqualsWithDelta(1000, $r['totals']['collected_after'], 0.01);
        $this->assertEqualsWithDelta(1000, $r['totals']['collected'], 0.01);
    }

    public function test_two_payment_plans_are_collected_each_by_its_own_events(): void
    {
        $r = SalesPlanEngine::compute($this->input([
            'sales_start' => 0, 'period' => 1,
            'lines' => [
                ['label' => 'Cash', 'value' => 100, 'events' => [['pct' => 100, 'month' => 0]]],
                ['label' => 'Long', 'value' => 200, 'events' => [['pct' => 50, 'month' => 0], ['pct' => 50, 'month' => 12]]],
            ],
        ]));
        $this->assertEqualsWithDelta(200, $r['collections'][0], 0.01);   // 100 + half of 200
        $this->assertEqualsWithDelta(100, $r['collections'][12], 0.01);
        $this->assertEqualsWithDelta(300, $r['by_line'][0]['collected'] + $r['by_line'][1]['collected'], 0.01);
    }

    public function test_the_yearly_totals_are_by_calendar_year(): void
    {
        // Study starts in November 2026: months 0-1 are 2026, month 2 onwards 2027.
        $r = SalesPlanEngine::compute($this->input(['start_month' => '2026-11', 'sales_start' => 0, 'period' => 4,
            'lines' => [['label' => 'A', 'value' => 400, 'events' => []]]]));
        $this->assertSame(2026, $r['yearly'][0]['year']);
        $this->assertEqualsWithDelta(200, $r['yearly'][0]['sales'], 0.01);
        $this->assertSame(2027, $r['yearly'][1]['year']);
        $this->assertEqualsWithDelta(200, $r['yearly'][1]['sales'], 0.01);
    }

    public function test_the_period_is_capped_so_a_wrong_number_cannot_hang_the_page(): void
    {
        $r = SalesPlanEngine::compute($this->input(['period' => 100000, 'sales_start' => 0, 'lines' => [['label' => '', 'value' => 100, 'events' => []]]]));
        $this->assertLessThanOrEqual(SalesPlanEngine::MAX_MONTHS + 3, $r['months']);
    }

    // ── agent commission ─────────────────────────────────────────

    public function test_the_commission_on_sales_booked_is_paid_every_month(): void
    {
        $r = SalesPlanEngine::compute($this->input(['agent_percent' => 2]));
        $this->assertEqualsWithDelta(6000, $r['agent_paid'][2], 0.01);
        $this->assertEqualsWithDelta(24000, $r['totals']['agent'], 0.01);
    }

    public function test_the_commission_on_cash_follows_the_cash(): void
    {
        $r = SalesPlanEngine::compute($this->input([
            'sales_start' => 12, 'period' => 1, 'sell_through' => 50, 'rise_percent' => 10, 'agent_percent' => 5, 'agent_base' => 'cash',
            'lines' => [['label' => 'A', 'value' => 1000, 'events' => [['pct' => 50, 'month' => 0], ['pct' => 50, 'month' => 3]]]],
        ]));
        $this->assertEqualsWithDelta(13.75, $r['agent_paid'][12], 0.001);   // 5% of 275
        $this->assertEqualsWithDelta(13.75, $r['agent_paid'][15], 0.001);
        $this->assertEqualsWithDelta(0, $r['agent_paid'][13], 0.001);
    }

    public function test_a_quarterly_commission_is_collected_and_paid_at_the_end_of_the_calendar_quarter(): void
    {
        // Study starts in January: quarters end in months 2, 5, 8 … (March, June, September …).
        $r = SalesPlanEngine::compute($this->input(['sales_start' => 0, 'agent_percent' => 10, 'agent_pay' => 'quarterly',
            'lines' => [['label' => 'A', 'value' => 400, 'events' => []]]]));
        $this->assertEqualsWithDelta(0, $r['agent_paid'][0], 0.001);
        $this->assertEqualsWithDelta(30, $r['agent_paid'][2], 0.001);   // months 0,1,2: 3 × 10
        $this->assertEqualsWithDelta(10, $r['agent_paid'][5], 0.001);   // month 3 waits for June
        $this->assertEqualsWithDelta(40, $r['totals']['agent'], 0.001);
    }

    public function test_the_quarter_end_follows_the_study_start_month(): void
    {
        // Study starts in February: the first quarter ends in March = month 1.
        $r = SalesPlanEngine::compute($this->input(['start_month' => '2026-02', 'sales_start' => 0, 'period' => 2, 'agent_percent' => 10, 'agent_pay' => 'quarterly',
            'lines' => [['label' => 'A', 'value' => 200, 'events' => []]]]));
        $this->assertEqualsWithDelta(20, $r['agent_paid'][1], 0.001);
        $this->assertEqualsWithDelta(0, $r['agent_paid'][0], 0.001);
    }

    // ── helpers ──────────────────────────────────────────────────

    public function test_plan_events_become_plain_pairs_sorted_by_month(): void
    {
        $events = SalesPlanEngine::normaliseEvents([
            ['type' => 'delivery', 'pct' => 80, 'month' => 6], ['type' => 'signing', 'pct' => 20, 'month' => 0], ['type' => 'x', 'pct' => 0, 'month' => 3],
        ]);
        $this->assertSame([['pct' => 20.0, 'month' => 0], ['pct' => 80.0, 'month' => 6]], $events);
    }

    public function test_calendar_gives_the_year_and_month_of_a_month_number(): void
    {
        $this->assertSame(['year' => 2027, 'month' => 2], SalesPlanEngine::calendar('2026-11', 3));
        $this->assertSame(['year' => 2026, 'month' => 1], SalesPlanEngine::calendar('2026-01', 0));
    }
}
