<?php

namespace Tests\Unit;

use App\Services\RentPlanService;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  RentPlanServiceTest — the parts of the Rent Plan that need no database:
//  which units are rented, the rent of one unit, and when the rent starts.
// ══════════════════════════════════════════════════════════════════
class RentPlanServiceTest extends TestCase
{
    private function type(string $key, string $name, float $area, int $forRent, int $sold = 0, int $frozen = 0): array
    {
        return ['key' => $key, 'unit_name' => $name, 'saleable_area_sqm' => $area, 'for_rent' => $forRent, 'sold' => $sold, 'frozen' => $frozen];
    }

    // ── the rent of one unit ─────────────────────────────────────

    public function test_a_rent_typed_per_unit_is_used_as_it_is(): void
    {
        $this->assertEqualsWithDelta(8000, RentPlanService::unitRent($this->type('a', 'Flat', 100, 5), ['rent_per_unit' => 8000]), 0.001);
    }

    public function test_a_rent_per_m2_is_multiplied_by_the_area(): void
    {
        $this->assertEqualsWithDelta(9000, RentPlanService::unitRent($this->type('a', 'Flat', 90, 5), ['rent_per_sqm' => 100]), 0.001);
    }

    public function test_the_rent_per_unit_wins_when_both_are_typed(): void
    {
        $this->assertEqualsWithDelta(8000, RentPlanService::unitRent($this->type('a', 'Flat', 90, 5), ['rent_per_unit' => 8000, 'rent_per_sqm' => 500]), 0.001);
    }

    public function test_no_rent_typed_is_zero(): void
    {
        $this->assertEqualsWithDelta(0, RentPlanService::unitRent($this->type('a', 'Flat', 90, 5), []), 0.001);
        $this->assertEqualsWithDelta(0, RentPlanService::unitRent($this->type('a', 'Flat', 90, 5), ['rent_per_unit' => null, 'rent_per_sqm' => '']), 0.001);
        $this->assertEqualsWithDelta(0, RentPlanService::unitRent($this->type('a', 'Flat', 90, 5), ['rent_per_unit' => -5, 'rent_per_sqm' => -5]), 0.001);
    }

    // ── which units are rented ───────────────────────────────────

    public function test_a_blank_number_of_units_rents_all_that_are_left(): void
    {
        [$lines, $rows, $counts] = RentPlanService::lines([$this->type('a', 'Flat', 100, 12)], [['key' => 'a', 'units_for_rent' => null, 'rent_per_unit' => 5000]]);

        $this->assertSame(12, $counts['units_rent']);
        $this->assertSame(12, $rows['a']['units']);
        $this->assertEqualsWithDelta(60000, $rows['a']['monthly'], 0.001);
        $this->assertEqualsWithDelta(12, $lines[0]['units'], 0.001);
        $this->assertEqualsWithDelta(5000, $lines[0]['rent'], 0.001);
    }

    public function test_a_typed_number_of_units_is_rented(): void
    {
        [, $rows, $counts] = RentPlanService::lines([$this->type('a', 'Flat', 100, 12)], [['key' => 'a', 'units_for_rent' => 5, 'rent_per_unit' => 5000]]);

        $this->assertSame(5, $rows['a']['units']);
        $this->assertSame(5, $counts['units_rent']);
        $this->assertSame(12, $counts['units_available']);
    }

    public function test_never_more_units_than_are_left_and_zero_is_allowed(): void
    {
        [, $rows] = RentPlanService::lines([$this->type('a', 'Flat', 100, 12), $this->type('b', 'Villa', 300, 4)], [
            ['key' => 'a', 'units_for_rent' => 99, 'rent_per_unit' => 1],
            ['key' => 'b', 'units_for_rent' => 0, 'rent_per_unit' => 1],
        ]);

        $this->assertSame(12, $rows['a']['units']);
        $this->assertSame(0, $rows['b']['units']);
    }

    public function test_units_with_no_rent_are_counted_and_make_no_line(): void
    {
        [$lines, , $counts] = RentPlanService::lines([$this->type('a', 'Flat', 100, 12)], []);

        $this->assertSame([], $lines);
        $this->assertSame(12, $counts['units_without_rent']);
        $this->assertSame(12, $counts['units_rent']);
    }

    public function test_the_area_the_sold_and_the_landowners_units_are_counted(): void
    {
        [, , $counts] = RentPlanService::lines([$this->type('a', 'Flat', 100, 10, 6, 4), $this->type('b', 'Shop', 50, 2, 1, 0)], []);

        $this->assertEqualsWithDelta(1100, $counts['area_rent'], 0.001);
        $this->assertSame(7, $counts['units_sold']);
        $this->assertSame(4, $counts['units_frozen']);
        $this->assertSame(12, $counts['units_available']);
    }

    public function test_a_row_for_a_unit_type_that_is_not_there_is_ignored(): void
    {
        [$lines, $rows] = RentPlanService::lines([$this->type('a', 'Flat', 100, 3)], [['key' => 'zzz', 'units_for_rent' => 1, 'rent_per_unit' => 9]]);

        $this->assertSame([], $lines);
        $this->assertArrayNotHasKey('zzz', $rows);
    }

    // ── when the rent starts ─────────────────────────────────────

    public function test_the_rent_starts_the_typed_months_after_construction_ends(): void
    {
        $progress = [10, 20, 30, 40, 50, 60, 70, 80, 90, 100];

        $this->assertSame([12, false, 9], RentPlanService::rentStart(['rent_start_after' => 3], $progress));
        $this->assertSame([9, false, 9], RentPlanService::rentStart(['rent_start_after' => 0], $progress));
    }

    public function test_without_a_construction_plan_the_typed_months_count_from_the_study_start(): void
    {
        $this->assertSame([5, true, null], RentPlanService::rentStart(['rent_start_after' => 5], null));
    }

    public function test_a_construction_that_never_reaches_100_percent_is_only_a_stand_in(): void
    {
        $this->assertSame([4, true, null], RentPlanService::rentStart(['rent_start_after' => 4], [10, 20, 30, 40]));
    }
}
