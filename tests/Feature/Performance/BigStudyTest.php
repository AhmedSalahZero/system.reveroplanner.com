<?php

namespace Tests\Feature\Performance;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsGoldenStudy;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  The largest study a developer is likely to enter: ten phases, ten years, sales, rent, a development loan and tax.
//  Limits per page: queries to the database, seconds of the processor (not of the clock, so a busy computer does not
//  matter) and memory. SHOW_COST=1 prints the cost of every page.
// ══════════════════════════════════════════════════════════════════
class BigStudyTest extends TestCase
{
    use BuildsGoldenStudy {
        submit as private send;
    }
    use RefreshDatabase;

    private int $queries = 0;

    /** @var array<string, array> the last form sent to each address */
    private array $forms = [];

    protected function submit(string $method, string $route, array $params, array $data): void
    {
        $this->forms[$route] = $data;
        $this->send($method, $route, $params, $data);
    }

    /** A compound of $phases phases over 10 years: each sells 200 flats over 3 years and rents 10 shops. */
    private function compound(int $phases): int
    {
        $id = $this->saveStudy(['name' => "Compound of $phases", 'setup_type' => 'compound', 'start_month' => '2026-01', 'duration_years' => 10, 'corporate_tax_rate' => 22.5, 'project_types' => ['residential', 'commercial']]);
        $plan = $this->saveInstallmentPlan(['signing_pct' => 10, 'signing_month' => 0, 'installment_rows' => [['pct' => 5, 'count' => 18, 'start_month' => 3, 'interval' => 'quarterly']]]);
        $lands = [];
        for ($i = 1; $i <= $phases; $i++) {
            $lands[$i] = $this->savePhase($id, "Phase $i", 20000);
            $this->savePhaseProperty($id, $lands[$i], [["Flat $i", 200, 120]]);
            $this->savePhaseProperty($id, $lands[$i], [["Shop $i", 10, 60]], 'commercial');
            $this->savePrice($id, "Flat $i", 120, 25000 + 500 * $i);
        }
        $this->submit('put', 'projects.land-cost.update', [$id], ['pay_cash' => true, 'pay_units' => false, 'pay_sales' => false, 'lands' => array_map(fn ($l) => [
            'key' => "phase-$l", 'total_land_cost' => 40000000, 'land_purchase_month_offset' => 0, 'payment_mode' => 'installments', 'installment_plan_id' => $plan, 'installment_start_month_offset' => 0], array_values($lands))]);
        $this->saveSetup($id, ['amount' => 9000000, 'phase_shares' => array_map(fn ($l) => ['id' => $l, 'share' => 100 / $phases], array_values($lands))]);
        $keys = [];
        for ($i = 1; $i <= $phases; $i++) {
            $keys[$i] = [$this->unitKey($id, "Flat $i"), $this->unitKey($id, "Shop $i")];
        }
        $sales = [];
        foreach ($lands as $i => $l) {
            $sales[$l] = [['name' => "Launch $i", 'sales_start_after' => 2 * $i, 'sales_period_months' => 36, 'spread' => 's_curve', 'installment_plan_id' => $plan, 'agent_percent' => 2, 'price_rise_percent' => 10,
                'unit_rows' => [['key' => $keys[$i][0], 'units_for_sale' => 200], ['key' => $keys[$i][1], 'units_for_sale' => 0]]]];
        }
        $this->savePhaseSales($id, $sales);
        foreach ($lands as $i => $l) {
            $this->saveRent($id, ['name' => "Shops $i", 'rent_duration_months' => 60, 'unit_rows' => [['key' => $keys[$i][1], 'units_for_rent' => 10, 'rent_per_unit' => 30000]]], $l);
        }
        $this->saveConstruction($id, ...array_map(fn ($l, $i) => ['compound_land_id' => $l, 'rate' => 260000000, 'start_month' => 2 * $i, 'duration_months' => 30, 'curve' => 's_curve'], array_values($lands), range(0, $phases - 1)));
        $this->saveSoftCosts($id, ...array_map(fn ($l) => ['category' => 'general_expense', 'compound_land_id' => $l, 'amount_type' => 'monthly', 'amount' => 400000, 'duration_months' => 60], array_values($lands)));
        $this->saveFunding($id, ['loan_percent' => 50, 'cushion_percent' => 5, 'loan_annual_rate' => 24, 'loan_term_months' => 48]);
        $this->saveValuation($id, 25, 9);

        return $id;
    }

    /** @return array{0: int, 1: float, 2: float} queries, seconds of the processor, extra MB */
    private function cost(callable $request): array
    {
        $cpu = fn () => ($u = getrusage())['ru_utime.tv_sec'] + $u['ru_stime.tv_sec'] + ($u['ru_utime.tv_usec'] + $u['ru_stime.tv_usec']) / 1e6;
        [$this->queries, $from, $memory] = [0, $cpu(), memory_get_usage()];
        memory_reset_peak_usage();
        $request();

        return [$this->queries, $cpu() - $from, (memory_get_peak_usage() - $memory) / 1048576];
    }

    public function test_a_compound_of_ten_phases_over_ten_years_opens_calculates_and_exports(): void
    {
        $this->goldenAccount();
        $id = $this->compound(10);
        DB::listen(function () { $this->queries++; });
        $study = fn (string $page) => fn () => $this->get("/projects/$id/$page")->assertOk();

        $all = ['studies' => fn () => $this->get('/projects')->assertOk()];
        foreach (['price-cards', 'land-cost', 'setup-expenses', 'sales-plan', 'sales-plan/edit', 'sales-plan/schedule', 'sales-plan/collections', 'rent-plan', 'rent-plan/edit',
            'rent-plan/schedule', 'construction', 'soft-costs', 'soft-costs/edit', 'funding', 'results-statement', 'income-statement', 'balance-sheet', 'cash-flow', 'valuation', 'dashboard', 'reports'] as $page) {
            $all[$page] = $study($page);
        }
        $all['Excel'] = $study('reports/excel');
        // today: at most 64 queries, 4 s and 9 MB
        $this->assertSame([], $this->tooMuch($all));
    }

    /** The numbers that are asked for again and again while a person types. Nothing is saved by them. */
    public function test_the_live_numbers_of_a_big_study_are_quick(): void
    {
        $this->goldenAccount();
        $id = $this->compound(10);
        DB::listen(function () { $this->queries++; });
        $sent = fn (string $route) => $this->forms["projects.$route.update"];
        $live = fn (string $page, array $data) => fn () => $this->postJson("/projects/$id/$page", $data)->assertOk();
        $all = [
            'live sales plan' => $live('sales-plan/preview', ['phase' => $sent('sales-plan')['phases'][0]]),
            'live rent plan' => $live('rent-plan/preview', ['phase' => $sent('rent-plan')['phases'][0]]),
            'live construction' => $live('construction/preview', $sent('construction')),
            'live soft costs' => $live('soft-costs/preview', $sent('soft-costs')),
            'live funding' => $live('funding/preview', $sent('funding')),
            'live valuation' => $live('valuation/preview', $sent('valuation')),
            'what if' => $live('results-statement/what-if', ['price_percent' => 10, 'cost_percent' => 5]),
        ];
        $this->assertSame([], $this->tooMuch($all));
    }

    /** Asking once gives the numbers that asking every time gives, also when what is typed is not what is saved. */
    public function test_the_live_numbers_are_the_same_without_the_memory(): void
    {
        $this->goldenAccount();
        $id = $this->compound(2);
        $sent = fn (string $route) => $this->forms["projects.$route.update"];
        $soft = $sent('soft-costs');
        $soft['plans'][0]['amount'] = 999000;
        $building = $sent('construction');
        $building['plans'][0]['rate'] = 300000000;
        $asked = [
            'sales-plan/preview' => ['phase' => array_replace_recursive($sent('sales-plan')['phases'][0], ['plans' => [['agent_percent' => 5]]])],
            'rent-plan/preview' => ['phase' => $sent('rent-plan')['phases'][0]],
            'construction/preview' => $building,
            'soft-costs/preview' => $soft,
            'funding/preview' => ['loan_percent' => 30] + $sent('funding'),
            'valuation/preview' => ['cap_rate' => 12] + $sent('valuation'),
            'results-statement/what-if' => ['price_percent' => 10, 'cost_percent' => 5],
        ];
        $answer = fn (string $page, array $data) => $this->postJson("/projects/$id/$page", $data)->assertOk()->json();
        $with = $without = [];
        foreach ($asked as $page => $data) {
            $with[$page] = $answer($page, $data);
        }
        $this->withoutMiddleware(\App\Http\Middleware\ReadDatabaseOnce::class);
        foreach ($asked as $page => $data) {
            $without[$page] = $answer($page, $data);
        }
        $this->assertSame($without, $with);
    }

    /** @return list<string> the requests over the limits */
    private function tooMuch(array $requests): array
    {
        $over = [];
        foreach ($requests as $name => $request) {
            [$queries, $seconds, $megabytes] = $this->cost($request);
            $line = sprintf('%s: %d queries, %.1f s, %.0f MB', $name, $queries, $seconds, $megabytes);
            if (getenv('SHOW_COST')) {
                fwrite(STDERR, "\n$line");
            }
            if ($queries > 80 || $seconds > 10 || $megabytes > 40) {
                $over[] = $line;
            }
        }

        return $over;
    }

    public function test_the_results_of_a_long_list_of_studies_are_not_calculated_for_the_list(): void
    {
        $this->goldenAccount();
        $first = $this->compound(1);
        $this->submit('post', 'projects.duplicate', [$first], []);
        DB::listen(function () { $this->queries++; });
        [$few] = $this->cost(fn () => $this->get('/projects')->assertOk());
        for ($i = 0; $i < 12; $i++) {
            $this->submit('post', 'projects.duplicate', [$first], []);
        }
        [$many, $seconds] = $this->cost(fn () => $this->get('/projects')->assertOk());
        $this->assertLessThanOrEqual($few, $many);
        $this->assertLessThan(2, $seconds);
    }
}
