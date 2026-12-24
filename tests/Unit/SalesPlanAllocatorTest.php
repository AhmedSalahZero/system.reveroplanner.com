<?php

namespace Tests\Unit;

use App\Services\SalesPlanAllocator;
use App\Services\SalesPlanInventory;
use App\Services\SalesPlanService;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  SalesPlanAllocatorTest — several sales plans in one phase (no database).
//  Worked example: Tower (building 3) has 100 residential flats, Mall (building 4)
//  has 40 commercial shops. 10 shops are handed to the landowner → 30 free.
// ══════════════════════════════════════════════════════════════════
class SalesPlanAllocatorTest extends TestCase
{
    private function type(string $key, int $building, string $use, float $area, int $free, int $frozen = 0): array
    {
        return [
            'key' => $key, 'building_id' => $building, 'building_name' => 'B' . $building, 'unit_name' => $key, 'floor_type_id' => null,
            'floor_type_name' => null, 'project_type' => $use, 'saleable_area_sqm' => $area, 'total' => $free + $frozen, 'frozen' => $frozen,
            'free' => $free, 'has_card' => true, 'price_per_sqm' => 10000.0, 'addon_pct' => [], 'addon_sqm' => [], 'unique_units' => 0, 'unique_pct' => 0.0,
        ];
    }

    private function inventory(): array
    {
        $types = [$this->type('flat', 3, 'residential', 100, 100), $this->type('shop', 4, 'commercial', 50, 30, 10)];

        return ['unit_types' => $types] + SalesPlanInventory::regroup($types);
    }

    private function plan(array $over = []): array
    {
        return array_merge(['pricing_mode' => 'unit', 'categories' => null, 'building_ids' => null, 'unit_rows' => [], 'property_rows' => [], 'use_rows' => []], $over);
    }

    public function test_one_plan_without_typed_numbers_takes_everything_that_is_free(): void
    {
        $a = SalesPlanAllocator::allocate($this->inventory(), [$this->plan()]);
        $this->assertEquals(100, $a['claims'][0]['flat']);
        $this->assertEquals(30, $a['claims'][0]['shop']);
        $this->assertEquals(0, $a['rent']['flat']);
        $this->assertEquals(0, $a['rent']['shop']);
    }

    public function test_the_scope_keeps_only_the_chosen_categories_and_properties(): void
    {
        $inv = $this->inventory();
        $this->assertSame(['flat'], array_column(SalesPlanInventory::scopedTypes($inv['unit_types'], ['residential'], null), 'key'));
        $this->assertSame(['shop'], array_column(SalesPlanInventory::scopedTypes($inv['unit_types'], null, [4]), 'key'));
        $this->assertSame([], SalesPlanInventory::scopedTypes($inv['unit_types'], ['residential'], [4]));
        $this->assertSame([], SalesPlanInventory::scopedTypes($inv['unit_types'], [], null));
        $this->assertCount(2, SalesPlanInventory::scopedTypes($inv['unit_types'], null, null));
    }

    public function test_the_scoped_view_regroups_properties_and_uses_and_keeps_the_real_free_count(): void
    {
        $view = SalesPlanInventory::scoped($this->inventory(), ['residential'], null, ['flat' => 60.0]);
        $this->assertCount(1, $view['unit_types']);
        $this->assertSame(60, $view['unit_types'][0]['free']);
        $this->assertSame(100, $view['unit_types'][0]['free_all']);
        $this->assertSame(60, $view['properties'][0]['free_units']);
        $this->assertSame('residential', $view['uses'][0]['category']);
        $this->assertCount(1, $view['uses']);
    }

    public function test_two_plans_with_different_scopes_do_not_touch_each_other(): void
    {
        $a = SalesPlanAllocator::allocate($this->inventory(), [
            $this->plan(['categories' => ['residential']]),
            $this->plan(['categories' => ['commercial']]),
        ]);
        $this->assertEquals(100, $a['claims'][0]['flat']);
        $this->assertArrayNotHasKey('shop', $a['claims'][0]);
        $this->assertEquals(30, $a['claims'][1]['shop']);
        $this->assertEquals(100, $a['available'][0]['flat']);
    }

    public function test_one_unit_type_can_be_split_between_two_plans(): void
    {
        $a = SalesPlanAllocator::allocate($this->inventory(), [
            $this->plan(['unit_rows' => [['key' => 'flat', 'units_for_sale' => 40]]]),
            $this->plan(),   // blank = all that is left
        ]);
        $this->assertEquals(40, $a['claims'][0]['flat']);
        $this->assertEquals(60, $a['claims'][1]['flat']);
        $this->assertEquals(60, $a['available'][1]['flat']);    // plan 1 holds 40, so plan 2 may take 100 − 40
        $this->assertEquals(40, $a['available'][0]['flat']);    // plan 2 holds 60, so plan 1 may take 100 − 60
    }

    public function test_what_each_plan_may_still_take_is_what_the_others_left(): void
    {
        $a = SalesPlanAllocator::allocate($this->inventory(), [
            $this->plan(['unit_rows' => [['key' => 'flat', 'units_for_sale' => 40]]]),
            $this->plan(['unit_rows' => [['key' => 'flat', 'units_for_sale' => 25]]]),
        ]);
        $this->assertEquals(75, $a['available'][0]['flat']);   // 100 − 25
        $this->assertEquals(60, $a['available'][1]['flat']);   // 100 − 40
        $this->assertEquals(35, $a['rent']['flat']);           // 100 − 40 − 25 sold by nobody
    }

    public function test_the_first_blank_plan_takes_what_is_left_and_a_later_blank_plan_gets_none(): void
    {
        $a = SalesPlanAllocator::allocate($this->inventory(), [$this->plan(), $this->plan()]);
        $this->assertEquals(100, $a['claims'][0]['flat']);
        $this->assertEquals(0, $a['claims'][1]['flat']);
        $this->assertEquals(0, $a['available'][1]['flat']);
    }

    public function test_typed_numbers_are_taken_off_before_a_blank_plan_gets_its_share_whatever_the_order(): void
    {
        $a = SalesPlanAllocator::allocate($this->inventory(), [
            $this->plan(),                                                          // blank, first
            $this->plan(['unit_rows' => [['key' => 'flat', 'units_for_sale' => 70]]]),
        ]);
        $this->assertEquals(30, $a['claims'][0]['flat']);
        $this->assertEquals(70, $a['claims'][1]['flat']);
    }

    public function test_a_typed_number_is_cut_back_to_the_free_units(): void
    {
        $a = SalesPlanAllocator::allocate($this->inventory(), [$this->plan(['unit_rows' => [['key' => 'shop', 'units_for_sale' => 99]]])]);
        $this->assertEquals(30, $a['claims'][0]['shop']);
        $this->assertEquals(99, $a['raw'][0]['shop']);   // the validation still sees what was typed
    }

    public function test_property_and_area_plans_claim_a_share_of_the_free_units(): void
    {
        $a = SalesPlanAllocator::allocate($this->inventory(), [
            $this->plan(['pricing_mode' => 'property', 'building_ids' => [3], 'property_rows' => [['building_id' => 3, 'sale_percent' => 25]]]),
            $this->plan(['pricing_mode' => 'area', 'categories' => ['commercial'], 'use_rows' => [['category' => 'commercial', 'sale_percent' => null]]]),
        ]);
        $this->assertEquals(25, $a['claims'][0]['flat']);
        $this->assertEquals(30, $a['claims'][1]['shop']);   // blank = 100%
        $this->assertEquals(75, $a['rent']['flat']);
    }

    public function test_over_use_is_found_across_plans_and_names_each_plan(): void
    {
        $over = SalesPlanAllocator::overUsed($this->inventory(), [
            $this->plan(['unit_rows' => [['key' => 'flat', 'units_for_sale' => 70]]]),
            $this->plan(['unit_rows' => [['key' => 'flat', 'units_for_sale' => 50]]]),
        ]);
        $this->assertSame(['flat'], array_keys($over));
        $this->assertEquals([0 => 70.0, 1 => 50.0], $over['flat']);
    }

    public function test_exactly_all_the_units_is_not_over_use(): void
    {
        $this->assertSame([], SalesPlanAllocator::overUsed($this->inventory(), [
            $this->plan(['unit_rows' => [['key' => 'flat', 'units_for_sale' => 70]]]),
            $this->plan(['unit_rows' => [['key' => 'flat', 'units_for_sale' => 30]]]),
        ]));
    }

    public function test_a_property_plan_over_a_unit_plan_is_over_use(): void
    {
        $over = SalesPlanAllocator::overUsed($this->inventory(), [
            $this->plan(['unit_rows' => [['key' => 'flat', 'units_for_sale' => 80]]]),
            $this->plan(['pricing_mode' => 'property', 'property_rows' => [['building_id' => 3, 'sale_percent' => 50]]]),
        ]);
        $this->assertArrayHasKey('flat', $over);
    }

    public function test_the_phase_total_adds_the_plans_up_and_keeps_the_rest_for_rent(): void
    {
        $r1 = ['counts' => ['units_sale' => 40, 'area_sale' => 4000.0, 'value_today' => 40000000.0], 'totals' => ['sales_today' => 40000000.0, 'sales_booked' => 44000000.0, 'collected' => 44000000.0, 'collected_in_study' => 40000000.0, 'collected_after' => 4000000.0, 'agent' => 880000.0],
            'yearly' => [['year' => 2027, 'sales' => 20000000.0, 'collections' => 20000000.0, 'agent_paid' => 400000.0], ['year' => 2028, 'sales' => 24000000.0, 'collections' => 24000000.0, 'agent_paid' => 480000.0]],
            'sales_start' => 3, 'sales_end' => 20, 'last_cash_month' => 26, 'launch_pending' => false, 'plan_totals' => [['plan_id' => null, 'label' => '', 'percent' => 100.0, 'value' => 4.0e7]]];
        $r2 = ['counts' => ['units_sale' => 10, 'area_sale' => 500.0, 'value_today' => 5000000.0], 'totals' => ['sales_today' => 5000000.0, 'sales_booked' => 5000000.0, 'collected' => 5000000.0, 'collected_in_study' => 5000000.0, 'collected_after' => 0.0, 'agent' => 0.0],
            'yearly' => [['year' => 2028, 'sales' => 5000000.0, 'collections' => 5000000.0, 'agent_paid' => 0.0]],
            'sales_start' => 12, 'sales_end' => 30, 'last_cash_month' => 30, 'launch_pending' => true, 'plan_totals' => []];

        $t = SalesPlanService::combine($this->inventory(), [$r1, $r2], ['flat' => 60.0, 'shop' => 20.0]);

        $this->assertSame(50, $t['counts']['units_sale']);
        $this->assertEquals(4500.0, $t['counts']['area_sale']);
        $this->assertEquals(45000000.0, $t['counts']['value_today']);
        $this->assertEquals(10000.0, $t['counts']['avg_price_per_sqm']);
        $this->assertSame(80, $t['counts']['units_rent']);                    // 60 flats + 20 shops
        $this->assertEquals(60 * 100 + 20 * 50, $t['counts']['area_rent']);   // 7,000 m²
        $this->assertSame(10, $t['counts']['units_frozen']);
        $this->assertEquals(500.0, $t['counts']['area_frozen']);
        $this->assertEquals(45000000.0, $t['totals']['sales_today']);
        $this->assertEquals(49000000.0, $t['totals']['sales_booked']);
        $this->assertEquals(880000.0, $t['totals']['agent']);
        $this->assertEquals(4000000.0, $t['totals']['collected_after']);
        $this->assertEqualsWithDelta(49 / 45, $t['totals']['price_factor_at_start'], 0.000001);
        $this->assertSame([2027, 2028], array_column($t['yearly'], 'year'));
        $this->assertEquals(29000000.0, $t['yearly'][1]['sales']);            // 24 + 5 million in 2028
        $this->assertSame(3, $t['sales_start']);
        $this->assertSame(30, $t['sales_end']);
        $this->assertSame(30, $t['last_cash_month']);
        $this->assertTrue($t['launch_pending']);
    }

    public function test_a_phase_with_no_plan_selling_anything_has_no_dates(): void
    {
        $empty = ['counts' => ['units_sale' => 0, 'area_sale' => 0.0, 'value_today' => 0.0], 'totals' => [], 'yearly' => [], 'sales_start' => 0, 'sales_end' => 0, 'last_cash_month' => null, 'launch_pending' => false, 'plan_totals' => []];
        $t = SalesPlanService::combine($this->inventory(), [$empty], []);
        $this->assertNull($t['sales_start']);
        $this->assertNull($t['counts']['avg_price_per_sqm']);
        $this->assertEquals(1.0, $t['totals']['price_factor_at_start']);
    }
}
