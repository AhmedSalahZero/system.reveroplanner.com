<?php

// ══════════════════════════════════════════════════════════════════
//  InstallmentPriceTestController
//
//  Standalone tool (Tools sidebar, like Loan/Installment Calculator):
//  pick a saved Installment Collection Plan, enter a cash price and
//  an annual rate, get back the PV-neutral recommended installment
//  price plus the full resulting schedule at that price. See
//  App\Services\InstallmentPricingEngine for the formula and its
//  documented limits.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Models\InstallmentCollectionPlan;
use App\Services\InstallmentCollectionPlanScheduler;
use App\Services\InstallmentPricingEngine;
use App\Services\InstallmentScheduleGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InstallmentPriceTestController extends Controller
{
    public function index(Request $request): Response
    {
        $plans = $request->activeCompany()->installmentCollectionPlans()
            ->orderBy('name')
            ->get(['id', 'name']);

        return Inertia::render('Tools/PriceTest/Index', [
            'plans' => $plans,
        ]);
    }

    public function calculate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'plan_id'     => ['required', 'integer'],
            'cash_price'  => ['required', 'numeric', 'min:0'],
            'annual_rate' => ['required', 'numeric', 'min:-50', 'max:100'], // percent, e.g. 12 for 12%
        ]);

        $plan = InstallmentCollectionPlan::where('company_id', $request->activeCompany()->id)
            ->find($data['plan_id']);

        if (!$plan) {
            return response()->json(['success' => false, 'error' => __('settings.plan_not_found')], 404);
        }

        $weightedPeriods = InstallmentCollectionPlanScheduler::expandToWeightedPeriods($plan);

        if ($weightedPeriods === []) {
            return response()->json(['success' => false, 'error' => __('settings.plan_empty')], 422);
        }

        $result = InstallmentPricingEngine::recommendedPrice(
            (float) $data['cash_price'],
            $weightedPeriods,
            ((float) $data['annual_rate']) / 100,
        );

        // Full dated schedule at the recommended price, for display.
        $engineInput = InstallmentCollectionPlanScheduler::toEngineInput($plan, $result['recommended_price']);
        $rows        = InstallmentScheduleGenerator::generateRows($engineInput);
        $rows        = array_map(fn (array $row) => [
            'due_type' => $row['due_type'],
            'month'    => InstallmentCollectionPlanScheduler::monthsFromAnchor($row['due_date']),
            'amount'   => $row['amount'],
        ], $rows);
        usort($rows, fn ($a, $b) => $a['month'] <=> $b['month']);

        return response()->json([
            'success' => true,
            'cash_price' => (float) $data['cash_price'],
            'pricing' => $result,
            'rows'    => $rows,
        ]);
    }
}
