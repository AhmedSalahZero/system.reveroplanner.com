<?php

// ══════════════════════════════════════════════════════════════════
//  ProjectSalesPlanController
//
//  Sales Plan — a SELLING phase (a study without phases has one) holds one or more
//  SALES PLANS. Each plan sells its own categories and properties, and the same unit
//  type can be split between plans (the units are shared out by SalesPlanAllocator).
//  Per sales plan:
//    • a name and its scope: which categories and which properties it sells
//    • how sales start: on a date, or when construction reaches a % (+ a wait)
//    • when and how fast: start, selling period, spread (S-curve, even, front,
//      back or % per year), % of the units sold, price rise
//    • what is for sale and at what price, in ONE of three modes:
//        unit      each unit type — units for sale (the rest is for rent), price/m²
//        property  each property — price/m², % for sale
//        area      each use — price/m², % for sale
//    • the payment plan (from Settings → Installment Plans; its own delivery payment)
//    • the agent commission and when it is paid
//
//  All months are numbers from the study start; the page shows them as mm/yyyy.
//  The numbers come from SalesPlanService (the same ones the Results will use);
//  preview() answers the page while the user types.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ShowsPlanTables;
use App\Models\Project;
use App\Models\SalesPlan;
use App\Services\ConstructionService;
use App\Services\PlanTables;
use App\Services\SalesPlanAllocator;
use App\Services\SalesPlanInventory;
use App\Services\SalesPlanService;
use App\Support\CompanyRules;
use App\Support\OpenedVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectSalesPlanController extends Controller
{
    private const USES = ['residential', 'commercial', 'administrative', 'medical'];

    private const MAX_PLANS = 12;

    use ShowsPlanTables;

    /** The list of sales plans. */
    public function index(Request $request, Project $project): Response
    {
        $this->authorizeSameCompany($request, $project);

        return Inertia::render('Projects/SalesPlan/Index', [
            'project' => $this->projectInfo($project),
            'phases' => array_map(fn ($p) => ['id' => $p['id'], 'name' => $p['name']], SalesPlanInventory::phases($project)),
            'plans' => array_map(fn ($p) => array_diff_key($p, ['months' => 1]), PlanTables::salesPlans($project)),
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

        return $this->planTableExcel($request, $project, 'sales', $report);
    }

    private function tablePage(Request $request, Project $project, string $report): Response
    {
        $this->authorizeSameCompany($request, $project);

        return Inertia::render('Projects/SalesPlan/' . ucfirst($report), [
            'project' => $this->projectInfo($project),
            'table' => $this->planTable($request, $project, 'sales', $report),
            'sectionStatus' => $this->sectionStatus($project),
        ]);
    }

    public function destroy(Request $request, Project $project, SalesPlan $salesPlan): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);
        abort_unless($salesPlan->project_id === $project->id, 404);

        $salesPlan->delete();

        return redirect()->route('projects.sales-plan.index', $project)->with('success', __('projects.sales_plan_deleted'));
    }

    private function projectInfo(Project $project): array
    {
        return [
            'id' => $project->id, 'name' => $project->name, 'currency' => $project->currency,
            'start_month' => $project->start_month?->format('Y-m'), 'duration_months' => (int) $project->duration_months,
            'setup_type' => $project->setup_type,
        ];
    }

    /** The form. ?phase= and ?plan= / ?copy= / ?new=1 say what the list asked to open. */
    public function edit(Request $request, Project $project): Response
    {
        $this->authorizeSameCompany($request, $project);

        $saved = $project->salesPlans()->orderBy('sort')->orderBy('id')->get()->groupBy(fn (SalesPlan $p) => $p->compound_land_id ?? 0);

        $phases = collect(SalesPlanInventory::phases($project))->map(function (array $ph) use ($project, $saved) {
            $inventory = SalesPlanInventory::forPhase($project, $ph['id']);
            $models = $saved->get($ph['id'] ?? 0, collect());
            $plans = $models->isNotEmpty() ? $models->map(fn (SalesPlan $m) => $this->planPayload($m))->values()->all() : [['id' => null] + SalesPlan::defaults()];

            return [
                'id'        => $ph['id'],
                'name'      => $ph['name'],
                'saved'     => $models->isNotEmpty(),
                'inventory' => $inventory,
                'plans'     => $plans,
                'version'   => OpenedVersion::of($models),
                'summary'   => $this->slimPhase(SalesPlanService::computePhaseFrom($project, $inventory, $plans, null, $progress = ConstructionService::phaseProgress($project, $ph['id']))) + ['construction_linked' => $progress !== null],
            ];
        })->values();

        return Inertia::render('Projects/SalesPlan/Edit', [
            'project' => $this->projectInfo($project),
            'open' => [
                'phase' => $request->query('phase') !== null ? (int) $request->query('phase') : null,
                'plan' => $request->integer('plan') ?: null,
                'new' => $request->boolean('new'),
            ],
            'phases' => $phases,
            'planNames' => $project->salesPlans()->pluck('name')->values(),        // a new plan gets a number no plan of the study has
            'installmentPlans' => $request->activeCompany()->installmentCollectionPlans()->orderBy('name')->get()->map(fn ($p) => [
                'id' => $p->id, 'name' => $p->name,
                'has_delivery' => (bool) $p->has_delivery, 'delivery_pct' => (float) $p->delivery_pct,
                'delivery_start_month' => (int) $p->delivery_start_month,
            ])->values(),
            'sectionStatus' => $this->sectionStatus($project),
        ]);
    }

    /** A price or a number typed for a unit, a property or a use that was renamed or removed meanwhile would be left out of the save. */
    private function losesTyped(array $plans, array $inventory): bool
    {
        $known = [
            'unit_rows'     => ['key', array_column($inventory['unit_types'], 'key')],
            'property_rows' => ['building_id', array_column($inventory['properties'], 'building_id')],
            'use_rows'      => ['category', array_column($inventory['uses'], 'category')],
        ];
        foreach ($plans as $plan) {
            foreach ($known as $rows => [$name, $names]) {
                foreach ((array) ($plan[$rows] ?? []) as $row) {
                    $typed = array_filter(array_diff_key($row, [$name => 1]), fn ($value) => $value !== null && $value !== '');
                    if ($typed !== [] && ! in_array((string) $row[$name], array_map('strval', $names), true)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);

        $request->validate(['phases' => ['required', 'array', 'min:1', 'max:50']] + $this->rules('phases.*.'));

        $valid = $this->phaseIds($project);
        $errors = [];
        $clean = [];

        foreach ((array) $request->input('phases') as $i => $row) {
            $phaseId = isset($row['phase_id']) && $row['phase_id'] !== '' ? (int) $row['phase_id'] : null;
            if (! in_array($phaseId, $valid, true)) {
                $errors["phases.$i.phase_id"] = __('projects.sales_plan_phase_missing');
                continue;
            }
            $inventory = SalesPlanInventory::forPhase($project, $phaseId);
            $plans = array_map(fn ($p) => $this->cleaned((array) $p, $inventory), array_values((array) $row['plans']));
            $errors += $this->businessErrors((array) $row['plans'], $plans, $inventory, "phases.$i.plans.");
            $clean[$phaseId ?? 0] = [$phaseId, $plans, array_values((array) $row['plans']), $row['version'] ?? null];
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($project, $clean) {
            foreach ($clean as [$phaseId, $plans, $raw, $opened]) {
                OpenedVersion::check($opened, $project, fn () => OpenedVersion::of($project->salesPlans()->where('compound_land_id', $phaseId)->get()));
                if ($opened !== null && $this->losesTyped($raw, SalesPlanInventory::forPhase($project, $phaseId))) {
                    throw ValidationException::withMessages(['version' => __('projects.changed_since_opened')]);
                }
                $existing = $project->salesPlans()->where('compound_land_id', $phaseId)->get()->keyBy('id');
                $keep = [];
                foreach ($plans as $n => $values) {
                    $values['sort'] = $n;
                    $id = isset($raw[$n]['id']) && $raw[$n]['id'] !== '' ? (int) $raw[$n]['id'] : null;
                    if ($id !== null && $existing->has($id)) {
                        $existing->get($id)->update($values);
                        $keep[] = $id;
                    } else {
                        $keep[] = $project->salesPlans()->create($values + ['compound_land_id' => $phaseId])->id;
                    }
                }
                $project->salesPlans()->where('compound_land_id', $phaseId)->whereNotIn('id', $keep)->delete();
            }
        });

        return redirect()->route('projects.sales-plan.index', $project)
            ->with('success', __('projects.sales_plan_saved'));
    }

    /** Live numbers for ONE phase (all its sales plans) while the user types (nothing is saved). */
    public function preview(Request $request, Project $project): JsonResponse
    {
        $this->authorizeSameCompany($request, $project);

        $request->validate(['phase' => ['required', 'array']] + $this->rules('phase.'));

        $row = (array) $request->input('phase');
        $phaseId = isset($row['phase_id']) && $row['phase_id'] !== '' ? (int) $row['phase_id'] : null;
        abort_unless(in_array($phaseId, $this->phaseIds($project), true), 404);

        $inventory = SalesPlanInventory::forPhase($project, $phaseId);
        $plans = array_map(fn ($p) => $this->cleaned((array) $p, $inventory), array_values((array) $row['plans']));

        $progress = ConstructionService::phaseProgress($project, $phaseId);

        return response()->json($this->slimPhase(SalesPlanService::computePhaseFrom($project, $inventory, $plans, null, $progress)) + ['construction_linked' => $progress !== null]);
    }

    // ── Helpers ──────────────────────────────────────────────────

    /** @return array<int, int|null> */
    private function phaseIds(Project $project): array
    {
        return array_map(fn ($p) => $p['id'], SalesPlanInventory::phases($project));
    }

    private function rules(string $p): array
    {
        $planId = ['nullable', 'integer', CompanyRules::exists('installment_collection_plans')];

        $phase = $p;
        $p .= 'plans.*.';

        return [
            $phase . 'phase_id'            => ['nullable', 'integer'],
            $phase . 'plans'               => ['required', 'array', 'min:1', 'max:' . self::MAX_PLANS],
            $p . 'id'                      => ['nullable', 'integer'],
            $p . 'name'                    => ['required', 'string', 'max:120'],
            $p . 'categories'              => ['nullable', 'array', 'max:20'],
            $p . 'categories.*'            => ['string', Rule::in(self::USES)],
            $p . 'building_ids'            => ['nullable', 'array', 'max:500'],
            $p . 'building_ids.*'          => ['integer'],
            $p . 'pricing_mode'            => ['required', Rule::in(SalesPlan::MODES)],
            $p . 'launch_mode'             => ['required', Rule::in(SalesPlan::LAUNCH_MODES)],
            $p . 'launch_progress_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            $p . 'launch_wait_months'      => ['nullable', 'integer', 'min:0', 'max:120'],
            $p . 'phase_start_month'       => ['required', 'integer', 'min:0', 'max:600'],
            $p . 'sales_start_after'       => ['required', 'integer', 'min:0', 'max:600'],
            $p . 'sales_period_months'     => ['required', 'integer', 'min:1', 'max:240'],
            $p . 'spread'                  => ['required', Rule::in(SalesPlan::SPREADS)],
            $p . 'yearly_percents'         => ['nullable', 'array', 'max:20'],
            $p . 'yearly_percents.*'       => ['nullable', 'numeric', 'min:0', 'max:100'],
            $p . 'sell_through_percent'    => ['required', 'numeric', 'min:0', 'max:100'],
            $p . 'price_rise_percent'      => ['required', 'numeric', 'min:0', 'max:100'],
            $p . 'price_rise_every_months' => ['required', Rule::in(SalesPlan::RISE_EVERY)],
            $p . 'installment_plan_id'     => $planId,
            $p . 'agent_percent'           => ['required', 'numeric', 'min:0', 'max:100'],
            $p . 'agent_base'              => ['required', Rule::in(SalesPlan::AGENT_BASES)],
            $p . 'agent_pay'               => ['required', Rule::in(SalesPlan::AGENT_PAYS)],
            $p . 'unit_rows'               => ['nullable', 'array', 'max:500'],
            $p . 'unit_rows.*.key'         => ['required', 'string', 'max:500'],
            $p . 'unit_rows.*.units_for_sale' => ['nullable', 'integer', 'min:0'],
            $p . 'unit_rows.*.price_per_sqm'  => ['nullable', 'numeric', 'min:0'],
            $p . 'unit_rows.*.installment_plan_id' => $planId,
            $p . 'property_rows'           => ['nullable', 'array', 'max:200'],
            $p . 'property_rows.*.building_id'   => ['required', 'integer'],
            $p . 'property_rows.*.sale_percent'  => ['nullable', 'numeric', 'min:0', 'max:100'],
            $p . 'property_rows.*.price_per_sqm' => ['nullable', 'numeric', 'min:0'],
            $p . 'property_rows.*.installment_plan_id' => $planId,
            $p . 'use_rows'                => ['nullable', 'array', 'max:20'],
            $p . 'use_rows.*.category'     => ['required', Rule::in(self::USES)],
            $p . 'use_rows.*.sale_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            $p . 'use_rows.*.price_per_sqm' => ['nullable', 'numeric', 'min:0'],
            $p . 'use_rows.*.installment_plan_id' => $planId,
        ];
    }

    /**
     * Rules that need the real units:
     *  – yearly shares add up to 100;
     *  – all the plans together never sell more units of a type than are free (a unit type may be
     *    split between plans, but not sold twice).
     *
     * @param  array  $rawPlans  as typed (to find the row that caused the error)
     * @param  array  $plans     cleaned
     */
    private function businessErrors(array $rawPlans, array $plans, array $inventory, string $prefix): array
    {
        $errors = [];
        $rawPlans = array_values($rawPlans);

        foreach ($plans as $j => $plan) {
            if (($plan['spread'] ?? '') === 'yearly') {
                $total = array_sum(array_map('floatval', (array) ($plan['yearly_percents'] ?? [])));
                if (abs($total - 100) > 0.01) {
                    $errors[$prefix . "$j.yearly_percents"] = __('projects.sales_plan_yearly_total');
                }
            }
        }

        $free = [];
        $types = [];
        foreach ($inventory['unit_types'] as $t) {
            $free[$t['key']] = (int) $t['free'];
            $types[$t['key']] = $t;
        }

        foreach (SalesPlanAllocator::overUsed($inventory, $plans) as $key => $by) {
            foreach ($by as $j => $units) {
                $others = array_sum($by) - $units;
                $left = max(0, (int) floor($free[$key] - $others + 1e-9));
                $mode = $plans[$j]['pricing_mode'];
                if ($mode === 'unit') {
                    foreach ((array) ($rawPlans[$j]['unit_rows'] ?? []) as $r => $row) {
                        if (($row['key'] ?? null) === $key && isset($row['units_for_sale']) && $row['units_for_sale'] !== '') {
                            $errors[$prefix . "$j.unit_rows.$r.units_for_sale"] = __('projects.sales_plan_units_over', ['n' => $left]);
                        }
                    }
                } elseif ($mode === 'property') {
                    foreach ((array) ($rawPlans[$j]['property_rows'] ?? []) as $r => $row) {
                        if ((int) ($row['building_id'] ?? 0) === (int) $types[$key]['building_id']) {
                            $errors[$prefix . "$j.property_rows.$r.sale_percent"] = __('projects.sales_plan_share_over');
                        }
                    }
                } else {
                    foreach ((array) ($rawPlans[$j]['use_rows'] ?? []) as $r => $row) {
                        if (($row['category'] ?? null) === $types[$key]['project_type']) {
                            $errors[$prefix . "$j.use_rows.$r.sale_percent"] = __('projects.sales_plan_share_over');
                        }
                    }
                }
            }
        }

        return $errors;
    }

    /** The row as it is saved: known columns only, numbers as numbers, rows of things that no longer exist dropped. */
    private function cleaned(array $row, array $inventory): array
    {
        $num = fn ($v) => ($v === null || $v === '') ? null : (float) $v;
        $int = fn ($v) => ($v === null || $v === '') ? null : (int) $v;
        $pid = fn ($r) => $int($r['installment_plan_id'] ?? null);

        $keys = array_column($inventory['unit_types'], 'key');
        $buildings = array_column($inventory['properties'], 'building_id');
        $uses = array_column($inventory['uses'], 'category');

        $units = [];
        foreach ((array) ($row['unit_rows'] ?? []) as $r) {
            if (in_array($r['key'] ?? null, $keys, true)) {
                $units[] = ['key' => $r['key'], 'units_for_sale' => $int($r['units_for_sale'] ?? null), 'price_per_sqm' => $num($r['price_per_sqm'] ?? null), 'installment_plan_id' => $pid($r)];
            }
        }
        $props = [];
        foreach ((array) ($row['property_rows'] ?? []) as $r) {
            if (in_array((int) ($r['building_id'] ?? 0), $buildings, true)) {
                $props[] = ['building_id' => (int) $r['building_id'], 'sale_percent' => $num($r['sale_percent'] ?? null), 'price_per_sqm' => $num($r['price_per_sqm'] ?? null), 'installment_plan_id' => $pid($r)];
            }
        }
        $useRows = [];
        foreach ((array) ($row['use_rows'] ?? []) as $r) {
            if (in_array($r['category'] ?? null, $uses, true)) {
                $useRows[] = ['category' => $r['category'], 'sale_percent' => $num($r['sale_percent'] ?? null), 'price_per_sqm' => $num($r['price_per_sqm'] ?? null), 'installment_plan_id' => $pid($r)];
            }
        }

        $cats = array_key_exists('categories', $row) && $row['categories'] !== null
            ? array_values(array_unique(array_filter((array) $row['categories'], fn ($c) => in_array($c, self::USES, true)))) : null;
        $ids = array_key_exists('building_ids', $row) && $row['building_ids'] !== null
            ? array_values(array_unique(array_map('intval', (array) $row['building_ids']))) : null;

        return [
            'name'                    => trim((string) ($row['name'] ?? '')) !== '' ? trim((string) $row['name']) : 'Sales plan',
            'categories'              => $cats,
            'building_ids'            => $ids,
            'pricing_mode'            => $row['pricing_mode'],
            'launch_mode'             => $row['launch_mode'],
            'launch_progress_percent' => (float) ($row['launch_progress_percent'] ?? 30),
            'launch_wait_months'      => (int) ($row['launch_wait_months'] ?? 0),
            'phase_start_month'       => (int) $row['phase_start_month'],
            'sales_start_after'       => (int) $row['sales_start_after'],
            'sales_period_months'     => (int) $row['sales_period_months'],
            'spread'                  => $row['spread'],
            'yearly_percents'         => array_map('floatval', array_values((array) ($row['yearly_percents'] ?? []))),
            'sell_through_percent'    => (float) $row['sell_through_percent'],
            'price_rise_percent'      => (float) $row['price_rise_percent'],
            'price_rise_every_months' => (int) $row['price_rise_every_months'],
            'installment_plan_id'     => $int($row['installment_plan_id'] ?? null),
            'agent_percent'           => (float) $row['agent_percent'],
            'agent_base'              => $row['agent_base'],
            'agent_pay'               => $row['agent_pay'],
            'unit_rows'               => $units,
            'property_rows'           => $props,
            'use_rows'                => $useRows,
        ];
    }

    private function planPayload(SalesPlan $p): array
    {
        return [
            'id' => $p->id, 'name' => $p->name, 'categories' => $p->categories, 'building_ids' => $p->building_ids,
            'pricing_mode' => $p->pricing_mode, 'launch_mode' => $p->launch_mode,
            'launch_progress_percent' => (float) $p->launch_progress_percent, 'launch_wait_months' => (int) $p->launch_wait_months,
            'phase_start_month' => (int) $p->phase_start_month, 'sales_start_after' => (int) $p->sales_start_after,
            'sales_period_months' => (int) $p->sales_period_months, 'spread' => $p->spread,
            'yearly_percents' => array_map('floatval', $p->yearly_percents ?? []),
            'sell_through_percent' => (float) $p->sell_through_percent,
            'price_rise_percent' => (float) $p->price_rise_percent, 'price_rise_every_months' => (int) $p->price_rise_every_months,
            'installment_plan_id' => $p->installment_plan_id, 'agent_percent' => (float) $p->agent_percent,
            'agent_base' => $p->agent_base, 'agent_pay' => $p->agent_pay,
            'unit_rows' => $p->unit_rows ?? [], 'property_rows' => $p->property_rows ?? [], 'use_rows' => $p->use_rows ?? [],
        ];
    }

    /** The answer the page needs — without the month-by-month lists. */
    private function slim(array $r): array
    {
        unset($r['sales'], $r['collections'], $r['agent_paid'], $r['by_line'], $r['months']);

        return $r;
    }

    private function slimPhase(array $r): array
    {
        return ['plans' => array_map(fn ($p) => $this->slim($p), $r['plans']), 'total' => $this->slim($r['total'])];
    }

    private function sectionStatus(Project $project): array
    {
        return [
            'study_info'  => true,
            'land'        => $project->land()->exists() || $project->compoundLands()->exists(),
            'buildings'   => $project->buildings()->exists() || $project->compoundLands()->whereHas('buildings')->exists(),
            'price_cards' => $project->priceCards()->exists(),
            'sales_plan'  => $project->salesPlans()->exists(),
            'rent_plan'  => $project->rentPlans()->exists(),
        ];
    }

    private function authorizeSameCompany(Request $request, Project $project): void
    {
        abort_unless($project->company_id === $request->activeCompany()->id, 404);
    }
}
