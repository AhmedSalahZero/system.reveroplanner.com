<?php

// ══════════════════════════════════════════════════════════════════
//  ProjectConstructionController — the Construction step.
//
//  A study has as many construction plans as it needs. Each plan is ONE activity (from the company's
//  Settings list) with an optional sub-activity name, a scope (the whole study, one phase, one property),
//  its own cost, time, payment terms, retention and price adjustment. Saving replaces the list;
//  the monthly numbers are always recomputed (never stored).
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Models\ConstructionPlan;
use App\Models\ServiceType;
use App\Models\Project;
use App\Services\ConstructionAllocator;
use App\Services\ConstructionInventory;
use App\Services\ConstructionPlanEngine;
use App\Services\ConstructionService;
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

class ProjectConstructionController extends Controller
{
    public function edit(Request $request, Project $project): Response
    {
        $this->authorizeSameCompany($request, $project);
        $company = $request->activeCompany();

        $saved = $project->constructionPlans()->get();
        $plans = $saved->map(fn (ConstructionPlan $p) => $this->plan($p))->values();
        $inventory = ConstructionInventory::forProject($project);

        return Inertia::render('Projects/Construction/Edit', [
            'project' => [
                'id' => $project->id, 'name' => $project->name, 'currency' => $project->currency,
                'start_month' => $project->start_month?->format('Y-m'), 'duration_months' => (int) $project->duration_months,
                'setup_type' => $project->setup_type,
            ],
            'inventory'  => $inventory,
            'activities' => $company->constructionActivities()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'serviceTypes' => $company->serviceTypes()->orderBy('sort_order')->orderBy('name')->pluck('name')->values(),
            'factors'    => $project->priceAdjustmentFactors()->get(['id', 'name', 'unit', 'tolerance_percent']),
            'plans'      => $plans,
            'version'    => OpenedVersion::of($saved),
            'defaults'   => ConstructionPlan::defaults(),
            'result'     => ConstructionService::compute($project, $plans->all()),
            'bases'      => ConstructionAllocator::BASES,
            'sectionStatus' => $this->sectionStatus($project),
        ]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);

        $request->validate(['plans' => ['present', 'array', 'max:' . ConstructionPlan::MAX_PLANS]] + $this->rules('plans.*.', $project));

        $inventory = ConstructionInventory::forProject($project);
        $rows = array_values((array) $request->input('plans'));
        $errors = [];
        foreach ($rows as $i => $row) {
            $errors += $this->businessErrors($row, $inventory, "plans.$i.");
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $names = $request->activeCompany()->constructionActivities()->withTrashed()->pluck('name', 'id');

        DB::transaction(function () use ($request, $project, $rows, $names) {
            OpenedVersion::check($request->input('version'), $project, fn () => OpenedVersion::of($project->constructionPlans()->get()));
            $existing = $project->constructionPlans()->get()->keyBy('id');
            $keep = [];
            foreach ($rows as $n => $row) {
                $values = $this->cleaned($row) + ['sort' => $n, 'activity_name' => ($row['kind'] ?? 'building') === 'service' ? trim((string) $row['service_name']) : (string) ($names[(int) ($row['construction_activity_id'] ?? 0)] ?? '')];
                $id = isset($row['id']) && $row['id'] !== '' ? (int) $row['id'] : null;
                if ($id !== null && $existing->has($id)) {
                    $existing->get($id)->update($values);
                    $keep[] = $id;
                } else {
                    $keep[] = $project->constructionPlans()->create($values)->id;
                }
            }
            $project->constructionPlans()->whereNotIn('id', $keep)->delete();
        });

        $this->rememberServiceNames($request, $rows);

        return redirect()->route('projects.construction.edit', $project)->with('success', __('projects.construction_saved'));
    }

    /** A service name typed in a plan that is not in the company list yet is added to it. */
    private function rememberServiceNames(Request $request, array $rows): void
    {
        $company = $request->activeCompany();
        $have = $company->serviceTypes()->pluck('name')->map(fn ($n) => mb_strtolower(trim($n)))->all();
        $order = (int) $company->serviceTypes()->max('sort_order');

        foreach ($rows as $row) {
            if (($row['kind'] ?? 'building') !== 'service') {
                continue;
            }
            $name = trim((string) ($row['service_name'] ?? ''));
            if ($name === '' || in_array(mb_strtolower($name), $have, true)) {
                continue;
            }
            ServiceType::create(['company_id' => $company->id, 'name' => $name, 'sort_order' => ++$order]);
            $have[] = mb_strtolower($name);
        }
    }

    /** Live numbers while the user types (nothing is saved). */
    public function preview(Request $request, Project $project): JsonResponse
    {
        $this->authorizeSameCompany($request, $project);

        // the same upper limits as rules(): a huge length would use up the memory of the server
        $request->validate([
            'plans'                            => ['present', 'array', 'max:' . ConstructionPlan::MAX_PLANS],
            'plans.*.start_month'              => ['nullable', 'numeric', 'max:600'],
            'plans.*.duration_months'          => ['nullable', 'numeric', 'max:600'],
            'plans.*.balance_rows'             => ['nullable', 'array', 'max:8'],
            'plans.*.balance_rows.*.days'      => ['nullable', 'numeric', 'max:720'],
            'plans.*.retention_release_months' => ['nullable', 'numeric', 'max:120'],
        ]);
        $plans = array_map(fn ($r) => $this->cleaned((array) $r) + ['activity_name' => trim((string) ($r['service_name'] ?? ''))], array_values((array) $request->input('plans')));

        return response()->json(ConstructionService::compute($project, $plans));
    }

    private function rules(string $p, Project $project): array
    {
        return [
            $p . 'id'                       => ['nullable', 'integer'],
            $p . 'kind'                     => ['nullable', 'in:' . implode(',', ConstructionPlan::KINDS)],
            $p . 'service_name'             => ['nullable', 'string', 'max:120'],
            $p . 'quantity_sqm'             => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            $p . 'construction_activity_id' => ['nullable', 'integer', CompanyRules::exists('construction_activities')],
            $p . 'sub_activity'             => ['nullable', 'string', 'max:120'],
            $p . 'scope'                    => ['required', 'in:' . implode(',', ConstructionPlan::SCOPES)],
            $p . 'compound_land_id'         => ['nullable', 'integer'],
            $p . 'building_id'              => ['nullable', 'integer'],
            $p . 'allocation_base'          => ['required', 'in:' . implode(',', ConstructionAllocator::BASES)],
            $p . 'manual_split'             => ['nullable', 'array'],
            $p . 'manual_split.*'           => ['nullable', 'numeric', 'min:0', 'max:100'],
            $p . 'cost_mode'                => ['required', 'in:' . implode(',', ConstructionPlan::COST_MODES)],
            $p . 'rate'                     => ['required', 'numeric', 'min:0', 'max:999999999999'],
            $p . 'contingency_percent'      => ['required', 'numeric', 'min:0', 'max:100'],
            $p . 'inflation_percent'        => ['required', 'numeric', 'min:0', 'max:100'],
            $p . 'start_month'              => ['required', 'integer', 'min:0', 'max:600'],
            $p . 'duration_months'          => ['required', 'integer', 'min:1', 'max:600'],
            $p . 'curve'                    => ['required', 'in:' . implode(',', ConstructionPlanEngine::CURVES)],
            $p . 'down_percent'             => ['required', 'numeric', 'min:0', 'max:100'],
            $p . 'balance_rows'             => ['nullable', 'array', 'max:8'],
            $p . 'balance_rows.*.percent'   => ['required', 'numeric', 'min:0', 'max:100'],
            $p . 'balance_rows.*.days'      => ['required', 'integer', 'min:0', 'max:720'],
            $p . 'retention_percent'        => ['required', 'numeric', 'min:0', 'max:100'],
            $p . 'retention_release_months' => ['required', 'integer', 'min:0', 'max:120'],
            $p . 'adjust_prices'            => ['boolean'],
            $p . 'adjust_weights'           => ['nullable', 'array', 'max:12'],
            $p . 'adjust_weights.*.factor_id' => ['required', 'integer', Rule::exists('price_adjustment_factors', 'id')->where('project_id', $project->id)->whereNull('deleted_at')],
            $p . 'adjust_weights.*.weight'  => ['required', 'numeric', 'min:0', 'max:100'],
            $p . 'notes'                    => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** The checks that need the study: does the phase / property exist, do the % add up. */
    private function businessErrors(array $row, array $inventory, string $p): array
    {
        $e = [];
        $scope = $row['scope'] ?? 'phase';
        $service = ($row['kind'] ?? 'building') === 'service';
        if ($service) {
            if (trim((string) ($row['service_name'] ?? '')) === '') {
                $e[$p . 'service_name'] = __('projects.construction_service_name');
            }
            if ($scope === 'property' || ($row['cost_mode'] ?? '') === 'per_unit') {
                $e[$p . 'scope'] = __('projects.construction_service_scope');
            }
        } elseif (empty($row['construction_activity_id'])) {
            $e[$p . 'construction_activity_id'] = __('projects.construction_activity_missing');
        }
        $phaseId = isset($row['compound_land_id']) && $row['compound_land_id'] !== '' ? (int) $row['compound_land_id'] : null;
        $phase = collect($inventory)->first(fn ($ph) => $ph['id'] === $phaseId);

        if ($scope !== 'project' && ! $phase) {
            $e[$p . 'compound_land_id'] = __('projects.construction_phase_missing');
        }
        if ($scope === 'property' && $phase && ! collect($phase['properties'])->contains(fn ($x) => $x['id'] === (int) ($row['building_id'] ?? 0))) {
            $e[$p . 'building_id'] = __('projects.construction_property_missing');
        }

        $payment = ['down' => (float) ($row['down_percent'] ?? 0), 'balance' => (array) ($row['balance_rows'] ?? [])];
        if (abs(ConstructionPlanEngine::paymentTotal($payment) - 100) > 0.001) {
            $e[$p . 'down_percent'] = __('projects.construction_payment_total');
        }
        if (! empty($row['adjust_prices']) && array_sum(array_map(fn ($w) => (float) ($w['weight'] ?? 0), (array) ($row['adjust_weights'] ?? []))) >= 100) {
            $e[$p . 'adjust_weights'] = __('projects.construction_weights_full');
        }
        if (($row['allocation_base'] ?? '') === 'manual' && $scope === 'project'
            && abs(array_sum(array_map('floatval', (array) ($row['manual_split'] ?? []))) - 100) > 0.001) {
            $e[$p . 'manual_split'] = __('projects.construction_manual_total');
        }

        return $e;
    }

    private function cleaned(array $row): array
    {
        $d = ConstructionPlan::defaults();
        $scope = in_array($row['scope'] ?? '', ConstructionPlan::SCOPES, true) ? $row['scope'] : 'phase';
        $phaseId = isset($row['compound_land_id']) && $row['compound_land_id'] !== '' ? (int) $row['compound_land_id'] : null;

        return [
            'kind'              => ($row['kind'] ?? 'building') === 'service' ? 'service' : 'building',
            'quantity_sqm'      => ($row['kind'] ?? 'building') === 'service' && ($row['cost_mode'] ?? '') === 'per_m2' && isset($row['quantity_sqm']) && $row['quantity_sqm'] !== '' ? (float) $row['quantity_sqm'] : null,
            'construction_activity_id' => ($row['kind'] ?? 'building') === 'service' || empty($row['construction_activity_id']) ? null : (int) $row['construction_activity_id'],
            'sub_activity'      => trim((string) ($row['sub_activity'] ?? '')) ?: null,
            'scope'             => $scope,
            'compound_land_id'  => $scope === 'project' ? null : $phaseId,
            'building_id'       => $scope === 'property' && ! empty($row['building_id']) ? (int) $row['building_id'] : null,
            'allocation_base'   => in_array($row['allocation_base'] ?? '', ConstructionAllocator::BASES, true) ? $row['allocation_base'] : 'bua',
            'manual_split'      => array_map('floatval', (array) ($row['manual_split'] ?? [])),
            'cost_mode'         => in_array($row['cost_mode'] ?? '', ConstructionPlan::COST_MODES, true) ? $row['cost_mode'] : $d['cost_mode'],
            'rate'              => (float) ($row['rate'] ?? 0),
            'contingency_percent' => (float) ($row['contingency_percent'] ?? 0),
            'inflation_percent' => (float) ($row['inflation_percent'] ?? 0),
            'start_month'       => max(0, (int) ($row['start_month'] ?? 0)),
            'duration_months'   => max(1, (int) ($row['duration_months'] ?? 1)),
            'curve'             => in_array($row['curve'] ?? '', ConstructionPlanEngine::CURVES, true) ? $row['curve'] : 's_curve',
            'down_percent'      => (float) ($row['down_percent'] ?? 0),
            'balance_rows'      => array_values(array_map(fn ($r) => ['percent' => (float) ($r['percent'] ?? 0), 'days' => (int) ($r['days'] ?? 0)], (array) ($row['balance_rows'] ?? []))),
            'retention_percent' => (float) ($row['retention_percent'] ?? 0),
            'retention_release_months' => max(0, (int) ($row['retention_release_months'] ?? 0)),
            'adjust_prices'     => (bool) ($row['adjust_prices'] ?? false),
            'adjust_weights'    => array_values(array_map(fn ($w) => ['factor_id' => (int) ($w['factor_id'] ?? 0), 'weight' => (float) ($w['weight'] ?? 0)], (array) ($row['adjust_weights'] ?? []))),
            'notes'             => (string) ($row['notes'] ?? ''),
        ];
    }

    private function plan(ConstructionPlan $p): array
    {
        return [
            'id' => $p->id, 'kind' => $p->kind, 'service_name' => $p->kind === 'service' ? (string) $p->activity_name : '', 'quantity_sqm' => $p->quantity_sqm, 'construction_activity_id' => $p->construction_activity_id, 'sub_activity' => (string) $p->sub_activity,
            'scope' => $p->scope, 'compound_land_id' => $p->compound_land_id, 'building_id' => $p->building_id,
            'allocation_base' => $p->allocation_base, 'manual_split' => (object) ($p->manual_split ?? []),
            'cost_mode' => $p->cost_mode, 'rate' => $p->rate, 'contingency_percent' => $p->contingency_percent, 'inflation_percent' => $p->inflation_percent,
            'start_month' => $p->start_month, 'duration_months' => $p->duration_months, 'curve' => $p->curve,
            'down_percent' => $p->down_percent, 'balance_rows' => $p->balance_rows ?? [],
            'retention_percent' => $p->retention_percent, 'retention_release_months' => $p->retention_release_months,
            'adjust_prices' => (bool) $p->adjust_prices, 'adjust_weights' => $p->adjust_weights ?? [], 'notes' => (string) $p->notes,
        ];
    }

    private function sectionStatus(Project $project): array
    {
        return [
            'study_info'   => true,
            'land'         => $project->land()->exists() || $project->compoundLands()->exists(),
            'buildings'    => $project->buildings()->exists() || $project->compoundLands()->whereHas('buildings')->exists(),
            'price_cards'  => $project->priceCards()->exists(),
            'sales_plan'   => $project->salesPlans()->exists(),
            'rent_plan'   => $project->rentPlans()->exists(),
            'construction' => $project->constructionPlans()->exists(),
            'price_factors' => $project->priceAdjustmentFactors()->exists(),
        ];
    }

    private function authorizeSameCompany(Request $request, Project $project): void
    {
        abort_unless($project->company_id === $request->activeCompany()->id, 404);
    }
}
