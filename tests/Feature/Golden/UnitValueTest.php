<?php

namespace Tests\Feature\Golden;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsGoldenStudy;
use Tests\Support\ReadsStatements;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  What the units for sale are worth, and what the unsold ones leave behind.
//
//  4 flats of 100 m² at 10,000. Each has a garden of 20 m² at 50% of the price and a parking place of 10 m² at 30%.
//  One of the four is special: 15% above the price.
//    one flat   100 × 10,000 + 20 × 5,000 + 10 × 3,000 = 1,130,000
//    all four   4 × 1,130,000 + 15% × 1,000,000 (the special one) = 4,670,000
// ══════════════════════════════════════════════════════════════════
class UnitValueTest extends TestCase
{
    use BuildsGoldenStudy, ReadsStatements, RefreshDatabase;

    public function test_gardens_parking_and_a_special_flat(): void
    {
        $this->goldenAccount();
        $id = $this->saveStudy(['start_month' => '2026-01', 'duration_years' => 1, 'corporate_tax_rate' => 0]);
        $this->saveProperty($id, [
            ['Flat', 4, 100, ['garden_sqm' => 20, 'parking_sqm' => 10, 'unique_count' => 1, 'uniqueness_price_percent' => 15]],
        ]);
        $this->savePrice($id, 'Flat', 100, 10000, 'residential', ['garden_percent' => 50, 'parking_percent' => 30]);
        $this->saveSales($id, []);

        $this->assertEqualsWithDelta(4670000, $this->row($this->cashFlow($id), 'collections')[0], 0.01);
    }

    public function test_a_building_sold_whole(): void
    {
        $this->goldenAccount();
        $id = $this->saveStudy(['start_month' => '2026-01', 'duration_years' => 1, 'corporate_tax_rate' => 0]);
        $this->saveProperty($id, [], 'residential', [
            'count' => 2, 'plot_area_sqm' => 500, 'selling_structure' => 'whole_building',
            'building_unit' => ['category' => 'residential', 'property_type_id' => $this->lists['residential'], 'name' => 'Villa', 'saleable_area_sqm' => 300, 'count' => 1],
            'floors' => [['floor_type_id' => $this->lists['floor'], 'count' => 1, 'construction_percent' => 100, 'categories' => ['residential'],
                'saleable_conversion_mode' => 'markup', 'saleable_conversion_value' => 0, 'units' => []]],
        ]);
        $this->savePrice($id, 'Villa', 300, 20000, 'residential', ['selling_structure' => 'whole_building', 'floor_type_id' => null]);
        $this->saveSales($id, []);

        $this->assertEqualsWithDelta(2 * 300 * 20000, $this->row($this->cashFlow($id), 'collections')[0], 0.01);
    }

    // 10 flats and 10 more flats of the same worth, in two sales plans. The second plan sells nothing.
    // The cost is 10,000,000: half of it belongs to the 10 flats that are still there.
    public function test_the_cost_of_flats_that_are_not_sold_stays_with_them(): void
    {
        $costOfSales = function (float $first, float $second): float {
            $this->goldenAccount();
            $id = $this->saveStudy(['start_month' => '2026-01', 'duration_years' => 1, 'corporate_tax_rate' => 0]);
            $this->saveProperty($id, [['East flat', 10, 100], ['West flat', 10, 100]]);
            $this->savePrice($id, 'East flat', 100, 20000);
            $this->savePrice($id, 'West flat', 100, 20000);
            $this->saveConstruction($id, ['rate' => 10000000, 'duration_months' => 1, 'down_percent' => 100, 'balance_rows' => []]);
            [$east, $west] = [$this->unitKey($id, 'East flat'), $this->unitKey($id, 'West flat')];
            $this->savePhaseSales($id, [0 => [
                ['name' => 'East', 'sell_through_percent' => $first, 'unit_rows' => [['key' => $east, 'units_for_sale' => 10], ['key' => $west, 'units_for_sale' => 0]]],
                ['name' => 'West', 'sell_through_percent' => $second, 'unit_rows' => [['key' => $east, 'units_for_sale' => 0], ['key' => $west, 'units_for_sale' => 10]]],
            ]]);
            $this->assertBalances($this->balanceSheet($id));

            return -array_sum($this->row($this->income($id), 'cost_of_sales'));
        };

        // the control: 100% and 1% sold → 50.5% of the cost
        $this->assertEqualsWithDelta(5050000, $costOfSales(100, 1), 20);
        $this->assertEqualsWithDelta(5000000, $costOfSales(100, 0), 20);
        // nothing is sold at all: no cost of sales, and nothing is divided by zero
        $this->assertEqualsWithDelta(0, $costOfSales(0, 0), 0.01);
    }
}
