<?php

namespace Tests\Unit;

use App\Services\SoftCostService;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  SoftCostServiceTest — all the plans of a study put together (no database).
//  Worked example:
//   Phase 1 (land 1,000 m²): Tower A has residential 600 m² built (500 saleable, 5 units, sales 6,000, construction 600)
//                            and commercial 400 m² built (300 saleable, 3 units, sales 4,000, construction 400);
//                            Tower B has residential 1,000 m² built (800 saleable, 10 units, sales 0 — all handed
//                            to the landowner — construction 1,000).
//   Phase 2 (land 500 m²):   Mall with commercial 500 m² built (400 saleable, 4 units, sales 5,000, construction 500).
//  Construction runs 2,000 / 2,000 in months 0 and 1 in Phase 1 and 500 / 0 in Phase 2.
// ══════════════════════════════════════════════════════════════════
class SoftCostServiceTest extends TestCase
{
    private function inventory(): array
    {
        $slice = fn ($b, $name, $cat, $bua, $sell, $units, $sales, $land, $cons) => ['building_id' => $b, 'building_name' => $name, 'category' => $cat, 'bua' => $bua, 'sellable' => $sell, 'units' => $units, 'sales' => $sales, 'land' => $land, 'construction' => $cons];

        return [
            ['id' => 1, 'name' => 'Phase 1', 'land_sqm' => 1000.0, 'slices' => [
                $slice(11, 'Tower A', 'residential', 600.0, 500.0, 5, 6000.0, 300.0, 600.0),
                $slice(11, 'Tower A', 'commercial', 400.0, 300.0, 3, 4000.0, 200.0, 400.0),
                $slice(12, 'Tower B', 'residential', 1000.0, 800.0, 10, 0.0, 500.0, 1000.0),
            ]],
            ['id' => 2, 'name' => 'Phase 2', 'land_sqm' => 500.0, 'slices' => [
                $slice(21, 'Mall', 'commercial', 500.0, 400.0, 4, 5000.0, 500.0, 500.0),
            ]],
        ];
    }

    private function series(): array
    {
        return [
            '1' => ['construction' => [1000.0, 1000.0], 'sales' => [0.0, 10000.0], 'collection' => [0.0, 0.0, 5000.0], 'land' => 8000.0],
            '2' => ['construction' => [500.0], 'sales' => [0.0, 5000.0], 'collection' => [0.0, 0.0, 2500.0], 'land' => 2000.0],
        ];
    }

    private function plan(array $o = []): array
    {
        return $o + ['category' => 'cost_of_service', 'scope' => 'phase', 'compound_land_id' => 1, 'building_id' => null, 'allocation_base' => 'bua',
            'manual_split' => [], 'amount_type' => 'lump_sum', 'amount' => 1000, 'start_month' => 0, 'duration_months' => 2, 'payment_mode' => 'cash', 'payment_rows' => []];
    }

    private function compute(array $plans): array
    {
        return SoftCostService::computeFrom($this->inventory(), $this->series(), $plans, 60);
    }

    private function sliceOf(array $res, int $phase, string $category): array
    {
        foreach ($res['phases'][$phase]['types'] as $t) {
            if ($t['category'] === $category) {
                return $t;
            }
        }

        return [];
    }

    // ── sharing down to every use ──

    public function test_a_phase_cost_is_shared_by_built_area_down_to_every_use(): void
    {
        $r = $this->compute([$this->plan(['amount' => 2000])]);

        // Phase 1 bua: 600 + 400 + 1000 = 2000, so residential (A+B) gets 1600/2000 and commercial 400/2000
        $this->assertSame(2000.0, $r['summary']['service_total']);
        $this->assertSame(1600.0, $this->sliceOf($r, 0, 'residential')['soft']);
        $this->assertSame(400.0, $this->sliceOf($r, 0, 'commercial')['soft']);
        $this->assertSame(0.0, $r['phases'][1]['soft']);
    }

    public function test_every_use_gets_its_full_cost_per_built_and_per_saleable_m2(): void
    {
        $r = $this->compute([$this->plan(['amount' => 2000])]);
        $res = $this->sliceOf($r, 0, 'residential');

        // residential: construction 600 + 1000 = 1600, soft 1600, total 3200 over 1600 built / 1300 saleable / 15 units
        $this->assertSame(1600.0, $res['bua']);
        $this->assertSame(1600.0, $res['construction']);
        $this->assertSame(3200.0, $res['total']);
        $this->assertSame(2.0, $res['cost_per_bua']);
        $this->assertSame(round(3200 / 1300, 2), $res['cost_per_sellable']);
        $this->assertSame(round(3200 / 15, 2), $res['cost_per_unit']);
    }

    public function test_the_properties_of_a_phase_add_up_to_the_phase(): void
    {
        $r = $this->compute([$this->plan(['amount' => 3000])]);
        $props = $r['phases'][0]['properties'];

        $this->assertCount(2, $props);
        $this->assertSame('Tower A', $props[0]['name']);
        $this->assertSame(round($props[0]['soft'] + $props[1]['soft'], 2), $r['phases'][0]['soft']);
        $this->assertSame(1500.0, $props[0]['soft']);   // both towers are 1,000 m² built
        $this->assertSame(1500.0, $props[1]['soft']);
    }

    public function test_a_property_plan_goes_only_to_that_property(): void
    {
        $r = $this->compute([$this->plan(['scope' => 'property', 'building_id' => 12, 'amount' => 900])]);

        $this->assertSame(900.0, $r['phases'][0]['properties'][1]['soft']);
        $this->assertSame(0.0, $r['phases'][0]['properties'][0]['soft']);
        $this->assertSame(0.0, $r['phases'][1]['soft']);
    }

    public function test_an_all_phases_plan_is_shared_between_phases_by_the_chosen_base(): void
    {
        $byBua = $this->compute([$this->plan(['scope' => 'project', 'compound_land_id' => null, 'amount' => 2500, 'allocation_base' => 'bua'])]);
        $byLand = $this->compute([$this->plan(['scope' => 'project', 'compound_land_id' => null, 'amount' => 1500, 'allocation_base' => 'land'])]);

        // bua: 2000 vs 500 → 2000 / 500 ; land: 1000 vs 500 → 1000 / 500
        $this->assertSame(2000.0, $byBua['phases'][0]['soft']);
        $this->assertSame(500.0, $byBua['phases'][1]['soft']);
        $this->assertSame(1000.0, $byLand['phases'][0]['soft']);
        $this->assertSame(500.0, $byLand['phases'][1]['soft']);
    }

    public function test_sellable_area_and_units_are_bases_too_and_frozen_units_still_count_in_them(): void
    {
        $sellable = $this->compute([$this->plan(['amount' => 1600, 'allocation_base' => 'sellable'])]);
        $units = $this->compute([$this->plan(['amount' => 1800, 'allocation_base' => 'units'])]);

        // Phase 1 saleable: 500 + 300 + 800 = 1600 → Tower B (800) takes half
        $this->assertSame(800.0, $sellable['phases'][0]['properties'][1]['soft']);
        // units: 5 + 3 + 10 = 18 → Tower B has 10 of them (the landowner's units count)
        $this->assertSame(1000.0, $units['phases'][0]['properties'][1]['soft']);
    }

    public function test_sales_value_leaves_out_what_brings_no_sales(): void
    {
        $r = $this->compute([$this->plan(['amount' => 1000, 'allocation_base' => 'sales'])]);

        // Tower B's units were handed over: no sales → it takes nothing; A takes everything
        $this->assertSame(1000.0, $r['phases'][0]['properties'][0]['soft']);
        $this->assertSame(0.0, $r['phases'][0]['properties'][1]['soft']);
        $this->assertSame(600.0, $this->sliceOf($r, 0, 'residential')['soft']);
        $this->assertSame(400.0, $this->sliceOf($r, 0, 'commercial')['soft']);
    }

    public function test_my_own_percentages_between_phases_and_between_properties(): void
    {
        $phases = $this->compute([$this->plan(['scope' => 'project', 'compound_land_id' => null, 'amount' => 1000, 'allocation_base' => 'manual', 'manual_split' => ['1' => 70, '2' => 30]])]);
        $props = $this->compute([$this->plan(['amount' => 1000, 'allocation_base' => 'manual', 'manual_split' => ['11' => 25, '12' => 75]])]);

        $this->assertSame(700.0, $phases['phases'][0]['soft']);
        $this->assertSame(300.0, $phases['phases'][1]['soft']);
        $this->assertSame(250.0, $props['phases'][0]['properties'][0]['soft']);
        $this->assertSame(750.0, $props['phases'][0]['properties'][1]['soft']);
    }

    public function test_a_base_with_no_numbers_falls_back_to_built_area_and_says_so(): void
    {
        $inv = $this->inventory();
        foreach ($inv[0]['slices'] as $k => $s) {
            $inv[0]['slices'][$k]['sales'] = 0.0;
        }
        $r = SoftCostService::computeFrom($inv, $this->series(), [$this->plan(['amount' => 2000, 'allocation_base' => 'sales'])], 60);

        $this->assertSame(1600.0, $this->sliceOf($r, 0, 'residential')['soft']);
        $this->assertSame(['base_fallback'], $r['warnings'][0]);
    }

    // ── what the amounts are of ──

    public function test_a_percentage_of_construction_reads_the_construction_of_its_scope(): void
    {
        $phase = $this->compute([$this->plan(['amount_type' => 'pct_construction', 'amount' => 5])]);
        $all = $this->compute([$this->plan(['scope' => 'project', 'compound_land_id' => null, 'amount_type' => 'pct_construction', 'amount' => 5])]);
        $prop = $this->compute([$this->plan(['scope' => 'property', 'building_id' => 11, 'amount_type' => 'pct_construction', 'amount' => 10])]);

        $this->assertSame(100.0, $phase['summary']['service_total']);   // 5% of 2,000
        $this->assertSame(125.0, $all['summary']['service_total']);     // 5% of 2,500
        $this->assertSame(100.0, $prop['summary']['service_total']);    // 10% of Tower A's half of Phase 1 (1,000 of 2,000)
    }

    public function test_a_percentage_of_sales_and_collection_read_the_sales_plan(): void
    {
        $sales = $this->compute([$this->plan(['category' => 'sales_expenses', 'amount_type' => 'pct_sales', 'amount' => 2, 'start_month' => 0, 'duration_months' => 3, 'payment_mode' => 'monthly'])]);
        $coll = $this->compute([$this->plan(['category' => 'marketing_expenses', 'amount_type' => 'pct_collection', 'amount' => 10, 'start_month' => 0, 'duration_months' => 3, 'payment_mode' => 'monthly'])]);

        $this->assertSame(200.0, $sales['summary']['sga_total']);       // 2% of Phase 1's 10,000
        $this->assertSame(500.0, $coll['summary']['sga_total']);        // 10% of 5,000
    }

    public function test_a_percentage_of_land_cost_reads_the_land_of_its_scope(): void
    {
        $phase = $this->compute([$this->plan(['amount_type' => 'pct_land', 'amount' => 5, 'duration_months' => 1])]);
        $all = $this->compute([$this->plan(['scope' => 'project', 'compound_land_id' => null, 'amount_type' => 'pct_land', 'amount' => 5, 'duration_months' => 1])]);

        $this->assertSame(400.0, $phase['summary']['service_total']);
        $this->assertSame(500.0, $all['summary']['service_total']);
    }

    // ── the two groups ──

    public function test_soft_cost_and_other_opex_join_the_cost_but_the_rest_is_sga(): void
    {
        $r = $this->compute([
            $this->plan(['amount' => 1000]),
            $this->plan(['category' => 'other_opex', 'amount_type' => 'monthly', 'amount' => 100, 'duration_months' => 2, 'payment_mode' => 'monthly']),
            $this->plan(['category' => 'marketing_expenses', 'amount_type' => 'one_time', 'amount' => 400, 'duration_months' => 4]),
            $this->plan(['category' => 'general_expense', 'amount_type' => 'monthly', 'amount' => 50, 'duration_months' => 2, 'payment_mode' => 'monthly']),
        ]);

        $this->assertSame(1200.0, $r['summary']['service_total']);
        $this->assertSame(500.0, $r['summary']['sga_total']);
        $this->assertSame(1000.0, $r['summary']['by_category']['cost_of_service']);
        $this->assertSame(200.0, $r['summary']['by_category']['other_opex']);
        $this->assertSame(400.0, $r['summary']['by_category']['marketing_expenses']);
        $this->assertSame(100.0, $r['summary']['by_category']['general_expense']);
        // the cost per m² has construction + 1,200 only
        $this->assertSame(2500.0 + 1200.0, $r['summary']['cost']);
        $this->assertSame(500.0, $r['phases'][0]['sga']);
    }

    public function test_the_months_and_cash_of_each_group_are_kept_apart(): void
    {
        $r = $this->compute([
            $this->plan(['amount' => 1000, 'duration_months' => 2]),
            $this->plan(['category' => 'marketing_expenses', 'amount_type' => 'one_time', 'amount' => 1200, 'duration_months' => 3, 'payment_mode' => 'cash']),
        ]);

        $this->assertSame([500.0, 500.0, 0.0], $r['monthly']['service_expense']);
        $this->assertSame([400.0, 400.0, 400.0], $r['monthly']['sga_expense']);
        $this->assertSame([1200.0, 0.0, 0.0], $r['monthly']['sga_cash']);
        $this->assertSame(1000.0, $r['summary']['cash_by_category']['cost_of_service']);
        $this->assertSame(3, $r['summary']['months']);
    }

    // ── the page's warnings ──

    public function test_warnings_say_what_is_missing(): void
    {
        $inv = $this->inventory();
        $r = SoftCostService::computeFrom($inv, [], [
            $this->plan(['amount' => 0]),
            $this->plan(['amount_type' => 'pct_sales', 'amount' => 3]),
            $this->plan(['amount_type' => 'pct_construction', 'amount' => 3]),
            $this->plan(['amount_type' => 'pct_collection', 'amount' => 3]),
            $this->plan(['amount_type' => 'pct_land', 'amount' => 3]),
            $this->plan(['compound_land_id' => 99]),
            $this->plan(['payment_mode' => 'custom', 'payment_rows' => [['percent' => 60, 'days' => 0]]]),
            $this->plan(['start_month' => 59, 'duration_months' => 5]),
        ], 60);

        $this->assertSame(['no_amount'], $r['warnings'][0]);
        $this->assertSame(['no_sales'], $r['warnings'][1]);
        $this->assertSame(['no_construction'], $r['warnings'][2]);
        $this->assertSame(['no_collection'], $r['warnings'][3]);
        $this->assertSame(['no_land'], $r['warnings'][4]);
        $this->assertSame(['no_scope'], $r['warnings'][5]);
        $this->assertSame(['payment_total'], $r['warnings'][6]);
        $this->assertSame(['beyond_study'], $r['warnings'][7]);
    }

    public function test_a_percentage_with_nothing_in_its_months_says_so(): void
    {
        $r = $this->compute([$this->plan(['category' => 'sales_expenses', 'amount_type' => 'pct_sales', 'amount' => 2, 'start_month' => 10, 'duration_months' => 2, 'payment_mode' => 'monthly'])]);

        $this->assertSame(['nothing_in_window'], $r['warnings'][0]);
        $this->assertSame(0.0, $r['summary']['sga_total']);
    }

    // ── nothing breaks ──

    public function test_no_plans_and_an_empty_study_give_zeros_and_never_fail(): void
    {
        $none = $this->compute([]);
        $empty = SoftCostService::computeFrom([], [], [$this->plan()], 60);

        $this->assertSame(0.0, $none['summary']['service_total']);
        $this->assertSame(2500.0, $none['summary']['construction']);
        $this->assertSame([], $none['plans']);
        $this->assertSame(0.0, $empty['summary']['service_total']);
        $this->assertSame(['no_scope'], $empty['warnings'][0]);
    }
}
