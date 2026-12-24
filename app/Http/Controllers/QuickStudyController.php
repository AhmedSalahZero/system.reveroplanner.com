<?php

// ══════════════════════════════════════════════════════════════════
//  QuickStudyController
//
//  Quick Study: a plot of land studied in minutes. The page has a few inputs (land, uses with their sales plans,
//  construction, fees and expenses, funding, tax and cost of equity). "Calculate" builds a small hidden full study
//  from them (QuickStudyBuilder) and the results come from the same calculations as the Full Study:
//  Funding, Project Cash Flow, Project Results and the Valuation (FCFE at the cost of equity).
//  The hidden study is flagged is_quick, so it never shows in the Full Study list.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\QuickStudyBuilder;
use App\Services\QuickStudyTarget;
use Illuminate\Http\JsonResponse;
use App\Services\ReportBuilder;
use App\Support\OpenedVersion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class QuickStudyController extends Controller
{
    public function index(Request $request): Response
    {
        $studies = $request->activeCompany()->projects()->where('is_quick', true)->orderByDesc('updated_at')->get()
            ->map(function (Project $p) {
                $q = QuickStudyBuilder::normalize((array) $p->quick_inputs);

                return [
                    'id' => $p->id, 'name' => $p->name, 'start_month' => $p->start_month?->format('Y-m'), 'years' => $q['years'],
                    'saleable_area' => round(QuickStudyBuilder::saleableTotal($q), 0), 'updated' => $p->updated_at?->format('Y-m-d'),
                ];
            })->values();

        return Inertia::render('QuickStudies/Index', ['studies' => $studies]);
    }

    public function store(Request $request): RedirectResponse
    {
        $name = trim((string) $request->input('name', '')) ?: __('quick.default_name', ['date' => now()->format('Y-m-d')]);
        $currency = QuickStudyBuilder::currency($request->activeCompany()->currency);

        // all or nothing: a failure on the way leaves no empty study behind
        $project = DB::transaction(function () use ($request, $name, $currency) {
            $project = Project::create([
                'company_id' => $request->activeCompany()->id, 'created_by' => $request->user()->id,
                'name' => mb_substr($name, 0, 120), 'currency' => $currency, 'project_types' => ['residential'], 'setup_type' => 'single_building',
                'start_month' => now()->format('Y-m') . '-01', 'duration_months' => 48, 'corporate_tax_rate' => 22.5,
                'status' => 'draft', 'is_active' => false, 'is_quick' => true,
            ]);
            // a new study starts with the company's first installment plan on every use (the user changes it on the page)
            $defaults = ['currency' => $currency] + QuickStudyBuilder::defaults();
            $first = $request->activeCompany()->installmentCollectionPlans()->orderBy('name')->value('id');
            foreach ($defaults['uses'] as $k => $_) {
                $defaults['uses'][$k]['plan_id'] = $first;
            }
            $inputs = QuickStudyBuilder::build($project, ['name' => $project->name] + $defaults, false);
            $project->forceFill(['quick_inputs' => $inputs])->save();

            return $project;
        });

        return redirect()->route('quick-studies.edit', $project);
    }

    public function edit(Request $request, Project $project): Response
    {
        $this->own($request, $project);
        $q = QuickStudyBuilder::normalize(['name' => $project->name] + (array) $project->quick_inputs);

        return Inertia::render('QuickStudies/Edit', [
            'project' => ['id' => $project->id, 'name' => $project->name, 'currency' => $project->currency],
            'inputs' => $q,
            'version' => $this->version($project),
            'installmentPlans' => $request->activeCompany()->installmentCollectionPlans()->orderBy('name')->get()->map(fn ($p) => [
                'id' => $p->id, 'name' => $p->name, 'signing_pct' => (float) $p->signing_pct, 'reservation_pct' => (float) $p->reservation_pct,
                'installment_rows' => (array) ($p->installment_rows ?? []),
                'has_annual' => (bool) $p->has_annual, 'annual_pct' => (float) $p->annual_pct, 'annual_count' => (int) $p->annual_count,
                'has_delivery' => (bool) $p->has_delivery, 'delivery_pct' => (float) $p->delivery_pct,
                'has_maintenance' => (bool) $p->has_maintenance, 'maintenance_pct' => (float) $p->maintenance_pct,
            ])->values(),
            'derived' => $this->derived($q),
            'issues' => QuickStudyBuilder::issues($q),
        ]);
    }

    /** Save the inputs, rebuild the hidden study and go to the results. */
    public function update(Request $request, Project $project): RedirectResponse
    {
        $this->own($request, $project);
        $request->validate(['inputs' => ['required', 'array']]);

        DB::transaction(function () use ($request, $project) {
            OpenedVersion::hold($project);
            $project->refresh();
            OpenedVersion::check($request->input('version'), $project, fn () => $this->version($project));
            $inputs = (array) $request->input('inputs');
            // The name and the target price are also saved from other pages: what was not typed here stays as it is now.
            if ($request->filled('opened_name') && ($inputs['name'] ?? null) === $request->input('opened_name')) {
                $inputs['name'] = $project->name;
            }
            $inputs['target'] = $project->quick_inputs['target'] ?? $inputs['target'] ?? null;
            $q = QuickStudyBuilder::build($project, $inputs);
            $project->forceFill(['quick_inputs' => $q])->save();
        });

        return redirect()->route('quick-studies.results', $project)->with('success', __('quick.calculated'));
    }

    /** What was typed, without the name and the target price: these are also saved from other pages. */
    private function version(Project $project): string
    {
        return OpenedVersion::ofValues(Arr::except((array) $project->quick_inputs, ['name', 'target']));
    }

    /** What the page shows next to the inputs: the unit count, built-up area and so on (recomputed in the page as well; this is the saved study's). */
    private function derived(array $q): array
    {
        return [
            'saleable' => round(QuickStudyBuilder::saleableTotal($q), 2), 'built' => round(QuickStudyBuilder::builtArea($q), 2),
            'construction_cost' => round(QuickStudyBuilder::constructionCost($q), 2), 'units' => QuickStudyBuilder::unitsTotal($q),
            'sell_years' => QuickStudyBuilder::sellYears($q),
        ];
    }

    public function results(Request $request, Project $project): Response
    {
        $this->own($request, $project);
        $view = in_array($request->query('view'), ReportBuilder::VIEWS, true) ? $request->query('view') : 'annual';
        $lang = app()->getLocale() === 'ar' ? 'ar' : 'en';

        @set_time_limit(180);
        $data = ProjectReportController::studyData($project, 'capitalise', false);
        $sheets = collect(ReportBuilder::sheets($data, trans('reports', [], $lang), $view))->keyBy('key');
        $pick = fn (string $k) => ['periods' => $sheets[$k]['periods'], 'rows' => $sheets[$k]['rows'], 'kpis' => $sheets[$k]['kpis'] ?? []];
        $r = $data['results']['kpis'];
        $c = $data['cash_flow']['kpis'];
        $v = $data['valuation']['kpis'];
        $f = $data['funding'];

        return Inertia::render('QuickStudies/Results', [
            'project' => ['id' => $project->id, 'name' => $project->name, 'currency' => $project->currency, 'start_month' => $data['meta']['start']],
            'view' => $view,
            'funding' => [
                'need' => $f['need'], 'need_before_loan' => $f['need_before_loan'] ?? null, 'equity' => $f['equity'], 'cushion' => $f['cushion'], 'equity_total' => $f['equity_total'] ?? ($f['equity'] + $f['cushion']),
                'loan' => $f['loan'], 'equity_share' => $f['equity_share'] ?? null, 'loan_share' => $f['loan_share'] ?? null, 'interest_total' => $f['interest_total'] ?? null,
                'peak_month' => $f['peak_month'] ?? null, 'min_cash' => $f['min_cash'] ?? null,
            ],
            'kpis' => [
                'revenue' => $r['revenue'], 'sales' => $r['sales'], 'rent' => $r['rent'], 'total_cost' => $r['total_cost'], 'net_profit' => $r['net_profit'], 'net_margin' => $r['net_margin'], 'profit_on_cost' => $r['profit_on_cost'],
                'project_irr' => $c['project_irr'], 'peak_need' => $c['peak_need'], 'closing_cash' => $c['closing_cash'], 'debt_at_end' => $c['debt_at_end'],
                'npv' => $v['npv'], 'equity_irr' => $v['equity_irr'], 'discounted_payback' => $v['discounted_payback'], 'equity_put_in' => $v['equity_put_in'],
                'equity_taken_out' => $v['equity_taken_out'], 'multiple' => $v['multiple'], 'has_rent' => $v['has_rent'],
            ],
            'warnings' => [
                'recalculate' => QuickStudyBuilder::isOutdated($project),
                'short_months' => count($c['short_months'] ?? []), 'valuation' => array_values((array) ($data['valuation']['warnings'] ?? [])),
            ],
            'tables' => ['cash_flow' => $pick('cash_flow'), 'results' => $pick('results'), 'valuation' => $pick('valuation')],
            'inputs' => QuickStudyBuilder::normalize((array) $project->quick_inputs),
        ]);
    }

    /** By how much would every selling price have to change to reach the typed target? (only the target is saved) */
    public function target(Request $request, Project $project): JsonResponse
    {
        $this->own($request, $project);
        $v = $request->validate(['basis' => ['required', 'in:margin,markup'], 'pct' => ['required', 'numeric', 'min:0', 'max:90']]);

        $this->needsCurrent($project);

        @set_time_limit(300);
        $r = QuickStudyTarget::solve($project, $v['basis'], (float) $v['pct']);

        // Remember the target with the study. The calculation takes seconds, so only the target is written: $project still
        // holds the inputs from before it, and somebody may have saved others since.
        Project::whereKey($project->id)->update(['quick_inputs->target' => ['basis' => $v['basis'], 'pct' => (float) $v['pct']]]);

        // the version of the inputs that the answer was worked out on, for applyTarget()
        return response()->json($r + ['version' => $this->version($project), 'basis' => $v['basis'], 'pct' => (float) $v['pct'], 'margin_target' => round($r['goal'] * 100, 2)]);
    }

    /** Change every selling price by the found %, and calculate again. */
    public function applyTarget(Request $request, Project $project): RedirectResponse
    {
        $this->own($request, $project);
        $v = $request->validate(['shift' => ['required', 'numeric', 'min:-90', 'max:400']]);
        DB::transaction(function () use ($request, $project, $v) {
            // an answer fits the prices it was worked out on: applied a second time it would raise them twice
            OpenedVersion::hold($project);
            $project->refresh();
            OpenedVersion::check($request->input('version'), $project, fn () => $this->version($project));
            $this->needsCurrent($project);

            $q = QuickStudyBuilder::normalize(['name' => $project->name] + (array) $project->quick_inputs);
            foreach (array_keys(QuickStudyBuilder::USES) as $k) {
                $q['uses'][$k]['price'] = round($q['uses'][$k]['price'] * (1 + (float) $v['shift'] / 100), 2);
            }
            $q = QuickStudyBuilder::build($project, $q);
            $project->forceFill(['quick_inputs' => $q])->save();
        });

        return redirect()->route('quick-studies.results', $project)->with('success', __('quick.prices_changed'));
    }

    public function destroy(Request $request, Project $project): RedirectResponse
    {
        $this->own($request, $project);
        DB::transaction(fn () => $project->delete());

        return redirect()->route('quick-studies.index')->with('success', __('quick.deleted'));
    }

    public function rename(Request $request, Project $project): RedirectResponse
    {
        $this->own($request, $project);
        $v = $request->validate(['name' => ['required', 'string', 'max:120']]);
        // the name only: the page reads it from here, and a Calculate at the same moment keeps its inputs
        $project->forceFill(['name' => trim($v['name'])])->save();

        return back();
    }

    /** A price found on old numbers would not reach the target after the next Calculate. */
    private function needsCurrent(Project $project): void
    {
        if (QuickStudyBuilder::isOutdated($project)) {
            throw ValidationException::withMessages(['inputs' => __('quick.calculate_first')]);
        }
    }

    private function own(Request $request, Project $project): void
    {
        abort_unless($project->company_id === $request->activeCompany()->id && $project->is_quick, 404);
    }
}
