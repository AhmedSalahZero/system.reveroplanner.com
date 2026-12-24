<?php

// ══════════════════════════════════════════════════════════════════
//  GovernmentalExpenseTypeController
//
//  Settings CRUD for the Governmental & Setup Expenses library —
//  flat list, same pattern as FixedAssetController. The Land &
//  Setup page's expense selector reads from this.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Models\GovernmentalExpenseType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GovernmentalExpenseTypeController extends Controller
{
    public function index(Request $request): Response
    {
        $types = $request->activeCompany()->governmentalExpenseTypes()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name']);

        return Inertia::render('Settings/GovernmentalExpenseTypes/Index', [
            'types' => $types,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['company_id'] = $request->activeCompany()->id;

        GovernmentalExpenseType::create($data);

        return redirect()->route('governmental-expense-types.index')
            ->with('success', __('settings.gov_expense_type_created', ['name' => $data['name']]));
    }

    public function update(Request $request, GovernmentalExpenseType $type): RedirectResponse
    {
        abort_unless($type->company_id === $request->activeCompany()->id, 404);

        $type->update($this->validated($request));

        return redirect()->route('governmental-expense-types.index')
            ->with('success', __('settings.gov_expense_type_updated', ['name' => $type->name]));
    }

    public function destroy(Request $request, GovernmentalExpenseType $type): RedirectResponse
    {
        abort_unless($type->company_id === $request->activeCompany()->id, 404);

        $name = $type->name;
        $type->delete();

        return redirect()->route('governmental-expense-types.index')
            ->with('success', __('settings.gov_expense_type_deleted', ['name' => $name]));
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);
    }
}
