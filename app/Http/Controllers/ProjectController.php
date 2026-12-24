<?php

// ══════════════════════════════════════════════════════════════════
//  ProjectController
//
//  index() renders the Feasibility Index (grouped by the year of
//  each project's start_month), adapted from the reference "Plan
//  Info index" screenshot to this domain — Project Type badges in
//  place of "Basis", a real progress indicator once later sections
//  exist, and a "Create Modified Plan" duplicate() action so a user
//  can branch off a new scenario without rebuilding from scratch.
//
//  create()/edit() both render the SAME Vue page (Projects/Form) —
//  one file serves both, per the "no need for three files" rule
//  from the Settings pages — the only difference is whether a
//  `project` prop is present.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Models\City;
use App\Services\StudyLock;
use Illuminate\Validation\ValidationException;
use App\Enums\CostCenter;
use App\Models\Country;
use App\Models\Project;
use App\Services\StudyCopyService;
use App\Support\StudyFlow;
use App\Models\State;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    public function index(Request $request): Response
    {
        $projects = $request->activeCompany()->projects()
            ->where('is_quick', false)                      // a quick study lives in Quick Study, not in the Full Study list
            ->with(['creator', 'parentProject'])
            ->orderByDesc('start_month')
            ->get()
            ->map(fn (Project $project) => $this->summarize($project));

        $grouped = $projects->groupBy(fn ($p) => $p['year'])
            ->sortKeysDesc()
            ->map(fn ($group, $year) => [
                'year'        => $year,
                'plans'       => $group->values(),
                'in_progress' => $group->where('status', 'in_progress')->count(),
            ])
            ->values();

        return Inertia::render('Projects/Index', [
            'yearGroups' => $grouped,
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Projects/Form', [
            'project'       => null,
            'countries'     => $this->countryOptions(),
            'company'       => $this->companyTaxInfo($request),
            'sectionStatus' => ['study_info' => false, 'land' => false, 'buildings' => false],
        ]);
    }

    public function edit(Request $request, Project $project): Response
    {
        $this->authorizeSameCompany($request, $project);

        return Inertia::render('Projects/Form', [
            'project'       => $this->formData($project),
            'lock'          => ['hasData' => StudyLock::hasData($project)],
            'countries'     => $this->countryOptions(),
            'company'       => $this->companyTaxInfo($request),
            // Study Info can't have a saved row without already having
            // passed its own required-field validation — so "exists"
            // and "complete" are the same thing for this section.
            'sectionStatus' => [
                'study_info' => true,
                'land'       => $project->land()->exists(),
                'buildings'  => $project->buildings()->exists(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['company_id'] = $request->activeCompany()->id;
        $data['created_by'] = $request->user()->id;

        $project = Project::create($data);

        $landRoute = $project->setup_type === 'compound'
            ? 'projects.compound-lands.index'
            : 'projects.land.edit';

        return redirect()->route($landRoute, $project)
            ->with('success', __('projects.created', ['name' => $project->name]));
    }

    /** The Properties step: it lives on a different page for single and phased studies, so the sidebar points here. */
    public function properties(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);

        return redirect(StudyFlow::propertiesUrl($project));
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);

        $data = $this->validated($request);
        $this->checkLocked($project, $data);
        $project->update($data);

        return redirect(StudyFlow::landUrl($project))
            ->with('success', __('projects.updated', ['name' => $project->name]));
    }

    public function destroy(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);

        $name = $project->name;
        $project->delete();

        return redirect()->route('projects.index')
            ->with('success', __('projects.deleted', ['name' => $name]));
    }

    /**
     * "Create Modified Plan" — clones Project Information onto a new
     * row tagged with parent_project_id, so the user can explore a
     * different scenario without touching the original. Once Land/
     * Buildings/etc. exist, this is where cloning those sections
     * will happen too — Project Information alone for now.
     */
    public function duplicate(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);

        // the whole study (all its steps), all or nothing
        $copy = StudyCopyService::copy($project, [
            'name'              => __('projects.copy_name', ['name' => $project->name]),
            'parent_project_id' => $project->parent_project_id ?? $project->id,
            'status'            => 'draft',
            'is_active'         => false,
            'created_by'        => $request->user()->id,
        ]);

        return redirect()->route('projects.edit', $copy)
            ->with('success', __('projects.duplicated', ['name' => $project->name]));
    }

    /**
     * States/Regions for a given country — powers the dependent
     * Region/Province select.
     */
    public function statesForCountry(Request $request, Country $country): JsonResponse
    {
        $states = $country->states()->get(['id', 'name_en', 'name_ar']);

        return response()->json(['states' => $states]);
    }

    /**
     * Cities for a given state — powers the dependent City select.
     * Cities belong to States, not directly to Countries, so this
     * replaces the old (incorrect) country-based lookup.
     */
    public function citiesForState(Request $request, State $state): JsonResponse
    {
        $cities = $state->cities()->get(['id', 'name_en', 'name_ar']);

        return response()->json(['cities' => $cities]);
    }

    private function summarize(Project $project): array
    {
        return [
            'id'           => $project->id,
            'name'         => $project->name,
            'currency'     => $project->currency,
            'setup_type'   => $project->setup_type,
            'project_types'=> $project->project_types,
            'status'       => $project->status,
            'is_active'    => $project->is_active,
            'start_month'  => $project->start_month?->format('Y-m'),
            'end_month'    => $project->end_month?->format('Y-m'),
            'year'         => $project->start_month?->format('Y'),
            'created_at'   => $project->created_at?->format('Y-m-d'),
            'creator_name' => $project->creator?->name,
            'is_modified_plan' => $project->parent_project_id !== null,
        ];
    }

    private function formData(Project $project): array
    {
        return [
            'id'                     => $project->id,
            'name'                   => $project->name,
            'currency'               => $project->currency,
            'country_id'             => $project->country_id,
            'state_id'               => $project->state_id,
            'city_id'                => $project->city_id,
            'location'               => $project->location,
            'project_types'          => $project->project_types,
            'setup_type'             => $project->setup_type,
            'start_month'            => $project->start_month?->format('Y-m'),
            'duration_years'         => $project->duration_years,
            'end_month'              => $project->end_month?->format('Y-m'),
            'corporate_tax_rate'     => $project->corporate_tax_rate,
            'tax_payment_month'      => $project->tax_payment_month,
            'salary_tax_rate'        => $project->salary_tax_rate,
            'social_insurance_rate'  => $project->social_insurance_rate,
            'state' => $project->state ? ['id' => $project->state->id, 'name_en' => $project->state->name_en] : null,
            'city'  => $project->city ? ['id' => $project->city->id, 'name_en' => $project->city->name_en] : null,
        ];
    }

    private function countryOptions(): array
    {
        return Country::orderBy('name_en')->get(['id', 'name_en', 'name_ar'])->toArray();
    }

    private function companyTaxInfo(Request $request): array
    {
        $company = $request->activeCompany();

        return [
            'tax_type' => $company->tax_type, // 'corporate_income_tax' | 'zakat'
        ];
    }

    private function authorizeSameCompany(Request $request, Project $project): void
    {
        abort_unless($project->company_id === $request->activeCompany()->id, 404);
    }

    /** The region must belong to the country, and the city to the region. */
    private function checkPlace(array $data): void
    {
        $country = $data['country_id'] ?? null;
        $state = $data['state_id'] ?? null;
        $city = $data['city_id'] ?? null;

        if ($state && (! $country || (int) State::whereKey($state)->value('country_id') !== (int) $country)) {
            throw ValidationException::withMessages(['state_id' => __('projects.region_not_in_country')]);
        }
        if ($city && (! $state || (int) City::whereKey($city)->value('state_id') !== (int) $state)) {
            throw ValidationException::withMessages(['city_id' => __('projects.city_not_in_region')]);
        }
    }

    /** Once data is entered: the set-up type stays, and a use that has data stays ticked. */
    private function checkLocked(Project $project, array $data): void
    {
        if ($data['setup_type'] !== $project->setup_type && StudyLock::hasData($project)) {
            throw ValidationException::withMessages(['setup_type' => __('projects.setup_type_locked')]);
        }
        $removed = array_diff((array) $project->project_types, $data['project_types']);
        if (array_intersect($removed, StudyLock::usedUses($project)) !== []) {
            throw ValidationException::withMessages(['project_types' => __('projects.use_has_data')]);
        }
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name'                    => ['required', 'string', 'max:255'],
            'currency'                => ['required', 'string', Rule::in(['EGP', 'USD', 'EUR', 'SAR', 'AED', 'QAR'])],
            'country_id'              => ['nullable', 'integer', 'exists:countries,id'],
            'state_id'                => ['nullable', 'integer', 'exists:states,id'],
            'city_id'                 => ['nullable', 'integer', 'exists:cities,id'],
            'location'                => ['nullable', 'string', 'max:500'],
            'project_types'           => ['required', 'array', 'min:1'],
            'project_types.*'         => ['string', Rule::in(['residential', 'commercial', 'administrative', 'medical'])],
            'setup_type'              => ['required', 'string', Rule::in(['single_building', 'multi_building', 'compound', 'complex'])],
            'start_month'             => ['required', 'date_format:Y-m'],
            'duration_years'          => ['required', 'numeric', 'min:0.1', 'max:50'],        // the statements are calculated for 600 months at most
            'corporate_tax_rate'      => ['nullable', 'numeric', 'min:0', 'max:100'],
            'tax_payment_month'       => ['sometimes', 'required', 'integer', 'min:1', 'max:12'],
            'salary_tax_rate'         => ['nullable', 'numeric', 'min:0', 'max:100'],
            'social_insurance_rate'   => ['nullable', 'numeric', 'min:0', 'max:100'],
        ], ['duration_years.max' => __('projects.duration_too_long')]);

        $this->checkPlace($data);

        // start_month arrives as "Y-m" (month picker); normalize to
        // the 1st of that month for the date column.
        $data['start_month'] = $data['start_month'] . '-01';

        // duration_years supports decimals (1.5 → 18 months exactly);
        // round to the nearest whole month to avoid float drift.
        $data['duration_months'] = (int) round($data['duration_years'] * 12);
        unset($data['duration_years']);

        return $data;
    }
}
