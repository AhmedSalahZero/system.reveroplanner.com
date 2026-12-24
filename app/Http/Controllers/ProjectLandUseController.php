<?php

// ══════════════════════════════════════════════════════════════════
//  ProjectLandUseController
//
//  Land Use & Permits — one page per land. A normal project has one
//  land; a project with phases has one land per phase, picked with
//  ?phase=<id>. Saving replaces that land's whole set of activity rows
//  (they have no identity elsewhere), the same way the land page
//  treats its expenses.
//
//  The permit checks (shares add up to 100%, BUA inside the permit)
//  are advice shown on the page, never a refusal to save: a planner
//  often works with figures that are not final yet.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Models\CompoundLand;
use App\Models\Project;
use App\Support\OpenedVersion;
use App\Support\StudyFlow;
use App\Models\ProjectLandUse;
use App\Support\PropertyMeasures;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProjectLandUseController extends Controller
{
    public function edit(Request $request, Project $project): Response
    {
        $this->authorizeSameCompany($request, $project);

        $isCompound = $project->setup_type === 'compound';
        $phases     = $isCompound ? $project->compoundLands()->get(['id', 'name', 'land_area_sqm']) : collect();
        $phase      = $isCompound ? $this->pickPhase($request, $phases) : null;

        $landArea = $isCompound ? $phase?->land_area_sqm : $project->land()->value('land_area_sqm');

        // What the properties on this land add up to: used for sharing the service land instead of typed areas.
        $buildings = $isCompound
            ? ($phase ? $phase->buildings()->with(['floors.units', 'wholeUnit'])->get() : collect())
            : $project->buildings()->with(['floors.units', 'wholeUnit'])->get();

        $rows = $project->landUses()
            ->where('compound_land_id', $phase?->id)
            ->get()
            ->map(fn (ProjectLandUse $u) => $this->rowData($u))
            ->values();

        return Inertia::render('Projects/LandUse/Edit', [
            'project' => [
                'id' => $project->id, 'name' => $project->name, 'currency' => $project->currency,
                'start_month' => $project->start_month?->format('Y-m'), 'setup_type' => $project->setup_type,
            ],
            'landArea'      => $landArea !== null ? (float) $landArea : null,
            'phases'        => $phases->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])->values(),
            'phaseId'       => $phase?->id,
            'rows'          => $rows,
            'version'       => $this->version($project, $phase?->id),
            'defaultBasis'  => $project->service_default_basis ?: 'land_area',
            'fromProperties' => (object) PropertyMeasures::byCategory($buildings),
            'suggested'     => array_values(array_intersect(
                ProjectLandUse::CATEGORIES,
                (array) $project->project_types
            )),
            // Only the activities chosen in Study Info, plus Service & Common Areas (the page).
            'allowed'       => $this->allowedCategories($project),
            'sectionStatus' => $this->sectionStatus($project),
        ]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);

        $isCompound = $project->setup_type === 'compound';
        $phaseId    = null;
        if ($isCompound) {
            $phase = $this->pickPhase($request, $project->compoundLands()->get(['id']));
            // a phase that was deleted meanwhile: its numbers do not belong to the first one
            abort_if($phase === null || ($request->filled('phase') && $phase->id !== (int) $request->input('phase')), 404);
            $phaseId = $phase->id;
        }

        // Every activity needs permitted construction above 0 and at least 1 floor —
        // except Service & Common Areas, where both stay optional.
        $rules = [
            'rows'                          => ['array', 'max:10'],
            'rows.*.category'               => ['required', Rule::in(ProjectLandUse::CATEGORIES), 'distinct'],
            'rows.*.land_share_percent'     => ['required', 'numeric', 'min:0', 'max:100'],
            'rows.*.count_basements'        => ['boolean'],
            'rows.*.count_roofs'            => ['boolean'],
            // The planned areas an activity without properties is shared by (service land sharing).
            'rows.*.planned_bua'            => ['nullable', 'numeric', 'min:0'],
            'rows.*.planned_sellable'       => ['nullable', 'numeric', 'min:0'],
            'default_basis'                 => ['nullable', Rule::in(['land_area', 'bua', 'sellable_area', 'equal'])],
        ];
        foreach ((array) $request->input('rows', []) as $i => $row) {
            $service = is_array($row) && ($row['category'] ?? null) === 'service';
            $rules["rows.{$i}.construction_percent"] = $service
                ? ['nullable', 'numeric', 'min:0', 'max:100']
                : ['required', 'numeric', 'gt:0', 'max:100'];
            $rules["rows.{$i}.max_floors"] = $service
                ? ['nullable', 'integer', 'min:1', 'max:300']
                : ['required', 'integer', 'min:1', 'max:300'];
        }
        $data = $request->validate($rules);

        // all or nothing: if the save fails halfway, the old rows stay
        DB::transaction(function () use ($request, $project, $data, $phaseId) {
            OpenedVersion::hold($project);
            abort_if($phaseId !== null && $project->compoundLands()->whereKey($phaseId)->doesntExist(), 404);
            OpenedVersion::check($request->input('version'), $project, fn () => $this->version($project, $phaseId));

            if (! empty($data['default_basis'])) {
                $project->update(['service_default_basis' => $data['default_basis']]);
            }

            $project->landUses()->where('compound_land_id', $phaseId)->delete();
            foreach ($data['rows'] ?? [] as $i => $row) {
                $project->landUses()->create([
                    'compound_land_id'     => $phaseId,
                    'category'             => $row['category'],
                    'land_share_percent'   => $row['land_share_percent'],
                    'construction_percent' => $row['construction_percent'] ?? null,
                    'max_floors'           => $row['max_floors'] ?? null,
                    'count_basements'      => (bool) ($row['count_basements'] ?? false),
                    'count_roofs'          => (bool) ($row['count_roofs'] ?? false),
                    'planned_bua'          => $row['category'] === 'service' ? null : ($row['planned_bua'] ?? null),
                    'planned_sellable'     => $row['category'] === 'service' ? null : ($row['planned_sellable'] ?? null),
                    'sort_order'           => $i,
                ]);
            }
        });

        return redirect(StudyFlow::afterLandUse($project, $phaseId ? (int) $phaseId : null))
            ->with('success', __('projects.land_use_saved'));
    }

    /** The rows of this land, and how the service land is shared (one choice for the whole study). */
    private function version(Project $project, ?int $phaseId): string
    {
        return OpenedVersion::ofValues([
            Project::whereKey($project->id)->value('service_default_basis') ?: 'land_area',
            OpenedVersion::of($project->landUses()->where('compound_land_id', $phaseId)->get()),
        ]);
    }

    private function allowedCategories(Project $project): array
    {
        return array_values(array_unique(array_merge(
            array_intersect(ProjectLandUse::CATEGORIES, (array) $project->project_types),
            ['service']
        )));
    }

    /** The phase asked for in ?phase= (or the body), else the first one; it must belong to this project. */
    private function pickPhase(Request $request, $phases): ?CompoundLand
    {
        $wanted = (int) $request->input('phase', 0);
        $phase  = $phases->firstWhere('id', $wanted) ?? $phases->first();

        return $phase;
    }

    private function rowData(ProjectLandUse $u): array
    {
        return [
            'category'             => $u->category,
            'land_share_percent'   => $u->land_share_percent,
            'construction_percent' => $u->construction_percent,
            'max_floors'           => $u->max_floors,
            'count_basements'      => $u->count_basements,
            'count_roofs'          => $u->count_roofs,
            'planned_bua'          => $u->planned_bua !== null ? (float) $u->planned_bua : null,
            'planned_sellable'     => $u->planned_sellable !== null ? (float) $u->planned_sellable : null,
        ];
    }

    private function sectionStatus(Project $project): array
    {
        return [
            'study_info' => true,
            'land'       => $project->setup_type === 'compound' ? $project->compoundLands()->exists() : $project->land()->exists(),
            'land_use'   => $project->landUses()->exists(),
            'buildings'  => $project->buildings()->exists(),
        ];
    }

    private function authorizeSameCompany(Request $request, Project $project): void
    {
        abort_unless($project->company_id === $request->activeCompany()->id, 404);
    }
}
