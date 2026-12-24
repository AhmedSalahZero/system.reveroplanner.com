<?php

namespace Tests\Unit;

use App\Services\ConstructionService;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  ConstructionServiceTest — all the plans of a study put together (no database).
//  Worked example:
//   Phase 1: Tower A (built area 30,000 m², 300 units) and Tower B (10,000 m², 100 units), land 60,000 m².
//   Phase 2: Mall (20,000 m², 80 units), land 30,000 m².
//  A plan of 10,000 EGP per built m² on Phase 1 costs 40,000 x 10,000 = 400,000,000.
// ══════════════════════════════════════════════════════════════════
class ConstructionServiceTest extends TestCase
{
    private function inventory(): array
    {
        return [
            ['id' => 1, 'name' => 'Phase 1', 'land_sqm' => 60000.0, 'properties' => [
                ['id' => 11, 'name' => 'Tower A', 'count' => 1, 'bua' => 30000.0, 'sellable' => 24000.0, 'units' => 300],
                ['id' => 12, 'name' => 'Tower B', 'count' => 1, 'bua' => 10000.0, 'sellable' => 8000.0, 'units' => 100],
            ]],
            ['id' => 2, 'name' => 'Phase 2', 'land_sqm' => 30000.0, 'properties' => [
                ['id' => 21, 'name' => 'Mall', 'count' => 1, 'bua' => 20000.0, 'sellable' => 15000.0, 'units' => 80],
            ]],
        ];
    }

    private function plan(array $o = []): array
    {
        return $o + [
            'construction_activity_id' => 1, 'sub_activity' => '', 'scope' => 'phase', 'compound_land_id' => 1, 'building_id' => null,
            'cost_mode' => 'per_m2', 'rate' => 10000, 'contingency_percent' => 0, 'inflation_percent' => 0,
            'start_month' => 0, 'duration_months' => 10, 'curve' => 'even', 'down_percent' => 20,
            'balance_rows' => [['percent' => 40, 'days' => 30], ['percent' => 40, 'days' => 60]],
        ];
    }

    private function compute(array $plans, array $factors = []): array
    {
        return ConstructionService::computeFrom($this->inventory(), $plans, $factors, '2027-01-01', 60);
    }

    public function test_a_phase_plan_costs_the_rate_times_the_built_area_and_is_shared_between_its_properties(): void
    {
        $r = $this->compute([$this->plan()]);
        $this->assertEqualsWithDelta(400000000, $r['plans'][0]['totals']['total'], 0.01);
        $this->assertEqualsWithDelta(40000, $r['plans'][0]['bua'], 0.01);
        $this->assertEqualsWithDelta(400000000, $r['phases'][0]['total'], 0.01);
        $this->assertEqualsWithDelta(0.0, $r['phases'][1]['total'], 0.01);
        $this->assertEqualsWithDelta(10000, $r['phases'][0]['cost_per_sqm'], 0.01);
        $this->assertEqualsWithDelta(300000000, $r['phases'][0]['properties'][0]['total'], 0.01);   // 30,000 of 40,000 m²
        $this->assertEqualsWithDelta(100000000, $r['phases'][0]['properties'][1]['total'], 0.01);
        $this->assertEqualsWithDelta(400000000, $r['summary']['total'], 0.01);
        $this->assertEqualsWithDelta(400000000, $r['summary']['cash_total'], 0.5);
    }

    public function test_a_property_plan_builds_only_that_property(): void
    {
        $r = $this->compute([$this->plan(['scope' => 'property', 'building_id' => 12])]);
        $this->assertEqualsWithDelta(100000000, $r['plans'][0]['totals']['total'], 0.01);
        $this->assertEqualsWithDelta(100000000, $r['phases'][0]['properties'][1]['total'], 0.01);
        $this->assertEqualsWithDelta(0.0, $r['phases'][0]['properties'][0]['total'], 0.01);
    }

    public function test_a_whole_project_plan_is_shared_between_phases_by_the_chosen_base(): void
    {
        $lump = $this->plan(['scope' => 'project', 'compound_land_id' => null, 'cost_mode' => 'lump_sum', 'rate' => 600000000, 'allocation_base' => 'bua']);
        $r = $this->compute([$lump]);
        $this->assertEqualsWithDelta(400000000, $r['phases'][0]['total'], 0.01);   // 40,000 of 60,000 m²
        $this->assertEqualsWithDelta(200000000, $r['phases'][1]['total'], 0.01);
        $byLand = $this->compute([['allocation_base' => 'land'] + $lump]);
        $this->assertEqualsWithDelta(400000000, $byLand['phases'][0]['total'], 0.01);   // 60,000 of 90,000 m²
        $byUnits = $this->compute([['allocation_base' => 'units'] + $lump]);
        $this->assertEqualsWithDelta(600000000 * 400 / 480, $byUnits['phases'][0]['total'], 0.01);
        $manual = $this->compute([['allocation_base' => 'manual', 'manual_split' => ['1' => 25, '2' => 75]] + $lump]);
        $this->assertEqualsWithDelta(150000000, $manual['phases'][0]['total'], 0.01);
        $this->assertEqualsWithDelta(450000000, $manual['phases'][1]['total'], 0.01);
    }

    public function test_a_base_with_no_numbers_falls_back_to_built_area_and_warns(): void
    {
        $r = $this->compute([$this->plan(['scope' => 'project', 'compound_land_id' => null, 'cost_mode' => 'lump_sum', 'rate' => 600000000, 'allocation_base' => 'sales'])]);
        $this->assertEqualsWithDelta(400000000, $r['phases'][0]['total'], 0.01);
        $this->assertTrue(in_array('base_fallback', $r['warnings'][0], true));
    }

    public function test_cost_per_unit_uses_the_units_of_the_scope(): void
    {
        $r = $this->compute([$this->plan(['cost_mode' => 'per_unit', 'rate' => 1000000])]);
        $this->assertEqualsWithDelta(400000000, $r['plans'][0]['totals']['total'], 0.01);   // 400 units
    }

    public function test_several_plans_add_up_and_the_phase_progress_follows_both(): void
    {
        // Structure months 0-9 and finishing months 10-19, same cost -> half done after month 9
        $r = $this->compute([$this->plan(['rate' => 10000]), $this->plan(['rate' => 10000, 'start_month' => 10, 'construction_activity_id' => 2])]);
        $this->assertEqualsWithDelta(800000000, $r['phases'][0]['total'], 0.01);
        $this->assertEqualsWithDelta(50.0, $r['phases'][0]['cumulative_percent'][9], 0.001);
        $this->assertEqualsWithDelta(100.0, $r['phases'][0]['cumulative_percent'][19], 0.001);
        $this->assertEqualsWithDelta(40000000, $r['monthly']['work'][3], 0.5);
        $this->assertSame(0.0, $r['phases'][1]['cumulative_percent'][5]);   // nothing built in Phase 2
    }

    public function test_a_plan_with_price_adjustment_follows_the_typed_prices(): void
    {
        $factor = [7 => ['base_price' => 1000.0, 'base_date' => null, 'tolerance_percent' => 5.0, 'entries' => [['date' => '2027-01-20', 'value' => 1200.0]]]];
        $p = $this->plan(['cost_mode' => 'lump_sum', 'rate' => 1000000, 'duration_months' => 1, 'down_percent' => 100, 'balance_rows' => [], 'adjust_prices' => true, 'adjust_weights' => [['factor_id' => 7, 'weight' => 40]]]);
        $r = $this->compute([$p], $factor);
        $this->assertEqualsWithDelta(80000, $r['plans'][0]['totals']['adjustment'], 0.01);   // 1,000,000 x 40% x 20%
        $this->assertEqualsWithDelta(1080000, $r['plans'][0]['totals']['total'], 0.01);
        $off = $this->compute([['adjust_prices' => false] + $p], $factor);
        $this->assertEqualsWithDelta(1000000, $off['plans'][0]['totals']['total'], 0.01);
        $inside = $this->compute([$p], [7 => ['entries' => [['date' => '2027-01-20', 'value' => 1030.0]]] + $factor[7]]);
        $this->assertEqualsWithDelta(0.0, $inside['plans'][0]['totals']['adjustment'], 0.01);
    }

    public function test_warnings_say_what_is_wrong_with_a_plan(): void
    {
        $r = $this->compute([
            $this->plan(['down_percent' => 30]),                                         // 30 + 40 + 40 = 110
            $this->plan(['down_percent' => 30]),                                         // the same plan again
            $this->plan(['start_month' => 58, 'duration_months' => 10, 'rate' => 0]),    // runs past the 60 months, no rate
            $this->plan(['compound_land_id' => 99]),                                     // a phase that is not there
        ]);
        $this->assertTrue(in_array('payment_total', $r['warnings'][0], true));
        $this->assertFalse(in_array('duplicate', $r['warnings'][0], true));
        $this->assertTrue(in_array('duplicate', $r['warnings'][1], true));
        $this->assertTrue(in_array('beyond_study', $r['warnings'][2], true));
        $this->assertTrue(in_array('no_rate', $r['warnings'][2], true));
        $this->assertTrue(in_array('no_scope', $r['warnings'][3], true));
        $this->assertSame([], array_diff($r['warnings'][0], ['payment_total']));
    }

    public function test_a_different_sub_activity_is_not_a_duplicate(): void
    {
        $r = $this->compute([$this->plan(['sub_activity' => 'Mas-Sub-1']), $this->plan(['sub_activity' => 'Mas-Sub-2'])]);
        $this->assertFalse(in_array('duplicate', $r['warnings'][1], true));
        $same = $this->compute([$this->plan(['sub_activity' => 'Mas-Sub-1']), $this->plan(['sub_activity' => ' mas-sub-1 '])]);
        $this->assertTrue(in_array('duplicate', $same['warnings'][1], true));
    }

    public function test_a_study_with_no_plans_and_one_with_no_buildings_give_zeros(): void
    {
        $none = $this->compute([]);
        $this->assertSame(0.0, (float) $none['summary']['total']);
        $this->assertCount(2, $none['phases']);
        $empty = ConstructionService::computeFrom([['id' => null, 'name' => 'Study', 'land_sqm' => 0.0, 'properties' => []]], [$this->plan(['compound_land_id' => null])], [], '2027-01-01', 60);
        $this->assertEqualsWithDelta(0.0, $empty['plans'][0]['totals']['total'], 0.01);
        $this->assertTrue(in_array('no_area', $empty['warnings'][0], true));
    }

    public function test_a_study_without_phases_uses_one_phase_with_no_id(): void
    {
        $inv = [['id' => null, 'name' => 'Study', 'land_sqm' => 5000.0, 'properties' => [['id' => 5, 'name' => 'Villa', 'count' => 1, 'bua' => 1000.0, 'sellable' => 800.0, 'units' => 1]]]];
        $r = ConstructionService::computeFrom($inv, [$this->plan(['compound_land_id' => null, 'rate' => 8000])], [], '2027-01-01', 60);
        $this->assertEqualsWithDelta(8000000, $r['phases'][0]['total'], 0.01);
        $this->assertNull($r['phases'][0]['id']);
    }

    // ── Service & common areas (roads, clubhouse …): typed as an area and a rate, or a lump sum ──

    private function service(array $o = []): array
    {
        return $this->plan(array_merge(['kind' => 'service', 'activity_name' => 'Roads', 'construction_activity_id' => null], $o));
    }

    public function test_a_service_item_costs_its_own_area_times_the_rate(): void
    {
        // 8,000 m² of roads at 1,500 = 12,000,000, all on Phase 1 and shared between its towers by built area (3 : 1)
        $r = $this->compute([$this->service(['rate' => 1500, 'quantity_sqm' => 8000])]);

        $this->assertSame('service', $r['plans'][0]['kind']);
        $this->assertEqualsWithDelta(12000000, $r['plans'][0]['base'], 0.01);
        $this->assertEqualsWithDelta(12000000, $r['phases'][0]['total'], 0.01);
        $this->assertEqualsWithDelta(0, $r['phases'][1]['total'], 0.01);
        $this->assertEqualsWithDelta(9000000, $r['phases'][0]['properties'][0]['total'], 0.01);
        $this->assertEqualsWithDelta(3000000, $r['phases'][0]['properties'][1]['total'], 0.01);
        $this->assertNull($r['plans'][0]['cost_per_sqm']);
    }

    public function test_a_service_lump_sum_ignores_the_area(): void
    {
        $r = $this->compute([$this->service(['cost_mode' => 'lump_sum', 'rate' => 5000000, 'quantity_sqm' => null])]);

        $this->assertEqualsWithDelta(5000000, $r['plans'][0]['totals']['total'], 0.01);
        $this->assertSame([], array_values(array_diff($r['warnings'][0], [])));
    }

    public function test_a_service_item_for_all_phases_is_shared_by_the_chosen_base(): void
    {
        // 9,000,000 lump sum for all phases by built area 40,000 : 20,000 → 6,000,000 and 3,000,000
        $r = $this->compute([$this->service(['scope' => 'project', 'compound_land_id' => null, 'allocation_base' => 'bua', 'cost_mode' => 'lump_sum', 'rate' => 9000000])]);

        $this->assertEqualsWithDelta(6000000, $r['phases'][0]['total'], 0.01);
        $this->assertEqualsWithDelta(3000000, $r['phases'][1]['total'], 0.01);
    }

    public function test_a_service_item_with_no_area_warns_but_a_lump_sum_does_not(): void
    {
        $this->assertTrue(in_array('no_quantity', $this->compute([$this->service(['rate' => 1500])])['warnings'][0], true));
        $this->assertFalse(in_array('no_quantity', $this->compute([$this->service(['cost_mode' => 'lump_sum', 'rate' => 1500])])['warnings'][0], true));
        $this->assertFalse(in_array('no_area', $this->compute([$this->service(['rate' => 1500])])['warnings'][0], true));
    }

    public function test_the_summary_says_how_much_of_the_cost_is_service_items(): void
    {
        $r = $this->compute([$this->plan(), $this->service(['cost_mode' => 'lump_sum', 'rate' => 6000000])]);

        $this->assertEqualsWithDelta(6000000, $r['summary']['service_total'], 0.01);
        $this->assertEqualsWithDelta(406000000, $r['summary']['total'], 0.01);
    }

    public function test_two_service_items_with_the_same_name_and_scope_are_a_duplicate_warning(): void
    {
        $r = $this->compute([$this->service(['cost_mode' => 'lump_sum', 'rate' => 1]), $this->service(['activity_name' => ' roads ', 'cost_mode' => 'lump_sum', 'rate' => 1]), $this->service(['activity_name' => 'Gate', 'cost_mode' => 'lump_sum', 'rate' => 1])]);

        $this->assertTrue(in_array('duplicate', $r['warnings'][1], true));
        $this->assertFalse(in_array('duplicate', $r['warnings'][2], true));
    }

    public function test_a_service_item_and_a_building_plan_of_the_same_scope_are_not_duplicates(): void
    {
        $r = $this->compute([$this->plan(), $this->service(['cost_mode' => 'lump_sum', 'rate' => 1])]);

        $this->assertFalse(in_array('duplicate', $r['warnings'][1], true));
    }
}
