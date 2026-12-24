<?php

namespace Tests\Feature;

use App\Models\ExpenseItem;
use App\Models\FloorType;
use App\Models\GovernmentalExpenseType;
use App\Models\PropertyType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  SettingsListsTest — the simple Settings lists a company keeps:
//  Floor Types, Property Types, Governmental Expense Types
//  and Costs & Expenses items. For each one: the page lists only MY
//  company's rows, add / change / delete work and tell the user what
//  happened, and wrong input is refused with a message on the right box.
//  (Another company being shut out is proved in TenantIsolationTest.)
// ══════════════════════════════════════════════════════════════════
class SettingsListsTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private function admin(): array
    {
        $company = $this->makeCompany();

        return [$company, $this->makeUser('company_admin', $company)];
    }

    // ── Floor Types ────────────────────────────────────────────────

    public function test_floor_types_page_lists_only_my_companys_names(): void
    {
        [$company, $user] = $this->admin();
        $other = $this->makeCompany();
        $this->insertRow('floor_types', ['company_id' => $company->id, 'name' => 'Ground']);
        $this->insertRow('floor_types', ['company_id' => $company->id, 'name' => 'Roof']);
        $this->insertRow('floor_types', ['company_id' => $other->id, 'name' => 'Not Mine']);

        $this->actingAs($user)->get('/settings/floor-types')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Settings/FloorTypes/Index')->has('types', 2));
    }

    public function test_a_floor_type_can_be_added_renamed_and_deleted(): void
    {
        [$company, $user] = $this->admin();

        $this->actingAs($user)->post('/settings/floor-types', ['name' => 'Mezzanine'])
            ->assertRedirect('/settings/floor-types')->assertSessionHas('success');
        $type = FloorType::where('company_id', $company->id)->where('name', 'Mezzanine')->firstOrFail();

        $this->actingAs($user)->put("/settings/floor-types/{$type->id}", ['name' => 'Mezzanine 2'])
            ->assertRedirect('/settings/floor-types')->assertSessionHas('success');
        $this->assertSame('Mezzanine 2', $type->fresh()->name);

        $this->actingAs($user)->delete("/settings/floor-types/{$type->id}")
            ->assertRedirect('/settings/floor-types')->assertSessionHas('success');
        $this->assertNull(FloorType::find($type->id));
    }

    public function test_floor_type_quick_create_answers_with_the_new_type(): void
    {
        [$company, $user] = $this->admin();

        $this->actingAs($user)->postJson('/floor-types/quick-create', ['name' => 'Penthouse'])
            ->assertOk()->assertJsonPath('type.name', 'Penthouse');
        $this->assertTrue(FloorType::where('company_id', $company->id)->where('name', 'Penthouse')->exists());

        $this->actingAs($user)->postJson('/floor-types/quick-create', ['name' => ''])->assertStatus(422);
    }

    public function test_a_floor_type_needs_a_name_of_a_sane_length(): void
    {
        [, $user] = $this->admin();

        $this->actingAs($user)->post('/settings/floor-types', ['name' => ''])->assertSessionHasErrors('name');
        $this->actingAs($user)->post('/settings/floor-types', ['name' => str_repeat('x', 300)])->assertSessionHasErrors('name');
    }

    // ── Property Types ─────────────────────────────────────────────

    public function test_property_types_page_groups_the_names_by_category(): void
    {
        [$company, $user] = $this->admin();
        $this->insertRow('property_types', ['company_id' => $company->id, 'category' => 'residential', 'name' => 'Villa']);
        $this->insertRow('property_types', ['company_id' => $company->id, 'category' => 'commercial', 'name' => 'Shop']);

        $this->actingAs($user)->get('/settings/property-types')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Settings/PropertyTypes/Index')
                ->has('categories', 4)
                ->has('typesByCategory.residential', 1)
                ->has('typesByCategory.commercial', 1)
                ->has('typesByCategory.medical', 0));
    }

    public function test_a_property_type_can_be_added_renamed_and_deleted(): void
    {
        [$company, $user] = $this->admin();

        $this->actingAs($user)->post('/settings/property-types', ['category' => 'medical', 'name' => 'Clinic'])
            ->assertRedirect('/settings/property-types')->assertSessionHas('success');
        $type = PropertyType::where('company_id', $company->id)->where('name', 'Clinic')->firstOrFail();
        $this->assertSame('medical', $type->category);

        $this->actingAs($user)->put("/settings/property-types/{$type->id}", ['name' => 'Polyclinic'])
            ->assertRedirect('/settings/property-types');
        $this->assertSame('Polyclinic', $type->fresh()->name);
        $this->assertSame('medical', $type->fresh()->category);

        $this->actingAs($user)->delete("/settings/property-types/{$type->id}")->assertRedirect('/settings/property-types');
        $this->assertNull(PropertyType::find($type->id));
    }

    public function test_a_property_type_needs_a_known_category_and_a_name(): void
    {
        [, $user] = $this->admin();

        $this->actingAs($user)->post('/settings/property-types', ['category' => 'industrial', 'name' => 'Factory'])
            ->assertSessionHasErrors('category');
        $this->actingAs($user)->post('/settings/property-types', ['category' => 'residential', 'name' => ''])
            ->assertSessionHasErrors('name');
    }

    // ── Governmental Expense Types ─────────────────────────────────

    public function test_governmental_expense_types_add_rename_delete_and_validate(): void
    {
        [$company, $user] = $this->admin();
        $this->insertRow('governmental_expense_types', ['company_id' => $company->id, 'name' => 'Licence']);

        $this->actingAs($user)->get('/settings/governmental-expense-types')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Settings/GovernmentalExpenseTypes/Index')->has('types', 1));

        $this->actingAs($user)->post('/settings/governmental-expense-types', ['name' => 'Stamp duty'])
            ->assertRedirect('/settings/governmental-expense-types')->assertSessionHas('success');
        $type = GovernmentalExpenseType::where('company_id', $company->id)->where('name', 'Stamp duty')->firstOrFail();

        $this->actingAs($user)->put("/settings/governmental-expense-types/{$type->id}", ['name' => 'Stamp tax'])
            ->assertRedirect('/settings/governmental-expense-types');
        $this->assertSame('Stamp tax', $type->fresh()->name);

        $this->actingAs($user)->post('/settings/governmental-expense-types', ['name' => ''])->assertSessionHasErrors('name');

        $this->actingAs($user)->delete("/settings/governmental-expense-types/{$type->id}")
            ->assertRedirect('/settings/governmental-expense-types');
        $this->assertNull(GovernmentalExpenseType::find($type->id));
    }

    // ── Costs & Expenses ───────────────────────────────────────────

    public function test_costs_and_expenses_page_groups_items_under_their_cost_centre(): void
    {
        [$company, $user] = $this->admin();
        $this->insertRow('expense_items', ['company_id' => $company->id, 'name' => 'Cement', 'cost_center' => 'cost_of_service']);
        $this->insertRow('expense_items', ['company_id' => $company->id, 'name' => 'Ads', 'cost_center' => 'marketing_expenses']);

        $this->actingAs($user)->get('/settings/expense-items')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Settings/CostsExpenses/Index')
                ->has('costCenters', 5)
                ->where('costCenters.0.value', 'cost_of_service')
                ->has('costCenters.0.items', 1)
                ->where('costCenters.0.items.0.name', 'Cement'));
    }

    public function test_an_expense_item_can_be_added_changed_and_deleted(): void
    {
        [$company, $user] = $this->admin();

        $this->actingAs($user)->post('/settings/expense-items', ['name' => 'Rent', 'cost_center' => 'general_expense'])
            ->assertRedirect('/settings/expense-items')->assertSessionHas('success');
        $item = ExpenseItem::where('company_id', $company->id)->where('name', 'Rent')->firstOrFail();
        $this->assertSame('general_expense', $item->cost_center->value);

        $this->actingAs($user)->put("/settings/expense-items/{$item->id}", ['name' => 'Office rent', 'cost_center' => 'other_opex'])
            ->assertRedirect('/settings/expense-items');
        $this->assertSame('Office rent', $item->fresh()->name);
        $this->assertSame('other_opex', $item->fresh()->cost_center->value);

        $this->actingAs($user)->delete("/settings/expense-items/{$item->id}")->assertRedirect('/settings/expense-items');
        $this->assertNull(ExpenseItem::find($item->id));
    }

    public function test_an_expense_item_needs_a_name_and_a_known_cost_centre(): void
    {
        [, $user] = $this->admin();

        $this->actingAs($user)->post('/settings/expense-items', ['name' => '', 'cost_center' => 'general_expense'])->assertSessionHasErrors('name');
        $this->actingAs($user)->post('/settings/expense-items', ['name' => 'Rent', 'cost_center' => 'pirates'])->assertSessionHasErrors('cost_center');
        $this->actingAs($user)->post('/settings/expense-items', ['name' => 'Rent'])->assertSessionHasErrors('cost_center');
    }

    // ── all of them ────────────────────────────────────────────────

    public function test_every_settings_list_needs_a_signed_in_person(): void
    {
        foreach (['/settings/floor-types', '/settings/property-types', '/settings/governmental-expense-types', '/settings/expense-items'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }
}
