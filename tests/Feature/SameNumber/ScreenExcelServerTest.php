<?php

namespace Tests\Feature\SameNumber;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsCrowdedStudy;
use Tests\Support\ReadsStatements;
use Tests\Support\ReadsWorkbooks;
use Tests\Support\ReportsKnownIssues;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  The same number everywhere, part 1: the Excel report against the numbers the server gives the screens.
//  Every cell of the five statements, monthly, quarterly and yearly, in English and Arabic, with both ways of
//  showing the interest. The periods are added up here again, month by month, not by the report's own code.
//  The numbers are then written to tests/Fixtures/same-number, where tests/js/sameNumber.test.js opens the real
//  screens with them and compares what is on the screen with the Excel cells.
// ══════════════════════════════════════════════════════════════════
class ScreenExcelServerTest extends TestCase
{
    use BuildsCrowdedStudy, ReadsStatements, ReadsWorkbooks, RefreshDatabase, ReportsKnownIssues;

    private const VIEWS = ['monthly', 'quarterly', 'annual'];

    /** @return array{0: string, 1: list<int>}[] label and months of each period, by the calendar */
    private function periods(int $months, string $view): array
    {
        $out = [];
        for ($m = 0; $m < $months; $m++) {
            $d = (new \DateTimeImmutable('2026-11-01'))->modify("+$m months");
            $label = match ($view) {
                'monthly' => $d->format('m/Y'),
                'quarterly' => 'Q' . ceil($d->format('n') / 3) . ' ' . $d->format('Y'),
                'annual' => $d->format('Y'),
            };
            $out[$label][] = $m;
        }

        return $out;
    }

    private function inPeriods(array $row, array $periods): array
    {
        return array_values(array_map(fn (array $months) => match ($row['how'] ?? 'sum') {
            'sum' => array_sum(array_map(fn ($m) => $row['values'][$m], $months)),
            'end' => $row['values'][end($months)],
            'start' => $row['values'][$months[0]],
        }, $periods));
    }

    /** A sheet cut into its headline numbers and its table. */
    private function parts(array $rows): array
    {
        $rows = array_slice($rows, 2);
        $head = array_key_first(array_filter($rows, fn ($r) => count(array_filter($r, fn ($c) => $c !== null && $c !== '')) > 2)) ?? count($rows);
        $filled = fn (array $list) => array_values(array_filter($list, fn ($r) => $r[0] !== null && $r[0] !== ''));

        return [
            'kpis' => array_map(fn ($r) => array_slice($r, 0, 2), $filled(array_slice($rows, 0, $head))),
            'periods' => array_values(array_filter(array_slice($rows[$head] ?? [], 1), fn ($c) => $c !== null)),
            'rows' => $filled(array_slice($rows, $head + 1)),
        ];
    }

    public function test_every_cell_of_the_report(): void
    {
        $id = $this->crowdedStudy();
        $pages = [];
        foreach (['capitalise', 'expense'] as $interest) {
            $pages[$interest] = [
                'cash_flow' => $this->cashFlow($id), 'results' => $this->results($id), 'income' => $this->income($id, $interest),
                'balance' => $this->balanceSheet($id, $interest), 'valuation' => $this->valuation($id),
            ];
        }
        $excel = [];
        $labels = [];
        $cells = 0;
        foreach (self::VIEWS as $view) {
            foreach (['capitalise', 'expense'] as $interest) {
                foreach (['en', 'ar'] as $lang) {
                    $file = $this->get(route('projects.reports.excel', [$id, 'view' => $view, 'lang' => $lang, 'interest' => $interest]))->assertOk()->streamedContent();
                    $words = trans('reports', [], $lang);
                    $book = $this->workbook($file);
                    $this->assertSame(array_values($words['sheet']), array_keys($book));

                    foreach ($pages[$interest] as $key => $statement) {
                        $where = "$key, $view, $interest, $lang";
                        $sheet = $this->parts($book[$words['sheet'][$key]]);
                        $periods = $this->periods(count($statement['rows'][0]['values']), $view);
                        $total = $key === 'balance' ? [] : [$words['general']['total']];
                        $this->assertSame([...array_map('strval', array_keys($periods)), ...$total], array_map('strval', $sheet['periods']), $where);

                        $expected = [];
                        $section = null;
                        foreach ($statement['rows'] as $row) {
                            if ($row['key'] === 'factor') {
                                continue;       // the discount factor is not shown
                            }
                            $values = $this->inPeriods($row, $periods);
                            if ($row['kind'] === 'line' && max(array_map('abs', $values)) < 0.005) {
                                continue;
                            }
                            if ($section !== $row['section']) {
                                $section = $row['section'];
                                $expected[] = [$words[$key]['sections'][$section], []];
                            }
                            $all = array_values($row['values']);
                            $sum = match ($row['how'] ?? 'sum') {
                                'sum' => array_sum($all), 'end' => end($all), 'start' => $all[0],
                            };
                            $expected[] = [$words[$key]['labels'][$row['key']], $total ? [...$values, $sum] : $values];
                        }
                        foreach ($expected as $i => [$label, $values]) {
                            $this->assertSame($label, $sheet['rows'][$i][0], "$where, row $i");
                            $found = array_slice($sheet['rows'][$i], 1, count($values));
                            foreach ($values as $c => $v) {
                                $this->assertIsNumeric($found[$c], "$where, $label");
                                $this->assertEqualsWithDelta($v, $found[$c], 0.0051, "$where, $label, column $c");
                                $cells++;
                            }
                        }
                        if ($key === 'balance') {
                            $check = $sheet['rows'][count($expected)];
                            $this->assertSame($words['general']['balance_check'], $check[0]);
                            $this->assertSame(['✓'], array_values(array_unique(array_slice($check, 1, count($periods)))));
                        }
                    }
                    foreach ($words['sheet'] as $key => $name) {
                        $sheet = $this->parts($book[$name]);
                        if ($lang === 'en') {
                            $excel[$key][$view][$interest] = $sheet;
                        } else {
                            $en = $excel[$key][$view][$interest];
                            $numbers = fn (array $rows) => array_map(fn ($r) => array_filter(array_slice($r, 1), 'is_numeric'), $rows);
                            $this->assertSame($numbers($en['rows']), $numbers($sheet['rows']), "$key, $view: the Arabic file has other numbers");
                            $this->assertSame($numbers($en['kpis']), $numbers($sheet['kpis']), "$key, $view: the Arabic file has other headline numbers");
                            $labels[$key][$view][$interest] = ['rows' => array_column($sheet['rows'], 0), 'kpis' => $sheet['kpis']];
                        }
                    }
                }
            }
        }
        $this->assertGreaterThan(15000, $cells);

        $props = fn (string $route, array $keys, array $q = []) => array_intersect_key(
            json_decode(json_encode($this->get(route($route, [$id] + $q))->assertOk()->viewData('page')['props']), true), array_flip($keys));
        $this->assertFixture('study', [
            'project' => ['id' => 1] + $props('projects.cash-flow.edit', ['project'])['project'],
            'statements' => $pages,
            'excel' => $excel,
            'arabic' => $labels,
            'funding' => $props('projects.funding.edit', ['settings', 'funding', 'saved']),
            'valuation' => $props('projects.valuation.edit', ['rates', 'saved', 'loanPercent']),
            'dashboard' => $props('projects.dashboard.show', ['view', 'ready', 'fundingSaved', 'dashboard']),
        ]);
    }

    private function props(string $route, array $params): array
    {
        return json_decode(json_encode($this->get(route($route, $params))->assertOk()->viewData('page')['props']), true);
    }

    private function excel(int $id, array $q = []): array
    {
        return $this->workbook($this->get(route('projects.reports.excel', [$id] + $q))->assertOk()->streamedContent());
    }

    /** The headline numbers and the charts of the Dashboard are the numbers of the statements, in each view. */
    public function test_the_dashboard(): void
    {
        $id = $this->crowdedStudy();
        [$cash, $results, $value] = [$this->cashFlow($id), $this->results($id), $this->valuation($id)];
        $sum = fn (array $s, string $key) => array_sum($this->row($s, $key));
        foreach (self::VIEWS as $view) {
            $d = $this->props('projects.dashboard.show', [$id, 'view' => $view])['dashboard'];
            $of = fn (array $s, string $key) => $this->inPeriods(collect($s['rows'])->firstWhere('key', $key), $this->periods($s['months'], $view));
            $this->assertSame(array_map('strval', array_keys($this->periods($cash['months'], $view))), $d['periods']);

            foreach ([
                ['sales', $sum($results, 'unit_sales')], ['rent', $sum($results, 'rent')], ['net_profit', $sum($results, 'net_profit')],
                ['collected', $sum($cash, 'cash_in')], ['npv', $sum($value, 'pv')], ['peak_debt', max($this->row($cash, 'debt'))],
                ['closing_cash', array_sum($this->row($cash, 'net_cash_flow'))], ['min_cash', min($this->row($cash, 'closing_cash'))],
                ['finance_cost', -$sum($results, 'finance_cost')], ['total_cost', $sum($results, 'revenue') - $sum($results, 'profit_before_tax')],
            ] as [$key, $expected]) {
                $this->assertEqualsWithDelta($expected, $d['kpis'][$key], 0.2, "$view, $key");
            }
            foreach ([
                [$d['charts']['sales']['bars']['collections'], $of($cash, 'collections')], [$d['sparks']['sales'], $of($results, 'unit_sales')],
                [$d['charts']['cash']['bars']['net_cash_flow'], $of($cash, 'net_cash_flow')], [$d['charts']['cash']['lines']['closing_cash'], $of($cash, 'closing_cash')],
                [$d['charts']['cash']['lines']['debt'], $of($cash, 'debt')], [$d['charts']['profit']['bars']['net_profit'], $of($results, 'net_profit')],
                [$d['charts']['owners']['bars']['fcfe'], $of($value, 'fcfe')], [$d['charts']['owners']['lines']['cumulative_pv'], $of($value, 'cumulative_pv')],
                [$d['charts']['cost']['bars']['construction'], array_map('abs', $of($results, 'construction'))],
            ] as $n => [$shown, $expected]) {
                $this->assertEqualsWithDelta($expected, $shown, 0.02, "$view, series $n");
            }
        }
    }

    public function test_the_sales_line_of_the_dashboard_adds_up_to_the_total_sales_card(): void
    {
        $d = $this->props('projects.dashboard.show', [$this->crowdedStudy()])['dashboard'];
        $this->assertGreaterThan(0, $d['kpis']['rent']);
        $this->assertEqualsWithDelta($d['kpis']['sales'], array_sum($d['charts']['sales']['lines']['sales']), 0.1);
    }

    // The bars are the instalments of the units. The chart writes their total (dashboardPage.test.js); the card beside it has rent and deposits too.
    public function test_the_collected_bars_of_the_dashboard_are_what_the_buyers_pay_for_the_units(): void
    {
        $id = $this->crowdedStudy();
        $d = $this->props('projects.dashboard.show', [$id])['dashboard'];
        $this->assertEqualsWithDelta(array_sum($this->row($this->cashFlow($id), 'collections')), array_sum($d['charts']['sales']['bars']['collections']), 0.1);
        $this->assertGreaterThan(array_sum($d['charts']['sales']['bars']['collections']) + 1, $d['kpis']['collected']);
    }

    public function test_the_cost_bars_of_the_dashboard_add_up_to_the_total_written_on_the_chart(): void
    {
        $d = $this->props('projects.dashboard.show', [$this->crowdedStudy()])['dashboard'];
        $bars = array_sum(array_map('array_sum', $d['charts']['cost']['bars']));
        $this->assertGreaterThan(0, $d['kpis']['finance_cost']);
        $this->assertEqualsWithDelta($d['kpis']['total_cost'], $bars, 0.1);
    }

    /** The study lasts 24 months and money moves until month 42. Every sheet with periods has to say it, as the screens do. */
    public function test_the_sheets_say_that_they_run_past_the_study(): void
    {
        $book = $this->excel($this->crowdedStudy());
        $note = trans('reports.general.extra_months', [], 'en');
        $with = array_filter($book, fn ($rows) => str_contains((string) $rows[1][0], $note));
        $this->assertArrayHasKey(trans('reports.sheet.balance', [], 'en'), $with);
        $this->assertCount(6, $with);
    }

    public function test_the_sales_and_rent_tables(): void
    {
        $id = $this->crowdedStudy();
        $saved = [];
        foreach (['sales-plan' => ['schedule', 'collections'], 'rent-plan' => ['schedule', 'collections']] as $plan => $reports) {
            foreach ($reports as $report) {
                $scopes = array_column($this->props("projects.$plan.$report", [$id])['table']['scopes'], 'value');
                $this->assertGreaterThan(3, count($scopes));
                foreach ($scopes as $scope) {
                    foreach (['monthly', 'yearly'] as $view) {
                        $table = $this->props("projects.$plan.$report", [$id, 'scope' => $scope, 'view' => $view])['table'];
                        $numbers = [];
                        foreach (['en', 'ar'] as $lang) {
                            $rows = array_values($this->workbook($this->get(route("projects.$plan.excel", [$id, 'report' => $report, 'scope' => $scope, 'view' => $view, 'lang' => $lang]))->assertOk()->streamedContent()))[0];
                            $numbers[$lang] = array_slice($rows, 4);
                            $this->assertCount(count($table['rows']) + 1, $numbers[$lang]);
                            foreach ([...array_column($table['rows'], 'values'), $table['total']] as $i => $values) {
                                foreach ($table['columns'] as $c => $column) {
                                    $this->assertEqualsWithDelta((float) $values[$column], (float) $numbers[$lang][$i][$c + 1], 0.001, "$plan, $report, $scope, $view, $column");
                                }
                            }
                            $this->assertSame(array_column($table['rows'], 'period'), array_map('strval', array_column(array_slice($numbers[$lang], 0, -1), 0)));
                        }
                        // the total is the sum of the rows, and the phases add up to the study
                        foreach ($table['columns'] as $column) {
                            if ($table['total'][$column] !== null) {
                                $this->assertEqualsWithDelta(array_sum(array_column(array_column($table['rows'], 'values'), $column)), $table['total'][$column], 0.02 * count($table['rows']) + 0.01);
                            }
                        }
                        if ($scope === 'all') {
                            $table['scopes'] = array_slice($table['scopes'], 0, 1);      // the others carry ids, which change from run to run
                            $saved["$plan.$report.$view"] = ['table' => $table, 'excel' => $numbers['en']];
                        }
                    }
                }
            }
        }
        // What the tables say is what the statements say. The maintenance part of the price (5% here) is money held for the owners'
        // association: the tables show it inside the price, in a column of its own, and the statements keep it out of the sales.
        $cash = $this->cashFlow($id);
        $sold = $saved['sales-plan.collections.yearly']['table']['total'];
        $this->assertEqualsWithDelta(0.05 * $sold['collected'], $sold['maintenance'], 0.5);
        $this->assertEqualsWithDelta(array_sum($this->row($cash, 'collections')), $sold['collected'] - $sold['maintenance'], 0.5);
        $this->assertEqualsWithDelta(array_sum($this->row($this->results($id), 'unit_sales')), $saved['sales-plan.schedule.yearly']['table']['total']['value'] - $sold['maintenance'], 0.5);
        $rent = $saved['rent-plan.collections.yearly']['table']['total'];
        $this->assertEqualsWithDelta(array_sum($this->row($cash, 'rent')), $rent['received'], 0.5);
        $this->assertEqualsWithDelta(array_sum($this->row($cash, 'deposits')), $sold['maintenance'] + $rent['deposit_in'] - $rent['deposit_out'], 0.5);
        $this->assertFixture('plan-tables', $saved);
    }

    public function test_the_quick_study(): void
    {
        $this->goldenAccount();
        $plan = $this->saveInstallmentPlan(['signing_pct' => 20, 'signing_month' => 0, 'installment_rows' => [['pct' => 10, 'count' => 8, 'start_month' => 3, 'interval' => 'quarterly']]]);
        $this->submit('post', 'quick-studies.store', [], ['name' => 'Quick']);
        $p = Project::query()->latest('id')->first();
        $cons = ['built' => 0, 'eff' => 80, 'rate' => 14500, 'cont' => 5, 'infl' => 6, 'start' => 1, 'months' => 14, 'curve' => 's_curve', 'pay' => [['p' => 20, 'days' => 0], ['p' => 80, 'days' => 30]], 'ret' => 5, 'ret_months' => 6];
        $use = fn (int $area, int $size, int $price) => ['area' => $area, 'unit_size' => $size, 'price' => $price, 'infl' => 4, 'auto_sales' => true, 'plan_id' => $plan, 'cons' => $cons];
        $this->submit('put', 'quick-studies.update', [$p], ['inputs' => [
            'name' => 'Quick', 'start' => '2026-08', 'years' => 2, 'sales_start' => 2, 'plot_area' => 2000, 'land_price' => 21000000, 'land' => ['mode' => 'cash'],
            'uses' => ['res' => $use(3150, 105, 42500), 'com' => $use(410, 58, 98000), 'adm' => ['area' => 0, 'price' => 0, 'unit_size' => 100, 'infl' => 0], 'med' => ['area' => 0, 'price' => 0, 'unit_size' => 100, 'infl' => 0]],
            'lines' => [['name' => 'Marketing', 'type' => 'marketing', 'basis' => 'sales_pct', 'value' => 3, 'vat' => 14, 'start' => 0, 'months' => 24], ['name' => 'Office', 'type' => 'general', 'basis' => 'monthly', 'value' => 85000, 'vat' => 0, 'start' => 0, 'months' => 24]],
            'tax' => 22.5, 'currency' => 'EGP', 'funding' => ['loan_pct' => 40, 'rate' => 24, 'term' => 12, 'cushion' => 5], 'valuation' => ['coe' => 25, 'cap_rate' => 9], 'target' => ['basis' => 'margin', 'pct' => 20],
        ]]);

        $saved = [];
        foreach (self::VIEWS as $view) {
            $props = $this->props('quick-studies.results', [$p, 'view' => $view]);
            $book = $this->excel($p->id, ['view' => $view]);
            $sheets = [];
            foreach ($props['tables'] as $key => $table) {
                $sheets[$key] = $this->parts($book[trans("reports.sheet.$key", [], 'en')]);
                $this->assertSame([...array_map('strval', $table['periods']), trans('reports.general.total', [], 'en')], array_map('strval', $sheets[$key]['periods']));
                foreach ($table['rows'] as $i => $row) {
                    $this->assertSame($row['label'], $sheets[$key]['rows'][$i][0]);
                    if ($row['type'] === 'row') {
                        $this->assertEqualsWithDelta([...$row['values'], $row['total']], array_slice($sheets[$key]['rows'][$i], 1, count($row['values']) + 1), 0.001);
                    }
                }
            }
            $total = fn (string $sheet, string $key) => collect($props['tables'][$sheet]['rows'])->where('type', 'row')->firstWhere('key', $key)['total'];
            $k = $props['kpis'];
            $this->assertEqualsWithDelta($total('results', 'net_profit'), $k['net_profit'], 0.1);
            $this->assertEqualsWithDelta($total('results', 'revenue'), $k['revenue'], 0.1);
            $this->assertEqualsWithDelta($total('results', 'revenue') - $total('results', 'profit_before_tax'), $k['total_cost'], 0.1);
            $this->assertEqualsWithDelta($total('valuation', 'pv'), $k['npv'], 0.1);
            $this->assertEqualsWithDelta($total('cash_flow', 'closing_cash'), $k['closing_cash'], 0.1);
            $saved[$view] = ['props' => array_diff_key(array_intersect_key($props, array_flip(['project', 'view', 'funding', 'kpis', 'warnings', 'tables', 'inputs'])), []), 'excel' => $sheets];
            $saved[$view]['props']['project']['id'] = 1;
            $saved[$view]['props']['inputs']['uses'] = [];
        }
        $this->assertFixture('quick-study', $saved);
    }
}
