<?php

// ══════════════════════════════════════════════════════════════════
//  ProjectRentPlanController
//
//  Rent Plan — the units that are NOT sold (not in the Sales Plan, not handed to the
//  landowner) are rented. Per phase (a study without phases has one):
//    • the rent of each unit type — per unit per month, or per m² per month
//      (how many of the remaining units are rented: blank = all that are left)
//    • when the rent starts: some months after the construction of the phase ends
//    • how fast the units are leased: a period and a spread (S-curve, even …)
//    • the lease: how the rent is collected (monthly / quarterly, in advance), the
//      lease term in years, the yearly rent increase and the insurance (months of rent)
//
//  The numbers come from RentPlanService (the same ones the Results will use);
//  preview() answers the page while the user types.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ShowsPlanTables;
use App\Models\Project;
use App\Models\RentPlan;
use App\Services\PlanTables;
use App\Services\ConstructionService;
use App\Services\RentPlanService;
use App\Services\SalesPlanInventory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectRentPlanController extends Controller
{
    use ShowsPlanTables;

    private const MAX_PLANS = 12;

    /** The list: every rent plan. */
    public function index(Request $request, Project $project): Response
    {
        $this->authorizeSameCompany($request, $project);

        return Inertia::render('Projects/RentPlan/Index', [
            'project' => $this->projectInfo($project),
            'phases' => SalesPlanInventory::phases($project),
            'plans' => array_map(fn ($p) => array_diff_key($p, ['months' => 1]), PlanTables::rentPlans($project)),
            'sectionStatus' => $this->sectionStatus($project),
        ]);
    }

    public function schedule(Request $request, Project $project): Response
    {
        return $this->tablePage($request, $project, 'schedule');
    }

    public function collections(Request $request, Project $project): Response
    {
        return $this->tablePage($request, $project, 'collections');
    }

    public function excel(Request $request, Project $project, string $report): StreamedResponse
    {
        $this->authorizeSameCompany($request, $project);

        return $this->planTableExcel($request, $project, 'rent', $report);
    }

    private function tablePage(Request $request, Project $project, string $report): Response
    {
        $this->authorizeSameCompany($request, $project);

        return Inertia::render('Projects/RentPlan/' . ucfirst($report), [
            'project' => $this->projectInfo($project),
            'table' => $this->planTable($request, $project, 'rent', $report),
            'sectionStatus' => $this->sectionStatus($project),
        ]);
    }

    private function projectInfo(Project $project): array
    {
        return [
            'id' => $project->id, 'name' => $project->name, 'currency' => $project->currency,
            'start_month' => $project->start_month?->format('Y-m'), 'duration_months' => (int) $project->duration_months,
            'setup_type' => $project->setup_type,
        ];
    }

    /** The form of one rent plan. ?phase= &plan= opens a saved one, ?phase= &new=1 starts another. */
    public function edit(Request $request, Project $project): Response
    {
        $this->authorizeSameCompany($request, $project);

        $all = $project->rentPlans()->get();
        $phases = SalesPlanInventory::phases($project);
        $wanted = $request->query('phase') !== null ? (int) $request->query('phase') : null;
        $ph = collect($phases)->first(fn ($p) => (int) $p['id'] === (int) $wanted) ?? $phases[0] ?? null;

        $entry = [];
        if ($ph !== null) {
            $saved = $all->filter(fn (RentPlan $p) => (int) $p->compound_land_id === (int) $ph['id'])->values();
            $model = $request->boolean('new') && $saved->count() < self::MAX_PLANS
                ? null
                : ($saved->firstWhere('id', (int) $request->query('plan')) ?? $saved->first());
            $inventory = RentPlanService::inventory($project, $ph['id']);
            $others = $saved->mapWithKeys(fn (RentPlan $p) => [$p->id => $p->toPlan()])->all();

            if ($model) {
                $plan = $model->toPlan();
                $name = $model->name ?: $this->freeName($all);
            } else {
                $plan = RentPlan::defaults();
                $name = $this->freeName($all);
                if ($saved->isNotEmpty()) {       // another plan already has units: this one starts with none
                    $plan['unit_rows'] = array_map(fn ($t) => ['key' => $t['key'], 'units_for_rent' => 0, 'rent_per_unit' => null, 'rent_per_sqm' => null], $inventory['unit_types']);
                }
            }

            $view = RentPlanService::viewFor($inventory, $others, $model?->id, $plan);
            $plan['rent_duration_months'] = RentPlanService::duration($project, $plan);   // the box shows what is counted
            $progress = ConstructionService::phaseProgress($project, $ph['id']);
            $entry[] = [
                'id'        => $ph['id'],
                'name'      => $ph['name'],
                'saved'     => $model !== null,
                'other_plans' => $saved->reject(fn (RentPlan $p) => $p->id === $model?->id)->map(fn (RentPlan $p) => $p->name)->values()->all(),
                'inventory' => $view,
                'plan'      => ['id' => $model?->id, 'name' => $name] + $plan,
                'summary'   => $this->slim(RentPlanService::computeFrom($project, $view, $plan, $progress)) + ['construction_linked' => $progress !== null],
            ];
        }

        return Inertia::render('Projects/RentPlan/Edit', [
            'project' => $this->projectInfo($project),
            'multiPhase' => count($phases) > 1,
            'phases' => $entry,
            'sectionStatus' => $this->sectionStatus($project),
        ]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);

        $request->validate(['phases' => ['required', 'array', 'min:1', 'max:50']] + $this->rules('phases.*.'));

        $valid = $this->phaseIds($project);
        $errors = [];
        $clean = [];

        foreach (array_values((array) $request->input('phases')) as $i => $row) {
            $phaseId = isset($row['phase_id']) && $row['phase_id'] !== '' ? (int) $row['phase_id'] : null;
            if (! in_array($phaseId, $valid, true)) {
                $errors["phases.$i.phase_id"] = __('projects.rent_plan_phase_missing');
                continue;
            }
            [$id, $saved] = $this->savedPlan($project, $phaseId, (array) $row['plan']);
            if ($id === null && $saved->count() >= self::MAX_PLANS) {
                $errors["phases.$i.plan.name"] = __('projects.rent_plan_limit');
                continue;
            }
            $inventory = RentPlanService::inventory($project, $phaseId);
            $plan = $this->cleaned((array) $row['plan'], $inventory, $project);
            if ($plan['rent_duration_months'] !== null && $plan['rent_duration_months'] < RentPlanService::minDuration($plan)) {
                $errors["phases.$i.plan.rent_duration_months"] = __('projects.rent_plan_duration_short', ['n' => RentPlanService::minDuration($plan)]);
            }
            $view = RentPlanService::viewFor($inventory, $saved->mapWithKeys(fn (RentPlan $p) => [$p->id => $p->toPlan()])->all(), $id, $plan);
            $errors += $this->unitErrors((array) $row['plan'], $view, "phases.$i.plan.");
            $clean[] = [$phaseId, $id, trim((string) ($row['plan']['name'] ?? '')), $plan];
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($project, $clean) {
            foreach ($clean as [$phaseId, $id, $name, $plan]) {
                if ($id !== null) {
                    $model = $project->rentPlans()->findOrFail($id);
                    $model->update($plan + ['name' => $name !== '' ? $name : $model->name]);
                    continue;
                }
                $all = $project->rentPlans()->get();
                $project->rentPlans()->create($plan + [
                    'compound_land_id' => $phaseId,
                    'name' => $name !== '' ? $name : $this->freeName($all),
                    'sort' => (int) $all->max('sort') + 1,
                ]);
            }
        });

        return redirect()->route('projects.rent-plan.index', $project)
            ->with('success', __('projects.rent_plan_saved'));
    }

    public function destroy(Request $request, Project $project, RentPlan $rentPlan): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);
        abort_unless($rentPlan->project_id === $project->id, 404);
        $rentPlan->delete();

        return redirect()->route('projects.rent-plan.index', $project)->with('success', __('projects.rent_plan_deleted'));
    }

    /**
     * The saved plan the form is editing (its id, or null for a new one) and every saved plan of the phase.
     * An id of another phase or study is refused.
     */
    private function savedPlan(Project $project, ?int $phaseId, array $row): array
    {
        $saved = $project->rentPlans()->where('compound_land_id', $phaseId)->get();
        $id = isset($row['id']) && $row['id'] !== '' ? (int) $row['id'] : null;
        abort_if($id !== null && ! $saved->contains('id', $id), 404);

        return [$id, $saved];
    }

    /** "Rent plan n" with the first number no plan of the study has yet. */
    private function freeName($plans): string
    {
        $used = $plans->pluck('name')->all();
        for ($n = 1; ; $n++) {
            if (! in_array("Rent plan $n", $used, true)) {
                return "Rent plan $n";
            }
        }
    }

    /** Live numbers for ONE phase while the user types (nothing is saved). */
    public function preview(Request $request, Project $project): JsonResponse
    {
        $this->authorizeSameCompany($request, $project);

        $request->validate(['phase' => ['required', 'array']] + $this->rules('phase.'));

        $row = (array) $request->input('phase');
        $phaseId = isset($row['phase_id']) && $row['phase_id'] !== '' ? (int) $row['phase_id'] : null;
        abort_unless(in_array($phaseId, $this->phaseIds($project), true), 404);

        [$id, $saved] = $this->savedPlan($project, $phaseId, (array) $row['plan']);
        $all = RentPlanService::inventory($project, $phaseId);
        $plan = $this->cleaned((array) $row['plan'], $all, $project);
        $inventory = RentPlanService::viewFor($all, $saved->mapWithKeys(fn (RentPlan $p) => [$p->id => $p->toPlan()])->all(), $id, $plan);
        $progress = ConstructionService::phaseProgress($project, $phaseId);

        return response()->json($this->slim(RentPlanService::computeFrom($project, $inventory, $plan, $progress)) + ['construction_linked' => $progress !== null]);
    }

    // ── Helpers ──────────────────────────────────────────────────

    /** @return array<int, int|null> */
    private function phaseIds(Project $project): array
    {
        return array_map(fn ($p) => $p['id'], SalesPlanInventory::phases($project));
    }

    private function rules(string $p): array
    {
        $q = $p . 'plan.';

        return [
            $p . 'phase_id'                  => ['nullable', 'integer'],
            $p . 'plan'                      => ['required', 'array'],
            $q . 'id'                        => ['nullable', 'integer'],
            $q . 'name'                      => ['nullable', 'string', 'max:120'],
            $q . 'rent_start_after'          => ['required', 'integer', 'min:0', 'max:600'],
            $q . 'leasing_period_months'     => ['required', 'integer', 'min:1', 'max:240'],
            $q . 'rent_duration_months'      => ['nullable', 'integer', 'min:1', 'max:' . RentPlanService::MAX_DURATION],
            $q . 'spread'                    => ['required', Rule::in(RentPlan::SPREADS)],
            $q . 'collection'                => ['required', Rule::in(RentPlan::COLLECTIONS)],
            $q . 'lease_years'               => ['required', 'integer', 'min:1', 'max:30'],
            $q . 'insurance_months'          => ['required', 'numeric', 'min:0', 'max:24'],
            $q . 'rent_increase_percent'     => ['required', 'numeric', 'min:0', 'max:100'],
            $q . 'unit_rows'                 => ['nullable', 'array', 'max:500'],
            $q . 'unit_rows.*.key'           => ['required', 'string', 'max:500'],
            $q . 'unit_rows.*.units_for_rent' => ['nullable', 'integer', 'min:0'],
            $q . 'unit_rows.*.rent_per_unit' => ['nullable', 'numeric', 'min:0'],
            $q . 'unit_rows.*.rent_per_sqm'  => ['nullable', 'numeric', 'min:0'],
        ];
    }

    /** Never rent more units of a type than are left. */
    private function unitErrors(array $rawPlan, array $inventory, string $prefix): array
    {
        $left = [];
        foreach ($inventory['unit_types'] as $t) {
            $left[$t['key']] = (int) $t['for_rent'];
        }

        $errors = [];
        foreach (array_values((array) ($rawPlan['unit_rows'] ?? [])) as $r => $row) {
            $key = $row['key'] ?? null;
            $v = $row['units_for_rent'] ?? null;
            if ($v !== null && $v !== '' && isset($left[$key]) && (int) $v > $left[$key]) {
                $errors[$prefix . "unit_rows.$r.units_for_rent"] = __('projects.rent_plan_units_over', ['n' => $left[$key]]);
            }
        }

        return $errors;
    }

    /** The plan as it is saved: known columns only, numbers as numbers, rows of unit types that no longer exist dropped. */
    private function cleaned(array $row, array $inventory, Project $project): array
    {
        $num = fn ($v) => ($v === null || $v === '') ? null : (float) $v;
        $int = fn ($v) => ($v === null || $v === '') ? null : (int) $v;
        $keys = array_column($inventory['unit_types'], 'key');

        $rows = [];
        foreach ((array) ($row['unit_rows'] ?? []) as $r) {
            if (in_array($r['key'] ?? null, $keys, true)) {
                $rows[] = [
                    'key' => $r['key'], 'units_for_rent' => $int($r['units_for_rent'] ?? null),
                    'rent_per_unit' => $num($r['rent_per_unit'] ?? null), 'rent_per_sqm' => $num($r['rent_per_sqm'] ?? null),
                ];
            }
        }

        // the study duration itself is not stored, so the plan keeps following it when the study is made longer or shorter
        $duration = $int($row['rent_duration_months'] ?? null);
        if ($duration === RentPlanService::studyMonths($project)) {
            $duration = null;
        }

        return [
            'rent_duration_months'  => $duration,
            'rent_start_after'      => (int) $row['rent_start_after'],
            'leasing_period_months' => (int) $row['leasing_period_months'],
            'spread'                => $row['spread'],
            'collection'            => $row['collection'],
            'lease_years'           => (int) $row['lease_years'],
            'insurance_months'      => (float) $row['insurance_months'],
            'rent_increase_percent' => (float) $row['rent_increase_percent'],
            'unit_rows'             => $rows,
        ];
    }

    /** The answer the page needs — without the month-by-month lists. */
    private function slim(array $r): array
    {
        unset($r['rent_due'], $r['rent_cash'], $r['deposit_in'], $r['deposit_out']);

        return $r;
    }

    private function sectionStatus(Project $project): array
    {
        return [
            'study_info'  => true,
            'land'        => $project->land()->exists() || $project->compoundLands()->exists(),
            'buildings'   => $project->buildings()->exists() || $project->compoundLands()->whereHas('buildings')->exists(),
            'price_cards' => $project->priceCards()->exists(),
            'sales_plan'  => $project->salesPlans()->exists(),
            'rent_plan'   => $project->rentPlans()->exists(),
        ];
    }

    private function authorizeSameCompany(Request $request, Project $project): void
    {
        abort_unless($project->company_id === $request->activeCompany()->id, 404);
    }
}
