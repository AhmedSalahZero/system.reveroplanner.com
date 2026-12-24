<?php

// ══════════════════════════════════════════════════════════════════
//  CompoundLandController
//
//  Compound Lands — List -> Detail flow, same shape as Buildings'.
//  index() lists every land on the project with quick stats;
//  store() creates a bare-minimum land shell (Name, Area, Cost) and
//  sends the user straight into its full detail page; edit()/
//  update() are scoped to one specific land (name and area) — just
//  parameterized by land id instead of "the project's one land".
//  What the land costs and how it is paid is the Land Cost step.
//
//  A fully separate structure from ProjectLandController by explicit
//  decision — no shared code path with Single/Multi/Complex's Land,
//  even though the page shape is deliberately familiar.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Models\CompoundLand;
use App\Models\Project;
use App\Models\ProjectLand;
use App\Services\LandSplitService;
use App\Services\PhaseShares;
use App\Support\OpenedVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CompoundLandController extends Controller
{
    public function index(Request $request, Project $project): Response
    {
        $this->authorizeSameCompany($request, $project);

        $lands = $project->compoundLands()->get()
            ->map(fn (CompoundLand $l) => [
                'id'                 => $l->id,
                'name'               => $l->name,
                'land_share_percent' => $l->land_share_percent,
                'land_area_sqm'      => $l->land_area_sqm,
            ]);

        $whole = $project->land_mode === 'whole' ? $project->land()->first() : null;
        $totalArea = $whole
            ? round((float) $whole->land_area_sqm, 2)
            : round((float) $lands->sum('land_area_sqm'), 2);

        return Inertia::render('Projects/CompoundLands/Index', [
            'project'    => ['id' => $project->id, 'name' => $project->name, 'currency' => $project->currency, 'setup_type' => $project->setup_type, 'land_mode' => $project->land_mode],
            'lands'      => $lands,
            'wholeLand'  => $whole ? ['land_area_sqm' => (float) $whole->land_area_sqm] : null,
            'modeLock'   => LandSplitService::lockReason($project),
            'totalArea'  => $totalArea,
            'sectionStatus' => $this->sectionStatus($project),
        ]);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);

        if ($project->land_mode === 'whole') {
            // Area and cost come from the whole land and the share, not from this form.
            $data = $request->validate(['name' => ['required', 'string', 'max:255']]);
            $data['land_share_percent'] = 0;
            $data['land_area_sqm']      = 0;
        } else {
            $data = $request->validate([
                'name'              => ['required', 'string', 'max:255'],
                'land_area_sqm'     => ['required', 'numeric', 'min:0.01'],
            ]);
        }

        // The cost and the way it is paid are set later, in Land Cost.
        $data['total_land_cost']    = 0;
        $data['payment_mode']       = 'cash';
        $data['cash_month_offset']  = 0;

        $land = $project->compoundLands()->create($data);
        PhaseShares::added($project, $land);

        return redirect()->route('projects.compound-lands.edit', [$project, $land])
            ->with('success', __('projects.compound_land_created', ['name' => $land->name]));
    }

    public function edit(Request $request, Project $project, CompoundLand $land): Response
    {
        $this->authorizeSameCompany($request, $project);
        $this->authorizeLandBelongsToProject($land, $project);

        return Inertia::render('Projects/CompoundLands/Edit', [
            'project'          => [
                'id' => $project->id, 'name' => $project->name, 'currency' => $project->currency,
                'setup_type' => $project->setup_type, 'start_month' => $project->start_month?->format('Y-m'),
                'land_mode' => $project->land_mode,
            ],
            'land'             => $this->landData($land),
            'sectionStatus' => $this->sectionStatus($project),
        ]);
    }

    public function update(Request $request, Project $project, CompoundLand $land): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);
        $this->authorizeLandBelongsToProject($land, $project);

        // Name and area only: the cost and how it is paid are the Land Cost step.
        // With one whole land, the area belongs to the whole land and the phase's share: only the name is here.
        $rules = ['name' => ['required', 'string', 'max:255']];
        if ($project->land_mode !== 'whole') {
            $rules['land_area_sqm'] = ['required', 'numeric', 'min:0.01'];
        }
        $land->update($request->validate($rules));

        return redirect()->route('projects.land-use.edit', ['project' => $project->id, 'phase' => $land->id])
            ->with('success', __('projects.compound_land_saved'));
    }

    /** Choose how the land is bought. Refused once permits or shares depend on it. */
    public function setMode(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);

        $data = $request->validate(['land_mode' => ['required', Rule::in(LandSplitService::MODES)]]);

        if ($data['land_mode'] !== $project->land_mode) {
            if (LandSplitService::lockReason($project) !== null) {
                return back()->withErrors(['land_mode' => __('projects.land_mode_locked')]);
            }
            $project->update(['land_mode' => $data['land_mode']]);
            if ($data['land_mode'] === 'per_phase') {
                $project->compoundLands()->update(['land_share_percent' => null]);
            }
        }

        return back()->with('success', __('projects.land_mode_saved'));
    }

    /** The one land that is bought whole (Mode A): its area. Its cost and payment terms are in Land Cost. */
    public function saveWholeLand(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);
        abort_unless($project->land_mode === 'whole', 404);

        $data = $request->validate([
            'land_area_sqm'   => ['required', 'numeric', 'min:0.01'],
        ]);

        $existing = $project->land()->first();
        if ($existing) {
            $existing->update($data);
        } else {
            // Its cost and payment terms are set later, in Land Cost.
            ProjectLand::create($data + ['project_id' => $project->id, 'total_land_cost' => 0, 'payment_mode' => 'cash', 'cash_month_offset' => 0]);
        }
        LandSplitService::apply($project->refresh());

        return back()->with('success', __('projects.whole_land_saved'));
    }

    /** Each phase's share of the whole land, in percent. */
    public function saveSplit(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);
        abort_unless($project->land_mode === 'whole', 404);

        $data = $request->validate([
            'shares'                => ['required', 'array', 'max:50'],
            'shares.*.id'           => ['required', 'integer'],
            'shares.*.share'        => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        $phases = $project->compoundLands()->get()->keyBy('id');

        // the phases together must take the whole land, no more and no less
        $shares = $phases->map(fn ($p) => (float) ($p->land_share_percent ?? 0))->all();
        foreach ($data['shares'] as $row) {
            if (isset($shares[(int) $row['id']])) {
                $shares[(int) $row['id']] = (float) $row['share'];
            }
        }
        // all at 0% means "not shared yet", which also frees the choice of how the land is bought
        if (array_sum($shares) > 0 && ! LandSplitService::coversAll($shares)) {
            return back()->withErrors(['shares' => __('projects.land_split_not_100', ['total' => round(array_sum($shares), 2)])]);
        }

        foreach ($data['shares'] as $row) {
            if ($phases->has((int) $row['id'])) {
                $phases[(int) $row['id']]->update(['land_share_percent' => $row['share']]);
            }
        }
        LandSplitService::apply($project->refresh());

        return back()->with('success', __('projects.land_split_saved'));
    }

    public function destroy(Request $request, Project $project, CompoundLand $land): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);
        $this->authorizeLandBelongsToProject($land, $project);

        $name = $land->name;
        DB::transaction(function () use ($project, $land) {
            OpenedVersion::hold($project);       // the expenses of a save of this same moment are handed over too
            // deleted a moment ago by someone else: its share of the land is already handed over
            PhaseShares::removing($project, $land->fresh() ?? abort(404));
        });

        return redirect()->route('projects.compound-lands.index', $project)
            ->with('success', __('projects.compound_land_deleted', ['name' => $name]));
    }

    private function landData(CompoundLand $land): array
    {
        return [
            'id'                 => $land->id,
            'name'               => $land->name,
            'land_share_percent' => $land->land_share_percent,
            'land_area_sqm'      => $land->land_area_sqm,
        ];
    }

    private function sectionStatus(Project $project): array
    {
        return [
            'study_info' => true,
            'land'       => $project->compoundLands()->exists(),
        ];
    }

    private function authorizeSameCompany(Request $request, Project $project): void
    {
        abort_unless($project->company_id === $request->activeCompany()->id, 404);
    }

    private function authorizeLandBelongsToProject(CompoundLand $land, Project $project): void
    {
        abort_unless($land->project_id === $project->id, 404);
    }
}
