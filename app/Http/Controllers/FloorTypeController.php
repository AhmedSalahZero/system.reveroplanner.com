<?php

// ══════════════════════════════════════════════════════════════════
//  FloorTypeController
//
//  Settings CRUD for the Floor Types library — flat list, same
//  pattern as GovernmentalExpenseTypeController. storeJson() is a
//  second entry point for the SAME creation logic, used by the
//  Building Composition page's inline "+ Add New Floor Type" (so a
//  new type can be created without leaving that page) — returns the
//  created row as JSON instead of redirecting.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Models\FloorType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FloorTypeController extends Controller
{
    public function index(Request $request): Response
    {
        $types = $request->activeCompany()->floorTypes()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name']);

        return Inertia::render('Settings/FloorTypes/Index', [
            'types' => $types,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['company_id'] = $request->activeCompany()->id;

        FloorType::create($data);

        return redirect()->route('floor-types.index')
            ->with('success', __('settings.floor_type_created', ['name' => $data['name']]));
    }

    public function storeJson(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $data['company_id'] = $request->activeCompany()->id;

        $type = FloorType::create($data);

        return response()->json(['type' => ['id' => $type->id, 'name' => $type->name]]);
    }

    public function update(Request $request, FloorType $type): RedirectResponse
    {
        abort_unless($type->company_id === $request->activeCompany()->id, 404);

        $type->update($this->validated($request));

        return redirect()->route('floor-types.index')
            ->with('success', __('settings.floor_type_updated', ['name' => $type->name]));
    }

    public function destroy(Request $request, FloorType $type): RedirectResponse
    {
        abort_unless($type->company_id === $request->activeCompany()->id, 404);

        $name = $type->name;
        $type->delete();

        return redirect()->route('floor-types.index')
            ->with('success', __('settings.floor_type_deleted', ['name' => $name]));
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);
    }
}
