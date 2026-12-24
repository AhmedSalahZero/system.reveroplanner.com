<?php

namespace Tests\Unit;

use App\Services\SalesPlanService;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  SalesPlanLaunchTest — when sales start, by date or by construction progress.
//  Worked example: the phase's construction reaches 10% in month 3, 30% in month 6 and
//  60% in month 9 (cumulative % by month, month 0 first).
// ══════════════════════════════════════════════════════════════════
class SalesPlanLaunchTest extends TestCase
{
    private const PROGRESS = [0 => 0.0, 1 => 2.0, 2 => 5.0, 3 => 10.0, 4 => 15.0, 5 => 22.0, 6 => 30.0, 7 => 40.0, 8 => 50.0, 9 => 60.0, 10 => 100.0];

    private function plan(array $o = []): array
    {
        return $o + ['launch_mode' => 'construction', 'launch_progress_percent' => 30, 'launch_wait_months' => 0, 'phase_start_month' => 0, 'sales_start_after' => 5];
    }

    public function test_by_date_the_typed_months_decide(): void
    {
        $this->assertSame([7, false], SalesPlanService::salesStart($this->plan(['launch_mode' => 'date', 'phase_start_month' => 2]), null, self::PROGRESS));
    }

    public function test_by_construction_sales_start_in_the_month_the_percent_is_reached(): void
    {
        $this->assertSame([6, false], SalesPlanService::salesStart($this->plan(), null, self::PROGRESS));
        $this->assertSame([3, false], SalesPlanService::salesStart($this->plan(['launch_progress_percent' => 10]), null, self::PROGRESS));
    }

    public function test_the_wait_is_added_after_the_month_reached(): void
    {
        $this->assertSame([8, false], SalesPlanService::salesStart($this->plan(['launch_wait_months' => 2]), null, self::PROGRESS));
    }

    public function test_a_percent_of_zero_starts_at_the_first_month(): void
    {
        $this->assertSame([0, false], SalesPlanService::salesStart($this->plan(['launch_progress_percent' => 0]), null, self::PROGRESS));
    }

    public function test_a_percent_that_is_never_reached_keeps_the_typed_stand_in(): void
    {
        $this->assertSame([5, true], SalesPlanService::salesStart($this->plan(), null, [0 => 0.0, 1 => 20.0]));
    }

    public function test_with_no_construction_plan_the_typed_months_stand_in(): void
    {
        $this->assertSame([5, true], SalesPlanService::salesStart($this->plan(), null, null));
    }

    public function test_a_month_already_worked_out_wins(): void
    {
        $this->assertSame([14, false], SalesPlanService::salesStart($this->plan(['launch_wait_months' => 2]), 12, self::PROGRESS));
    }
}
