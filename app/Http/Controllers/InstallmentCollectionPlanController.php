<?php

// ══════════════════════════════════════════════════════════════════
//  InstallmentCollectionPlanController
//
//  Settings CRUD for the company's reusable, named Installment
//  Collection Plans (see the migration for why fields are percentage
//  + month-offset rather than amount + calendar date). index() also
//  returns a computed summary per plan (duration, total %, event
//  count) so the list itself shows "the results of the collection
//  plan", not just names — preview() gives the same underlying
//  schedule as a full row-by-row table, callable from Create/Edit
//  before the plan is even saved, same reasoning as
//  InstallmentCalculatorController::calculate().
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Models\InstallmentCollectionPlan;
use App\Services\InstallmentCollectionPlanScheduler;
use App\Services\InstallmentPlanUsage;
use App\Services\InstallmentScheduleGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

class InstallmentCollectionPlanController extends Controller
{
    public function index(Request $request): Response
    {
        $plans = $request->activeCompany()->installmentCollectionPlans()
            ->orderBy('name')
            ->get()
            ->map(fn (InstallmentCollectionPlan $plan) => [
                'id'          => $plan->id,
                'name'        => $plan->name,
                'description' => $plan->description,
                'summary'     => $this->summarize($plan),
            ]);

        return Inertia::render('Settings/InstallmentPlans/Index', [
            'plans' => $plans,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Settings/InstallmentPlans/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['company_id'] = $request->activeCompany()->id;

        $plan = InstallmentCollectionPlan::create($data);

        return redirect()
            ->route('installment-plans.index')
            ->with('success', __('settings.plan_created', ['name' => $plan->name]));
    }

    public function edit(Request $request, InstallmentCollectionPlan $installmentPlan): Response
    {
        $this->authorizeSameCompany($request, $installmentPlan);

        return Inertia::render('Settings/InstallmentPlans/Edit', [
            'plan' => $installmentPlan->only([
                'id', 'name', 'description',
                'signing_pct', 'signing_month', 'reservation_pct', 'reservation_month',
                'installment_rows',
                'has_annual', 'annual_pct', 'annual_start_month', 'annual_count',
                'has_delivery', 'delivery_pct', 'delivery_start_month', 'delivery_count', 'delivery_interval',
                'has_maintenance', 'maintenance_pct', 'maintenance_start_month', 'maintenance_count', 'maintenance_interval',
            ]),
        ]);
    }

    public function update(Request $request, InstallmentCollectionPlan $installmentPlan): RedirectResponse
    {
        $this->authorizeSameCompany($request, $installmentPlan);

        $installmentPlan->update($this->validated($request));

        return redirect()
            ->route('installment-plans.index')
            ->with('success', __('settings.plan_updated', ['name' => $installmentPlan->name]));
    }

    public function destroy(Request $request, InstallmentCollectionPlan $installmentPlan): RedirectResponse
    {
        $this->authorizeSameCompany($request, $installmentPlan);

        $name = $installmentPlan->name;

        // A plan that studies use cannot be deleted: their sales would turn into cash on signing.
        $studies = InstallmentPlanUsage::studies($installmentPlan);
        if ($studies !== []) {
            $list = implode(', ', array_slice($studies, 0, 5));
            if (count($studies) > 5) {
                $list .= ' +' . (count($studies) - 5);
            }

            return redirect()
                ->route('installment-plans.index')
                ->with('error', __('settings.plan_in_use', ['name' => $name, 'studies' => $list]));
        }

        $installmentPlan->delete();

        return redirect()
            ->route('installment-plans.index')
            ->with('success', __('settings.plan_deleted', ['name' => $name]));
    }

    /**
     * Live preview against a reference price of 100 — lets Create/Edit
     * show the real generated schedule (via the untouched, ported
     * InstallmentScheduleGenerator) before the plan is saved.
     */
    public function preview(Request $request): JsonResponse
    {
        $data = $this->validated($request, forPreview: true);

        try {
            $rows = $this->buildScheduleRows($data, 100.0);

            return response()->json(['success' => true, 'rows' => $rows]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }

    private function buildScheduleRows(array $plan, float $referencePrice): array
    {
        $engineInput = InstallmentCollectionPlanScheduler::toEngineInput($plan, $referencePrice);
        $rows        = InstallmentScheduleGenerator::generateRows($engineInput);

        $rows = array_map(fn (array $row) => [
            'due_type' => $row['due_type'],
            'month'    => InstallmentCollectionPlanScheduler::monthsFromAnchor($row['due_date']),
            'amount'   => $row['amount'],
        ], $rows);

        usort($rows, fn ($a, $b) => $a['month'] <=> $b['month']);

        return $rows;
    }

    private function summarize(InstallmentCollectionPlan $plan): array
    {
        $events = InstallmentCollectionPlanScheduler::expandToWeightedPeriods($plan);

        return [
            'event_count'     => count($events),
            'total_pct'       => round(array_sum(array_column($events, 'pct')), 2),
            'duration_months' => $events === [] ? 0 : max(array_column($events, 'month')),
        ];
    }

    private function authorizeSameCompany(Request $request, InstallmentCollectionPlan $plan): void
    {
        abort_unless($plan->company_id === $request->activeCompany()->id, 404);
    }

    private function validated(Request $request, bool $forPreview = false): array
    {
        $rules = [
            'signing_pct'       => ['nullable', 'numeric', 'min:0', 'max:100'],
            'signing_month'     => ['nullable', 'integer', 'min:0', 'max:600'],
            'reservation_pct'   => ['nullable', 'numeric', 'min:0', 'max:100'],
            'reservation_month' => ['nullable', 'integer', 'min:0', 'max:600'],

            'installment_rows'              => ['nullable', 'array'],
            'installment_rows.*.pct'        => ['nullable', 'numeric', 'min:0', 'max:100'],
            'installment_rows.*.count'      => ['nullable', 'integer', 'min:0', 'max:600'],
            'installment_rows.*.start_month' => ['nullable', 'integer', 'min:0', 'max:600'],
            'installment_rows.*.interval'   => ['nullable', 'in:monthly,quarterly,semi_annually'],

            'has_annual'         => ['nullable', 'boolean'],
            'annual_pct'         => ['nullable', 'numeric', 'min:0', 'max:100'],
            'annual_start_month' => ['nullable', 'integer', 'min:0', 'max:600'],
            'annual_count'       => ['nullable', 'integer', 'min:0', 'max:100'],

            'has_delivery'          => ['nullable', 'boolean'],
            'delivery_pct'          => ['nullable', 'numeric', 'min:0', 'max:100'],
            'delivery_start_month'  => ['nullable', 'integer', 'min:0', 'max:600'],
            'delivery_count'        => ['nullable', 'integer', 'min:0', 'max:600'],
            'delivery_interval'     => ['nullable', 'in:monthly,quarterly,semi_annually'],

            'has_maintenance'          => ['nullable', 'boolean'],
            'maintenance_pct'          => ['nullable', 'numeric', 'min:0', 'max:100'],
            'maintenance_start_month'  => ['nullable', 'integer', 'min:0', 'max:600'],
            'maintenance_count'        => ['nullable', 'integer', 'min:0', 'max:600'],
            'maintenance_interval'     => ['nullable', 'in:monthly,quarterly,semi_annually'],
        ];

        if (!$forPreview) {
            $rules['name']        = ['required', 'string', 'max:255'];
            $rules['description'] = ['nullable', 'string', 'max:2000'];
        }

        $data = $request->validate($rules);

        // a saved plan must collect exactly the whole price (a preview may be incomplete while it is typed)
        if (!$forPreview && round(InstallmentCollectionPlanScheduler::totalPercent($data), 2) !== 100.0) {
            throw ValidationException::withMessages([
                'plan_total' => __('settings.plan_total_not_100', ['total' => round(InstallmentCollectionPlanScheduler::totalPercent($data), 2)]),
            ]);
        }

        return $data;
    }
}
