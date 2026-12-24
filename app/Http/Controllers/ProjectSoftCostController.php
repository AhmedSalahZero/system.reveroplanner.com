<?php

// ══════════════════════════════════════════════════════════════════
//  ProjectSoftCostController — Soft Cost & Expenses of a study.
//
//  A study has as many plans as it needs. Each plan is one expense item of the company
//  (Settings → Costs & Expenses) with its category (Soft Cost, Other OPEX, Marketing, Sales,
//  General), where it applies (all phases / one phase / one property), how it is shared
//  (land, built-up area, saleable area, units, sales value, own %), how much (lump sum, % of
//  construction / sales / land / collections, monthly, one time), when, and how it is paid.
//  The numbers are worked out by SoftCostService; nothing the page shows is stored.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Enums\CostCenter;
use App\Models\ExpenseItem;
use App\Models\Project;
use App\Models\SoftCostPlan;
use App\Services\SoftCostEngine;
use App\Services\SoftCostService;
use App\Services\SoftCostSources;
use App\Services\StudyService;
use App\Support\CompanyRules;
use App\Support\OpenedVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProjectSoftCostController extends Controller
{
    /** The list of expenses. */
    public function index(Request $request, Project $project): Response
    {
        return $this->page($request, $project, 'Index');
    }

    /** The form of one expense. ?plan= / ?new=1 say what the list asked to open. */
    public function edit(Request $request, Project $project): Response
    {
        return $this->page($request, $project, 'Edit', ['open' => [
            'plan' => $request->integer('plan') ?: null,
            'new' => $request->boolean('new'),
        ]]);
    }

    public function destroy(Request $request, Project $project, SoftCostPlan $softCostPlan): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);
        abort_unless($softCostPlan->project_id === $project->id, 404);
        $softCostPlan->delete();

        return redirect()->route('projects.soft-costs.index', $project)->with('success', __('projects.soft_cost_deleted'));
    }

    private function page(Request $request, Project $project, string $page, array $extra = []): Response
    {
        $this->authorizeSameCompany($request, $project);
        $company = $request->activeCompany();
        $src = SoftCostSources::forProject(StudyService::calculatedProject($project));     // rent beyond the duration counts

        $saved = $project->softCostPlans()->get();
        $plans = $saved->map(fn (SoftCostPlan $p) => $this->plan($p))->values();

        return Inertia::render('Projects/SoftCosts/' . $page, $extra + [
            'project' => [
                'id' => $project->id, 'name' => $project->name, 'currency' => $project->currency,
                'start_month' => $project->start_month?->format('Y-m'), 'duration_months' => (int) $project->duration_months,
                'setup_type' => $project->setup_type,
            ],
            'phases'     => $this->phases($src['inventory']),
            'items'      => $company->expenseItems()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'cost_center'])
                ->map(fn (ExpenseItem $i) => ['id' => $i->id, 'name' => $i->name, 'category' => $i->cost_center->value])->values(),
            'categories' => CostCenter::options(),
            'plans'      => $plans,
            'version'    => OpenedVersion::of($saved),
            'defaults'   => SoftCostPlan::defaults(),
            'result'     => SoftCostService::computeFrom($src['inventory'], $src['series'], $this->forCompute($plans->all()), (int) ($project->duration_months ?: 60)),
            'sectionStatus' => $this->sectionStatus($project),
        ]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);

        $request->validate(['plans' => ['present', 'array', 'max:' . SoftCostPlan::MAX_PLANS]] + $this->rules('plans.*.'));

        $phases = $this->phases(SoftCostSources::forProject($project)['inventory']);
        $items = $request->activeCompany()->expenseItems()->withTrashed()->get(['id', 'name', 'cost_center'])->keyBy('id');
        $rows = array_values((array) $request->input('plans'));
        $errors = [];
        foreach ($rows as $i => $row) {
            $errors += $this->businessErrors($row, $phases, $items, "plans.$i.");
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($request, $project, $rows, $items) {
            OpenedVersion::check($request->input('version'), $project, fn () => OpenedVersion::of($project->softCostPlans()->get()));
            $existing = $project->softCostPlans()->get()->keyBy('id');
            $keep = [];
            foreach ($rows as $n => $row) {
                $values = $this->cleaned($row) + ['sort' => $n, 'item_name' => (string) ($items[(int) $row['expense_item_id']]->name ?? '')];
                $id = isset($row['id']) && $row['id'] !== '' ? (int) $row['id'] : null;
                if ($id !== null && $existing->has($id)) {
                    $existing->get($id)->update($values);
                    $keep[] = $id;
                } else {
                    $keep[] = $project->softCostPlans()->create($values)->id;
                }
            }
            $project->softCostPlans()->whereNotIn('id', $keep)->delete();
        });

        return redirect()->route('projects.soft-costs.index', $project)->with('success', __('projects.soft_cost_saved'));
    }

    /** Live numbers while the user types (nothing is saved). */
    public function preview(Request $request, Project $project): JsonResponse
    {
        $this->authorizeSameCompany($request, $project);

        // the same upper limits as rules(): a huge length would use up the memory of the server
        $request->validate([
            'plans'                       => ['present', 'array', 'max:' . SoftCostPlan::MAX_PLANS],
            'plans.*.start_month'         => ['nullable', 'numeric', 'max:600'],
            'plans.*.duration_months'     => ['nullable', 'numeric', 'max:600'],
            'plans.*.payment_rows'        => ['nullable', 'array', 'max:12'],
            'plans.*.payment_rows.*.days' => ['nullable', 'numeric', 'max:720'],
        ]);

        $src = SoftCostSources::forProject(StudyService::calculatedProject($project));

        return response()->json(SoftCostService::computeFrom(
            $src['inventory'], $src['series'], $this->forCompute(array_values((array) $request->input('plans'))), (int) ($project->duration_months ?: 60)
        ));
    }

    private function forCompute(array $rows): array
    {
        return array_map(fn ($r) => $this->cleaned((array) $r), $rows);
    }

    /** The phases and their properties, as the page and the checks need them. */
    private function phases(array $inventory): array
    {
        return array_map(function (array $ph) {
            $props = [];
            foreach ($ph['slices'] as $s) {
                $props[$s['building_id']] ??= ['id' => $s['building_id'], 'name' => $s['building_name']];
            }

            return ['id' => $ph['id'], 'name' => $ph['name'], 'properties' => array_values($props)];
        }, $inventory);
    }

    private function rules(string $p): array
    {
        return [
            $p . 'id'              => ['nullable', 'integer'],
            $p . 'category'        => ['required', 'in:' . implode(',', SoftCostEngine::CATEGORIES)],
            $p . 'expense_item_id' => ['nullable', 'integer', CompanyRules::exists('expense_items')],
            $p . 'scope'           => ['required', 'in:' . implode(',', SoftCostPlan::SCOPES)],
            $p . 'compound_land_id' => ['nullable', 'integer'],
            $p . 'building_id'     => ['nullable', 'integer'],
            $p . 'allocation_base' => ['required', 'in:' . implode(',', SoftCostEngine::BASES)],
            $p . 'manual_split'    => ['nullable', 'array'],
            $p . 'manual_split.*'  => ['nullable', 'numeric', 'min:0', 'max:100'],
            $p . 'amount_type'     => ['required', 'in:' . implode(',', array_unique(array_merge(SoftCostEngine::SOFT_TYPES, SoftCostEngine::RUNNING_TYPES)))],
            $p . 'amount'          => ['required', 'numeric', 'min:0', 'max:999999999999'],
            $p . 'start_month'     => ['required', 'integer', 'min:0', 'max:600'],
            $p . 'duration_months' => ['required', 'integer', 'min:1', 'max:600'],
            $p . 'payment_mode'    => ['required', 'in:' . implode(',', SoftCostEngine::PAYMENT_MODES)],
            $p . 'payment_rows'    => ['nullable', 'array', 'max:12'],
            $p . 'payment_rows.*.percent' => ['required', 'numeric', 'min:0', 'max:100'],
            $p . 'payment_rows.*.days'    => ['required', 'integer', 'min:0', 'max:720'],
            $p . 'applies_to'      => ['nullable', 'in:' . implode(',', SoftCostPlan::APPLIES_TO)],
            $p . 'notes'           => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** The checks that need the study and the company: item, phase, property, % adding up. */
    private function businessErrors(array $row, array $phases, $items, string $p): array
    {
        $e = [];
        $cat = (string) ($row['category'] ?? '');
        $item = $items->get((int) ($row['expense_item_id'] ?? 0));
        if (! $item) {
            $e[$p . 'expense_item_id'] = __('projects.soft_cost_item_missing');
        } elseif ($item->cost_center->value !== $cat) {
            $e[$p . 'expense_item_id'] = __('projects.soft_cost_item_category');
        }
        if (! in_array($row['amount_type'] ?? '', SoftCostEngine::amountTypes($cat), true)) {
            $e[$p . 'amount_type'] = __('projects.soft_cost_type_category');
        }

        $scope = $row['scope'] ?? 'phase';
        $phaseId = isset($row['compound_land_id']) && $row['compound_land_id'] !== '' ? (int) $row['compound_land_id'] : null;
        $phase = collect($phases)->first(fn ($ph) => $ph['id'] === $phaseId);
        if ($scope !== 'project' && ! $phase) {
            $e[$p . 'compound_land_id'] = __('projects.construction_phase_missing');
        }
        if ($scope === 'property' && $phase && ! collect($phase['properties'])->contains(fn ($x) => $x['id'] === (int) ($row['building_id'] ?? 0))) {
            $e[$p . 'building_id'] = __('projects.construction_property_missing');
        }

        $mode = SoftCostEngine::paymentMode($cat, (string) ($row['amount_type'] ?? ''), (string) ($row['payment_mode'] ?? ''));
        if ($mode === 'custom' && abs(SoftCostEngine::rowsTotal((array) ($row['payment_rows'] ?? [])) - 100) > 0.001) {
            $e[$p . 'payment_rows'] = __('projects.soft_cost_payment_total');
        }
        if (($row['allocation_base'] ?? '') === 'manual' && $scope !== 'property'
            && abs(array_sum(array_map('floatval', (array) ($row['manual_split'] ?? []))) - 100) > 0.001) {
            $e[$p . 'manual_split'] = __('projects.construction_manual_total');
        }

        return $e;
    }

    private function cleaned(array $row): array
    {
        $cat = in_array($row['category'] ?? '', SoftCostEngine::CATEGORIES, true) ? $row['category'] : 'cost_of_service';
        $scope = in_array($row['scope'] ?? '', SoftCostPlan::SCOPES, true) ? $row['scope'] : 'phase';
        $phaseId = isset($row['compound_land_id']) && $row['compound_land_id'] !== '' ? (int) $row['compound_land_id'] : null;
        $type = in_array($row['amount_type'] ?? '', SoftCostEngine::amountTypes($cat), true) ? $row['amount_type'] : SoftCostEngine::amountTypes($cat)[0];
        $mode = SoftCostEngine::paymentMode($cat, $type, (string) ($row['payment_mode'] ?? ''));

        return [
            'category'        => $cat,
            'expense_item_id' => empty($row['expense_item_id']) ? null : (int) $row['expense_item_id'],
            'scope'           => $scope,
            'compound_land_id' => $scope === 'project' ? null : $phaseId,
            'building_id'     => $scope === 'property' && ! empty($row['building_id']) ? (int) $row['building_id'] : null,
            'allocation_base' => in_array($row['allocation_base'] ?? '', SoftCostEngine::BASES, true) ? $row['allocation_base'] : 'bua',
            'manual_split'    => array_map('floatval', (array) ($row['manual_split'] ?? [])),
            'amount_type'     => $type,
            'amount'          => (float) ($row['amount'] ?? 0),
            'start_month'     => max(0, (int) ($row['start_month'] ?? 0)),
            'duration_months' => max(1, (int) ($row['duration_months'] ?? 1)),
            'payment_mode'    => $mode,
            'payment_rows'    => $mode === 'custom' ? array_values(array_map(fn ($r) => ['percent' => (float) ($r['percent'] ?? 0), 'days' => (int) ($r['days'] ?? 0)], (array) ($row['payment_rows'] ?? []))) : [],
            'applies_to'      => in_array($row['applies_to'] ?? '', SoftCostPlan::APPLIES_TO, true) ? $row['applies_to'] : 'both',
            'notes'           => (string) ($row['notes'] ?? ''),
        ];
    }

    private function plan(SoftCostPlan $p): array
    {
        return [
            'id' => $p->id, 'category' => $p->category, 'expense_item_id' => $p->expense_item_id,
            'scope' => $p->scope, 'compound_land_id' => $p->compound_land_id, 'building_id' => $p->building_id,
            'allocation_base' => $p->allocation_base, 'manual_split' => (object) ($p->manual_split ?? []),
            'amount_type' => $p->amount_type, 'amount' => $p->amount, 'start_month' => $p->start_month, 'duration_months' => $p->duration_months,
            'payment_mode' => $p->payment_mode, 'payment_rows' => $p->payment_rows ?? [], 'applies_to' => $p->applies_to ?: 'both', 'notes' => (string) $p->notes,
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
            'soft_costs'   => $project->softCostPlans()->exists(),
        ];
    }

    private function authorizeSameCompany(Request $request, Project $project): void
    {
        abort_unless($project->company_id === $request->activeCompany()->id, 404);
    }
}
