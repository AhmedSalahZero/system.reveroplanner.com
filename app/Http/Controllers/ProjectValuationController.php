<?php

// ══════════════════════════════════════════════════════════════════
//  ProjectValuationController
//
//  Valuation for the owners: the free cash flow to equity discounted at the cost of equity
//  (StudyService::valuation). The user types two rates: the cost of equity, and the cap rate of
//  the units kept for rent. `preview` recalculates without saving while the user types.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectFunding;
use App\Models\ProjectValuation;
use App\Services\StudyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProjectValuationController extends Controller
{
    public function edit(Request $request, Project $project): Response
    {
        $this->own($request, $project);

        return Inertia::render('Projects/Valuation/Edit', [
            'project' => [
                'id' => $project->id, 'name' => $project->name, 'currency' => $project->currency,
                'start_month' => $project->start_month?->format('Y-m'), 'duration_months' => (int) $project->duration_months,
                'setup_type' => $project->setup_type,
            ],
            'rates' => ProjectValuation::forProject($project),
            'saved' => ProjectValuation::where('project_id', $project->id)->exists(),
            'valuation' => StudyService::valuation($project),
            'loanPercent' => (float) ProjectFunding::forProject($project)['loan_percent'],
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

    public function update(Request $request, Project $project): RedirectResponse
    {
        $this->own($request, $project);

        ProjectValuation::updateOrCreate(['project_id' => $project->id], $this->rates($request));

        return back()->with('success', __('projects.valuation_saved'));
    }

    public function preview(Request $request, Project $project): JsonResponse
    {
        $this->own($request, $project);

        return response()->json(StudyService::valuation($project, $this->rates($request)));
    }

    private function rates(Request $request): array
    {
        $d = $request->validate([
            'cost_of_equity' => ['required', 'numeric', 'min:0', 'max:100'],
            'cap_rate'       => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        return ['cost_of_equity' => round((float) $d['cost_of_equity'], 2), 'cap_rate' => round((float) $d['cap_rate'], 2)];
    }

    private function own(Request $request, Project $project): void
    {
        abort_unless($project->company_id === $request->activeCompany()->id, 404);
    }
}
