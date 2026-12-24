<?php

// ══════════════════════════════════════════════════════════════════
//  ProjectLandCostController
//
//  Land Cost — how the company pays for the land. Three optional parts,
//  each switched on or off, any mix:
//
//   1. Cash          the amount and its payment terms. They live on the land
//                    record(s) already in the database (project_lands, or
//                    compound_lands per phase), so no study loses its land cost.
//   2. Units         units handed to the landowner (phase → property → unit
//                    type → count). They leave the units available for sale
//                    or rent. Their cost is their construction cost — worked
//                    out later, once Construction exists.
//   3. Share of sales  a % of the sales for one phase, or for all phases.
//
//  A part that is switched OFF is left exactly as it was saved. Saving goes
//  on to Governmental & Setup Expenses.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectLand;
use App\Services\LandCostService;
use App\Services\LandSplitService;
use App\Support\CompanyRules;
use App\Services\PaymentModeSchedule;
use App\Support\LandLoanTerms;
use App\Support\OpenedVersion;
use App\Support\PropertyMeasures;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProjectLandCostController extends Controller
{
    public function edit(Request $request, Project $project): Response
    {
        $this->authorizeSameCompany($request, $project);

        $phases = $project->setup_type === 'compound'
            ? $project->compoundLands()->get()->map(fn ($l) => [
                'id' => $l->id, 'name' => $l->name, 'land_area_sqm' => (float) $l->land_area_sqm,
                'land_share_percent' => $l->land_share_percent !== null ? (float) $l->land_share_percent : null,
                'total_land_cost' => (float) $l->total_land_cost,
            ])->values()
            : collect();

        return Inertia::render('Projects/LandCost/Edit', [
            'project' => [
                'id' => $project->id, 'name' => $project->name, 'currency' => $project->currency,
                'start_month' => $project->start_month?->format('Y-m'),
                'setup_type' => $project->setup_type, 'land_mode' => $project->land_mode,
            ],
            'flags' => [
                'cash' => (bool) $project->land_pay_cash,
                'units' => (bool) $project->land_pay_units,
                'sales' => (bool) $project->land_pay_sales,
            ],
            'lands' => $this->cashLands($project)->map(fn (array $l) => $l['data'])->values(),
            'version' => $this->version($project),
            'phases' => $phases,
            'unitOptions' => LandCostService::unitOptions($project)->values(),
            'swaps' => $project->landUnitSwaps()->get()->map(fn ($s) => [
                'phase_id' => $s->phase_id, 'building_id' => $s->building_id, 'unit_name' => $s->unit_name,
                'floor_type_id' => $s->floor_type_id, 'project_type' => $s->project_type,
                'saleable_area_sqm' => (float) $s->saleable_area_sqm, 'units' => (int) $s->units,
            ])->values(),
            'shares' => $project->landSalesShares()->get()->map(fn ($s) => [
                'phase_id' => $s->phase_id, 'percent' => (float) $s->percent,
            ])->values(),
            'activityLand' => $this->activityLand($project),
            'defaultBasis' => $project->service_default_basis ?: 'land_area',
            'installmentPlans' => $request->activeCompany()->installmentCollectionPlans()->orderBy('name')->get(['id', 'name']),
            'sectionStatus' => $this->sectionStatus($project),
        ]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);

        $input = $request->validate([
            'pay_cash'  => ['required', 'boolean'],
            'pay_units' => ['required', 'boolean'],
            'pay_sales' => ['required', 'boolean'],
            'lands'     => ['nullable', 'array', 'max:100'],
            'swaps'     => ['nullable', 'array', 'max:300'],
            'shares'    => ['nullable', 'array', 'max:100'],
        ]);

        $cashLands = $input['pay_cash'] ? $this->validatedCash($input['lands'] ?? [], $project) : [];
        $swaps = $input['pay_units'] ? $this->validatedSwaps($input['swaps'] ?? [], $project) : null;
        $shares = $input['pay_sales'] ? $this->validatedShares($input['shares'] ?? [], $project) : null;

        // Everything passed: now save, all or nothing (a failure halfway keeps what was there before).
        DB::transaction(function () use ($request, $project, $input, $cashLands, $swaps, $shares) {
            OpenedVersion::check($request->input('version'), $project, fn () => $this->version($project));

            $project->update([
                'land_pay_cash' => $input['pay_cash'], 'land_pay_units' => $input['pay_units'], 'land_pay_sales' => $input['pay_sales'],
            ]);

            foreach ($cashLands as $item) {
                $item['model']->update($item['values']);
            }
            if ($cashLands && $project->setup_type === 'compound') {
                LandSplitService::apply($project->refresh());   // the whole land's cost changed: re-split the phases
            }

            if ($swaps !== null) {
                $project->landUnitSwaps()->delete();
                foreach ($swaps as $i => $row) {
                    $project->landUnitSwaps()->create($row + ['sort_order' => $i]);
                }
            }
            if ($shares !== null) {
                $project->landSalesShares()->delete();
                foreach ($shares as $i => $row) {
                    $project->landSalesShares()->create($row + ['sort_order' => $i]);
                }
            }
        });

        return redirect()->route('projects.setup-expenses.edit', $project)
            ->with('success', __('projects.land_cost_saved'));
    }

    /** Everything this page saves: how the land is paid, the cash terms, the units given and the shares of sales. */
    private function version(Project $project): string
    {
        return OpenedVersion::ofValues([
            Project::whereKey($project->id)->first(['land_pay_cash', 'land_pay_units', 'land_pay_sales'])->toArray(),
            $this->cashLands($project)->map(fn (array $l) => Arr::except($l['data'], ['name', 'land_area_sqm']))->all(),       // typed on other pages
            OpenedVersion::of($project->landUnitSwaps()->get()),
            OpenedVersion::of($project->landSalesShares()->get()),
        ]);
    }

    // ── Cash ─────────────────────────────────────────────────────

    /** The land record(s) that hold the cash amount and payment terms: the whole land, or one per phase. */
    private function cashLands(Project $project)
    {
        $items = collect();

        if ($project->setup_type === 'compound' && $project->land_mode !== 'whole') {
            foreach ($project->compoundLands()->get() as $land) {
                $items->push(['key' => 'phase-' . $land->id, 'model' => $land, 'data' => $this->landData('phase-' . $land->id, $land->name, $land)]);
            }
        } elseif ($land = $project->land()->first()) {
            $items->push(['key' => 'project', 'model' => $land, 'data' => $this->landData('project', null, $land)]);
        }

        return $items;
    }

    private function landData(string $key, ?string $name, $land): array
    {
        return [
            'key' => $key, 'name' => $name,
            'land_area_sqm' => (float) $land->land_area_sqm,
            'total_land_cost' => (float) $land->total_land_cost,
            'land_purchase_month_offset' => $land->land_purchase_month_offset ?? 0,
            'payment_mode' => $land->payment_mode,
            'cash_month_offset' => $land->cash_month_offset,
            'installment_plan_id' => $land->installment_plan_id,
            'installment_start_month_offset' => $land->installment_start_month_offset,
            'loan_down_payment_percent' => $land->loan_down_payment_percent,
            'loan_annual_rate' => $land->loan_annual_rate,
            'loan_term_months' => $land->loan_term_months,
            'loan_installment_interval' => $land->loan_installment_interval,
            'loan_disbursement_month_offset' => $land->loan_disbursement_month_offset,
            'loan_schedule_type' => $land->loan_schedule_type ?: 'normal',
            'loan_grace_months' => (int) $land->loan_grace_months,
            'loan_step_pct' => $land->loan_step_pct,
            'loan_step_interval' => $land->loan_step_interval ?: 'annual',
            'loan_payment_timing' => $land->loan_payment_timing ?: 'end',
            'loan_rate_changes' => $land->loan_rate_changes ?? [],
            'customized_rows' => $land->customized_rows ?? [],
        ];
    }

    private function termRules(): array
    {
        return [
            'total_land_cost'                => ['required', 'numeric', 'min:0'],
            'land_purchase_month_offset'     => ['required', 'integer', 'min:0'],
            'payment_mode'                   => ['required', Rule::in(['cash', 'installments', 'loan', 'customized'])],
            'cash_month_offset'              => ['required_if:payment_mode,cash', 'nullable', 'integer', 'min:0'],
            'installment_plan_id'            => ['required_if:payment_mode,installments', 'nullable', 'integer', CompanyRules::exists('installment_collection_plans')],
            'installment_start_month_offset' => ['required_if:payment_mode,installments', 'nullable', 'integer', 'min:0'],
            'loan_down_payment_percent'      => ['required_if:payment_mode,loan', 'nullable', 'numeric', 'min:0', 'max:100'],
            'loan_annual_rate'               => ['required_if:payment_mode,loan', 'nullable', 'numeric', 'min:0', 'max:100'],
            'loan_term_months'               => ['required_if:payment_mode,loan', 'nullable', 'integer', 'min:1', 'max:' . LandLoanTerms::MAX_MONTHS],
            'loan_installment_interval'      => ['required_if:payment_mode,loan', 'nullable', Rule::in(['monthly', 'quarterly', 'semi_annual'])],
            'loan_disbursement_month_offset' => ['required_if:payment_mode,loan', 'nullable', 'integer', 'min:0'],
            ...LandLoanTerms::rules(),
            'customized_rows'                => ['required_if:payment_mode,customized', 'nullable', 'array'],
            'customized_rows.*.month_offset' => ['required', 'integer', 'min:0'],
            'customized_rows.*.percent'      => ['nullable', 'numeric', 'min:0', 'max:100'],
            'customized_rows.*.amount'       => ['required', 'numeric', 'min:0'],
        ];
    }

    /** @return array<int, array{model: mixed, values: array}> */
    private function validatedCash(array $rows, Project $project): array
    {
        $byKey = $this->cashLands($project)->keyBy('key');
        $out = [];
        $errors = [];

        foreach ($rows as $i => $row) {
            $item = $byKey->get($row['key'] ?? null);
            if (!$item) {
                continue;   // not a land of this study: ignore it
            }
            // rate changes of a loan that is not used are not looked at
            if (($row['payment_mode'] ?? null) !== 'loan') {
                unset($row['loan_rate_changes']);
            }
            $v = Validator::make($row, $this->termRules(), ['loan_term_months.max' => __('projects.loan_term_too_long')]);
            $v->after(function ($v) use ($row) {
                // customized payments must add up to the land's price
                if (($row['payment_mode'] ?? null) === 'customized' && is_array($row['customized_rows'] ?? null)
                    && ! PaymentModeSchedule::customizedMatches($row['customized_rows'], (float) ($row['total_land_cost'] ?? 0))) {
                    $v->errors()->add('customized_rows', __('projects.customized_total'));
                }
                if (($row['payment_mode'] ?? null) === 'loan') {
                    LandLoanTerms::checkGraceAndStep($v, $row);
                }
            });
            if ($v->fails()) {
                foreach ($v->errors()->messages() as $field => $messages) {
                    $errors["lands.$i.$field"] = $messages[0];
                }
                continue;
            }
            $d = $v->validated();
            $mode = $d['payment_mode'];
            $out[] = ['model' => $item['model'], 'values' => [
                'total_land_cost'                => $d['total_land_cost'],
                'land_purchase_month_offset'     => $d['land_purchase_month_offset'],
                'payment_mode'                   => $mode,
                'cash_month_offset'              => $d['cash_month_offset'] ?? null,
                'installment_plan_id'            => $d['installment_plan_id'] ?? null,
                'installment_start_month_offset' => $d['installment_start_month_offset'] ?? null,
                'loan_down_payment_percent'      => $d['loan_down_payment_percent'] ?? null,
                // The loan is always the rest of the land after the down payment — never typed.
                'loan_amount'                    => $mode === 'loan'
                    ? round($d['total_land_cost'] * (1 - (float) ($d['loan_down_payment_percent'] ?? 0) / 100), 2) : null,
                'loan_annual_rate'               => $d['loan_annual_rate'] ?? null,
                'loan_term_months'               => $d['loan_term_months'] ?? null,
                'loan_installment_interval'      => $d['loan_installment_interval'] ?? ($item['model'] instanceof ProjectLand ? 'monthly' : null),
                'loan_disbursement_month_offset' => $d['loan_disbursement_month_offset'] ?? null,
                ...($mode === 'loan' ? LandLoanTerms::clean($d) : LandLoanTerms::none()),
                'customized_rows'                => $d['customized_rows'] ?? null,
            ]];
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    // ── Units ────────────────────────────────────────────────────

    /** @return array<int, array> rows ready to save */
    private function validatedSwaps(array $rows, Project $project): array
    {
        $validator = Validator::make(['swaps' => $rows], [
            'swaps.*.building_id'       => ['required', 'integer'],
            'swaps.*.unit_name'         => ['required', 'string', 'max:255'],
            'swaps.*.floor_type_id'     => ['nullable', 'integer'],
            'swaps.*.project_type'      => ['required', 'string', 'max:50'],
            'swaps.*.saleable_area_sqm' => ['required', 'numeric', 'min:0'],
            'swaps.*.units'             => ['required', 'integer', 'min:1', 'max:1000000'],
        ]);
        $validator->validate();

        $totals = LandCostService::unitTotals($project);
        $asked = [];     // option key => units asked so far
        $out = [];
        $errors = [];

        foreach (($validator->validated()['swaps'] ?? []) as $i => $row) {
            $option = $totals->first(fn (array $o) => $o['building_id'] === (int) $row['building_id']
                && $o['unit_name'] === $row['unit_name']
                && $o['floor_type_id'] === (isset($row['floor_type_id']) ? (int) $row['floor_type_id'] : null)
                && $o['project_type'] === $row['project_type']
                && abs($o['saleable_area_sqm'] - (float) $row['saleable_area_sqm']) < 0.01);

            if (!$option) {
                $errors["swaps.$i.unit_name"] = __('projects.land_cost_unit_missing');
                continue;
            }

            $asked[$option['key']] = ($asked[$option['key']] ?? 0) + (int) $row['units'];
            if ($asked[$option['key']] > $option['total']) {
                $errors["swaps.$i.units"] = __('projects.land_cost_units_too_many', ['total' => $option['total']]);
                continue;
            }

            // Phase, property name and unit type come from the study itself — never from the browser.
            $out[] = [
                'phase_id'          => $option['phase_id'],
                'building_id'       => $option['building_id'],
                'building_name'     => $option['building_name'],
                'unit_name'         => $option['unit_name'],
                'floor_type_id'     => $option['floor_type_id'],
                'project_type'      => $option['project_type'],
                'saleable_area_sqm' => $option['saleable_area_sqm'],
                'units'             => (int) $row['units'],
            ];
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    // ── Share of sales ───────────────────────────────────────────

    /** @return array<int, array{phase_id: ?int, percent: float}> */
    private function validatedShares(array $rows, Project $project): array
    {
        $validator = Validator::make(['shares' => $rows], [
            'shares.*.phase_id' => ['nullable', 'integer'],
            'shares.*.percent'  => ['required', 'numeric', 'min:0.01', 'max:100'],
        ]);
        $validator->validate();

        $phaseIds = $project->setup_type === 'compound' ? $project->compoundLands()->pluck('id')->map(fn ($i) => (int) $i)->all() : [];
        $out = [];
        $errors = [];

        foreach (($validator->validated()['shares'] ?? []) as $i => $row) {
            $phaseId = isset($row['phase_id']) && $row['phase_id'] !== '' ? (int) $row['phase_id'] : null;
            if ($phaseId !== null && !in_array($phaseId, $phaseIds, true)) {
                $errors["shares.$i.phase_id"] = __('projects.land_cost_phase_missing');
                continue;
            }
            $out[] = ['phase_id' => $phaseId, 'percent' => round((float) $row['percent'], 2)];
        }

        if (!$errors && ($problem = LandCostService::salesShareProblem($out))) {
            $errors['shares'] = __('projects.' . $problem);
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    // ── Land per activity (read-only picture) ────────────────────

    /**
     * One block per land (the whole land, or one per phase): the share of land and the areas of every
     * activity. The areas come from the properties when there are any, otherwise from what was typed
     * in Service & Common Areas. The page turns them into money, live, with the land cost typed on it.
     */
    private function activityLand(Project $project)
    {
        $blocks = $project->setup_type === 'compound'
            ? $project->compoundLands()->get()->map(fn ($l) => ['phase' => $l, 'phase_id' => $l->id, 'name' => $l->name, 'area' => (float) $l->land_area_sqm,
                'buildings' => $l->buildings()->with(['floors.units', 'wholeUnit'])->get()])
            : collect([['phase' => null, 'phase_id' => null, 'name' => null, 'area' => (float) ($project->land()->first()?->land_area_sqm ?? 0),
                'buildings' => $project->buildings()->with(['floors.units', 'wholeUnit'])->get()]]);

        return $blocks->map(function (array $b) use ($project) {
            $fromProps = PropertyMeasures::byCategory($b['buildings']);
            $rows = $project->landUses()->where('compound_land_id', $b['phase_id'])->get()->map(function ($u) use ($fromProps) {
                $p = $fromProps[$u->category] ?? null;

                return [
                    'category'           => $u->category,
                    'land_share_percent' => $u->land_share_percent !== null ? (float) $u->land_share_percent : null,
                    'planned_bua'        => $p && $p['bua'] > 0 ? $p['bua'] : ($u->planned_bua !== null ? (float) $u->planned_bua : null),
                    'planned_sellable'   => $p && $p['sellable'] > 0 ? $p['sellable'] : ($u->planned_sellable !== null ? (float) $u->planned_sellable : null),
                ];
            })->values();

            return ['phase_id' => $b['phase_id'], 'name' => $b['name'], 'land_area_sqm' => $b['area'], 'rows' => $rows];
        })->values();
    }

    private function sectionStatus(Project $project): array
    {
        return [
            'study_info' => true,
            'land_cost'  => $project->landUnitSwaps()->exists() || $project->landSalesShares()->exists()
                || LandCostService::cashEntered($project) > 0,
        ];
    }

    private function authorizeSameCompany(Request $request, Project $project): void
    {
        abort_unless($project->company_id === $request->activeCompany()->id, 404);
    }
}
