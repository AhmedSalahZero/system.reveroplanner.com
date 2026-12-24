<?php

// Standalone "tool" page for ExpenseScheduleEngine, same reasoning as
// InstallmentCalculatorController: index() renders the page, calculate()
// is a plain JSON endpoint the page calls directly via axios — a
// scratch calculation isn't a page-state change worth Inertia history.

namespace App\Http\Controllers;

use App\Services\ExpenseScheduleEngine;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ExpensePlannerController extends Controller
{
    public function index()
    {
        return Inertia::render('ExpensePlanner/Index');
    }

    public function calculate(Request $request)
    {
        $validated = $request->validate([
            'months'                        => ['nullable', 'integer', 'min:1', 'max:120'],
            'start_month'                   => ['nullable', 'string'],
            'monthly_revenue'                => ['nullable', 'array'],
            'monthly_revenue.*'              => ['nullable', 'numeric'],

            // Drives 'percentage_collection' rows — collection is
            // derived from monthly_revenue via PaymentTermsEngine,
            // not a second directly-typed-in array.
            'collection_terms'                       => ['nullable', 'array'],
            'collection_terms.preset'                 => ['nullable', 'in:cash,advance,net30,net60,net90,quarterly,semi_annual,annual,custom'],
            'collection_terms.advance_pct'            => ['nullable', 'numeric', 'min:0', 'max:100'],
            'collection_terms.tranches'               => ['nullable', 'array'],
            'collection_terms.tranches.*.pct'         => ['nullable', 'numeric', 'min:0', 'max:100'],
            'collection_terms.tranches.*.days'        => ['nullable', 'integer', 'min:0'],

            'rows'                           => ['nullable', 'array'],
            'rows.*.label'                   => ['nullable', 'string', 'max:255'],
            'rows.*.type'                    => ['required', 'in:percentage_revenue,percentage_collection,fixed_recurring,one_time,per_employee,cost_per_unit'],
            'rows.*.rate'                    => ['nullable', 'numeric'],
            'rows.*.amount'                  => ['nullable', 'numeric'],
            'rows.*.headcount'               => ['nullable', 'numeric', 'min:0'],
            'rows.*.quantity'                => ['nullable', 'numeric', 'min:0'],
            'rows.*.unit_label'              => ['nullable', 'string', 'max:100'],
            'rows.*.frequency'               => ['nullable', 'in:monthly,quarterly,semi_annual,annual'],
            'rows.*.amortization_months'     => ['nullable', 'integer', 'min:1', 'max:120'],
            'rows.*.start_month'             => ['nullable', 'string'],
            'rows.*.end_month'               => ['nullable', 'string'],
            'rows.*.annual_increase_pct'     => ['nullable', 'numeric'],
        ]);

        try {
            $result = ExpenseScheduleEngine::generate($validated);

            return response()->json(['success' => true, 'data' => $result]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }
}
