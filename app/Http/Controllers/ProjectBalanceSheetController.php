<?php

// ══════════════════════════════════════════════════════════════════
//  ProjectBalanceSheetController
//
//  Balance Sheet — what the project owns, owes and is worth at the end of every month, on the same basis as the
//  Income Statement (interest during construction is added to the cost of the units, or expensed with
//  ?interest=expense). Assets always equal liabilities plus equity; a warning shows if they ever do not.
//
//  Read-only: the numbers come from StudyService::balanceSheet.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectFunding;
use App\Services\StudyService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProjectBalanceSheetController extends Controller
{
    public function edit(Request $request, Project $project): Response
    {
        abort_unless($project->company_id === $request->activeCompany()->id, 404);

        $interest = $request->query('interest') === 'expense' ? 'expense' : 'capitalise';

        return Inertia::render('Projects/BalanceSheet/Edit', [
            'project' => [
                'id' => $project->id, 'name' => $project->name, 'currency' => $project->currency,
                'start_month' => $project->start_month?->format('Y-m'), 'duration_months' => (int) $project->duration_months,
                'setup_type' => $project->setup_type,
            ],
            'statement' => StudyService::balanceSheet($project, null, $interest),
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
