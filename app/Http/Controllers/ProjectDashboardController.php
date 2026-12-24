<?php

// ══════════════════════════════════════════════════════════════════
//  ProjectDashboardController
//
//  The Dashboard of a Full Study: the headline numbers, the charts over time (Monthly / Quarterly / Annually,
//  calendar years) and the health checks, all read from the same statements as the Reports and the Excel file.
//  Nothing is calculated again here that a statement already has: it only picks, adds up over time and judges.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectFunding;
use App\Services\ReportBuilder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProjectDashboardController extends Controller
{
    public function show(Request $request, Project $project): Response
    {
        abort_unless($project->company_id === $request->activeCompany()->id && ! $project->is_quick, 404);

        $view = in_array($request->query('view'), ReportBuilder::VIEWS, true) ? $request->query('view') : 'annual';
        $lang = app()->getLocale() === 'ar' ? 'ar' : 'en';
        $fundingSaved = ProjectFunding::where('project_id', $project->id)->exists();
        $status = [
            'study_info'  => true,
            'land'        => $project->land()->exists() || $project->compoundLands()->exists(),
            'buildings'   => $project->buildings()->exists() || $project->compoundLands()->whereHas('buildings')->exists(),
            'price_cards' => $project->priceCards()->exists(),
            'sales_plan'  => $project->salesPlans()->exists(),
            'rent_plan'   => $project->rentPlans()->exists(),
            'funding'     => $fundingSaved,
        ];
        $ready = $status['sales_plan'] || $status['rent_plan'];

        $page = [
            'project' => [
                'id' => $project->id, 'name' => $project->name, 'currency' => $project->currency,
                'start_month' => $project->start_month?->format('Y-m'), 'duration_months' => (int) $project->duration_months,
                'setup_type' => $project->setup_type,
            ],
            'view' => $view, 'ready' => $ready, 'fundingSaved' => $fundingSaved, 'sectionStatus' => $status,
            'dashboard' => null,
        ];
        if ($ready) {
            @set_time_limit(180);
            $page['dashboard'] = self::payload(ProjectReportController::studyData($project, 'capitalise', true), $view, trans('reports', [], $lang), $fundingSaved);
        }

        return Inertia::render('Projects/Dashboard/Show', $page);
    }

    /**
     * Everything the page draws, from the study's statements.
     *
     * @return array{kpis: array, charts: array, sparks: array, checks: array, periods: array, verdict: string}
     */
    public static function payload(array $data, string $view, array $words, bool $fundingSaved = true): array
    {
        $sheets = array_column(ReportBuilder::sheets($data, $words, $view), null, 'key');
        $periods = array_values($sheets['cash_flow']['periods'] ?? []);
        $n = count($periods);

        $row = function (string $sheet, string $key, bool $abs = false) use ($sheets, $n): array {
            foreach ($sheets[$sheet]['rows'] ?? [] as $r) {
                if (($r['type'] ?? '') === 'row' && $r['key'] === $key) {
                    return array_map(fn ($v) => $abs ? abs((float) $v) : (float) $v, array_values($r['values']));
                }
            }

            return array_fill(0, $n, 0.0);
        };
        $running = function (array $v): array {
            $out = [];
            $sum = 0.0;
            foreach ($v as $x) {
                $sum += $x;
                $out[] = round($sum, 2);
            }

            return $out;
        };

        $r = $data['results']['kpis'] ?? [];
        $c = $data['cash_flow']['kpis'] ?? [];
        $v = $data['valuation']['kpis'] ?? [];
        $i = $data['income']['kpis'] ?? [];
        $b = $data['balance']['kpis'] ?? [];
        $f = $data['funding'] ?? [];

        $revenue = $row('results', 'revenue');
        $profit = $row('results', 'net_profit');
        $cost = array_map(fn ($x) => abs($x), $row('results', 'development_cost'));
        $collections = $row('cash_flow', 'collections');
        $netCash = $row('cash_flow', 'net_cash_flow');
        $closing = $row('cash_flow', 'closing_cash');
        $debt = $row('cash_flow', 'debt');
        $fcfe = $row('valuation', 'fcfe');

        $kpis = [
            'revenue' => $r['revenue'] ?? null, 'sales' => $r['sales'] ?? null, 'rent' => $r['rent'] ?? null, 'total_cost' => $r['total_cost'] ?? null, 'net_profit' => $r['net_profit'] ?? null, 'net_margin' => $r['net_margin'] ?? null,
            'profit_on_cost' => $r['profit_on_cost'] ?? null, 'gross_margin' => $r['gross_margin'] ?? null, 'finance_cost' => $r['finance_cost'] ?? null,
            'npv' => $v['npv'] ?? null, 'equity_irr' => $v['equity_irr'] ?? null, 'project_irr' => $c['project_irr'] ?? null, 'multiple' => $v['multiple'] ?? null,
            'discounted_payback' => $v['discounted_payback'] ?? null, 'equity_put_in' => $v['equity_put_in'] ?? null, 'equity_taken_out' => $v['equity_taken_out'] ?? null,
            'peak_need' => $c['peak_need'] ?? null, 'peak_month' => $c['peak_month'] ?? null, 'peak_debt' => $r['peak_debt'] ?? null, 'loan_to_cost' => $r['loan_to_cost'] ?? null,
            'closing_cash' => $c['closing_cash'] ?? null, 'debt_at_end' => $c['debt_at_end'] ?? null, 'min_cash' => $c['min_cash'] ?? null,
            'collected' => $c['cash_in'] ?? null, 'return_on_equity' => $r['return_on_equity'] ?? null, 'has_rent' => (bool) ($v['has_rent'] ?? false),
            'terminal_value' => $v['terminal_value'] ?? null, 'tax' => $i['tax'] ?? null, 'total_assets' => $b['total_assets'] ?? null ?? null,
            'equity' => $b['equity'] ?? null ?? null, 'equity_ratio' => $b['equity_ratio'] ?? null ?? null,
            'funding' => [
                'need' => $f['need'], 'equity' => $f['equity'], 'cushion' => $f['cushion'], 'loan' => $f['loan'],
                'equity_share' => $f['equity_share'] ?? null, 'loan_share' => $f['loan_share'] ?? null, 'interest_total' => $f['interest_total'] ?? null,
            ],
        ];

        $charts = [
            'sales' => ['bars' => ['collections' => $collections], 'lines' => ['sales' => $row('results', 'unit_sales')]],
            'cost' => ['bars' => [
                'land' => array_map(fn ($a, $z) => $a + $z, $row('results', 'land', true), $row('results', 'land_share', true)), 'setup' => $row('results', 'setup', true), 'construction' => $row('results', 'construction', true),
                'soft_cost' => $row('results', 'soft_cost', true),
                'expenses' => array_map(fn ($a, $z) => abs($a) + abs($z), $row('results', 'expenses'), $row('results', 'commission')),
                'finance' => $row('results', 'finance_cost', true),
            ], 'lines' => []],
            'cash' => ['bars' => ['net_cash_flow' => $netCash], 'lines' => ['closing_cash' => $closing, 'debt' => $debt]],
            'profit' => ['bars' => ['net_profit' => $profit], 'lines' => ['cumulative_profit' => $running($profit)]],
            'funding' => ['bars' => [
                'equity' => $row('cash_flow', 'equity_in'),
                'loan' => array_map(fn ($a, $z) => $a + $z, $row('cash_flow', 'loan_draw'), $row('cash_flow', 'land_loan_draw')),
            ], 'lines' => ['debt' => $debt]],
            'owners' => ['bars' => ['fcfe' => $fcfe], 'lines' => ['cumulative_pv' => $row('valuation', 'cumulative_pv')]],
        ];
        $sparks = ['revenue' => $revenue, 'sales' => $row('results', 'unit_sales'), 'rent' => $row('results', 'rent'), 'cost' => $cost, 'profit' => $running($profit), 'cash' => $closing, 'debt' => $debt, 'owners' => $running($fcfe), 'collections' => $collections];

        $checks = self::checks($data, $kpis, $fundingSaved);
        $levels = array_column($checks, 'level');
        $verdict = in_array('bad', $levels, true) ? 'bad' : (in_array('warn', $levels, true) ? 'warn' : 'good');

        return ['kpis' => $kpis, 'charts' => $charts, 'sparks' => $sparks, 'checks' => $checks, 'periods' => $periods, 'verdict' => $verdict];
    }

    /**
     * The health checks, in plain terms. Each one is a code and numbers: the page words them (and translates them).
     *
     * @return array<int, array{key: string, level: string, vars: array}>
     */
    public static function checks(array $data, array $k, bool $fundingSaved): array
    {
        $out = [];
        $add = function (string $key, string $level, array $vars = []) use (&$out) {
            $out[] = ['key' => $key, 'level' => $level, 'vars' => $vars];
        };

        $short = count((array) ($data['cash_flow']['kpis']['short_months'] ?? []));
        $short > 0 ? $add('cash_short', 'bad', ['n' => $short]) : $add('cash_ok', 'good');

        if (($k['net_profit'] ?? 0) < 0) {
            $add('profit_loss', 'bad', ['v' => $k['net_profit']]);
        } elseif (($k['net_margin'] ?? null) !== null && $k['net_margin'] < 0.10) {
            $add('margin_thin', 'warn', ['v' => round($k['net_margin'] * 100, 1)]);
        } else {
            $add('profit_ok', 'good', ['v' => $k['net_margin'] !== null ? round($k['net_margin'] * 100, 1) : null]);
        }

        ($k['npv'] ?? 0) < 0 ? $add('npv_negative', 'bad') : $add('npv_ok', 'good');

        if (($k['debt_at_end'] ?? 0) > 1) {
            $add('debt_left', 'warn', ['v' => $k['debt_at_end']]);
        } else {
            $add('debt_cleared', 'good');
        }

        $late = (float) ($data['valuation']['kpis']['late_collections'] ?? 0);
        if ($late > 1) {
            $add('late_collections', 'info', ['v' => $late]);
        }

        if (isset($data['balance'])) {
            $bad = count(array_filter(array_values($data['balance']['gap_by_month'] ?? []), fn ($g) => abs((float) $g) >= 1));
            $bad > 0 ? $add('balance_off', 'bad', ['n' => $bad]) : $add('balance_ok', 'good');
        }

        if (! $fundingSaved) {
            $add('funding_default', 'info');
        }

        return $out;
    }
}
