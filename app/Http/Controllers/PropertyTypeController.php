<?php

// ══════════════════════════════════════════════════════════════════
//  PropertyTypeController
//
//  Settings — Property Categories & Types. Category is a FIXED enum
//  (residential/commercial/administrative/medical) — not editable,
//  not deletable, since it's load-bearing structurally across the
//  whole app. Only the Types nested under each category are company-
//  managed (add/rename/delete), matching the reference screenshot:
//  one section per category, each showing its Types as chips.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Models\PropertyType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PropertyTypeController extends Controller
{
    public const CATEGORIES = ['residential', 'commercial', 'administrative', 'medical'];

    public function index(Request $request): Response
    {
        $types = $request->activeCompany()->propertyTypes()
            ->orderBy('sort_order')->orderBy('name')
            ->get(['id', 'category', 'name']);

        return Inertia::render('Settings/PropertyTypes/Index', [
            'categories' => self::CATEGORIES,
            'typesByCategory' => collect(self::CATEGORIES)
                ->mapWithKeys(fn ($cat) => [$cat => $types->where('category', $cat)->values()]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(self::CATEGORIES)],
            'name'     => ['required', 'string', 'max:255'],
        ]);
        $data['company_id'] = $request->activeCompany()->id;

        PropertyType::create($data);

        return redirect()->route('property-types.index')
            ->with('success', __('settings.property_type_created', ['name' => $data['name']]));
    }

    public function update(Request $request, PropertyType $type): RedirectResponse
    {
        abort_unless($type->company_id === $request->activeCompany()->id, 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);
        $type->update($data);

        return redirect()->route('property-types.index')
            ->with('success', __('settings.property_type_updated', ['name' => $type->name]));
    }

    public function destroy(Request $request, PropertyType $type): RedirectResponse
    {
        abort_unless($type->company_id === $request->activeCompany()->id, 404);

        $name = $type->name;
        $type->delete();

        return redirect()->route('property-types.index')
            ->with('success', __('settings.property_type_deleted', ['name' => $name]));
    }
}
