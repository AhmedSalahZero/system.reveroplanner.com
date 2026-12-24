<?php

// ══════════════════════════════════════════════════════════════════
//  ProjectSetupExpenseController — Governmental & Setup Expenses, on
//  their own page (a step after Service & Common Areas).
//
//  One list per study. In a study with phases every expense carries its
//  OWN split between the phases (phase_shares, adding up to exactly 100%):
//  "Building permit" 60% / 40%, "Design fee" 100% on Phase 1, and so on.
//  A new expense starts at the phases' land share. A study without
//  phases just has one simple list.
//
//  Saving replaces the whole list (expenses have no identity elsewhere).
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Services\InstallmentCollectionPlanScheduler;
use App\Services\SalesPlanEngine;
use App\Models\Project;
use App\Services\PaymentModeSchedule;
use App\Support\CompanyRules;
use App\Support\OpenedVersion;
use App\Support\StudyFlow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProjectSetupExpenseController extends Controller
{
    public function edit(Request $request, Project $project): Response
    {
        $this->authorizeSameCompany($request, $project);

        $isCompound = $project->setup_type === 'compound';
        $phases = $isCompound ? $project->compoundLands()->get() : collect();
        $defaults = $this->defaultShares($project, $phases);

        return Inertia::render('Projects/SetupExpenses/Edit', [
            'project' => [
                'id' => $project->id, 'name' => $project->name, 'currency' => $project->currency,
                'start_month' => $project->start_month?->format('Y-m'), 'setup_type' => $project->setup_type,
                'land_mode' => $project->land_mode,
            ],
            'phases' => $phases->map(fn ($p) => [
                'id'        => $p->id,
                'name'      => $p->name,
                'land_cost' => (float) $p->total_land_cost,
                'share'     => $defaults[$p->id],   // where a new expense starts
            ])->values(),
            'landCost' => $this->wholeLandCost($project, $phases),
            'version' => OpenedVersion::of($saved = $project->setupExpenses()->get()),
            'expenses' => $saved->map(fn ($e) => [
                'name'                           => $e->name,
                'governmental_expense_type_id'   => $e->governmental_expense_type_id,
                'month_offset'                   => $e->month_offset,
                'basis_percent'                  => $e->basis_percent,
                'amount'                         => $e->amount,
                'payment_mode'                   => $e->payment_mode,
                'cash_month_offset'              => $e->cash_month_offset,
                'installment_plan_id'            => $e->installment_plan_id,
                'installment_start_month_offset' => $e->installment_start_month_offset,
                'customized_rows'                => $e->customized_rows ?? [],
                // one entry per CURRENT phase (a phase added later starts at 0%)
                'phase_shares'                   => $phases->map(fn ($p) => [
                    'id'    => $p->id,
                    'share' => (float) (($e->phase_shares ?? [])[(string) $p->id] ?? 0),
                ])->values(),
            ])->values(),
            'installmentPlans' => $request->activeCompany()->installmentCollectionPlans()->orderBy('name')->get()->map(fn ($p) => [
                'id' => $p->id, 'name' => $p->name,
                // the first month something is paid, counted from the start of the plan
                'first_month' => collect(SalesPlanEngine::normaliseEvents(InstallmentCollectionPlanScheduler::expandToWeightedPeriods($p)))
                    ->filter(fn ($e) => $e['pct'] > 0)->min('month') ?? 0,
            ]),
            'governmentalExpenseTypes' => $request->activeCompany()->governmentalExpenseTypes()
                ->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'sectionStatus' => $this->sectionStatus($project),
        ]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);

        $isCompound = $project->setup_type === 'compound';
        $phases = $isCompound ? $project->compoundLands()->get() : collect();
        $phaseIds = $phases->pluck('id')->map(fn ($i) => (int) $i)->sort()->values()->all();

        $data = $request->validate([
            'expenses'                                    => ['array', 'max:200'],
            'expenses.*.name'                             => ['required', 'string', 'max:255'],
            'expenses.*.governmental_expense_type_id'     => ['nullable', 'integer', CompanyRules::exists('governmental_expense_types')],
            'expenses.*.month_offset'                     => ['required', 'integer', 'min:0'],
            'expenses.*.basis_percent'                    => ['nullable', 'numeric', 'min:0', 'max:100'],
            'expenses.*.amount'                           => ['required', 'numeric', 'min:0'],
            'expenses.*.payment_mode'                     => ['required', Rule::in(['cash', 'installments', 'customized'])],
            'expenses.*.cash_month_offset'                => ['required_if:expenses.*.payment_mode,cash', 'nullable', 'integer', 'min:0'],
            'expenses.*.installment_plan_id'              => ['required_if:expenses.*.payment_mode,installments', 'nullable', 'integer', CompanyRules::exists('installment_collection_plans')],
            'expenses.*.installment_start_month_offset'   => ['required_if:expenses.*.payment_mode,installments', 'nullable', 'integer', 'min:0'],
            'expenses.*.customized_rows'                  => ['nullable', 'array'],
            'expenses.*.customized_rows.*.month_offset'   => ['required', 'integer', 'min:0'],
            'expenses.*.customized_rows.*.percent'        => ['nullable', 'numeric', 'min:0', 'max:100'],
            'expenses.*.customized_rows.*.amount'         => ['required', 'numeric', 'min:0'],
            'expenses.*.phase_shares'                     => ['nullable', 'array', 'max:50'],
            'expenses.*.phase_shares.*.id'                => ['required', 'integer'],
            'expenses.*.phase_shares.*.share'             => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        $rows = [];
        foreach ($data['expenses'] ?? [] as $i => $expense) {
            // customized payments must add up to the expense's amount
            if ($expense['payment_mode'] === 'customized'
                && ! PaymentModeSchedule::customizedMatches($expense['customized_rows'] ?? [], (float) $expense['amount'])) {
                throw ValidationException::withMessages(["expenses.{$i}.customized_rows" => __('projects.customized_total')]);
            }
            $shares = null;
            if ($phases->isNotEmpty()) {
                $given = [];
                foreach ($expense['phase_shares'] ?? [] as $row) {
                    $given[(int) $row['id']] = (float) $row['share'];
                }
                $keys = array_keys($given);
                sort($keys);
                if ($keys !== $phaseIds || round(array_sum($given), 2) !== 100.0) {
                    throw ValidationException::withMessages(["expenses.{$i}.phase_shares" => __('projects.setup_expense_shares_not_100')]);
                }
                $shares = [];
                foreach ($phases as $p) {
                    $shares[(string) $p->id] = $given[(int) $p->id];
                }
            }
            $expense['phase_shares'] = $shares;
            $expense['sort_order'] = $i;
            $rows[] = $expense;
        }

        // all or nothing: if the save fails halfway, the old rows stay
        DB::transaction(function () use ($request, $project, $rows, $isCompound, $phaseIds) {
            OpenedVersion::check($request->input('version'), $project, fn () => OpenedVersion::of($project->setupExpenses()->get()));
            // a phase deleted while this save waited has no share
            if ($isCompound && $project->compoundLands()->pluck('id')->map(fn ($i) => (int) $i)->sort()->values()->all() !== $phaseIds) {
                throw ValidationException::withMessages(['version' => __('projects.changed_since_opened')]);
            }
            $project->setupExpenses()->delete();
            foreach ($rows as $row) {
                $project->setupExpenses()->create($row);
            }
        });

        return redirect()->route('projects.price-cards.index', $project)
            ->with('success', __('projects.setup_expenses_saved'));
    }

    /** Where a new expense starts: the phases' land share, or an equal split (the first phase takes the rounding). */
    private function defaultShares(Project $project, $phases): array
    {
        $out = [];
        $n = $phases->count();
        if ($n === 0) {
            return $out;
        }
        $landShares = $phases->mapWithKeys(fn ($p) => [$p->id => (float) ($p->land_share_percent ?? 0)]);
        if ($project->land_mode === 'whole' && round($landShares->sum(), 2) === 100.0) {
            return $landShares->all();
        }
        $each = floor(10000 / $n) / 100;
        foreach ($phases->values() as $i => $p) {
            $out[$p->id] = $i === 0 ? round(100 - $each * ($n - 1), 2) : $each;
        }

        return $out;
    }

    private function wholeLandCost(Project $project, $phases): float
    {
        if ($project->setup_type !== 'compound' || $project->land_mode === 'whole') {
            return (float) ($project->land?->total_land_cost ?? 0);
        }

        return round((float) $phases->sum('total_land_cost'), 2);
    }

    private function sectionStatus(Project $project): array
    {
        return [
            'study_info'     => true,
            'land'           => $project->land()->exists() || $project->compoundLands()->exists(),
            'setup_expenses' => $project->setupExpenses()->exists(),
        ];
    }

    private function authorizeSameCompany(Request $request, Project $project): void
    {
        abort_unless($project->company_id === $request->activeCompany()->id, 404);
    }
}
