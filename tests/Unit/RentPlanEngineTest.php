<?php

namespace Tests\Unit;

use App\Services\RentPlanEngine;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  RentPlanEngineTest — the arithmetic of the Rent Plan (no database).
//  Every expected number can be worked out by hand:
//
//    10 units at 1,000 a month, all leased in month 2 of a 12-month study:
//    months 2 … 11 pay 10,000 each = 100,000; the insurance of 2 months = 20,000.
// ══════════════════════════════════════════════════════════════════
class RentPlanEngineTest extends TestCase
{
    private function input(array $over = []): array
    {
        return array_merge([
            'start_month' => '2026-01', 'duration_months' => 12, 'rent_start' => 2, 'period' => 1, 'spread' => 'even',
            'lease_months' => 12, 'increase_percent' => 0, 'collection' => 'monthly', 'insurance_months' => 2,
            'lines' => [['label' => 'Flat', 'units' => 10, 'rent' => 1000]],
        ], $over);
    }

    // ── the simple case ──────────────────────────────────────────

    public function test_units_leased_in_one_month_pay_rent_from_that_month(): void
    {
        $r = RentPlanEngine::compute($this->input());

        $this->assertSame(12, $r['months']);
        $this->assertEqualsWithDelta(0, $r['rent_due'][1], 0.001);
        $this->assertEqualsWithDelta(10000, $r['rent_due'][2], 0.001);
        $this->assertEqualsWithDelta(10000, $r['rent_due'][11], 0.001);
        $this->assertEqualsWithDelta(100000, $r['totals']['rent_due'], 0.001);
        $this->assertEqualsWithDelta(100000, $r['totals']['rent_cash'], 0.001);
        $this->assertSame(2, $r['first_rent_month']);
        $this->assertSame(2, $r['fully_leased_month']);
    }

    public function test_the_totals_of_what_is_rented_today(): void
    {
        $r = RentPlanEngine::compute($this->input());

        $this->assertEqualsWithDelta(10, $r['totals']['units'], 0.001);
        $this->assertEqualsWithDelta(10000, $r['totals']['monthly_today'], 0.001);
        $this->assertEqualsWithDelta(120000, $r['totals']['yearly_today'], 0.001);
    }

    public function test_several_lines_add_up(): void
    {
        $r = RentPlanEngine::compute($this->input(['lines' => [['units' => 10, 'rent' => 1000], ['units' => 5, 'rent' => 2000]]]));

        $this->assertEqualsWithDelta(20000, $r['rent_due'][2], 0.001);
        $this->assertEqualsWithDelta(20000, $r['totals']['monthly_today'], 0.001);
    }

    // ── leasing over a period ────────────────────────────────────

    public function test_an_even_period_leases_the_same_number_of_units_each_month(): void
    {
        $r = RentPlanEngine::compute($this->input(['rent_start' => 0, 'period' => 2, 'duration_months' => 4, 'insurance_months' => 0]));

        $this->assertEqualsWithDelta(5000, $r['rent_due'][0], 0.001);    // half of the units
        $this->assertEqualsWithDelta(10000, $r['rent_due'][1], 0.001);   // all of them
        $this->assertEqualsWithDelta(10000, $r['rent_due'][3], 0.001);
        $this->assertSame(1, $r['fully_leased_month']);
    }

    public function test_every_spread_leases_all_the_units_in_the_end(): void
    {
        foreach (['s_curve', 'even', 'front', 'back'] as $spread) {
            $r = RentPlanEngine::compute($this->input(['rent_start' => 0, 'period' => 6, 'duration_months' => 24, 'spread' => $spread, 'insurance_months' => 0]));

            $this->assertEqualsWithDelta(10000, $r['rent_due'][23], 0.01, $spread);
        }
    }

    public function test_a_front_loaded_spread_leases_more_in_the_first_months_than_a_back_loaded_one(): void
    {
        $front = RentPlanEngine::compute($this->input(['rent_start' => 0, 'period' => 6, 'spread' => 'front']));
        $back = RentPlanEngine::compute($this->input(['rent_start' => 0, 'period' => 6, 'spread' => 'back']));

        $this->assertGreaterThan($back['rent_due'][0], $front['rent_due'][0]);
        $this->assertGreaterThan($back['totals']['rent_due'], $front['totals']['rent_due']);
    }

    // ── how the rent is collected ────────────────────────────────

    public function test_a_quarterly_rent_is_paid_three_months_at_a_time_from_the_start_of_the_lease(): void
    {
        $r = RentPlanEngine::compute($this->input(['rent_start' => 0, 'collection' => 'quarterly', 'units' => 1, 'lines' => [['units' => 1, 'rent' => 100]], 'insurance_months' => 0]));

        $this->assertEqualsWithDelta(300, $r['rent_cash'][0], 0.001);
        $this->assertEqualsWithDelta(0, $r['rent_cash'][1], 0.001);
        $this->assertEqualsWithDelta(300, $r['rent_cash'][3], 0.001);
        $this->assertEqualsWithDelta(300, $r['rent_cash'][9], 0.001);
        $this->assertEqualsWithDelta(1200, $r['totals']['rent_cash'], 0.001);
        $this->assertEqualsWithDelta(1200, $r['totals']['rent_due'], 0.001);
        $this->assertEqualsWithDelta(100, $r['rent_due'][1], 0.001);     // the rent earned is still monthly
    }

    public function test_the_last_quarter_is_collected_in_advance_even_when_it_runs_past_the_study(): void
    {
        $r = RentPlanEngine::compute($this->input(['rent_start' => 0, 'duration_months' => 10, 'collection' => 'quarterly', 'lines' => [['units' => 1, 'rent' => 100]], 'insurance_months' => 0]));

        $this->assertEqualsWithDelta(1000, $r['totals']['rent_due'], 0.001);
        $this->assertEqualsWithDelta(1200, $r['totals']['rent_cash'], 0.001);   // month 9 collects months 9, 10 and 11
    }

    public function test_a_quarterly_rent_follows_the_start_of_each_lease_not_the_calendar(): void
    {
        $r = RentPlanEngine::compute($this->input(['rent_start' => 1, 'collection' => 'quarterly', 'lines' => [['units' => 1, 'rent' => 100]], 'insurance_months' => 0]));

        $this->assertEqualsWithDelta(0, $r['rent_cash'][0], 0.001);
        $this->assertEqualsWithDelta(300, $r['rent_cash'][1], 0.001);
        $this->assertEqualsWithDelta(300, $r['rent_cash'][4], 0.001);
    }

    // ── the yearly increase ──────────────────────────────────────

    public function test_the_rent_rises_on_each_anniversary_of_the_lease(): void
    {
        $r = RentPlanEngine::compute($this->input(['rent_start' => 0, 'duration_months' => 24, 'increase_percent' => 10, 'lines' => [['units' => 1, 'rent' => 100]], 'insurance_months' => 0]));

        $this->assertEqualsWithDelta(100, $r['rent_due'][11], 0.001);
        $this->assertEqualsWithDelta(110, $r['rent_due'][12], 0.001);
        $this->assertEqualsWithDelta(1200 + 1320, $r['totals']['rent_due'], 0.001);
    }

    public function test_the_anniversary_is_counted_from_the_month_each_unit_was_leased(): void
    {
        $r = RentPlanEngine::compute($this->input(['rent_start' => 0, 'period' => 2, 'duration_months' => 14, 'increase_percent' => 10, 'lines' => [['units' => 2, 'rent' => 100]], 'insurance_months' => 0]));

        // one unit leased in month 0 (rises in month 12), the other in month 1 (rises in month 13)
        $this->assertEqualsWithDelta(110 + 100, $r['rent_due'][12], 0.001);
        $this->assertEqualsWithDelta(110 + 110, $r['rent_due'][13], 0.001);
    }

    // ── the insurance ────────────────────────────────────────────

    public function test_the_insurance_comes_in_when_the_lease_starts(): void
    {
        $r = RentPlanEngine::compute($this->input());

        $this->assertEqualsWithDelta(20000, $r['deposit_in'][2], 0.001);
        $this->assertEqualsWithDelta(20000, $r['totals']['deposit_in'], 0.001);
        $this->assertEqualsWithDelta(0, $r['totals']['deposit_out'], 0.001);     // the lease ends after the study
        $this->assertEqualsWithDelta(20000, $r['totals']['deposit_held'], 0.001);
    }

    public function test_the_insurance_goes_back_when_the_lease_ends_and_a_new_one_is_taken_at_the_renewal(): void
    {
        $r = RentPlanEngine::compute($this->input(['rent_start' => 0, 'duration_months' => 36, 'increase_percent' => 10, 'insurance_months' => 1, 'lines' => [['units' => 1, 'rent' => 100]]]));

        $this->assertEqualsWithDelta(100, $r['deposit_in'][0], 0.001);
        $this->assertEqualsWithDelta(100, $r['deposit_out'][12], 0.001);
        $this->assertEqualsWithDelta(110, $r['deposit_in'][12], 0.001);
        $this->assertEqualsWithDelta(110, $r['deposit_out'][24], 0.001);
        $this->assertEqualsWithDelta(121, $r['deposit_in'][24], 0.001);
        $this->assertEqualsWithDelta(121, $r['totals']['deposit_held'], 0.001);
    }

    public function test_a_two_year_lease_takes_the_insurance_back_after_two_years(): void
    {
        $r = RentPlanEngine::compute($this->input(['rent_start' => 0, 'duration_months' => 30, 'lease_months' => 24, 'insurance_months' => 1, 'lines' => [['units' => 1, 'rent' => 100]]]));

        $this->assertEqualsWithDelta(100, $r['deposit_in'][0], 0.001);
        $this->assertEqualsWithDelta(100, $r['deposit_out'][24], 0.001);
        $this->assertEqualsWithDelta(100, $r['deposit_in'][24], 0.001);
    }

    public function test_no_insurance_means_no_deposit_money(): void
    {
        $r = RentPlanEngine::compute($this->input(['insurance_months' => 0]));

        $this->assertEqualsWithDelta(0, $r['totals']['deposit_in'], 0.001);
        $this->assertEqualsWithDelta(0, $r['totals']['deposit_held'], 0.001);
    }

    public function test_the_insurance_is_not_part_of_the_rent(): void
    {
        $with = RentPlanEngine::compute($this->input());
        $without = RentPlanEngine::compute($this->input(['insurance_months' => 0]));

        $this->assertEqualsWithDelta($without['totals']['rent_cash'], $with['totals']['rent_cash'], 0.001);
    }

    // ── limits ───────────────────────────────────────────────────

    public function test_a_rent_that_starts_after_the_study_counts_nothing(): void
    {
        $r = RentPlanEngine::compute($this->input(['rent_start' => 12]));

        $this->assertTrue($r['starts_after_study']);
        $this->assertEqualsWithDelta(0, $r['totals']['rent_due'], 0.001);
        $this->assertNull($r['first_rent_month']);
    }

    public function test_units_without_a_rent_make_no_money_but_are_counted(): void
    {
        $r = RentPlanEngine::compute($this->input(['lines' => [['units' => 4, 'rent' => 0]]]));

        $this->assertEqualsWithDelta(4, $r['totals']['units'], 0.001);
        $this->assertEqualsWithDelta(0, $r['totals']['rent_due'], 0.001);
    }

    public function test_nothing_to_rent_is_all_zeros(): void
    {
        $r = RentPlanEngine::compute($this->input(['lines' => []]));

        $this->assertEqualsWithDelta(0, $r['totals']['rent_due'], 0.001);
        $this->assertSame([], array_values(array_filter($r['rent_due'])));
    }

    public function test_the_study_length_is_the_horizon(): void
    {
        $r = RentPlanEngine::compute($this->input(['duration_months' => 6, 'rent_start' => 0]));

        $this->assertSame(6, $r['months']);
        $this->assertCount(6, $r['rent_due']);
        $this->assertEqualsWithDelta(60000, $r['totals']['rent_due'], 0.001);
    }

    // ── the yearly list ──────────────────────────────────────────

    public function test_the_months_are_grouped_by_calendar_year(): void
    {
        $r = RentPlanEngine::compute($this->input(['start_month' => '2026-11', 'duration_months' => 4, 'rent_start' => 0, 'insurance_months' => 1]));

        $this->assertCount(2, $r['yearly']);
        $this->assertSame(2026, $r['yearly'][0]['year']);
        $this->assertEqualsWithDelta(20000, $r['yearly'][0]['sales'], 0.001);        // Nov + Dec
        $this->assertEqualsWithDelta(20000, $r['yearly'][1]['collections'], 0.001);   // Jan + Feb
        $this->assertEqualsWithDelta(10000, $r['yearly'][0]['deposit_in'], 0.001);
        $this->assertEqualsWithDelta(0, $r['yearly'][1]['deposit_in'], 0.001);
    }

    public function test_the_yearly_rent_adds_up_to_the_total(): void
    {
        $r = RentPlanEngine::compute($this->input(['start_month' => '2026-07', 'duration_months' => 30, 'rent_start' => 3, 'period' => 5, 'spread' => 's_curve', 'increase_percent' => 5]));

        $this->assertEqualsWithDelta($r['totals']['rent_due'], array_sum(array_column($r['yearly'], 'sales')), 0.05);
        $this->assertEqualsWithDelta($r['totals']['rent_cash'], array_sum(array_column($r['yearly'], 'collections')), 0.05);
    }
}
