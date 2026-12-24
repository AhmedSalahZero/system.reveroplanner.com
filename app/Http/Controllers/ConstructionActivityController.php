<?php

// ══════════════════════════════════════════════════════════════════
//  ConstructionActivityController
//
//  Settings CRUD for the Construction Activities library (Structure,
//  Masonry, Finishing …). Flat list; every company starts with the
//  seven standard activities and can rename, delete or add its own.
//  The Construction step spends against these.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Models\ConstructionActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ConstructionActivityController extends Controller
{
    public function index(Request $request): Response
    {
        $activities = $request->activeCompany()->constructionActivities()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name']);

        return Inertia::render('Settings/ConstructionActivities/Index', [
            'activities' => $activities,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['company_id'] = $request->activeCompany()->id;

        ConstructionActivity::create($data);

        return redirect()->route('construction-activities.index')
            ->with('success', __('settings.construction_activity_created', ['name' => $data['name']]));
    }

    public function update(Request $request, ConstructionActivity $activity): RedirectResponse
    {
        abort_unless($activity->company_id === $request->activeCompany()->id, 404);

        $activity->update($this->validated($request));

        return redirect()->route('construction-activities.index')
            ->with('success', __('settings.construction_activity_updated', ['name' => $activity->name]));
    }

    public function destroy(Request $request, ConstructionActivity $activity): RedirectResponse
    {
        abort_unless($activity->company_id === $request->activeCompany()->id, 404);

        $name = $activity->name;
        $activity->delete();

        return redirect()->route('construction-activities.index')
            ->with('success', __('settings.construction_activity_deleted', ['name' => $name]));
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);
    }
}
