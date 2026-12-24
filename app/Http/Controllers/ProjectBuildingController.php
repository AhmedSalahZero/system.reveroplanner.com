<?php

// ══════════════════════════════════════════════════════════════════
//  ProjectBuildingController
//
//  Properties of a single-building / multi-building study — List -> Detail
//  flow. A property row can represent several IDENTICAL buildings (`count`),
//  so every area figure comes in a "per building" and a "total" (× count)
//  flavor.
//
//  The detail form is the SAME form as the Property Bank's and a phase's
//  (HandlesPropertyForm): uses, floors that offer some of those uses, units
//  with a use, a Type and a Position.
//
//  The limit is the Land Use permit, use by use (PermitGuard): the building
//  area of a use may not pass what the permit allows. A use with no permit
//  entered is never checked.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesPropertyForm;
use App\Models\Project;
use App\Models\ProjectBuilding;
use App\Models\PropertyBank;
use App\Services\PermitGuard;
use App\Services\PropertyLinks;
use App\Services\PropertyCopyService;
use App\Support\CompanyRules;
use App\Support\OpenedVersion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProjectBuildingController extends Controller
{
    use HandlesPropertyForm;

    public function index(Request $request, Project $project, PermitGuard $permit): Response
    {
        $this->authorizeSameCompany($request, $project);

        $buildings = $project->buildings()->with(['floors.units', 'wholeUnit'])->get()
            ->map(fn (ProjectBuilding $b) => [
                'id'                  => $b->id,
                'name'                => $b->name,
                'used_in'             => PropertyLinks::propertyUse($project, $b),
                'categories'          => $b->categories,
                'plot_area_sqm'       => $b->plot_area_sqm,
                'count'               => $b->count,
                'total_plot_area_sqm' => $b->totalPlotAreaSqm(),
                'footprint_sqm'       => $b->footprintSqm(),
                'total_footprint_sqm' => $b->totalFootprintSqm(),
                'floor_count'         => $b->floors->count(),
                'unit_count'          => $b->selling_structure === 'whole_building'
                    ? ($b->wholeUnit ? (int) $b->count : 0)
                    : $b->floors->sum(fn ($f) => $f->units->sum('count') * (int) $f->count) * $b->count,
            ]);

        return Inertia::render('Projects/Buildings/Index', [
            'project'       => ['id' => $project->id, 'name' => $project->name, 'setup_type' => $project->setup_type, 'project_types' => $this->allowedUses($project)],
            'buildings'     => $buildings,
            'bankTemplates' => $this->bankTemplates($request),
            'permit'        => $permit->figures($project),
            'landUseFilled' => $project->landUses()->whereNull('compound_land_id')->exists(),
            'sectionStatus' => $this->sectionStatus($project),
        ]);
    }

    /** Copy a Property Bank design into this project (the copy is independent of the bank afterwards). */
    public function fromBank(Request $request, Project $project, PropertyCopyService $copier, PermitGuard $permit): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);

        $data = $request->validate([
            'property_bank_id' => ['required', 'integer', CompanyRules::exists('property_banks')],
            'count'            => ['required', 'integer', 'min:1', 'max:1000'],
        ]);
        $this->validateSingleBuildingLimit($project);

        $bank = PropertyBank::findOrFail($data['property_bank_id']);
        $this->validateUsesAllowed($project, $bank->categories ?? []);

        $building = DB::transaction(function () use ($bank, $project, $data, $request, $copier, $permit) {
            $b = $copier->bankToProject($bank, $project, $data['count'], $request->activeCompany()->id);
            $permit->assertWithin($project, null, $b->categories ?? []);

            return $b;
        });

        return redirect()->route('projects.buildings.edit', [$project, $building])
            ->with('success', __('projects.property_added_from_bank', ['name' => $building->name]));
    }

    /** Save this project property as a new Property Bank design. */
    public function toBank(Request $request, Project $project, ProjectBuilding $building, PropertyCopyService $copier): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);
        $this->authorizeBuildingBelongsToProject($building, $project);

        $bank = $copier->projectToBank($building, $request->activeCompany()->id);

        return redirect()->route('projects.buildings.index', $project)
            ->with('success', __('projects.property_saved_to_bank', ['name' => $bank->name]));
    }

    private function bankTemplates(Request $request): array
    {
        return $request->activeCompany()->propertyBanks()->with(['floors.units', 'wholeUnit'])
            ->orderBy('sort_order')->orderBy('name')->get()
            ->map(fn (PropertyBank $p) => [
                'id' => $p->id, 'name' => $p->name, 'categories' => $p->categories,
                'plot_area_sqm' => $p->plot_area_sqm, 'footprint_sqm' => $p->footprintSqm(),
                'unit_count' => ($p->selling_structure === 'whole_building' ? ($p->wholeUnit ? 1 : 0) : $p->floors->sum(fn ($f) => $f->units->sum('count') * (int) $f->count)),
            ])->values()->all();
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);

        $data = $request->validate([
            'name'                           => ['required', 'string', 'max:255'],
            'categories'                     => ['required', 'array', 'min:1'],
            'categories.*'                   => ['distinct', Rule::in($this->allowedUses($project))],
            'plot_area_sqm'                  => ['required', 'numeric', 'min:0.01'],
            'count'                          => ['required', 'integer', 'min:1'],
            'permitted_construction_percent' => ['required', 'numeric', 'min:0.01', 'max:100'],
        ]);
        $data['categories'] = array_values($data['categories']);

        $this->validateSingleBuildingLimit($project);

        $building = $project->buildings()->create($data);

        return redirect()->route('projects.buildings.edit', [$project, $building])
            ->with('success', __('projects.building_created', ['name' => $building->name]));
    }

    public function edit(Request $request, Project $project, ProjectBuilding $building): Response
    {
        $this->authorizeSameCompany($request, $project);
        $this->authorizeBuildingBelongsToProject($building, $project);

        $building->load(['floors.units', 'wholeUnit']);

        return Inertia::render('Projects/Buildings/Edit', [
            'project'  => [
                'id' => $project->id, 'name' => $project->name, 'currency' => $project->currency,
                'project_types' => $this->allowedUses($project), 'setup_type' => $project->setup_type,
            ],
            'building' => $data = $this->buildingData($building),
            'version' => OpenedVersion::ofValues($data),
            'sectionStatus' => $this->sectionStatus($project),
        ] + $this->propertyOptionsFor($request, $project));
    }

    public function update(Request $request, Project $project, ProjectBuilding $building, PermitGuard $permit): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);
        $this->authorizeBuildingBelongsToProject($building, $project);

        $v = $request->validate($this->propertyRules($this->allowedUses($project), 'building_unit', true));
        $this->checkProperty($v, 'building_unit', (int) $v['count']);

        DB::transaction(function () use ($request, $building, $v, $project, $permit) {
            OpenedVersion::hold($project);
            $building = $building->fresh(['floors.units', 'wholeUnit']) ?? abort(404);      // deleted while this save waited
            OpenedVersion::check($request->input('version'), $project, fn () => OpenedVersion::ofValues($this->buildingData($building)));
            $moved = PropertyLinks::review($project, $building, $v, $request->boolean('confirm_removal'));

            $building->update([
                'name'                           => $v['name'],
                'categories'                     => array_values($v['categories']),
                'plot_area_sqm'                  => $v['plot_area_sqm'],
                'count'                          => $v['count'],
                'permitted_construction_percent' => $v['permitted_construction_percent'],
                'selling_structure'              => $v['selling_structure'],
            ]);

            $building->floors()->delete();
            foreach ($v['floors'] ?? [] as $i => $floor) {
                $cats = array_values(array_unique($floor['categories']));
                $row = $building->floors()->create([
                    'floor_type_id'             => $floor['floor_type_id'],
                    'count'                     => $floor['count'],
                    'construction_percent'      => $floor['construction_percent'],
                    'saleable_conversion_mode'  => $floor['saleable_conversion_mode'],
                    'saleable_conversion_value' => $floor['saleable_conversion_value'],
                    'categories'                => $cats,
                    'project_type'              => $cats[0],
                    'sort_order'                => $i,
                ]);
                foreach ($floor['units'] ?? [] as $j => $u) {
                    $row->units()->create($this->unitColumns($u) + ['project_type' => $u['category'], 'sort_order' => $j]);
                }
            }

            // Whole-building unit — only when the property is sold as one unit. Always cleared first so
            // switching back to 'per_floor' leaves no stray unit attached to the building.
            $building->wholeUnit()->delete();
            if ($v['selling_structure'] === 'whole_building' && ! empty($v['building_unit'])) {
                $u = $v['building_unit'];
                $building->wholeUnit()->create(
                    array_merge($this->unitColumns($u), ['project_type' => $u['category'], 'count' => $building->count]) // mirrors the building's own Count
                );
            }

            $permit->assertWithin($project, null, array_values($v['categories']));
            PropertyLinks::carry($project, $building, $moved);
        });

        return redirect()->route('projects.buildings.index', $project)
            ->with('success', __('projects.building_saved'));
    }

    public function destroy(Request $request, Project $project, ProjectBuilding $building): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);
        $this->authorizeBuildingBelongsToProject($building, $project);

        $name = $building->name;
        $building->delete();

        return redirect()->route('projects.buildings.index', $project)
            ->with('success', __('projects.building_deleted', ['name' => $name]));
    }

    private function buildingData(ProjectBuilding $building): array
    {
        return [
            'id'                             => $building->id,
            'name'                           => $building->name,
            'categories'                     => $building->categories ?: $this->usesOfFloors($building),
            'plot_area_sqm'                  => $building->plot_area_sqm,
            'count'                          => $building->count,
            'permitted_construction_percent' => $building->permitted_construction_percent,
            'selling_structure'              => $building->selling_structure,
            'building_unit' => $building->wholeUnit ? $this->unitView($building->wholeUnit, 'project_type') : null,
            'floors' => $building->floors->map(fn ($f) => [
                'floor_type_id'             => $f->floor_type_id,
                'count'                     => $f->count,
                'construction_percent'      => $f->construction_percent,
                'categories'                => $f->categories ?: [$f->project_type],
                'saleable_conversion_mode'  => $f->saleable_conversion_mode,
                'saleable_conversion_value' => $f->saleable_conversion_value,
                'units' => $f->units->map(fn ($u) => $this->unitView($u, 'project_type', $f))->values(),
            ])->values(),
        ];
    }

    /** Older rows saved before a property had its own uses: the uses of its floors. */
    private function usesOfFloors(ProjectBuilding $building): array
    {
        $uses = $building->floors->pluck('project_type')->all();
        if ($building->wholeUnit) {
            $uses[] = $building->wholeUnit->project_type;
        }

        return array_values(array_unique(array_filter($uses))) ?: ['residential'];
    }

    private function propertyOptionsFor(Request $request, Project $project): array
    {
        $o = $this->propertyOptions($request);
        $o['categories'] = $this->allowedUses($project);

        return $o;
    }

    private function validateUsesAllowed(Project $project, array $uses): void
    {
        if (array_diff($uses, $this->allowedUses($project))) {
            throw ValidationException::withMessages(['property_bank_id' => __('projects.property_use_not_in_study')]);
        }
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

    private function authorizeBuildingBelongsToProject(ProjectBuilding $building, Project $project): void
    {
        abort_unless($building->project_id === $project->id, 404);
    }

    /**
     * Single Building means exactly that — a project with this setup
     * type can never have more than one building row, regardless of
     * Count on that one row (Count handles "10 identical villas" on
     * a Multi-Building/Complex site; Single Building is a different
     * concept entirely, one building, full stop).
     */
    private function validateSingleBuildingLimit(Project $project): void
    {
        if ($project->setup_type === 'single_building' && $project->buildings()->exists()) {
            throw ValidationException::withMessages([
                'name' => __('projects.single_building_limit'),
            ]);
        }
    }
}
