<?php

// ══════════════════════════════════════════════════════════════════
//  ProjectFundingController
//
//  Funding — how the money the project needs is covered:
//    • the app shows the project's PEAK FUNDING NEED (the deepest the cash goes below zero)
//    • the owner chooses the LOAN % of the need before the loan (never over 100) and its terms; the equity is
//      worked out: it is what is left, plus the loan's interest, so there is never a funding gap.
//      (equity_percent is saved as 100 − the loan %, only for reference.) A cushion % is added to the equity
//      and kept in the bank
//    • ONE development loan, with the same loan types and terms as the land loan
//
//  The numbers come from StudyService::funding (the same ones the Results will use);
//  preview() answers the page while the user types.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectFunding;
use App\Services\StudyService;
use App\Support\LandLoanTerms;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProjectFundingController extends Controller
{
    public function edit(Request $request, Project $project): Response
    {
        $this->authorizeSameCompany($request, $project);

        return Inertia::render('Projects/Funding/Edit', [
            'project' => [
                'id' => $project->id, 'name' => $project->name, 'currency' => $project->currency,
                'start_month' => $project->start_month?->format('Y-m'), 'duration_months' => (int) $project->duration_months,
                'setup_type' => $project->setup_type,
            ],
            'settings' => ProjectFunding::forProject($project),
            'saved' => ProjectFunding::where('project_id', $project->id)->exists(),
            'funding' => $this->slim(StudyService::funding($project)),
            'sectionStatus' => $this->sectionStatus($project),
        ]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);

        $data = $this->checked($request);

        ProjectFunding::updateOrCreate(['project_id' => $project->id], $this->cleaned($data));

        return redirect()->route('projects.funding.edit', $project)->with('success', __('projects.funding_saved'));
    }

    /** Live numbers while the user types (nothing is saved). */
    public function preview(Request $request, Project $project): JsonResponse
    {
        $this->authorizeSameCompany($request, $project);

        $data = $this->checked($request);

        return response()->json($this->slim(StudyService::funding($project, $this->cleaned($data))));
    }

    // ── Helpers ──────────────────────────────────────────────────

    private function checked(Request $request): array
    {
        return Validator::make($request->all(), $this->rules())->after(function ($v) use ($request) {
            // a study that borrows nothing does not use the loan boxes
            if ((float) $request->input('loan_percent') > 0) {
                LandLoanTerms::checkGraceAndStep($v, $request->all());
            }
        })->validate();
    }

    private function rules(): array
    {
        return [
                        'loan_percent'                   => ['required', 'numeric', 'min:0', 'max:100'],
            'cushion_percent'                => ['required', 'numeric', 'min:0', 'max:100'],
            'equity_month_offset'            => ['required', 'integer', 'min:0', 'max:600'],
            'loan_annual_rate'               => ['required', 'numeric', 'min:0', 'max:100'],
            'loan_term_months'               => ['required', 'integer', 'min:1', 'max:600'],
            'loan_installment_interval'      => ['required', Rule::in(['monthly', 'quarterly', 'semi_annual'])],
            'loan_disbursement_month_offset' => ['required', 'integer', 'min:0', 'max:600'],
        ] + LandLoanTerms::rules();
    }

    private function cleaned(array $d): array
    {
        return [
            'equity_percent' => round(100 - (float) $d['loan_percent'], 2), 'loan_percent' => round((float) $d['loan_percent'], 2),
            'cushion_percent' => round((float) $d['cushion_percent'], 2), 'equity_month_offset' => (int) $d['equity_month_offset'],
            'loan_annual_rate' => round((float) $d['loan_annual_rate'], 3), 'loan_term_months' => (int) $d['loan_term_months'],
            'loan_installment_interval' => $d['loan_installment_interval'], 'loan_disbursement_month_offset' => (int) $d['loan_disbursement_month_offset'],
        ] + LandLoanTerms::clean($d);
    }

    /** What the page needs (not the settings it already holds). */
    private function slim(array $f): array
    {
        unset($f['settings']);

        return $f;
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
            'funding'     => ProjectFunding::where('project_id', $project->id)->exists(),
        ];
    }

    private function authorizeSameCompany(Request $request, Project $project): void
    {
        abort_unless($project->company_id === $request->activeCompany()->id, 404);
    }
}
