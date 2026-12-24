<?php

namespace Tests\Unit;

use App\Services\ConstructionPlanEngine;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  ConstructionPlanEngineTest — one construction plan month by month (no database).
//  Worked example: a plan of 10,000,000 over 10 even months, starting at month 0.
//   Down payment 20% of the whole cost = 2,000,000 at month 0.
//   Balance rate 1: 40% of each month's work, 30 days later.
//   Balance rate 2: 40% of each month's work, 60 days later.
//   Work is 1,000,000 a month, so cash is 2,000,000 at month 0, 400,000 at month 1,
//   800,000 in months 2..9 and 10, and 400,000 in month 11. The total is 10,000,000.
// ══════════════════════════════════════════════════════════════════
class ConstructionPlanEngineTest extends TestCase
{
    private function plan(array $o = []): array
    {
        return array_replace_recursive([
            'base' => 10000000, 'contingency' => 0, 'inflation' => 0, 'start' => 0, 'months' => 10, 'curve' => 'even',
            'payment' => ['down' => 20, 'balance' => [['percent' => 40, 'days' => 30], ['percent' => 40, 'days' => 60]]],
        ], $o);
    }

    public function test_every_curve_spreads_the_whole_work_and_has_the_right_shape(): void
    {
        foreach (ConstructionPlanEngine::CURVES as $curve) {
            $this->assertEqualsWithDelta(1.0, array_sum(ConstructionPlanEngine::weights($curve, 12)), 1e-9, $curve);
        }
        $even = ConstructionPlanEngine::weights('even', 4);
        $this->assertEqualsWithDelta(0.25, $even[0], 1e-9);
        $s = ConstructionPlanEngine::weights('s_curve', 11);
        $this->assertTrue($s[5] > $s[0] && $s[5] > $s[10]);
        $front = ConstructionPlanEngine::weights('front', 12);
        $back = ConstructionPlanEngine::weights('back', 12);
        $this->assertTrue(array_search(max($front), $front) < array_search(max($back), $back));
    }

    public function test_the_down_payment_and_two_balance_rates_follow_the_monthly_work(): void
    {
        $r = ConstructionPlanEngine::schedule($this->plan());
        $this->assertEqualsWithDelta(1000000, $r['work'][0], 0.01);
        $this->assertEqualsWithDelta(1000000, $r['work'][9], 0.01);
        $this->assertEqualsWithDelta(2000000, $r['cash'][0], 0.01);
        $this->assertEqualsWithDelta(400000, $r['cash'][1], 0.01);
        $this->assertEqualsWithDelta(800000, $r['cash'][2], 0.01);
        $this->assertEqualsWithDelta(800000, $r['cash'][10], 0.01);
        $this->assertEqualsWithDelta(400000, $r['cash'][11], 0.01);
        $this->assertEqualsWithDelta(10000000, array_sum($r['cash']), 0.05);
        $this->assertSame(9, $r['last_work_month']);
        $this->assertSame(11, $r['last_month']);
    }

    public function test_an_s_curve_pays_little_at_first_and_the_most_in_the_middle(): void
    {
        $r = ConstructionPlanEngine::schedule($this->plan(['curve' => 's_curve']));
        $this->assertTrue($r['work'][4] > $r['work'][0]);
        $this->assertTrue($r['cash'][5] > $r['cash'][1]);
        $this->assertEqualsWithDelta(10000000, array_sum($r['work']), 0.05);
        $this->assertEqualsWithDelta(10000000, array_sum($r['cash']), 0.05);
    }

    public function test_the_plan_can_start_later_and_everything_moves_with_it(): void
    {
        $r = ConstructionPlanEngine::schedule($this->plan(['start' => 6]));
        $this->assertSame(0.0, $r['work'][5]);
        $this->assertEqualsWithDelta(1000000, $r['work'][6], 0.01);
        $this->assertEqualsWithDelta(2000000, $r['cash'][6], 0.01);
        $this->assertSame(6, $r['first_month']);
        $this->assertSame(15, $r['last_work_month']);
    }

    public function test_contingency_is_added_on_top_of_the_cost(): void
    {
        $r = ConstructionPlanEngine::schedule($this->plan(['contingency' => 5]));
        $this->assertEqualsWithDelta(10500000, $r['totals']['total'], 0.05);
        $this->assertEqualsWithDelta(500000, $r['totals']['contingency'], 0.05);
        $this->assertEqualsWithDelta(2100000, $r['cash'][0], 0.05);
    }

    public function test_inflation_compounds_from_the_study_start(): void
    {
        // 12% a year, one month of work in month 12 = a year after the study start: cost x 1.12
        $r = ConstructionPlanEngine::schedule($this->plan(['months' => 1, 'start' => 12, 'inflation' => 12, 'payment' => ['down' => 100, 'balance' => []]]));
        $this->assertEqualsWithDelta(11200000, $r['totals']['total'], 0.05);
        $this->assertEqualsWithDelta(1200000, $r['totals']['inflation'], 0.05);
        $first = ConstructionPlanEngine::schedule($this->plan(['months' => 1, 'start' => 0, 'inflation' => 12]));
        $this->assertEqualsWithDelta(10000000, $first['totals']['total'], 0.05);
    }

    public function test_retention_is_held_from_balance_payments_and_paid_after_the_end(): void
    {
        $r = ConstructionPlanEngine::schedule($this->plan(['retention' => ['percent' => 10, 'release_after' => 12]]));
        // balance payments are 80% of the cost; 10% of them is held = 800,000
        $this->assertEqualsWithDelta(800000, $r['totals']['retention'], 0.05);
        $this->assertEqualsWithDelta(800000, array_sum($r['held']), 0.05);
        $this->assertEqualsWithDelta(360000, $r['cash'][1], 0.05);       // 400,000 less 10% held
        $this->assertEqualsWithDelta(800000, $r['released'][9 + 12], 0.05); // 12 months after the last month of work
        $this->assertEqualsWithDelta(10000000, array_sum($r['cash']), 0.05);
        $this->assertSame(21, $r['last_month']);
    }

    public function test_the_official_price_change_example_gives_853_79(): void
    {
        // 100 m3 at 200 EGP = 20,000. 40% cement, index 162.1 -> 179.4
        $change = (179.4 - 162.1) / 162.1;
        $r = ConstructionPlanEngine::schedule($this->plan([
            'base' => 20000, 'months' => 1, 'payment' => ['down' => 100, 'balance' => []],
            'factors' => [['weight' => 0.4, 'change' => [0 => $change]]],
        ]));
        $this->assertEqualsWithDelta(853.79, $r['totals']['adjustment'], 0.005);
        $this->assertEqualsWithDelta(20853.79, $r['totals']['total'], 0.005);
    }

    public function test_the_same_rise_is_not_counted_twice_by_inflation_and_by_a_factor(): void
    {
        // inflation 10% a year, work a year in: general factor 1.10. 40% of the work follows a factor that also rose 10%.
        $both = ConstructionPlanEngine::schedule($this->plan(['base' => 1000, 'months' => 1, 'start' => 12, 'inflation' => 10, 'payment' => ['down' => 100, 'balance' => []], 'factors' => [['weight' => 0.4, 'change' => [12 => 0.10]]]]));
        $this->assertEqualsWithDelta(1100, $both['totals']['total'], 0.005);
        $this->assertEqualsWithDelta(0, $both['totals']['adjustment'], 0.005);
        // the factor rose 20%: 60% follows inflation (+10%), 40% follows the factor (+20%) = 1000 x (0.66 + 0.48)
        $more = ConstructionPlanEngine::schedule($this->plan(['base' => 1000, 'months' => 1, 'start' => 12, 'inflation' => 10, 'payment' => ['down' => 100, 'balance' => []], 'factors' => [['weight' => 0.4, 'change' => [12 => 0.20]]]]));
        $this->assertEqualsWithDelta(1140, $more['totals']['total'], 0.005);
        $this->assertEqualsWithDelta(40, $more['totals']['adjustment'], 0.005);
    }

    public function test_the_month_a_given_percent_of_the_work_is_reached(): void
    {
        $r = ConstructionPlanEngine::schedule($this->plan());
        $this->assertSame(2, ConstructionPlanEngine::monthReaching($r['cumulative_percent'], 30.0));   // 10%, 20%, 30%
        $this->assertSame(0, ConstructionPlanEngine::monthReaching($r['cumulative_percent'], 5.0));
        $this->assertSame(9, ConstructionPlanEngine::monthReaching($r['cumulative_percent'], 100.0));
        $this->assertNull(ConstructionPlanEngine::monthReaching([10.0, 20.0], 50.0));
    }

    public function test_payment_rows_must_add_up_to_one_hundred_percent(): void
    {
        $this->assertEqualsWithDelta(100.0, ConstructionPlanEngine::paymentTotal($this->plan()['payment']), 1e-9);
        $this->assertEqualsWithDelta(90.0, ConstructionPlanEngine::paymentTotal(['down' => 20, 'balance' => [['percent' => 40, 'days' => 30], ['percent' => 30, 'days' => 60]]]), 1e-9);
    }

    public function test_an_empty_plan_gives_zeros_and_no_errors(): void
    {
        $r = ConstructionPlanEngine::schedule(['base' => 0, 'months' => 0]);
        $this->assertEqualsWithDelta(0, $r['totals']['total'], 1e-9);
        $this->assertEqualsWithDelta(0, array_sum($r['cash']), 1e-9);
    }
}
