<?php

namespace Tests\Feature\Golden;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Oracle\Months;
use Tests\Support\BuildsGoldenStudy;
use Tests\Support\ReadsStatements;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  Golden study G6 — the contractor's contract with everything in it.
//
//  1,000 m² built at 10,000 = 10,000,000. Contingency 5% → a contract of 10,500,000.
//  10 months of work from month 3 on a curve; prices rise 12% a year, counted from the start of the study.
//  Paid: 10% of the whole contract at the start; 60% of each month's work after 45 days (2 months), 30% after 90 days.
//  5% of those two is held back and paid 6 months after the last month of work.
// ══════════════════════════════════════════════════════════════════
class ConstructionStudyTest extends TestCase
{
    use BuildsGoldenStudy, ReadsStatements, RefreshDatabase;

    private function study(array $info = []): int
    {
        $this->goldenAccount();
        $id = $this->saveStudy($info + ['start_month' => '2026-01', 'duration_years' => 3, 'corporate_tax_rate' => 0]);
        $this->saveProperty($id, [['Flat', 10, 100]]);
        $this->savePrice($id, 'Flat', 100, 20000);

        return $id;
    }

    /** @return array<int, float> month => work of the contract described above */
    private function work(callable $shape): array
    {
        $weights = array_map(fn ($i) => $shape(($i + 0.5) / 10), range(0, 9));
        $work = [];
        foreach ($weights as $i => $w) {
            $work[3 + $i] = 10000000 * 1.05 * $w / array_sum($weights) * 1.12 ** ((3 + $i) / 12);
        }

        return $work;
    }

    private function saveContract(int $id, string $curve): void
    {
        $this->saveConstruction($id, [
            'cost_mode' => 'per_m2', 'rate' => 10000, 'contingency_percent' => 5, 'inflation_percent' => 12, 'start_month' => 3, 'duration_months' => 10,
            'curve' => $curve, 'down_percent' => 10, 'balance_rows' => [['percent' => 60, 'days' => 45], ['percent' => 30, 'days' => 90]],
            'retention_percent' => 5, 'retention_release_months' => 6,
        ]);
    }

    public static function curves(): array
    {
        return [
            'even' => ['even', fn ($t) => 1],
            's curve' => ['s_curve', fn ($t) => $t * (1 - $t)],
            'early' => ['front', fn ($t) => $t * (1 - $t) ** 2],
            'late' => ['back', fn ($t) => $t ** 2 * (1 - $t)],
        ];
    }

    #[DataProvider('curves')]
    public function test_the_work_and_the_payments(string $curve, callable $shape): void
    {
        $id = $this->study();
        $this->saveContract($id, $curve);
        $work = $this->work($shape);
        $total = array_sum($work);

        $paid = Months::make()->at(3, -0.10 * $total)->at(12 + 6, -0.05 * 0.90 * $total);
        foreach ($work as $m => $v) {
            $paid->at($m + 2, -0.60 * 0.95 * $v)->at($m + 3, -0.30 * 0.95 * $v);
        }
        $this->assertEqualsWithDelta(-$total, $paid->total(), 0.01);
        $this->assertMonths($paid->take(36), $this->row($this->cashFlow($id), 'construction'), 'paid to the contractor');
        $incurred = array_map(fn ($m) => -($work[$m] ?? 0.0), range(0, 35));
        $this->assertMonths($incurred, $this->row($this->results($id), 'construction'), 'work done');
        $this->assertBalances($this->balanceSheet($id), 0.1);
    }

    // The official example: 100 m³ at 200 = 20,000, cement is 40% of it, its index went from 162.1 to 179.4:
    // 20,000 × 40% × (179.4 − 162.1) ÷ 162.1 = 853.79
    public function test_the_official_price_change_example_reaches_the_cash_flow(): void
    {
        $id = $this->study();
        $series = $this->insertRow('statistica_series', ['company_id' => \App\Models\Project::find($id)->company_id, 'name' => 'Cement']);
        $this->insertRow('statistica_entries', ['series_id' => $series, 'entry_date' => '2026-03-10', 'value' => 179.4]);
        $this->submit('post', 'projects.price-factors.store', [$id], [
            'name' => 'Cement', 'unit' => 't', 'statistica_series_id' => $series, 'base_price' => 162.1, 'base_date' => '2026-01-01', 'tolerance_percent' => 0,
        ]);
        $factor = (int) \App\Models\PriceAdjustmentFactor::query()->max('id');
        // one month of work before the new price and one after it
        $plan = ['rate' => 20000, 'duration_months' => 1, 'down_percent' => 100, 'balance_rows' => [], 'adjust_prices' => true, 'adjust_weights' => [['factor_id' => $factor, 'weight' => 40]]];
        $this->saveConstruction($id, $plan + ['start_month' => 1], $plan + ['start_month' => 2]);

        $this->assertMonths([0, -20000, -20853.79], $this->row($this->cashFlow($id), 'construction'), 'construction');
    }

    // 10% of the building a month from month 3: 30% is there at the end of month 5, sales open 2 months later, in month 7.
    // The plan says delivery 2 months after the sale; the flats are delivered when the building ends (month 12).
    public function test_sales_open_when_a_part_is_built_and_delivery_waits_for_the_building(): void
    {
        $id = $this->study();
        $this->saveConstruction($id, ['rate' => 6000000, 'start_month' => 3, 'duration_months' => 10, 'curve' => 'even']);
        $plan = $this->saveInstallmentPlan(['signing_pct' => 40, 'signing_month' => 0, 'installment_rows' => [],
            'has_delivery' => true, 'delivery_pct' => 60, 'delivery_start_month' => 2, 'delivery_count' => 1, 'delivery_interval' => 'monthly']);
        $this->saveSales($id, ['launch_mode' => 'construction', 'launch_progress_percent' => 30, 'launch_wait_months' => 2, 'sales_period_months' => 2, 'installment_plan_id' => $plan]);

        // 10,000,000 sold in each of months 7 and 8
        $this->assertMonths(Months::make()->at(7, 4000000)->at(8, 4000000)->at(9, 6000000)->at(10, 6000000)->take(36), $this->row($this->cashFlow($id), 'collections'), 'collections');
        $this->assertMonths(Months::make()->at(12, 20000000)->take(36), $this->row($this->income($id), 'unit_sales'), 'revenue');
        $this->assertBalances($this->balanceSheet($id));
    }

    // Design 4% of the building (240,000 over months 0-5): half when it is due, half 45 days later.
    // Office 10,000 for 12 months, paid 3 months in advance. Marketing 3% of the sales signed in months 4-7.
    // A garden of 600,000 is planted in months 9-11, after the flats were delivered: all of it is cost of sales then.
    public function test_the_other_costs_and_a_service_that_ends_after_the_building(): void
    {
        $id = $this->study();
        $this->saveConstruction($id,
            ['rate' => 6000000, 'duration_months' => 6, 'down_percent' => 100, 'balance_rows' => []],
            ['kind' => 'service', 'service_name' => 'Garden', 'rate' => 600000, 'start_month' => 9, 'duration_months' => 3, 'down_percent' => 0, 'balance_rows' => [['percent' => 100, 'days' => 0]]],
        );
        $this->saveSales($id, ['sales_start_after' => 2, 'sales_period_months' => 4]);
        $this->saveSoftCosts($id,
            ['category' => 'cost_of_service', 'amount_type' => 'pct_construction', 'amount' => 4, 'duration_months' => 6, 'payment_mode' => 'custom', 'payment_rows' => [['percent' => 50, 'days' => 0], ['percent' => 50, 'days' => 45]]],
            ['category' => 'general_expense', 'amount_type' => 'monthly', 'amount' => 10000, 'duration_months' => 12, 'payment_mode' => 'quarterly_advance'],
            ['category' => 'marketing_expenses', 'amount_type' => 'pct_sales', 'amount' => 3, 'start_month' => 4, 'duration_months' => 4],
        );
        // 4% of 6,000,000 + 600,000 = 264,000
        $cf = $this->cashFlow($id);
        $is = $this->income($id);
        $this->assertMonths(Months::make()->each(0, 5, -22000)->each(2, 7, -22000)->take(36), $this->row($cf, 'soft_cost'), 'design');
        $office = Months::make()->at(0, -30000)->at(3, -30000)->at(6, -30000)->at(9, -30000);
        $this->assertMonths($office->each(4, 5, -150000)->take(36), $this->row($cf, 'expenses'), 'office and marketing');
        $this->assertMonths(Months::make()->each(0, 11, -10000)->each(4, 5, -150000)->take(36), $this->row($is, 'expenses'), 'expenses of the month they belong to');
        $this->assertMonths(Months::make()->at(5, -6264000)->each(9, 11, -200000)->take(36), $this->row($is, 'cost_of_sales'), 'cost of sales');
        $this->assertEqualsWithDelta(20000000 - 6864000 - 120000 - 300000, $is['kpis']['net_profit'], 0.05);
        $this->assertBalances($this->balanceSheet($id));
    }

    // Two phases with the same built area; phase A's flats are worth 3 times phase B's. The page offers
    // to share a common cost by "sales": 4,000,000 of roads → 3,000,000 on A and 1,000,000 on B.
    public function test_a_common_cost_shared_by_the_sales_of_the_phases(): void
    {
        $costOfA = function (string $base): float {
            $this->goldenAccount();
            $id = $this->saveStudy(['setup_type' => 'compound', 'start_month' => '2026-01', 'duration_years' => 1, 'corporate_tax_rate' => 0]);
            $phases = [];
            foreach (['A' => 30000, 'B' => 10000] as $name => $price) {
                $phases[$name] = $this->savePhase($id, $name, 1000);
                $this->savePhaseProperty($id, $phases[$name], [["Flat $name", 10, 100]]);
                $this->savePrice($id, "Flat $name", 100, $price);
            }
            // A is sold and delivered in month 1, B in month 3
            $this->savePhaseSales($id, [$phases['A'] => [['sales_start_after' => 1]], $phases['B'] => [['sales_start_after' => 3]]]);
            $this->saveConstruction($id, ['kind' => 'service', 'service_name' => 'Roads', 'scope' => 'project', 'allocation_base' => $base, 'manual_split' => [$phases['A'] => 75, $phases['B'] => 25],
                'rate' => 4000000, 'duration_months' => 1, 'down_percent' => 100, 'balance_rows' => []]);

            return -$this->row($this->income($id), 'cost_of_sales')[1];
        };

        $this->assertEqualsWithDelta(3000000, $costOfA('manual'), 0.01);     // the control: the same split typed by hand
        $this->assertEqualsWithDelta(3000000, $costOfA('sales'), 0.01);
    }

    // Phase A: land 4,000 m², built 1,000 m², 10 flats of 100 m² at 90,000 = 90,000,000.
    // Phase B: land 1,000 m², built 4,000 m², 20 flats of 150 m² at 10,000 = 30,000,000.
    public static function bases(): iterable
    {
        $shareOfA = ['bua' => 1 / 5, 'sellable' => 1 / 4, 'units' => 1 / 3, 'land' => 4 / 5, 'sales' => 3 / 4, 'manual' => 0.6, 'equal' => 1 / 2];
        foreach ($shareOfA as $base => $share) {
            yield "construction by $base" => ['construction', $base, $share];
            if ($base !== 'equal') {
                yield "soft cost by $base" => ['soft', $base, $share];
            }
        }
        // no Price Card at all: the built area is used, and the page says so
        yield 'construction by sales without prices' => ['construction', 'sales', 1 / 5, []];
        // only phase A has prices: B has no sales to carry a part
        yield 'construction by sales, A priced only' => ['construction', 'sales', 1.0, ['A' => 90000]];
    }

    #[DataProvider('bases')]
    public function test_every_way_to_share_a_common_cost(string $cost, string $base, float $share, array $prices = ['A' => 90000, 'B' => 10000]): void
    {
        $this->goldenAccount();
        $id = $this->saveStudy(['setup_type' => 'compound', 'start_month' => '2026-01', 'duration_years' => 1, 'corporate_tax_rate' => 0]);
        $phases = ['A' => $this->savePhase($id, 'A', 4000), 'B' => $this->savePhase($id, 'B', 1000)];
        $this->savePhaseProperty($id, $phases['A'], [['Flat A', 10, 100]]);
        $this->savePhaseProperty($id, $phases['B'], [['Flat B', 20, 150]], 'residential', ['plot_area_sqm' => 4000]);
        foreach ($prices as $name => $price) {
            $this->savePrice($id, "Flat $name", $name === 'A' ? 100 : 150, $price);
        }
        $split = ['scope' => 'project', 'allocation_base' => $base, 'manual_split' => [$phases['A'] => 60, $phases['B'] => 40]];
        $study = fn () => \App\Models\Project::findOrFail($id);
        if ($cost === 'construction') {
            $this->saveConstruction($id, $split + ['kind' => 'service', 'service_name' => 'Roads', 'rate' => 6000000, 'duration_months' => 1]);
            $r = \App\Services\ConstructionService::compute($study(), $study()->constructionPlans()->get()->map(fn ($p) => $p->toArray())->all());
            $this->assertSame($prices === [], in_array('base_fallback', $r['warnings'][0], true));
            // a phase without prices takes no part of the cost: the page names it
            $this->assertSame(array_keys($prices) === ['A'] ? ['B'] : [], $r['plans'][0]['unpriced'] ?? null);
        } else {
            $this->saveSoftCosts($id, $split + ['category' => 'cost_of_service', 'amount_type' => 'lump_sum', 'amount' => 6000000, 'duration_months' => 1]);
            $r = \App\Services\SoftCostService::compute($study(), $study()->softCostPlans()->get()->map(fn ($p) => $p->toArray())->all());
        }

        $this->assertEqualsWithDelta(6000000 * $share, collect($r['phases'])->firstWhere('id', $phases['A'])['total'], 0.02);
        $this->assertEqualsWithDelta(6000000, collect($r['phases'])->sum('total'), 0.02);
    }

    /** Two phases of 10 flats × 100 m² built on the same area. $cards: the Price Cards, $plans: the prices typed in the Sales Plan. */
    private function twins(array $cards, array $plans = []): array
    {
        $this->goldenAccount();
        $id = $this->saveStudy(['setup_type' => 'compound', 'start_month' => '2026-01', 'duration_years' => 1, 'corporate_tax_rate' => 0]);
        $phases = [];
        foreach (['A', 'B'] as $name) {
            $phases[$name] = $this->savePhase($id, $name, 1000);
            $this->savePhaseProperty($id, $phases[$name], [["Flat $name", 10, 100]]);
            if (isset($cards[$name])) {
                $this->savePrice($id, "Flat $name", 100, $cards[$name]);
            }
        }
        if ($plans !== []) {
            $rows = fn ($price) => ['pricing_mode' => 'area', 'use_rows' => [['category' => 'residential', 'price_per_sqm' => $price, 'sale_percent' => 100]]];
            $this->savePhaseSales($id, [$phases['A'] => [$rows($plans['A'])], $phases['B'] => [$rows($plans['B'])]]);
        }

        return [$id, $phases];
    }

    /** Phase A's part of 4,000,000 shared by sales, as roads and as a soft cost, with what the page is told. */
    private function partOfA(int $id, int $phaseA): array
    {
        $split = ['scope' => 'project', 'allocation_base' => 'sales', 'duration_months' => 1];
        $this->saveConstruction($id, $split + ['kind' => 'service', 'service_name' => 'Roads', 'rate' => 4000000, 'down_percent' => 100, 'balance_rows' => []]);
        $study = \App\Models\Project::findOrFail($id);
        $roads = \App\Services\ConstructionService::compute($study, $study->constructionPlans()->get()->map(fn ($p) => $p->toArray())->all());
        $study->constructionPlans()->delete();
        $this->saveSoftCosts($id, $split + ['category' => 'cost_of_service', 'amount_type' => 'lump_sum', 'amount' => 4000000]);
        $soft = \App\Services\SoftCostService::compute($study, $study->softCostPlans()->get()->map(fn ($p) => $p->toArray())->all());
        $part = fn (array $r) => ['a' => (float) collect($r['phases'])->firstWhere('id', $phaseA)['total'], 'codes' => $r['warnings'][0], 'unpriced' => $r['plans'][0]['unpriced'] ?? null];

        return ['roads' => $part($roads), 'soft' => $part($soft)];
    }

    // The Sales Plan sells A at 30,000 and B at 10,000: A carries 30 ÷ 40 of the cost, whatever the Price Cards say.
    public function test_the_prices_typed_in_the_sales_plan_share_the_cost(): void
    {
        foreach ([['A' => 10000, 'B' => 10000], []] as $cards) {
            [$id, $phases] = $this->twins($cards, ['A' => 30000, 'B' => 10000]);
            foreach ($this->partOfA($id, $phases['A']) as $what => $r) {
                $this->assertEqualsWithDelta(3000000, $r['a'], 0.02, $what);
                $this->assertSame([[], []], [$r['codes'], $r['unpriced']], $what);
            }
        }
    }

    // A sales plan without a typed price sells at the Price Card.
    public function test_a_sales_plan_without_prices_uses_the_price_cards(): void
    {
        [$id, $phases] = $this->twins(['A' => 30000, 'B' => 10000], ['A' => null, 'B' => null]);

        $this->assertEqualsWithDelta(3000000, $this->partOfA($id, $phases['A'])['roads']['a'], 0.02);
    }

    // The 10 flats of A: 4 sold at 20,000 and 6 at 30,000 = 26,000 on average. B at 14,000 → A carries 26 ÷ 40.
    public function test_two_sales_plans_with_two_prices_for_the_same_flats(): void
    {
        [$id, $phases] = $this->twins(['A' => 50000, 'B' => 14000]);
        $key = $this->unitKey($id, 'Flat A');
        $plan = fn ($name, $units, $price) => ['name' => $name, 'unit_rows' => [['key' => $key, 'units_for_sale' => $units, 'price_per_sqm' => $price]]];
        $this->savePhaseSales($id, [$phases['A'] => [$plan('First', 4, 20000), $plan('Second', 6, 30000)]]);

        foreach ($this->partOfA($id, $phases['A']) as $what => $r) {
            $this->assertEqualsWithDelta(2600000, $r['a'], 0.02, $what);
        }
    }

    // Phase B has flats at 30,000 and shops nobody priced: the shops take no part, and the page says where they are.
    public function test_some_units_of_a_phase_have_no_price(): void
    {
        $this->goldenAccount();
        $id = $this->saveStudy(['setup_type' => 'compound', 'start_month' => '2026-01', 'duration_years' => 1, 'corporate_tax_rate' => 0]);
        $a = $this->savePhase($id, 'A', 1000);
        $b = $this->savePhase($id, 'B', 1000);
        $this->savePhaseProperty($id, $a, [['Flat A', 10, 100]]);
        $this->savePhaseProperty($id, $b, [['Flat B', 5, 100], ['Loft B', 5, 100]]);
        $this->savePrice($id, 'Flat A', 100, 30000);
        $this->savePrice($id, 'Flat B', 100, 30000);

        foreach ($this->partOfA($id, $a) as $what => $r) {
            $this->assertEqualsWithDelta(4000000 * 2 / 3, $r['a'], 0.02, $what);
            $this->assertSame([['unpriced'], ['B']], [$r['codes'], $r['unpriced']], $what);
        }
    }

    // The landowner takes 5 of A's 10 flats. They are built like the others, so they carry their part of the roads (2,000,000 each
    // phase) and of the building: 5 of 10 flats of 2,000,000 = 1,000,000 is what the land costs.
    public function test_the_landowners_flats_carry_their_part_of_a_cost_shared_by_sales(): void
    {
        [$id, $phases] = $this->twins(['A' => 20000, 'B' => 20000]);
        $cash = ['total_land_cost' => 0, 'land_purchase_month_offset' => 0, 'payment_mode' => 'cash', 'cash_month_offset' => 0];
        $tower = (int) \App\Models\CompoundBuilding::query()->where('compound_land_id', $phases['A'])->value('id');
        $this->submit('put', 'projects.land-cost.update', [$id], ['pay_cash' => true, 'pay_units' => true, 'pay_sales' => false,
            'lands' => [['key' => "phase-{$phases['A']}"] + $cash, ['key' => "phase-{$phases['B']}"] + $cash],
            'swaps' => [['building_id' => $tower, 'unit_name' => 'Flat A', 'floor_type_id' => $this->lists['floor'], 'project_type' => 'residential', 'saleable_area_sqm' => 100, 'units' => 5]]]);

        foreach (['service' => ['kind' => 'service', 'service_name' => 'Roads'], 'building' => []] as $what => $kind) {
            $this->saveConstruction($id, $kind + ['scope' => 'project', 'allocation_base' => 'sales', 'rate' => 4000000, 'duration_months' => 1]);
            $study = \App\Models\Project::findOrFail($id);
            $r = \App\Services\ConstructionService::compute($study, $study->constructionPlans()->get()->map(fn ($p) => $p->toArray())->all());
            $this->assertEqualsWithDelta(2000000, collect($r['phases'])->firstWhere('id', $phases['A'])['total'], 0.02, $what);
        }
        $this->assertEqualsWithDelta(1000000, \App\Services\StudyService::frozenCost(\App\Models\Project::findOrFail($id), $phases['A'])['cost'], 0.02);

        // The design of 4,000,000 is for every flat too. The commission, 2% of 5 + 10 flats of 2,000,000 = 600,000, is paid on the flats that are sold.
        $this->savePhaseSales($id, [$phases['A'] => [['sales_period_months' => 1]], $phases['B'] => [['sales_period_months' => 1]]]);
        foreach ([[['category' => 'cost_of_service', 'amount_type' => 'lump_sum', 'amount' => 4000000], 2000000], [['category' => 'sales_expenses', 'amount_type' => 'pct_sales', 'amount' => 2], 200000]] as [$cost, $partOfA]) {
            $this->saveSoftCosts($id, $cost + ['scope' => 'project', 'allocation_base' => 'sales', 'duration_months' => 1]);
            $study = \App\Models\Project::findOrFail($id);
            $r = \App\Services\SoftCostService::compute($study, $study->softCostPlans()->get()->map(fn ($p) => $p->toArray())->all());
            $part = array_sum(array_column(array_filter($r['plans'][0]['slices'], fn ($x) => (int) $x['phase'] === $phases['A']), 'amount'));
            $this->assertEqualsWithDelta($partOfA, $part, 0.02, $cost['category']);
        }
    }

    // One contract of 30,000,000 over 24 months builds the towers and a mall kept for rent. The mall has no selling price, so it takes
    // no part of a cost shared by sales, but it is still built in those 24 months: its rent starts when they end, in month 23.
    public function test_a_mall_without_a_price_is_not_rented_before_it_is_built(): void
    {
        foreach (['bua', 'sales'] as $base) {
            foreach ([false, true] as $own) {      // with a small contract of the mall only, 6 months
                $this->goldenAccount();
                $id = $this->saveStudy(['setup_type' => 'compound', 'start_month' => '2026-01', 'duration_years' => 4, 'corporate_tax_rate' => 0]);
                $towers = $this->savePhase($id, 'Towers', 1000);
                $mall = $this->savePhase($id, 'Mall', 1000);
                $this->savePhaseProperty($id, $towers, [['Flat', 30, 100]]);
                $this->savePhaseProperty($id, $mall, [['Shop', 10, 100]]);
                $this->savePrice($id, 'Flat', 100, 20000);
                $shop = $this->unitKey($id, 'Shop');
                $this->savePhaseSales($id, [$towers => [[]], $mall => [['unit_rows' => [['key' => $shop, 'units_for_sale' => 0]]]]]);
                $this->saveRent($id, ['rent_start_after' => 0, 'rent_duration_months' => 24, 'unit_rows' => [['key' => $shop, 'units_for_rent' => 10, 'rent_per_unit' => 50000]]], $mall);
                $this->saveConstruction($id, ['rate' => 30000000, 'duration_months' => 24, 'scope' => 'project', 'allocation_base' => $base],
                    ...($own ? [['rate' => 1000000, 'duration_months' => 6, 'compound_land_id' => $mall]] : []));
                $rent = array_values(\App\Services\RentPlanService::computePhase(\App\Models\Project::findOrFail($id), $mall))[0];
                $this->assertSame(23, $rent['rent_start'], $base . ($own ? ' and its own contract' : ''));
            }
        }
    }

    // 5% of the rent is an expense of the rented phase only. It is not shared by sales, so nothing is said about prices.
    public function test_an_expense_of_the_rent_says_nothing_about_selling_prices(): void
    {
        [$id, $phases] = $this->twins(['A' => 20000]);
        $key = $this->unitKey($id, 'Flat B');
        $this->savePhaseSales($id, [$phases['B'] => [['unit_rows' => [['key' => $key, 'units_for_sale' => 0]]]]]);
        $this->saveRent($id, ['rent_duration_months' => 12, 'unit_rows' => [['key' => $key, 'units_for_rent' => 10, 'rent_per_unit' => 10000]]], $phases['B']);
        foreach (['rented' => [], 'both' => ['B']] as $applies => $named) {
            $this->saveSoftCosts($id, ['category' => 'general_expense', 'amount_type' => 'pct_sales', 'amount' => 5, 'duration_months' => 12, 'scope' => 'project', 'allocation_base' => 'sales', 'applies_to' => $applies]);
            $study = \App\Models\Project::findOrFail($id);
            $r = \App\Services\SoftCostService::compute($study, $study->softCostPlans()->get()->map(fn ($p) => $p->toArray())->all());
            $this->assertSame([$named, $named !== []], [$r['plans'][0]['unpriced'], in_array('unpriced', $r['warnings'][0], true)], $applies);
        }
    }

    // One flat of B is sold at 60,000 and nine by a second plan nobody priced yet. The shares stay (B: 60 ÷ 80), and the page names B.
    public function test_a_second_sales_plan_without_a_price_is_named(): void
    {
        foreach ([null => ['B'], 60000 => []] as $price => $named) {
            [$id, $phases] = $this->twins(['A' => 20000]);
            $key = $this->unitKey($id, 'Flat B');
            $plan = fn ($name, $units, $price) => ['name' => $name, 'unit_rows' => [['key' => $key, 'units_for_sale' => $units, 'price_per_sqm' => $price ?: null]]];
            $this->savePhaseSales($id, [$phases['B'] => [$plan('First', 1, 60000), $plan('Second', 9, $price)]]);

            foreach ($this->partOfA($id, $phases['A']) as $what => $r) {
                $this->assertEqualsWithDelta(1000000, $r['a'], 0.02, $what);
                $this->assertSame([$named === [] ? [] : ['unpriced'], $named], [$r['codes'], $r['unpriced']], $what);
            }
        }
    }
}
