<?php

namespace Tests\Unit;

use App\Services\SalesPlanBuilder;
use App\Support\WhatIf;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  WhatIfTest — the "what if prices rise 10%?" switch (no database).
//    Normally both factors are 1. While WhatIf::run() works, prices and construction rates are multiplied;
//    afterwards (even after an error) they go back to 1.
//    24 flats of 120 m² at 10,000 a m² = 28,800,000; with prices +10% = 31,680,000; with −20% = 23,040,000.
// ══════════════════════════════════════════════════════════════════
class WhatIfTest extends TestCase
{
    private function inventory(): array
    {
        $type = [
            'key' => 'F120', 'building_id' => 3, 'building_name' => 'Tower', 'unit_name' => 'F120', 'floor_type_id' => null, 'floor_type_name' => null,
            'project_type' => 'residential', 'saleable_area_sqm' => 120.0, 'total' => 24, 'frozen' => 0, 'free' => 24,
            'has_card' => true, 'price_per_sqm' => 10000.0,
            'addon_pct' => ['garden' => 0, 'parking' => 0, 'storage' => 0, 'other' => 0], 'addon_sqm' => [], 'unique_units' => 0, 'unique_pct' => 0,
        ];

        return [
            'unit_types' => [$type],
            'properties' => [['building_id' => 3, 'building_name' => 'Tower', 'free_units' => 24, 'frozen_units' => 0, 'free_area_sqm' => 2880.0, 'avg_price_per_sqm' => 10000.0]],
            'uses' => [['category' => 'residential', 'free_units' => 24, 'frozen_units' => 0, 'free_area_sqm' => 2880.0, 'avg_price_per_sqm' => 10000.0]],
        ];
    }

    public function test_normally_nothing_changes(): void
    {
        $this->assertSame(1.0, WhatIf::price());
        $this->assertSame(1.0, WhatIf::cost());
    }

    public function test_the_factors_are_set_while_it_runs_and_restored_after(): void
    {
        $seen = WhatIf::run(10, -5, fn () => [WhatIf::price(), WhatIf::cost()]);

        $this->assertEqualsWithDelta(1.10, $seen[0], 0.000001);
        $this->assertEqualsWithDelta(0.95, $seen[1], 0.000001);
        $this->assertSame(1.0, WhatIf::price());
        $this->assertSame(1.0, WhatIf::cost());
    }

    public function test_the_factors_are_restored_even_when_the_work_fails(): void
    {
        try {
            WhatIf::run(50, 50, function () {
                throw new \RuntimeException('boom');
            });
            $this->fail('the error was swallowed');
        } catch (\RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        }

        $this->assertSame(1.0, WhatIf::price());
        $this->assertSame(1.0, WhatIf::cost());
    }

    public function test_a_what_if_inside_a_what_if_goes_back_to_the_outer_one(): void
    {
        $inner = WhatIf::run(10, 0, function () {
            WhatIf::run(100, 0, fn () => null);

            return WhatIf::price();
        });

        $this->assertEqualsWithDelta(1.10, $inner, 0.000001);
    }

    public function test_absurd_changes_are_kept_inside_minus_90_and_plus_500(): void
    {
        $seen = WhatIf::run(-500, 9000, fn () => [WhatIf::price(), WhatIf::cost()]);

        $this->assertEqualsWithDelta(0.10, $seen[0], 0.000001);
        $this->assertEqualsWithDelta(6.0, $seen[1], 0.000001);
    }

    public function test_the_value_of_the_units_follows_the_price(): void
    {
        $plan = ['pricing_mode' => 'unit', 'unit_rows' => []];

        $this->assertEqualsWithDelta(28800000, SalesPlanBuilder::build($this->inventory(), $plan)['counts']['value_today'], 0.01);
        $up = WhatIf::run(10, 0, fn () => SalesPlanBuilder::build($this->inventory(), $plan));
        $down = WhatIf::run(-20, 0, fn () => SalesPlanBuilder::build($this->inventory(), $plan));
        $same = WhatIf::run(0, 30, fn () => SalesPlanBuilder::build($this->inventory(), $plan));

        $this->assertEqualsWithDelta(31680000, $up['counts']['value_today'], 0.01);
        $this->assertEqualsWithDelta(23040000, $down['counts']['value_today'], 0.01);
        $this->assertEqualsWithDelta(28800000, $same['counts']['value_today'], 0.01);   // the construction cost does not touch prices
        $this->assertEqualsWithDelta(28800000, SalesPlanBuilder::build($this->inventory(), $plan)['counts']['value_today'], 0.01);
    }

    public function test_a_typed_price_is_changed_too(): void
    {
        $plan = ['pricing_mode' => 'unit', 'unit_rows' => [['key' => 'F120', 'price_per_sqm' => 12000]]];

        $up = WhatIf::run(10, 0, fn () => SalesPlanBuilder::build($this->inventory(), $plan));

        $this->assertEqualsWithDelta(24 * 120 * 12000 * 1.10, $up['counts']['value_today'], 0.01);
    }
}
