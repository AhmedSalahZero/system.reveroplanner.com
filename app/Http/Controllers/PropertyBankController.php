<?php

// ══════════════════════════════════════════════════════════════════
//  PropertyBankController
//
//  Settings — Property Bank. List -> Detail flow. v2 per the
//  confirmed field spec: Property Category (multi-select, replacing
//  Building Type), Property Footprint Area as its own field, fixed
//  Floor Type + fixed Unit Position (no Settings library for
//  either), Category+Type at the UNIT level (not floor), and a hard-
//  block validation that a floor's units can never exceed its own
//  saleable capacity — same enforcement style as Buildings' land-
//  allocation check.
//
//  Since the property form was unified (bank, single building and phase
//  properties are ONE form), the rules live in HandlesPropertyForm and the
//  Floor Type is the company's own Floor Types list, like in a study.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesPropertyForm;
use App\Models\PropertyBank;
use App\Support\CompanyRules;
use App\Support\OpenedVersion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PropertyBankController extends Controller
{
    use HandlesPropertyForm;

    public const CATEGORIES = ['residential', 'commercial', 'administrative', 'medical'];

    public function index(Request $request): Response
    {
        $templates = $request->activeCompany()->propertyBanks()
            ->with(['floors.units', 'wholeUnit'])
            ->orderBy('sort_order')->orderBy('name')
            ->get()
            ->map(fn (PropertyBank $p) => [
                'id'            => $p->id,
                'name'          => $p->name,
                'categories'    => $p->categories,
                'plot_area_sqm' => $p->plot_area_sqm,
                'footprint_sqm' => $p->footprintSqm(),
                'floor_count'   => $p->floors->count(),
                'unit_count'    => ($p->selling_structure === 'whole_building' ? ($p->wholeUnit ? 1 : 0) : $p->floors->sum(fn ($f) => $f->units->sum('count') * (int) $f->count)),
            ]);

        return Inertia::render('Settings/PropertyBank/Index', [
            'templates'  => $templates,
            'categories' => self::CATEGORIES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name'                             => ['required', 'string', 'max:255'],
            'categories'                        => ['required', 'array', 'min:1'],
            'categories.*'                      => [Rule::in(self::CATEGORIES)],
            'plot_area_sqm'                     => ['required', 'numeric', 'min:0.01'],
            'permitted_construction_percent'   => ['required', 'numeric', 'min:0.01', 'max:100'],
        ]);
        $data['company_id'] = $request->activeCompany()->id;

        $template = PropertyBank::create($data);

        return redirect()->route('property-bank.edit', $template)
            ->with('success', __('settings.property_bank_created', ['name' => $template->name]));
    }

    public function edit(Request $request, PropertyBank $propertyBank): Response
    {
        $this->authorizeSameCompany($request, $propertyBank);
        $propertyBank->load(['floors.units', 'wholeUnit']);

        return Inertia::render('Settings/PropertyBank/Edit', [
            'template' => $data = $this->templateData($propertyBank),
            'version' => OpenedVersion::ofValues($data),
        ] + $this->propertyOptions($request));
    }

    public function update(Request $request, PropertyBank $propertyBank): RedirectResponse
    {
        $this->authorizeSameCompany($request, $propertyBank);

        $v = $request->validate($this->propertyRules(self::CATEGORIES, 'template_unit', false));
        $this->checkProperty($v, 'template_unit');

        DB::transaction(function () use ($request, $propertyBank, $v) {
            OpenedVersion::check($request->input('version'), $propertyBank, fn () => OpenedVersion::ofValues($this->templateData($propertyBank->fresh(['floors.units', 'wholeUnit']))));

            $propertyBank->update([
                'name'                           => $v['name'],
                'categories'                     => array_values($v['categories']),
                'plot_area_sqm'                  => $v['plot_area_sqm'],
                'permitted_construction_percent' => $v['permitted_construction_percent'],
                'selling_structure'              => $v['selling_structure'],
            ]);

            $propertyBank->floors()->delete();
            foreach ($v['floors'] ?? [] as $i => $floor) {
                $row = $propertyBank->floors()->create([
                    'floor_type_id'             => $floor['floor_type_id'],
                    'count'                     => $floor['count'],
                    'construction_percent'      => $floor['construction_percent'],
                    'categories'                => array_values(array_unique($floor['categories'])),
                    'saleable_conversion_mode'  => $floor['saleable_conversion_mode'],
                    'saleable_conversion_value' => $floor['saleable_conversion_value'],
                    'sort_order'                => $i,
                ]);
                foreach ($floor['units'] ?? [] as $j => $u) {
                    $row->units()->create($this->unitColumns($u) + ['category' => $u['category'], 'sort_order' => $j]);
                }
            }

            $propertyBank->wholeUnit()->delete();
            if ($v['selling_structure'] === 'whole_building' && ! empty($v['template_unit'])) {
                $u = $v['template_unit'];
                $propertyBank->wholeUnit()->create($this->unitColumns($u) + ['category' => $u['category']]);
            }
        });

        return redirect()->route('property-bank.index')
            ->with('success', __('settings.property_bank_saved'));
    }

    public function destroy(Request $request, PropertyBank $propertyBank): RedirectResponse
    {
        $this->authorizeSameCompany($request, $propertyBank);

        $name = $propertyBank->name;
        $propertyBank->delete();

        return redirect()->route('property-bank.index')
            ->with('success', __('settings.property_bank_deleted', ['name' => $name]));
    }

    private function templateData(PropertyBank $propertyBank): array
    {
        return [
            'id'                             => $propertyBank->id,
            'name'                           => $propertyBank->name,
            'categories'                     => $propertyBank->categories,
            'plot_area_sqm'                  => $propertyBank->plot_area_sqm,
            'permitted_construction_percent' => $propertyBank->permitted_construction_percent,
            'selling_structure'              => $propertyBank->selling_structure,
            'template_unit' => $propertyBank->wholeUnit ? $this->unitView($propertyBank->wholeUnit, 'category') : null,
            'floors' => $propertyBank->floors->map(fn ($f) => [
                'floor_type_id'             => $f->floor_type_id,
                'count'                     => $f->count,
                'construction_percent'      => $f->construction_percent,
                'categories'                => $f->categories,
                'saleable_conversion_mode'  => $f->saleable_conversion_mode,
                'saleable_conversion_value' => $f->saleable_conversion_value,
                'units' => $f->units->map(fn ($u) => $this->unitView($u, 'category'))->values(),
            ])->values(),
        ];
    }

    private function authorizeSameCompany(Request $request, PropertyBank $propertyBank): void
    {
        abort_unless($propertyBank->company_id === $request->activeCompany()->id, 404);
    }
}
