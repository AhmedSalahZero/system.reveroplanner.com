<?php

// ══════════════════════════════════════════════════════════════════
//  CostsExpensesController
//
//  Settings CRUD for Expense Items only — Cost Centers are fixed
//  (App\Enums\CostCenter), not user-managed, so there's no
//  category-level store/update/destroy anymore. index() groups
//  items under all 5 Cost Centers (including empty ones, so every
//  card always shows) rather than only the categories a user
//  happened to create.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Enums\CostCenter;
use App\Models\ExpenseItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CostsExpensesController extends Controller
{
    public function index(Request $request): Response
    {
        $items = $request->activeCompany()->expenseItems()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $costCenters = collect(CostCenter::cases())->map(fn (CostCenter $cc) => [
            'value' => $cc->value,
            'label' => $cc->label(),
            'items' => $items->filter(fn (ExpenseItem $item) => $item->cost_center === $cc)
                ->map(fn (ExpenseItem $item) => [
                    'id'   => $item->id,
                    'name' => $item->name,
                ])
                ->values(),
        ]);

        return Inertia::render('Settings/CostsExpenses/Index', [
            'costCenters' => $costCenters,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['company_id'] = $request->activeCompany()->id;

        ExpenseItem::create($data);

        return redirect()->route('expense-items.index')
            ->with('success', __('settings.item_created', ['name' => $data['name']]));
    }

    public function update(Request $request, ExpenseItem $item): RedirectResponse
    {
        $this->authorizeSameCompany($request, $item->company_id);

        $item->update($this->validated($request));

        return redirect()->route('expense-items.index')
            ->with('success', __('settings.item_updated', ['name' => $item->name]));
    }

    public function destroy(Request $request, ExpenseItem $item): RedirectResponse
    {
        $this->authorizeSameCompany($request, $item->company_id);

        $name = $item->name;
        $item->delete();

        return redirect()->route('expense-items.index')
            ->with('success', __('settings.item_deleted', ['name' => $name]));
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name'        => ['required', 'string', 'max:255'],
            'cost_center' => ['required', 'string', Rule::in(CostCenter::values())],
        ]);
    }

    private function authorizeSameCompany(Request $request, int $companyId): void
    {
        abort_unless($companyId === $request->activeCompany()->id, 404);
    }
}
