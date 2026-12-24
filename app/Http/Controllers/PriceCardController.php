<?php

// ══════════════════════════════════════════════════════════════════
//  PriceCardController
//
//  Price Cards aren't created by typing a name — they're generated
//  from the matching signature PriceCardSignatureResolver finds
//  across Building Composition (both the regular Buildings tree and
//  the parallel Compound Buildings tree). Index lists every distinct
//  signature currently in the project, priced or not; Create/Edit
//  share one Vue form (Form.vue), same "one shared form per entity"
//  rule as everywhere else.
//
//  No unique DB constraint enforces one card per signature (see the
//  migration) — store() guards against a duplicate explicitly.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Support\CompanyRules;
use App\Models\PriceCard;
use App\Models\Project;
use App\Services\LandCostService;
use App\Services\PriceCardSignatureResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PriceCardController extends Controller
{
    public function __construct(private readonly PriceCardSignatureResolver $resolver)
    {
    }

    public function index(Request $request, Project $project): Response
    {
        $this->authorizeSameCompany($request, $project);

        $cards = $project->priceCards()->get()->keyBy(
            fn (PriceCard $c) => implode('|', [$c->unit_name, $c->floor_type_id ?? 'null', $c->project_type, $c->saleable_area_sqm])
        );

        // Units handed to the landowner (Land Cost) are not for sale or rent.
        $frozen = $project->land_pay_units ? LandCostService::frozenBySignature($project) : [];

        $groups = $this->resolver->groups($project)->map(function (array $g) use ($cards, $project, $frozen) {
            $card = $cards->get($g['key']);
            $handedOver = min((int) ($frozen[$g['key']] ?? 0), (int) $g['total_units']);

            return [
                'unit_name'         => $g['unit_name'],
                'floor_type_id'     => $g['floor_type_id'],
                'floor_type_name'   => $g['floor_type_name'],
                'project_type'      => $g['project_type'],
                'saleable_area_sqm' => $g['saleable_area_sqm'],
                'selling_structure' => $g['selling_structure'],
                'building_count'    => $g['building_count'],
                'total_units'       => $g['total_units'],
                'frozen_units'      => $handedOver,
                'available_units'   => (int) $g['total_units'] - $handedOver,
                'price_card_id'     => $card?->id,
                'standard_price_per_sqm' => $card?->standardPricePerSqm($project->corporate_tax_rate),
                'pricing_method'    => $card?->pricing_method,
            ];
        })->values();

        return Inertia::render('Projects/PriceCards/Index', [
            'project' => ['id' => $project->id, 'name' => $project->name, 'currency' => $project->currency],
            'groups'  => $groups,
            'sectionStatus' => $this->sectionStatus($project),
        ]);
    }

    public function create(Request $request, Project $project): Response
    {
        $this->authorizeSameCompany($request, $project);

        $signature = $request->validate([
            'unit_name'         => ['required', 'string', 'max:255'],
            'floor_type_id'     => ['nullable', 'integer', CompanyRules::exists('floor_types')],
            'project_type'      => ['required', 'string'],
            'saleable_area_sqm' => ['required', 'numeric', 'min:0.01'],
            'selling_structure' => ['required', Rule::in(['per_floor', 'whole_building'])],
        ]);

        // Someone may already have priced this exact signature (e.g.
        // opened via a stale link) — send them to the real Edit page
        // instead of letting them create a duplicate.
        $existing = $this->findExisting($project, $signature);
        if ($existing) {
            return $this->edit($request, $project, $existing);
        }

        $coverage = $this->resolver->coverageFor(
            $project, $signature['unit_name'], $signature['floor_type_id'] ?? null,
            $signature['project_type'], $signature['saleable_area_sqm']
        );

        return Inertia::render('Projects/PriceCards/Form', [
            'project'   => $this->projectPayload($project),
            'priceCard' => null,
            'signature' => $signature + [
                'floor_type_name' => ($signature['floor_type_id'] ?? null)
                    ? $request->activeCompany()->floorTypes()->find($signature['floor_type_id'])?->name
                    : null,
            ],
            'coverage'  => $coverage,
            'sectionStatus' => $this->sectionStatus($project),
        ]);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);

        $data = $this->validated($request);

        if ($this->findExisting($project, $data)) {
            throw ValidationException::withMessages([
                'unit_name' => __('projects.price_card_already_exists'),
            ]);
        }

        $project->priceCards()->create($data);

        return redirect()->route('projects.price-cards.index', $project)
            ->with('success', __('projects.price_card_saved'));
    }

    public function edit(Request $request, Project $project, PriceCard $priceCard): Response
    {
        $this->authorizeSameCompany($request, $project);
        $this->authorizeCardBelongsToProject($priceCard, $project);

        $coverage = $this->resolver->coverageFor(
            $project, $priceCard->unit_name, $priceCard->floor_type_id,
            $priceCard->project_type, $priceCard->saleable_area_sqm
        );

        return Inertia::render('Projects/PriceCards/Form', [
            'project'   => $this->projectPayload($project),
            'priceCard' => $this->cardPayload($priceCard, $project),
            'signature' => [
                'unit_name'         => $priceCard->unit_name,
                'floor_type_id'     => $priceCard->floor_type_id,
                'floor_type_name'   => $priceCard->floorType?->name,
                'project_type'      => $priceCard->project_type,
                'saleable_area_sqm' => $priceCard->saleable_area_sqm,
                'selling_structure' => $priceCard->selling_structure,
            ],
            'coverage'  => $coverage,
            'sectionStatus' => $this->sectionStatus($project),
        ]);
    }

    public function update(Request $request, Project $project, PriceCard $priceCard): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);
        $this->authorizeCardBelongsToProject($priceCard, $project);

        $data = $this->validated($request);
        // The signature itself is never editable from the form — it
        // was fixed the moment the card was created from a match.
        unset($data['unit_name'], $data['floor_type_id'], $data['project_type'], $data['saleable_area_sqm'], $data['selling_structure']);

        $priceCard->update($data);

        return redirect()->route('projects.price-cards.index', $project)
            ->with('success', __('projects.price_card_saved'));
    }

    public function destroy(Request $request, Project $project, PriceCard $priceCard): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);
        $this->authorizeCardBelongsToProject($priceCard, $project);

        $priceCard->delete();

        return redirect()->route('projects.price-cards.index', $project)
            ->with('success', __('projects.price_card_deleted'));
    }

    // ── Helpers ──────────────────────────────────────────────────

    private function findExisting(Project $project, array $signature): ?PriceCard
    {
        return $project->priceCards()
            ->where('unit_name', $signature['unit_name'])
            ->where('project_type', $signature['project_type'])
            ->where('saleable_area_sqm', $signature['saleable_area_sqm'])
            ->when(
                $signature['floor_type_id'] ?? null,
                fn ($q, $id) => $q->where('floor_type_id', $id),
                fn ($q) => $q->whereNull('floor_type_id'),
            )
            ->first();
    }

    private function projectPayload(Project $project): array
    {
        return [
            'id' => $project->id, 'name' => $project->name, 'currency' => $project->currency,
            'corporate_tax_rate' => $project->corporate_tax_rate,
        ];
    }

    private function cardPayload(PriceCard $card, Project $project): array
    {
        return [
            'id'                        => $card->id,
            'pricing_method'            => $card->pricing_method,
            'construction_cost_per_sqm' => $card->construction_cost_per_sqm,
            'marketing_percent'         => $card->marketing_percent,
            'sales_percent'             => $card->sales_percent,
            'admin_percent'             => $card->admin_percent,
            'markup_percent'            => $card->markup_percent,
            'margin_percent'            => $card->margin_percent,
            'tax_adjust_margin'         => $card->tax_adjust_margin,
            'manual_price_per_sqm'      => $card->manual_price_per_sqm,
            'unique_rate_percent'       => $card->unique_rate_percent,
            'garden_percent'            => $card->garden_percent,
            'parking_percent'           => $card->parking_percent,
            'storage_percent'           => $card->storage_percent,
            'other_percent'             => $card->other_percent,
            'market_price_per_sqm'      => $card->market_price_per_sqm,
            'standard_price_per_sqm'    => $card->standardPricePerSqm($project->corporate_tax_rate),
            'unique_price_per_sqm'      => $card->uniquePricePerSqm($project->corporate_tax_rate),
            'variance_percent'          => $card->variancePercent($project->corporate_tax_rate),
            'breakdown'                 => $card->breakdown($project->corporate_tax_rate),
        ];
    }

    private function validated(Request $request): array
    {
        $method = $request->input('pricing_method');

        return $request->validate([
            'unit_name'         => ['required', 'string', 'max:255'],
            'floor_type_id'     => ['nullable', 'integer', CompanyRules::exists('floor_types')],
            'project_type'      => ['required', 'string'],
            'saleable_area_sqm' => ['required', 'numeric', 'min:0.01'],
            'selling_structure' => ['required', Rule::in(['per_floor', 'whole_building'])],

            'pricing_method' => ['required', Rule::in(['cost_plus', 'margin_on_price', 'direct'])],

            'construction_cost_per_sqm' => [Rule::requiredIf(in_array($method, ['cost_plus', 'margin_on_price'])), 'nullable', 'numeric', 'min:0'],
            'marketing_percent'         => [Rule::requiredIf(in_array($method, ['cost_plus', 'margin_on_price'])), 'nullable', 'numeric', 'min:0', 'max:100'],
            'sales_percent'             => [Rule::requiredIf(in_array($method, ['cost_plus', 'margin_on_price'])), 'nullable', 'numeric', 'min:0', 'max:100'],
            'admin_percent'             => [Rule::requiredIf(in_array($method, ['cost_plus', 'margin_on_price'])), 'nullable', 'numeric', 'min:0', 'max:100'],
            'markup_percent'            => [Rule::requiredIf($method === 'cost_plus'), 'nullable', 'numeric', 'min:0'],
            'margin_percent'            => [Rule::requiredIf($method === 'margin_on_price'), 'nullable', 'numeric', 'min:0', 'max:100'],
            'tax_adjust_margin'         => ['boolean'],
            'manual_price_per_sqm'      => [Rule::requiredIf($method === 'direct'), 'nullable', 'numeric', 'min:0'],

            'unique_rate_percent'       => ['nullable', 'numeric'],
            'garden_percent'            => ['nullable', 'numeric', 'min:0', 'max:100'],
            'parking_percent'           => ['nullable', 'numeric', 'min:0', 'max:100'],
            'storage_percent'           => ['nullable', 'numeric', 'min:0', 'max:100'],
            'other_percent'             => ['nullable', 'numeric', 'min:0', 'max:100'],
            'market_price_per_sqm'      => ['nullable', 'numeric', 'min:0'],
        ]);
    }

    private function sectionStatus(Project $project): array
    {
        return [
            'study_info'  => true,
            'land'        => $project->land()->exists() || $project->compoundLands()->exists(),
            'buildings'   => $project->buildings()->exists() || $project->compoundLands()->whereHas('buildings')->exists(),
            'price_cards' => $project->priceCards()->exists(),
        ];
    }

    private function authorizeSameCompany(Request $request, Project $project): void
    {
        abort_unless($project->company_id === $request->activeCompany()->id, 404);
    }

    private function authorizeCardBelongsToProject(PriceCard $priceCard, Project $project): void
    {
        abort_unless($priceCard->project_id === $project->id, 404);
    }
}
