<?php

// ══════════════════════════════════════════════════════════════════
//  ServiceTypeController
//
//  Settings CRUD for the Service & Common Area types (Roads, Gates,
//  Fence, Clubhouse …). Flat list; every company starts with the
//  standard ones and can rename, delete or add its own. The service
//  plans of the Construction step offer these names.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Models\ServiceType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ServiceTypeController extends Controller
{
    public function index(Request $request): Response
    {
        $types = $request->activeCompany()->serviceTypes()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name']);

        return Inertia::render('Settings/ServiceTypes/Index', ['types' => $types]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['company_id'] = $request->activeCompany()->id;

        ServiceType::create($data);

        return redirect()->route('service-types.index')
            ->with('success', __('settings.service_type_created', ['name' => $data['name']]));
    }

    public function update(Request $request, ServiceType $type): RedirectResponse
    {
        abort_unless($type->company_id === $request->activeCompany()->id, 404);

        $type->update($this->validated($request));

        return redirect()->route('service-types.index')
            ->with('success', __('settings.service_type_updated', ['name' => $type->name]));
    }

    public function destroy(Request $request, ServiceType $type): RedirectResponse
    {
        abort_unless($type->company_id === $request->activeCompany()->id, 404);

        $name = $type->name;
        $type->delete();

        return redirect()->route('service-types.index')
            ->with('success', __('settings.service_type_deleted', ['name' => $name]));
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
        ]);
    }
}
