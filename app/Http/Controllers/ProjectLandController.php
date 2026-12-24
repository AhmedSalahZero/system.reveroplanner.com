<?php

// ══════════════════════════════════════════════════════════════════
//  ProjectLandController
//
//  Land & Setup — the land AREA only (and, for phased studies, how the
//  land is shared between the phases). What the land costs and how it
//  is paid — cash, units, share of sales — is the Land Cost step
//  (ProjectLandCostController), which comes after the Properties.
//  The Governmental & Setup Expenses have their own page too.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectLand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProjectLandController extends Controller
{
    public function edit(Request $request, Project $project): Response
    {
        $this->authorizeSameCompany($request, $project);

        $land = $project->land()->first();

        return Inertia::render('Projects/Land/Edit', [
            'project'          => [
                'id' => $project->id, 'name' => $project->name, 'currency' => $project->currency,
                'start_month' => $project->start_month?->format('Y-m'), 'setup_type' => $project->setup_type,
            ],
            'land'             => $land ? $this->landData($land) : null,
            'sectionStatus'    => $this->sectionStatus($project),
        ]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);

        // Land & Setup keeps only the land area. What the land COSTS and how it is paid
        // (cash, units, share of sales) is the Land Cost step.
        $data = $request->validate([
            'land_area_sqm' => ['required', 'numeric', 'min:0.01'],
        ]);

        $land = $project->land()->first();
        if ($land) {
            $land->update(['land_area_sqm' => $data['land_area_sqm']]);
        } else {
            $project->land()->create([
                'land_area_sqm'              => $data['land_area_sqm'],
                'total_land_cost'            => 0,
                'land_purchase_month_offset' => 0,
                'payment_mode'               => 'cash',
                'cash_month_offset'          => 0,
            ]);
        }

        if ($project->setup_type === 'compound') {
            \App\Services\LandSplitService::apply($project);   // the whole land changed: re-split the phases

            return redirect()->route('projects.compound-lands.index', $project)
                ->with('success', __('projects.land_saved'));
        }

        return redirect()->route('projects.land-use.edit', $project)
            ->with('success', __('projects.land_saved'));
    }

    private function landData(ProjectLand $land): array
    {
        return ['land_area_sqm' => $land->land_area_sqm];
    }

    private function sectionStatus(Project $project): array
    {
        return [
            'study_info' => true,
            'land'       => $project->land()->exists(),
            'buildings'  => $project->buildings()->exists(),
        ];
    }

    private function authorizeSameCompany(Request $request, Project $project): void
    {
        abort_unless($project->company_id === $request->activeCompany()->id, 404);
    }
}
