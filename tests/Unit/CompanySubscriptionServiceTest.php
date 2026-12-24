<?php

namespace Tests\Unit;

use App\Models\Company;
use App\Services\CompanySubscriptionService;
use Carbon\Carbon;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  CompanySubscriptionServiceTest
//  End date from start + months, days left, and the ok / warning / expired
//  state that drives the chip and banner at the top of every page.
//  "Today" is frozen at 15 June 2026 so the numbers never drift.
//  No database needed (companies are built in memory).
// ══════════════════════════════════════════════════════════════════
class CompanySubscriptionServiceTest extends TestCase
{
    use \Tests\Support\ReportsKnownIssues;

    private CompanySubscriptionService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-06-15 10:30:00', config('app.timezone')));
        $this->service = new CompanySubscriptionService();
    }

    private function company(?string $start, ?int $months, ?string $end): Company
    {
        return Company::make([
            'name' => 'X',
            'subscription_start_date' => $start,
            'subscription_duration_months' => $months,
            'subscription_end_date' => $end,
        ]);
    }

    public function test_warning_threshold_is_30_days(): void
    {
        $this->assertSame(30, (int) config('subscription.warning_days'));
        $this->assertSame(1, (int) config('subscription.min_duration_months'));
        $this->assertSame(60, (int) config('subscription.max_duration_months'));
    }

    public function test_end_date_is_start_plus_months(): void
    {
        $this->assertSame('2027-01-01', $this->service->calculateEndDate('2026-01-01', 12)->toDateString());
        $this->assertSame('2026-07-01', $this->service->calculateEndDate('2026-01-01', 6)->toDateString());
        $this->assertSame('2031-03-10', $this->service->calculateEndDate('2026-03-10', 60)->toDateString());
    }

    public function test_end_date_does_not_overflow_into_the_next_month(): void
    {
        // 31 Jan + 1 month stays inside February.
        $this->assertSame('2026-02-28', $this->service->calculateEndDate('2026-01-31', 1)->toDateString());
        $this->assertSame('2028-02-29', $this->service->calculateEndDate('2026-08-31', 18)->toDateString());
    }

    public function test_days_left_counts_whole_days_ignoring_the_time_of_day(): void
    {
        $this->assertSame(16, $this->service->remainingDays($this->company('2025-07-01', 12, '2026-07-01')));
        $this->assertSame(0, $this->service->remainingDays($this->company('2025-06-15', 12, '2026-06-15')));
        $this->assertSame(-5, $this->service->remainingDays($this->company('2025-06-10', 12, '2026-06-10')));
    }

    /** The company of a developer in Cairo, whose last day is 30 June. The server counts in UTC, three hours behind Cairo in summer. */
    public function test_the_days_left_around_midnight_in_cairo(): void
    {
        $left = function (string $cairo): ?int {
            $this->travelTo(Carbon::parse($cairo, 'Africa/Cairo'));

            return $this->service->remainingDays($this->company('2025-06-30', 12, '2026-06-30'));
        };
        $this->assertSame([1, 0, 0, -1], array_map($left, ['2026-06-29 12:00', '2026-06-30 04:00', '2026-06-30 23:59', '2026-07-01 03:01']));
        // from midnight to 3 at night the day before is still shown; nothing is closed or opened by it
        $this->knownIssue('N68', -1, 0, $left('2026-07-01 01:00'), 'the days left change at 3 at night in Cairo, not at midnight');
    }

    public function test_no_subscription_means_nothing_to_show(): void
    {
        $c = $this->company(null, null, null);
        $this->assertNull($this->service->remainingDays($c));
        $this->assertNull($this->service->remainingDays(null));
        $this->assertNull($this->service->summary($c));
        $this->assertNull($this->service->summary(null));
        $this->assertFalse($this->service->isExpired($c));
        $this->assertFalse($this->service->isExpiringSoon($c));
    }

    public function test_far_away_end_date_is_ok(): void
    {
        $s = $this->service->summary($this->company('2026-01-01', 12, '2027-01-01'));
        $this->assertSame('ok', $s['state']);
        $this->assertSame(200, $s['remaining_days']);
        $this->assertSame('2026-01-01', $s['start_date']);
        $this->assertSame('2027-01-01', $s['end_date']);
        $this->assertSame(12, $s['duration_months']);
        $this->assertFalse($s['is_expired']);
        $this->assertFalse($s['is_expiring_soon']);
    }

    public function test_within_30_days_is_a_warning_including_the_boundaries(): void
    {
        foreach (['2026-07-15' => 30, '2026-06-20' => 5, '2026-06-15' => 0] as $end => $days) {
            $s = $this->service->summary($this->company('2025-01-01', 12, $end));
            $this->assertSame('warning', $s['state'], "ends $end");
            $this->assertSame($days, $s['remaining_days']);
        }
    }

    public function test_31_days_left_is_still_ok(): void
    {
        $this->assertSame('ok', $this->service->summary($this->company('2025-01-01', 12, '2026-07-16'))['state']);
    }

    public function test_a_past_end_date_is_expired(): void
    {
        $s = $this->service->summary($this->company('2025-01-01', 12, '2026-06-14'));
        $this->assertSame('expired', $s['state']);
        $this->assertSame(-1, $s['remaining_days']);
        $this->assertTrue($s['is_expired']);
        $this->assertFalse($s['is_expiring_soon']);
    }
}
