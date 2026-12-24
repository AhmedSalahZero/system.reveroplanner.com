<?php

// ══════════════════════════════════════════════════════════════════
//  ProjectCashFlowController
//
//  Project Cash Flow — the cash of the whole project, month by month (the page groups it by
//  month, quarter or calendar year): what comes in from customers and tenants, what goes out
//  for land, setup, construction, soft cost and expenses, the financing (land loan, equity,
//  development loan) and the cash left in the bank.
//
//  Read-only: the numbers come from StudyService::cashFlow, which uses the saved Funding.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectFunding;
use App\Services\StudyService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProjectCashFlowController extends Controller
{
    public function edit(Request $request, Project $project): Response
    {
        abort_unless($project->company_id === $request->activeCompany()->id, 404);

        return Inertia::render('Projects/CashFlow/Edit', [
            'project' => [
                'id' => $project->id, 'name' => $project->name, 'currency' => $project->currency,
                'start_month' => $project->start_month?->format('Y-m'), 'duration_months' => (int) $project->duration_months,
                'setup_type' => $project->setup_type,
            ],
            'cashFlow' => StudyService::cashFlow($project),
            'fundingSaved' => ProjectFunding::where('project_id', $project->id)->exists(),
            'sectionStatus' => [
                'study_info'  => true,
                'land'        => $project->land()->exists() || $project->compoundLands()->exists(),
                'buildings'   => $project->buildings()->exists() || $project->compoundLands()->whereHas('buildings')->exists(),
                'price_cards' => $project->priceCards()->exists(),
                'sales_plan'  => $project->salesPlans()->exists(),
                'rent_plan'   => $project->rentPlans()->exists(),
                'funding'     => ProjectFunding::where('project_id', $project->id)->exists(),
            ],
        ]);
    }
}
