<?php

namespace Tests\Unit;

use App\Services\SalesPlanBuilder;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  SalesPlanBuilderTest — what is for sale and what it is worth today
//  (no database). Worked example:
//    Flat 120: 24 flats, 4 handed to the landowner → 20 free, price 10,000/m²
//              → 120 × 10,000 = 1,200,000 each → 24,000,000 for the 20.
//    Flat 90 : 12 flats, price 10,000, with a garden of 10 m² per flat priced at
//              50% of the m² price and 4 unique flats with a 10% premium:
//              90 × 10,000 = 900,000 + 10 × 5,000 = 50,000
//              + (4/12) × 90 × 10,000 × 10% = 30,000  → 980,000 each → 11,760,000.
// ══════════════════════════════════════════════════════════════════
class SalesPlanBuilderTest extends TestCase
{
    private function type(string $key, float $area, int $total, int $frozen, ?float $price, array $extra = []): array
    {
        return array_merge([
            'key' => $key, 'building_id' => 3, 'building_name' => 'Tower', 'unit_name' => $key, 'floor_type_id' => null, 'floor_type_name' => null,
            'project_type' => 'residential', 'saleable_area_sqm' => $area, 'total' => $total, 'frozen' => $frozen, 'free' => $total - $frozen,
            'has_card' => $price !== null, 'price_per_sqm' => $price,
            'addon_pct' => ['garden' => 0, 'parking' => 0, 'storage' => 0, 'other' => 0], 'addon_sqm' => [], 'unique_units' => 0, 'unique_pct' => 0,
        ], $extra);
    }

    private function inventory(): array
    {
        return [
            'unit_types' => [
                $this->type('F120', 120, 24, 4, 10000),
                $this->type('F90', 90, 12, 0, 10000, ['addon_sqm' => ['garden' => 120], 'addon_pct' => ['garden' => 50, 'parking' => 0, 'storage' => 0, 'other' => 0], 'unique_units' => 4, 'unique_pct' => 10]),
            ],
            'properties' => [['building_id' => 3, 'building_name' => 'Tower', 'free_units' => 32, 'frozen_units' => 4, 'free_area_sqm' => 4320.0, 'avg_price_per_sqm' => 10000.0]],
            'uses' => [['category' => 'residential', 'free_units' => 32, 'frozen_units' => 4, 'free_area_sqm' => 4320.0, 'avg_price_per_sqm' => 10000.0]],
        ];
    }

    // ── by unit ──────────────────────────────────────────────────

    public function test_by_unit_everything_free_is_for_sale_unless_typed_otherwise(): void
    {
        $r = SalesPlanBuilder::build($this->inventory(), ['pricing_mode' => 'unit', 'unit_rows' => []]);

        $this->assertEqualsWithDelta(24000000, $r['rows']['F120']['value'], 0.01);
        $this->assertSame(20, $r['rows']['F120']['for_sale']);
        $this->assertSame(0, $r['rows']['F120']['for_rent']);
        $this->assertSame(32, $r['counts']['units_sale']);
        $this->assertSame(4, $r['counts']['units_frozen']);
        $this->assertEqualsWithDelta(3480, $r['counts']['area_sale'], 0.01);
    }

    public function test_a_unit_is_worth_its_area_plus_its_add_on_areas_plus_the_premium_of_its_unique_units(): void
    {
        $r = SalesPlanBuilder::build($this->inventory(), ['pricing_mode' => 'unit']);

        $this->assertEqualsWithDelta(980000, $r['rows']['F90']['value_per_unit'], 0.01);
        $this->assertEqualsWithDelta(11760000, $r['rows']['F90']['value'], 0.01);
        $this->assertEqualsWithDelta(35760000, $r['counts']['value_today'], 0.01);
        $this->assertEqualsWithDelta(35760000 / 3480, $r['counts']['avg_price_per_sqm'], 0.01);
    }

    public function test_the_units_not_for_sale_are_for_rent_and_a_typed_price_wins_over_the_price_card(): void
    {
        $r = SalesPlanBuilder::build($this->inventory(), ['pricing_mode' => 'unit', 'unit_rows' => [
            ['key' => 'F120', 'units_for_sale' => 15, 'price_per_sqm' => 12000],
        ]]);

        $this->assertSame(15, $r['rows']['F120']['for_sale']);
        $this->assertSame(5, $r['rows']['F120']['for_rent']);
        $this->assertEqualsWithDelta(15 * 120 * 12000, $r['rows']['F120']['value'], 0.01);
        $this->assertSame(5, $r['counts']['units_rent']);
        $this->assertEqualsWithDelta(5 * 120, $r['counts']['area_rent'], 0.01);
    }

    public function test_more_for_sale_than_are_free_is_cut_back_to_the_free_ones(): void
    {
        $r = SalesPlanBuilder::build($this->inventory(), ['unit_rows' => [['key' => 'F120', 'units_for_sale' => 99]]]);
        $this->assertSame(20, $r['rows']['F120']['for_sale']);
    }

    public function test_a_unit_type_without_a_price_is_worth_nothing_until_a_price_is_typed(): void
    {
        $inv = $this->inventory();
        $inv['unit_types'][1] = $this->type('F90', 90, 12, 0, null);
        $this->assertEqualsWithDelta(0, SalesPlanBuilder::build($inv, [])['rows']['F90']['value'], 0.01);
        $typed = SalesPlanBuilder::build($inv, ['unit_rows' => [['key' => 'F90', 'price_per_sqm' => 8000]]]);
        $this->assertEqualsWithDelta(12 * 90 * 8000, $typed['rows']['F90']['value'], 0.01);
    }

    // ── by property and by area ──────────────────────────────────

    public function test_by_property_the_percent_for_sale_is_taken_from_the_saleable_area(): void
    {
        $r = SalesPlanBuilder::build($this->inventory(), ['pricing_mode' => 'property', 'property_rows' => [
            ['building_id' => 3, 'sale_percent' => 70, 'price_per_sqm' => 11000],
        ]]);

        $this->assertEqualsWithDelta(4320 * 0.7, $r['counts']['area_sale'], 0.01);
        $this->assertEqualsWithDelta(4320 * 0.3, $r['counts']['area_rent'], 0.01);
        $this->assertEqualsWithDelta(4320 * 0.7 * 11000, $r['counts']['value_today'], 0.01);
        $this->assertSame(22, $r['counts']['units_sale']);          // 32 × 70% ≈ 22
        $this->assertSame(10, $r['counts']['units_rent']);
        $this->assertSame(4, $r['counts']['units_frozen']);
    }

    public function test_by_area_the_default_is_everything_for_sale_at_the_average_price(): void
    {
        $r = SalesPlanBuilder::build($this->inventory(), ['pricing_mode' => 'area']);
        $this->assertEqualsWithDelta(43200000, $r['counts']['value_today'], 0.01);
        $this->assertEqualsWithDelta(100, $r['rows']['residential']['sale_percent'], 0.01);
    }

    public function test_by_area_a_typed_price_and_percent(): void
    {
        $r = SalesPlanBuilder::build($this->inventory(), ['pricing_mode' => 'area', 'use_rows' => [
            ['category' => 'residential', 'sale_percent' => 50, 'price_per_sqm' => 9000],
        ]]);
        $this->assertEqualsWithDelta(2160 * 9000, $r['counts']['value_today'], 0.01);
        $this->assertEqualsWithDelta(2160, $r['rows']['residential']['area_rent'], 0.01);
    }

    public function test_a_percent_outside_0_to_100_is_cut_back(): void
    {
        $r = SalesPlanBuilder::build($this->inventory(), ['pricing_mode' => 'area', 'use_rows' => [['category' => 'residential', 'sale_percent' => 150]]]);
        $this->assertEqualsWithDelta(100, $r['rows']['residential']['sale_percent'], 0.01);
    }

    // ── payment plans ────────────────────────────────────────────

    public function test_the_values_are_grouped_by_payment_plan_with_the_phase_plan_as_the_default(): void
    {
        $r = SalesPlanBuilder::build($this->inventory(), ['pricing_mode' => 'unit', 'installment_plan_id' => 2, 'unit_rows' => [
            ['key' => 'F120', 'installment_plan_id' => 7],
        ]]);

        $this->assertCount(2, $r['lines']);
        $byPlan = array_column($r['lines'], 'value', 'plan_id');
        $this->assertEqualsWithDelta(24000000, $byPlan[7], 0.01);
        $this->assertEqualsWithDelta(11760000, $byPlan[2], 0.01);
    }

    public function test_without_any_plan_there_is_one_line_with_no_plan(): void
    {
        $r = SalesPlanBuilder::build($this->inventory(), ['pricing_mode' => 'unit']);
        $this->assertCount(1, $r['lines']);
        $this->assertNull($r['lines'][0]['plan_id']);
    }

    public function test_an_empty_phase_has_nothing_to_sell(): void
    {
        $r = SalesPlanBuilder::build(['unit_types' => [], 'properties' => [], 'uses' => []], ['pricing_mode' => 'unit']);
        $this->assertSame([], $r['lines']);
        $this->assertSame(0, $r['counts']['units_sale']);
        $this->assertNull($r['counts']['avg_price_per_sqm']);
    }
}
