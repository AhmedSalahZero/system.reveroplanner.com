<?php

namespace Tests\Unit;

use App\Models\ProjectBuilding;
use App\Models\ProjectBuildingFloor;
use App\Services\ConstructionAllocator;
use App\Services\ConstructionPlanEngine;
use App\Services\LandSplitService;
use App\Services\PriceCardEngine;
use App\Services\QuickStudyBuilder;
use App\Services\RentPlanService;
use App\Services\ReportBuilder;
use App\Services\SalesPlanEngine;
use App\Support\PermitCheck;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  Some numbers are worked out twice: by the server, and by the page while the user types. Both copies get the same
//  inputs (tests/Fixtures/twins) and have to give the same answer, which was worked out outside the application.
//  tests/js/twins.test.js is the other half.
// ══════════════════════════════════════════════════════════════════
class TwinsTest extends TestCase
{
    /** @return iterable<string, array> */
    private function cases(string $file, string $list): iterable
    {
        foreach (json_decode(file_get_contents(base_path("tests/Fixtures/twins/$file.json")), true)[$list] as $i => $c) {
            yield "$file, $list, case $i" => $c;
        }
    }

    public function test_months_grouped_in_periods(): void
    {
        foreach ($this->cases('periods', 'group') as $name => $c) {
            $values = $c['values'] ?? array_map(fn ($m) => ($m * 7) % 13 * 1000, range(0, $c['months'] - 1));
            $g = ReportBuilder::group($c['start'], $values, $c['view'], $c['how']);
            $this->assertSame($c['labels'], array_map('strval', $g['labels']), $name);
            $this->assertEqualsWithDelta($c['out'], $g['values'], 0.001, $name);
            $this->assertEqualsWithDelta($c['total'], ReportBuilder::total($values, $c['how']), 0.001, $name);
        }
    }

    public function test_the_pace_and_the_price_of_the_sales(): void
    {
        foreach ($this->cases('sales', 'weights') as $name => $c) {
            $this->assertEqualsWithDelta($c['out'], SalesPlanEngine::weights($c['spread'], $c['period'], $c['yearly']), 1e-9, $name);
        }
        foreach ($this->cases('sales', 'factor') as $name => $c) {
            $this->assertEqualsWithDelta($c['out'], SalesPlanEngine::priceFactor($c['month'], $c['rise'], $c['every']), 1e-9, $name);
        }
    }

    public function test_the_pace_and_the_cost_of_the_construction(): void
    {
        foreach ($this->cases('construction', 'curve') as $name => $c) {
            $this->assertEqualsWithDelta($c['out'], ConstructionPlanEngine::weights($c['curve'], $c['months']), 1e-9, $name);
        }
        foreach ($this->cases('construction', 'cost') as $name => $c) {      // 0.01: an amount that ends exactly on half a piaster
            $this->assertEqualsWithDelta($c['out'], ConstructionAllocator::baseCost($c['mode'], $c['rate'], $c['bua'], $c['units']), 0.0101, $name);
        }
    }

    public function test_the_rent_of_the_units(): void
    {
        foreach ($this->cases('rent', 'unit') as $name => $c) {
            $type = ['key' => 'a', 'unit_name' => 'Shop', 'saleable_area_sqm' => $c['area'], 'for_rent' => $c['free'], 'sold' => 0, 'frozen' => 0];
            $row = RentPlanService::lines([$type], [['key' => 'a', 'units_for_rent' => $c['units'], 'rent_per_unit' => $c['per_unit'], 'rent_per_sqm' => $c['per_sqm']]])[1]['a'];
            $this->assertEqualsWithDelta([$c['out']['units'], $c['out']['rent'], $c['out']['monthly']], [$row['units'], $row['rent_per_unit'], $row['monthly']], 0.001, $name);
        }
    }

    public function test_the_areas_of_a_floor(): void
    {
        foreach ($this->cases('areas', 'floor') as $name => $c) {
            $b = (new ProjectBuilding())->forceFill(['plot_area_sqm' => $c['plot'], 'permitted_construction_percent' => $c['percent']]);
            $f = (new ProjectBuildingFloor())->forceFill(['construction_percent' => $c['build'], 'count' => $c['count'], 'saleable_conversion_mode' => $c['mode'], 'saleable_conversion_value' => $c['value']]);
            $this->assertEqualsWithDelta(array_values($c['out']), [$b->footprintSqm(), $f->constructionSqm($b->footprintSqm()), $f->saleableSqm($b->footprintSqm())], 0.001, $name);
        }
    }

    public function test_the_permitted_area(): void
    {
        foreach ($this->cases('areas', 'permit') as $name => $c) {
            $this->assertEqualsWithDelta($c['out'], PermitCheck::permitBua($c['land'], ['land_share_percent' => $c['share'], 'construction_percent' => $c['percent'], 'max_floors' => $c['floors']]), 0.001, $name);
        }
    }

    public function test_the_land_shared_between_the_phases(): void
    {
        foreach ($this->cases('areas', 'split') as $name => $c) {
            $this->assertEqualsWithDelta(array_column($c['out'], 0), LandSplitService::parts($c['area'], $c['shares']), 0.001, $name);
            $this->assertEqualsWithDelta(array_column($c['out'], 1), LandSplitService::parts($c['cost'], $c['shares']), 0.001, $name);
        }
        // not shared in full yet: every phase has its own percent and nobody takes the rest
        $this->assertSame([300.0, 200.0], LandSplitService::parts(1000, [30, 20]));
        $this->assertSame([0.0, 0.0], LandSplitService::parts(1000, [0, 0]));
    }

    public function test_the_quick_study(): void
    {
        foreach ($this->cases('quick-study', 'even') as $name => $c) {
            $q = ['years' => $c['years'], 'sales_start' => $c['start']];
            $this->assertSame([$c['out']['months'], $c['out']['years']], [QuickStudyBuilder::sellMonths($q), QuickStudyBuilder::sellYears($q)], $name);
            $this->assertEqualsWithDelta($c['out']['sales'], QuickStudyBuilder::evenSales($c['start'], $c['years']), 0.001, $name);
        }
        foreach ($this->cases('quick-study', 'numbers') as $name => $c) {
            $q = ['uses' => []];
            foreach (['res', 'com', 'adm', 'med'] as $k) {
                $u = $c['uses'][$k] ?? ['area' => 0, 'unit_size' => 100, 'built' => 0, 'eff' => 85, 'rate' => 0];
                $q['uses'][$k] = ['area' => (float) $u['area'], 'unit_size' => (float) $u['unit_size'], 'cons' => ['built' => $u['built'], 'eff' => $u['eff'], 'rate' => $u['rate']]];
            }
            foreach ($c['out']['units'] as $k => $n) {
                $this->assertSame($n, QuickStudyBuilder::unitCount($q, $k), $name);
            }
            $this->assertEqualsWithDelta([$c['out']['saleable'], $c['out']['built'], $c['out']['cost'], array_sum($c['out']['units'])],
                [QuickStudyBuilder::saleableTotal($q), QuickStudyBuilder::builtArea($q), QuickStudyBuilder::constructionCost($q), QuickStudyBuilder::unitsTotal($q)], 0.006, $name);
        }
    }

    public function test_the_price_cards(): void
    {
        foreach ($this->cases('price-card', 'card') as $name => $c) {
            $plus = PriceCardEngine::costPlus($c['cost'], $c['marketing'], $c['sales'], $c['admin'], $c['markup']);
            $margin = PriceCardEngine::marginOnPrice($c['cost'], $c['marketing'], $c['sales'], $c['admin'], $c['margin'], true, $c['tax']);
            $this->assertEqualsWithDelta(array_values($c['out']), [$plus['total_cost'], $plus['standard_price'], $margin['standard_price']], 0.0101, $name);      // half a piaster, as above
        }
    }
}
