<?php

namespace Tests\Feature\Golden;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsGoldenStudy;
use Tests\Support\ReadsStatements;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  Golden study G9 — Quick Study: one page of inputs, the same engine behind it.
//
//  The small study: 10 flats of 100 m² at 10,000 = 10,000,000, sold evenly over 12 months and paid at once.
//  Land 1,000,000 in month 0. Built area 1,000 m² at 4,000 = 4,000,000 over 10 months. No tax, no loan.
//  Total cost 5,000,000 + the line being tested, profit 5,000,000 − that line.
// ══════════════════════════════════════════════════════════════════
class QuickStudyNumbersTest extends TestCase
{
    use BuildsGoldenStudy, ReadsStatements, RefreshDatabase;

    private int $cashPlan;

    private function newQuickStudy(): Project
    {
        $this->goldenAccount();
        $this->cashPlan = $this->saveInstallmentPlan(['signing_pct' => 100, 'signing_month' => 0, 'installment_rows' => []]);
        $this->submit('post', 'quick-studies.store', [], ['name' => 'Quick']);

        return Project::query()->latest('id')->first();
    }

    private function small(array $lines, array $over = []): array
    {
        $empty = ['area' => 0, 'price' => 0, 'unit_size' => 100, 'infl' => 0];

        return $over + [
            'name' => 'Quick', 'start' => '2026-01', 'years' => 1, 'sales_start' => 0, 'plot_area' => 1000, 'land_price' => 1000000, 'land' => ['mode' => 'cash'],
            'uses' => [
                'res' => ['area' => 1000, 'unit_size' => 100, 'price' => 10000, 'infl' => 0, 'auto_sales' => true, 'plan_id' => $this->cashPlan, 'cons' => [
                    'built' => 1000, 'eff' => 100, 'rate' => 4000, 'cont' => 0, 'infl' => 0, 'start' => 0, 'months' => 10, 'curve' => 'even',
                    'pay' => [['p' => 100, 'days' => 0]], 'ret' => 0, 'ret_months' => 0,
                ]],
                'com' => $empty, 'adm' => $empty, 'med' => $empty,
            ],
            'lines' => $lines, 'tax' => 0, 'currency' => 'EGP',
            'funding' => ['loan_pct' => 0, 'rate' => 0, 'term' => 12, 'cushion' => 0], 'valuation' => ['coe' => 20, 'cap_rate' => 9], 'target' => ['basis' => 'margin', 'pct' => 20],
        ];
    }

    private function calculate(Project $p, array $inputs): array
    {
        $this->submit('put', 'quick-studies.update', [$p], ['inputs' => $inputs]);

        return $this->shown($p);
    }

    private function shown(Project $p): array
    {
        return json_decode(json_encode($this->get(route('quick-studies.results', [$p, 'view' => 'monthly']))->assertOk()->viewData('page')['props']), true);
    }

    public function test_the_small_study_without_other_costs(): void
    {
        $k = $this->calculate($p = $this->newQuickStudy(), $this->small([]))['kpis'];

        $this->assertEqualsWithDelta(10000000, $k['revenue'], 0.05);
        $this->assertEqualsWithDelta(5000000, $k['total_cost'], 0.05);
        $this->assertEqualsWithDelta(5000000, $k['net_profit'], 0.1);
        $this->assertEqualsWithDelta(0.5, $k['net_margin'], 0.0001);
    }

    /** The ways to charge a line: what 12 months of it cost before VAT. */
    private const LINES = [
        'fixed' => [120000, 120000],            // one amount
        'land_pct' => [5, 50000],               // 5% of the land
        'per_built' => [100, 100000],           // 100 for each built m²
        'per_unit' => [1000, 10000],            // 1,000 for each of the 10 flats
        'build_pct' => [2, 80000],              // 2% of the building
        'sales_pct' => [3, 300000],             // 3% of the sales
        'monthly' => [10000, 120000],           // 10,000 a month
    ];

    public static function lines(): iterable
    {
        foreach (['setup', 'service', 'marketing', 'sales', 'general'] as $type) {
            foreach (array_keys(self::LINES) as $basis) {
                if ($type === 'setup' && in_array($basis, ['sales_pct', 'monthly'], true)) {
                    continue;       // the page has no such choice for permits
                }
                foreach ([0, 14] as $vat) {
                    yield "$type, $basis, VAT $vat%" => [$type, $basis, $vat];
                }
            }
        }
    }

    // Each line runs over the whole study (12 months).
    #[DataProvider('lines')]
    public function test_what_one_line_costs(string $type, string $basis, int $vat): void
    {
        [$value, $net] = self::LINES[$basis];
        $line = ['name' => 'Line', 'type' => $type, 'basis' => $basis, 'value' => $value, 'vat' => $vat, 'start' => 0, 'months' => $type === 'setup' ? 1 : 12];
        $shown = $this->calculate($this->newQuickStudy(), $this->small([$line]))['kpis']['total_cost'] - 5000000;
        $correct = $net * (1 + $vat / 100);

        $this->assertEqualsWithDelta($correct, $shown, 0.1);
    }

    // The template as it opens: 2,000 m² of flats at 65,000 and 400 m² of shops at 110,000 = 174,000,000 today, prices +10% a year,
    // sold evenly over months 6-47. Its lines "Marketing 3% of sales" and "Commission 2% of sales" are typed for month 0, before any sale: they follow the sales.
    public function test_the_marketing_and_commission_of_the_template(): void
    {
        // 17 flats of 117.65 m² and 7 shops of 57.14 m²: the size of one unit is kept to 2 decimals
        $today = 17 * 117.65 * 65000 + 7 * 57.14 * 110000;
        $sales = 0.0;
        foreach (range(6, 47) as $m) {
            // the page shares the 42 months into 28.6 / 28.6 / 28.6 / 14.2% a year
            $sales += $today * ($m < 42 ? 0.286 / 12 : 0.142 / 6) * 1.10 ** intdiv($m, 12);
        }
        $template = \App\Services\QuickStudyBuilder::defaults();
        $p = $this->newQuickStudy();
        foreach ($template['uses'] as &$use) {
            $use['plan_id'] = $this->cashPlan;
        }
        unset($use);
        $with = $this->calculate($p, ['start' => '2026-01'] + $template)['kpis'];
        $this->assertEqualsWithDelta($sales, $with['revenue'], 5);

        $names = ['Marketing (% of sales)', 'Sales commission'];
        $this->assertCount(2, array_intersect($names, array_column($template['lines'], 'name')));
        $template['lines'] = array_values(array_filter($template['lines'], fn ($l) => ! in_array($l['name'], $names, true)));
        // without a loan: its interest would change with the two lines and hide their amount
        $alone = ['start' => '2026-01', 'tax' => 0, 'funding' => ['loan_pct' => 0] + $template['funding']];
        $without = $this->calculate($p, $alone + $template)['kpis'];
        $with = $this->calculate($p, $alone + ['lines' => \App\Services\QuickStudyBuilder::defaults()['lines']] + $template)['kpis'];

        $this->assertEqualsWithDelta(0.05 * $sales, $with['total_cost'] - $without['total_cost'], 5);
    }

    /** What the running costs of the shown study take out of the bank, month by month. */
    private function paid(array $shown): array
    {
        return array_map('floatval', collect($shown['tables']['cash_flow']['rows'])->firstWhere('key', 'expenses')['values']);
    }

    // A campaign of 120,000 over 12 months is 10,000 a month, also when it runs 6 months past the end of the study.
    public function test_a_fixed_amount_is_spread_over_its_months(): void
    {
        $line = ['name' => 'Campaign', 'type' => 'marketing', 'basis' => 'fixed', 'value' => 120000, 'vat' => 0, 'start' => 0, 'months' => 12];
        $p = $this->newQuickStudy();
        $this->assertMonths(array_fill(0, 12, -10000), $this->paid($this->calculate($p, $this->small([$line]))), 'campaign');

        $late = $this->calculate($p, $this->small([['start' => 6] + $line]));
        $this->assertEqualsWithDelta(5120000, $late['kpis']['total_cost'], 0.05);
    }

    // The % lines follow what they are a part of, whatever start and months were typed before.
    public function test_a_percentage_line_follows_its_base(): void
    {
        $p = $this->newQuickStudy();
        $line = ['name' => 'Commission', 'type' => 'sales', 'basis' => 'sales_pct', 'value' => 3, 'vat' => 0, 'start' => 2, 'months' => 1];
        // sold over months 0-11, then the start of sales is moved to month 6: 10,000,000 over 6 months
        $this->assertMonths(array_fill(0, 12, -25000), $this->paid($this->calculate($p, $this->small([$line]))), 'commission');
        $this->assertMonths([0, 0, 0, 0, 0, 0, ...array_fill(0, 6, -50000)], $this->paid($this->calculate($p, $this->small([$line], ['sales_start' => 6]))), 'commission after the move');

        // 2% of a building of 4,000,000 that takes 10 months from month 6, four of them after the study
        $inputs = $this->small([['basis' => 'build_pct', 'value' => 2, 'type' => 'general'] + $line]);
        $inputs['uses']['res']['cons']['start'] = 6;
        $this->assertEqualsWithDelta(5080000, $this->calculate($p, $inputs)['kpis']['total_cost'], 0.05);
    }

    // A quick study calculated before the % lines were corrected still holds the old lines. The page and the Excel file say so,
    // and the price for a target waits for a new Calculate: it would be found on other numbers than the page shows.
    public function test_a_study_calculated_with_the_old_lines(): void
    {
        $p = $this->newQuickStudy();
        $inputs = $this->small([['name' => 'Commission', 'type' => 'sales', 'basis' => 'sales_pct', 'value' => 5, 'vat' => 0, 'start' => 0, 'months' => 1]]);
        $this->assertFalse($this->calculate($p, $inputs)['warnings']['recalculate']);
        $this->assertStringNotContainsString(__('reports.notes.outdated'), $this->excelText($p));

        \Illuminate\Support\Facades\DB::table('soft_cost_plans')->where('project_id', $p->id)->update(['duration_months' => 1]);     // as it was saved before
        $this->assertTrue($this->shown($p)['warnings']['recalculate']);
        $this->assertStringContainsString(__('reports.notes.outdated'), $this->excelText($p));
        $this->postJson(route('quick-studies.target', $p), ['basis' => 'margin', 'pct' => 20])->assertStatus(422)->assertJsonValidationErrors('inputs');

        $prices = $p->fresh()->quick_inputs;
        $this->post(route('quick-studies.apply-target', $p), ['shift' => 10])->assertSessionHasErrors('inputs');
        $this->assertEquals($prices, $p->fresh()->quick_inputs);

        // after Calculate: (R − 5% R − 5,000,000) ÷ R = 20% → R = 6,666,667
        $this->assertFalse($this->calculate($p, $inputs)['warnings']['recalculate']);
        $found = $this->postJson(route('quick-studies.target', $p), ['basis' => 'margin', 'pct' => 20])->assertOk()->json();
        $this->assertEqualsWithDelta(-33.33, $found['shift'], 0.02);
        $this->submit('post', 'quick-studies.apply-target', [$p], ['shift' => $found['shift']]);
        $this->assertEqualsWithDelta(0.20, $this->shown($p)['kpis']['net_margin'], 0.0005);
    }

    /** Every cell of the study's Excel file. */
    private function excelText(Project $p): string
    {
        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($file, $this->get(route('projects.reports.excel', [$p, 'view' => 'annual']))->assertOk()->streamedContent());
        $text = '';
        foreach (\PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getAllSheets() as $sheet) {
            foreach ($sheet->toArray() as $row) {
                $text .= implode(' ', $row) . "\n";
            }
        }
        unlink($file);

        return $text;
    }

    public function test_a_new_name_stays_after_calculate(): void
    {
        $p = $this->newQuickStudy();
        $this->calculate($p, $this->small([]));
        $this->submit('patch', 'quick-studies.rename', [$p], ['name' => 'Nile Tower']);

        $inputs = json_decode(json_encode($this->get(route('quick-studies.edit', $p))->viewData('page')['props']['inputs']), true);
        $this->assertSame('Nile Tower', $inputs['name']);
        $this->calculate($p, $inputs);
        $this->assertSame('Nile Tower', $p->fresh()->name);
    }

    // Renamed before the two names were kept together: the inputs still hold the old one. The page opens with the study's name.
    // Renaming writes the name only, so it cannot bring back inputs that a Calculate has just changed.
    public function test_the_name_of_the_study_wins_over_the_name_in_the_inputs(): void
    {
        $p = $this->newQuickStudy();
        $this->calculate($p, $this->small([]));
        Project::whereKey($p->id)->update(['name' => 'Nile Tower']);
        $inputs = json_decode(json_encode($this->get(route('quick-studies.edit', $p))->viewData('page')['props']['inputs']), true);
        $this->assertSame('Nile Tower', $inputs['name']);
        $this->submit('post', 'quick-studies.apply-target', [$p], ['shift' => 10]);
        $this->assertSame('Nile Tower', $p->fresh()->name);

        // the rename read the study, then Calculate saved a new land price, then the rename saves
        $calculated = false;
        Project::updating(function (Project $m) use ($p, &$calculated) {
            if (! $calculated && $m->isDirty('name')) {
                $calculated = true;
                $q = (array) $p->fresh()->quick_inputs;
                \Illuminate\Support\Facades\DB::table('projects')->where('id', $p->id)->update(['quick_inputs' => json_encode(['land_price' => 95000000] + $q)]);
            }
        });
        $this->submit('patch', 'quick-studies.rename', [$p], ['name' => 'Nile Plaza']);
        $this->assertTrue($calculated);
        $this->assertSame(['Nile Plaza', 95000000.0], [$p->fresh()->name, (float) $p->fresh()->quick_inputs['land_price']]);
    }

    public static function targets(): array
    {
        return [
            // (R − 5,000,000) ÷ R = 20% → R = 6,250,000
            'margin 20%, no tax' => ['margin', 20, 0, -37.5],
            // profit = 25% of the cost → the same price
            'mark-up 25%, no tax' => ['markup', 25, 0, -37.5],
            // (R − 5,000,000) × 80% ÷ R = 20% → R = 6,666,667
            'margin 20%, tax 20%' => ['margin', 20, 20, -33.33],
        ];
    }

    #[DataProvider('targets')]
    public function test_the_price_that_reaches_a_target(string $basis, float $percent, float $tax, float $shift): void
    {
        $p = $this->newQuickStudy();
        $this->calculate($p, $this->small([], ['tax' => $tax]));
        $found = $this->postJson(route('quick-studies.target', $p), ['basis' => $basis, 'pct' => $percent])->assertOk()->json();
        $this->assertEqualsWithDelta($shift, $found['shift'], 0.02);

        $this->submit('post', 'quick-studies.apply-target', [$p], ['shift' => $found['shift']]);
        $k = $this->shown($p)['kpis'];
        $this->assertEqualsWithDelta(0.20, $k['net_margin'], 0.0005);
        $this->assertEqualsWithDelta(10000000 * (1 + $shift / 100), $k['revenue'], 2000);
    }

    // With a loan the interest changes with the price, so only the result can be checked: the margin asked for is the margin shown.
    public function test_the_target_with_a_loan_and_tax(): void
    {
        $p = $this->newQuickStudy();
        $this->calculate($p, $this->small([], ['tax' => 22.5, 'funding' => ['loan_pct' => 60, 'rate' => 24, 'term' => 12, 'cushion' => 5]]));
        $found = $this->postJson(route('quick-studies.target', $p), ['basis' => 'margin', 'pct' => 15])->assertOk()->json();
        $this->submit('post', 'quick-studies.apply-target', [$p], ['shift' => $found['shift']]);

        $k = $this->shown($p);
        $this->assertGreaterThan(0, $k['funding']['loan']);
        $this->assertEqualsWithDelta(0.15, $k['kpis']['net_margin'], 0.0005);
    }
}
