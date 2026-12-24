<?php

// New — vero-property has no standalone page for InstallmentScheduleGenerator
// (it's only ever called from inside a Property's installment-plan CRUD).
// This gives it the same kind of standalone "tool" page LoanEngineController
// gives the Loan Engine: type in a plan, get a schedule back, nothing else
// attached. index() renders the page; calculate() is a plain JSON endpoint
// the page calls directly via axios, same reasoning as the Loan Engine —
// a scratch calculation isn't a page-state change worth Inertia history.

namespace App\Http\Controllers;

use App\Services\InstallmentScheduleGenerator;
use Illuminate\Http\Request;
use Inertia\Inertia;

class InstallmentCalculatorController extends Controller
{
    public function index()
    {
        return Inertia::render('InstallmentCalculator/Index');
    }

    public function calculate(Request $request)
    {
        $validated = $request->validate([
            'signing_amount'             => ['nullable', 'numeric', 'min:0'],
            'signing_date'               => ['nullable', 'string'],
            'reservation_amount'         => ['nullable', 'numeric', 'min:0'],
            'reservation_date'           => ['nullable', 'string'],

            'installment_rows'                    => ['nullable', 'array'],
            'installment_rows.*.amount'           => ['nullable', 'numeric', 'min:0'],
            'installment_rows.*.count'            => ['nullable', 'integer', 'min:0', 'max:600'],
            'installment_rows.*.start_date'       => ['nullable', 'string'],
            'installment_rows.*.interval'         => ['nullable', 'in:monthly,quarterly,semi_annually'],

            'has_annual'          => ['nullable', 'boolean'],
            'annual_start_date'   => ['nullable', 'string'],
            'annual_amount'       => ['nullable', 'numeric', 'min:0'],
            'annual_count'        => ['nullable', 'integer', 'min:0', 'max:100'],

            'has_delivery'          => ['nullable', 'boolean'],
            'delivery_start_date'   => ['nullable', 'string'],
            'delivery_amount'       => ['nullable', 'numeric', 'min:0'],
            'delivery_count'        => ['nullable', 'integer', 'min:0', 'max:600'],
            'delivery_interval'     => ['nullable', 'in:monthly,quarterly,semi_annually'],

            'has_maintenance'          => ['nullable', 'boolean'],
            'maintenance_start_date'   => ['nullable', 'string'],
            'maintenance_amount'       => ['nullable', 'numeric', 'min:0'],
            'maintenance_count'        => ['nullable', 'integer', 'min:0', 'max:600'],
            'maintenance_interval'     => ['nullable', 'in:monthly,quarterly,semi_annually'],
        ]);

        try {
            $rows = InstallmentScheduleGenerator::generateRows($validated);

            return response()->json(['success' => true, 'rows' => $rows]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }
}
