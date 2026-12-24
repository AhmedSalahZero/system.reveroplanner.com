<?php

// ══════════════════════════════════════════════════════════════════
//  PaymentSchedulePreviewController
//
//  Powers the "See Payment Schedule" button on PaymentTermsPicker —
//  one endpoint, dispatches by mode, reuses the existing engines
//  exactly as built (InstallmentCollectionPlanScheduler +
//  InstallmentScheduleGenerator for Installments, LoanEngine for
//  Loan). Nothing here is persisted — computed live from whatever
//  the user currently has entered, per the "compute live, don't
//  persist yet" decision.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Support\CompanyRules;
use App\Models\InstallmentCollectionPlan;
use App\Services\InstallmentCollectionPlanScheduler;
use App\Services\InstallmentScheduleGenerator;
use App\Services\LoanEngine;
use App\Support\LandLoanTerms;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PaymentSchedulePreviewController extends Controller
{
    public function preview(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'mode'                             => ['required', Rule::in(['cash', 'installments', 'loan', 'customized'])],
            'anchor_month'                      => ['required', 'date_format:Y-m'],
            'total_amount'                       => ['required', 'numeric', 'min:0'],

            'cash_month_offset'                  => ['nullable', 'integer', 'min:0'],

            'installment_plan_id'                => ['nullable', 'integer', CompanyRules::exists('installment_collection_plans')],
            'installment_start_month_offset'     => ['nullable', 'integer', 'min:0'],

            'loan_down_payment_percent'           => ['nullable', 'numeric', 'min:0', 'max:100'],
            'loan_annual_rate'                    => ['nullable', 'numeric', 'min:0'],
            'loan_term_months'                    => ['nullable', 'integer', 'min:1', 'max:' . LandLoanTerms::MAX_MONTHS],
            'loan_installment_interval'           => ['nullable', Rule::in(['monthly', 'quarterly', 'semi_annual'])],
            'loan_disbursement_month_offset'      => ['nullable', 'integer', 'min:0'],
            ...LandLoanTerms::rules(),

            'customized_rows'                     => ['nullable', 'array'],
            'customized_rows.*.month_offset'      => ['required', 'integer', 'min:0'],
            'customized_rows.*.amount'            => ['required', 'numeric', 'min:0'],
        ], ['loan_term_months.max' => __('projects.loan_term_too_long')]);
        $validator->after(function ($v) use ($request) {
            if ($request->input('mode') === 'loan' && $request->filled('loan_term_months')) {
                LandLoanTerms::checkGraceAndStep($v, $request->all());
            }
        });
        $data = $validator->validate();

        $anchor = Carbon::parse($data['anchor_month'] . '-01');

        $rows = match ($data['mode']) {
            'cash'         => $this->cashSchedule($data, $anchor),
            'installments' => $this->installmentsSchedule($data, $anchor, $request),
            'loan'         => $this->loanSchedule($data, $anchor),
            'customized'   => $this->customizedSchedule($data, $anchor),
        };

        return response()->json(['rows' => $rows]);
    }

    private function cashSchedule(array $data, Carbon $anchor): array
    {
        $date = $anchor->copy()->addMonths((int) ($data['cash_month_offset'] ?? 0));

        return [[
            'date'   => $date->format('m/Y'),
            'label'  => 'Cash payment',
            'amount' => round($data['total_amount'], 2),
        ]];
    }

    private function installmentsSchedule(array $data, Carbon $anchor, Request $request): array
    {
        if (empty($data['installment_plan_id'])) return [];

        $plan = InstallmentCollectionPlan::query()
            ->where('id', $data['installment_plan_id'])
            ->where('company_id', $request->activeCompany()->id)
            ->firstOrFail();

        $startAnchor = $anchor->copy()->addMonths((int) ($data['installment_start_month_offset'] ?? 0));

        $engineInput = InstallmentCollectionPlanScheduler::toEngineInput($plan, (float) $data['total_amount'], $startAnchor);
        $rows        = InstallmentScheduleGenerator::generateRows($engineInput);

        return array_map(fn ($row) => [
            'date'   => $row['due_date'] ?? null,
            'label'  => ucfirst($row['due_type'] ?? ''),
            'amount' => $row['amount'] ?? 0,
        ], $rows);
    }

    private function loanSchedule(array $data, Carbon $anchor): array
    {
        $downPct   = (float) ($data['loan_down_payment_percent'] ?? 0);
        $principal = round($data['total_amount'] * (1 - $downPct / 100), 2);

        if ($principal <= 0 || empty($data['loan_term_months'])) return [];

        $disbDate = $anchor->copy()->addMonths((int) ($data['loan_disbursement_month_offset'] ?? 0));

        // The percentages are typed as the user knows them (12 = 12%); LandLoanTerms turns them into what the engine takes.
        $result = LoanEngine::generate(LandLoanTerms::engineParams($data, $principal, $disbDate));

        // Cash only: the months a quarterly or semi-annual loan merely accrues interest carry no payment.
        $rows = array_values(array_filter($result['schedule'], fn ($row) => ($row['row_type'] ?? '') !== 'accrual'));

        return array_map(fn ($row) => [
            'date'   => isset($row['date']) ? Carbon::parse($row['date'])->format('m/Y') : null,
            'label'  => $row['note'] ?: ($row['row_type'] === 'disbursement' ? 'Disbursement' : 'Installment'),
            'amount' => $row['row_type'] === 'disbursement' ? -$row['disbursement'] : $row['installment'],
        ], $rows);
    }

    private function customizedSchedule(array $data, Carbon $anchor): array
    {
        return array_map(function ($row) use ($anchor) {
            $date = $anchor->copy()->addMonths((int) $row['month_offset']);

            return [
                'date'   => $date->format('m/Y'),
                'label'  => 'Payment',
                'amount' => round($row['amount'], 2),
            ];
        }, $data['customized_rows'] ?? []);
    }
}
