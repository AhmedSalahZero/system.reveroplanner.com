<?php

// ══════════════════════════════════════════════════════════════════
//  ProjectIncomeStatementController
//
//  Income Statement — the accounting view: revenue when the units are delivered, the cost of the delivered units
//  released from inventory, expenses, finance cost (interest during construction goes into the cost of the units,
//  or is expensed if the user chooses with ?interest=expense), tax, and a bridge from the Project Results Statement.
//
//  Read-only: the numbers come from StudyService::incomeStatement.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectFunding;
use App\Services\StudyService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProjectIncomeStatementController extends Controller
{
    public function edit(Request $request, Project $project): Response
    {
        abort_unless($project->company_id === $request->activeCompany()->id, 404);

        $interest = $request->query('interest') === 'expense' ? 'expense' : 'capitalise';

        return Inertia::render('Projects/IncomeStatement/Edit', [
            'project' => [
                'id' => $project->id, 'name' => $project->name, 'currency' => $project->currency,
                'start_month' => $project->start_month?->format('Y-m'), 'duration_months' => (int) $project->duration_months,
                'setup_type' => $project->setup_type,
            ],
            'statement' => StudyService::incomeStatement($project, null, $interest),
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
