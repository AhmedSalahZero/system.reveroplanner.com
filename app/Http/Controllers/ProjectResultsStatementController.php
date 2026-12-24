<?php

// ══════════════════════════════════════════════════════════════════
//  ProjectResultsStatementController
//
//  Project Results Statement — the whole life of the project on a CONTRACT basis, for the owners
//  and investors: revenue at contract value when sold plus rent, the costs as incurred, gross and
//  operating profit, the full finance cost, the profit before tax and the margins; where the money
//  comes from and where it goes; and the return on the owners' equity.
//
//  Read-only: the numbers come from StudyService::resultsStatement (same engines as the Project Cash Flow).
//  What-if: whatIf() answers the same statement with the selling prices and the construction cost changed by a
//  percentage (nothing is saved).
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectFunding;
use App\Services\StudyService;
use App\Support\WhatIf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProjectResultsStatementController extends Controller
{
    public function edit(Request $request, Project $project): Response
    {
        abort_unless($project->company_id === $request->activeCompany()->id, 404);

        return Inertia::render('Projects/ResultsStatement/Edit', [
            'project' => [
                'id' => $project->id, 'name' => $project->name, 'currency' => $project->currency,
                'start_month' => $project->start_month?->format('Y-m'), 'duration_months' => (int) $project->duration_months,
                'setup_type' => $project->setup_type,
            ],
            'statement' => StudyService::resultsStatement($project),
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

    /** The statement if selling prices and construction cost changed by the given % (nothing is saved). */
    public function whatIf(Request $request, Project $project): JsonResponse
    {
        abort_unless($project->company_id === $request->activeCompany()->id, 404);

        $data = $request->validate([
            'price_percent' => ['required', 'numeric', 'min:-90', 'max:500'],
            'cost_percent'  => ['required', 'numeric', 'min:-90', 'max:500'],
        ]);

        $statement = WhatIf::run((float) $data['price_percent'], (float) $data['cost_percent'], fn () => StudyService::resultsStatement($project));

        return response()->json($statement);
    }
}
