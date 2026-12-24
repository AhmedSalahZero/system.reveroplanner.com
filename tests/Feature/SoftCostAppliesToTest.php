<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  SoftCostAppliesToTest — "this cost belongs to: units for sale / units for rent / both".
//  Costs of the units for rent reduce the rent when the Valuation works out their value.
// ══════════════════════════════════════════════════════════════════
class SoftCostAppliesToTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private function study(): array
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->insertRow('projects', [
            'company_id' => $company->id, 'name' => 'Palm', 'project_types' => json_encode(['residential']),
            'setup_type' => 'single_building', 'start_month' => '2026-01-01', 'duration_months' => 60, 'currency' => 'EGP',
        ]);
        $b = $this->insertRow('project_buildings', ['project_id' => $id, 'name' => 'Tower', 'plot_area_sqm' => 500, 'count' => 1, 'permitted_construction_percent' => 50, 'selling_structure' => 'per_floor']);
        $f = $this->insertRow('project_building_floors', ['project_building_id' => $b, 'count' => 3, 'construction_percent' => 100, 'saleable_conversion_value' => 1.2, 'project_type' => 'residential']);
        $this->insertRow('project_building_units', ['project_building_floor_id' => $f, 'name' => 'Flat 120', 'count' => 6, 'saleable_area_sqm' => 120, 'sort_order' => 0]);

        $item = fn (string $name, string $center) => $this->insertRow('expense_items', ['company_id' => $company->id, 'name' => $name, 'cost_center' => $center]);

        return [
            'user' => $user, 'company' => $company, 'id' => $id, 'building' => $b,
            'design' => $item('Architectural design', 'cost_of_service'), 'supervision' => $item('Supervision', 'cost_of_service'),
            'campaign' => $item('Marketing campaign', 'marketing_expenses'), 'brokers' => $item('Brokers commission', 'sales_expenses'),
            'office' => $item('Head office', 'general_expense'), 'running' => $item('Site security', 'other_opex'),
        ];
    }

    private function plan(array $s, array $over = []): array
    {
        return array_replace([
            'id' => null, 'category' => 'cost_of_service', 'expense_item_id' => $s['design'], 'scope' => 'phase', 'compound_land_id' => null, 'building_id' => null,
            'allocation_base' => 'bua', 'manual_split' => [], 'amount_type' => 'lump_sum', 'amount' => 120000, 'start_month' => 0, 'duration_months' => 6,
            'payment_mode' => 'cash', 'payment_rows' => [], 'notes' => '',
        ], $over);
    }

    private function savePlans(array $s, array $plans)
    {
        return $this->actingAs($s['user'])->put("/projects/{$s['id']}/soft-costs", ['plans' => $plans]);
    }

    private function open(array $s)
    {
        return $this->actingAs($s['user'])->get("/projects/{$s['id']}/soft-costs/edit");
    }

    public function test_a_cost_belongs_to_both_unless_said_otherwise(): void
    {
        $s = $this->study();
        $this->savePlans($s, [$this->plan($s)])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('soft_cost_plans', ['project_id' => $s['id'], 'applies_to' => 'both']);
        $this->open($s)->assertInertia(fn ($p) => $p->where('plans.0.applies_to', 'both'));
    }

    public function test_each_choice_is_saved_and_shown_again(): void
    {
        $s = $this->study();
        $this->savePlans($s, [
            $this->plan($s, ['applies_to' => 'sold']),
            $this->plan($s, ['applies_to' => 'rented', 'expense_item_id' => $s['design']]),
        ])->assertSessionHasNoErrors();

        $this->open($s)->assertInertia(fn ($p) => $p->where('plans.0.applies_to', 'sold')->where('plans.1.applies_to', 'rented'));
    }

    public function test_a_choice_that_does_not_exist_is_refused(): void
    {
        $s = $this->study();

        $this->savePlans($s, [$this->plan($s, ['applies_to' => 'everyone'])])->assertSessionHasErrors('plans.0.applies_to');
        $this->assertDatabaseCount('soft_cost_plans', 0);
    }

    public function test_the_cost_of_units_for_sale_is_never_taken_off_the_rent(): void
    {
        $s = $this->study();
        $this->savePlans($s, [$this->plan($s, ['applies_to' => 'sold'])])->assertSessionHasNoErrors();

        $p = \App\Models\Project::findOrFail($s['id']);
        $this->assertEqualsWithDelta(0, array_sum(\App\Services\StudyService::rentCostCash($p, 60)), 0.001);
    }
}
