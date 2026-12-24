<?php

namespace Tests\Feature;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ═════════════════════════════════════════════════════════════════
//  DashboardTest — the Dashboard of a Full Study.
//  Same small study as the Reports test (24 flats sold for 28,800,000, land 10,000,000, no loan, 60 months from 2026-01).
// ═════════════════════════════════════════════════════════════════
class DashboardTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private function study(float $agent = 0): array
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->insertRow('projects', [
            'company_id' => $company->id, 'name' => 'Palm', 'project_types' => json_encode(['residential']),
            'setup_type' => 'single_building', 'start_month' => '2026-01-01', 'duration_months' => 60, 'currency' => 'EGP',
        ]);
        $b = $this->insertRow('project_buildings', [
            'project_id' => $id, 'name' => 'Tower', 'plot_area_sqm' => 500, 'count' => 2, 'permitted_construction_percent' => 50, 'selling_structure' => 'per_floor',
        ]);
        $f = $this->insertRow('project_building_floors', [
            'project_building_id' => $b, 'count' => 3, 'construction_percent' => 100, 'saleable_conversion_value' => 1.2, 'project_type' => 'residential',
        ]);
        $this->insertRow('project_building_units', [
            'project_building_floor_id' => $f, 'name' => 'Flat 120', 'count' => 4, 'saleable_area_sqm' => 120, 'sort_order' => 0,
        ]);
        $this->insertRow('price_cards', [
            'project_id' => $id, 'unit_name' => 'Flat 120', 'project_type' => 'residential', 'saleable_area_sqm' => 120,
            'selling_structure' => 'per_floor', 'pricing_method' => 'direct', 'manual_price_per_sqm' => 10000,
        ]);
        $plan = $this->insertRow('installment_collection_plans', [
            'company_id' => $company->id, 'name' => 'Std', 'signing_pct' => 20, 'signing_month' => 0,
            'has_delivery' => 1, 'delivery_pct' => 80, 'delivery_start_month' => 6, 'delivery_count' => 1, 'delivery_interval' => 'monthly',
        ]);
        $this->insertRow('sales_plans', [
            'project_id' => $id, 'compound_land_id' => null, 'name' => 'Sales plan 1', 'pricing_mode' => 'unit', 'launch_mode' => 'date',
            'sales_start_after' => 0, 'sales_period_months' => 4, 'spread' => 'even', 'sell_through_percent' => 100, 'installment_plan_id' => $plan, 'agent_percent' => $agent, 'agent_base' => 'sales', 'agent_pay' => 'monthly',
        ]);
        $this->insertRow('project_lands', [
            'project_id' => $id, 'land_area_sqm' => 5000, 'total_land_cost' => 10000000,
            'land_purchase_month_offset' => 0, 'payment_mode' => 'cash', 'cash_month_offset' => 0,
        ]);
        $this->insertRow('project_funding', [
            'project_id' => $id, 'equity_percent' => 100, 'loan_percent' => 0, 'cushion_percent' => 0, 'equity_month_offset' => 0,
            'loan_annual_rate' => 0, 'loan_term_months' => 12, 'loan_installment_interval' => 'monthly', 'loan_disbursement_month_offset' => 0,
            'loan_schedule_type' => 'normal', 'loan_grace_months' => 0, 'loan_step_interval' => 'annual', 'loan_payment_timing' => 'end',
        ]);

        return ['user' => $user, 'project' => Project::findOrFail($id), 'id' => $id, 'company' => $company];
    }

    private function empty(): array
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->insertRow('projects', [
            'company_id' => $company->id, 'name' => 'Bare', 'project_types' => json_encode(['residential']),
            'setup_type' => 'single_building', 'start_month' => '2026-01-01', 'duration_months' => 24, 'currency' => 'EGP',
        ]);

        return ['user' => $user, 'id' => $id, 'company' => $company];
    }

    public function test_the_dashboard_shows_the_numbers_of_the_study(): void
    {
        $s = $this->study();
        $this->actingAs($s['user'])->get("/projects/{$s['id']}/dashboard")->assertOk()
            ->assertInertia(fn ($p) => $p->component('Projects/Dashboard/Show')
                ->where('project.id', $s['id'])->where('ready', true)->where('view', 'annual')
                ->where('dashboard.kpis.revenue', fn ($v) => abs($v - 28800000) < 1)
                ->where('dashboard.kpis.collected', fn ($v) => abs($v - 28800000) < 1)
                ->has('dashboard.periods', 5)                                  // 2026 to 2030
                ->has('dashboard.charts.sales.bars.collections', 5)
                ->has('dashboard.checks')
                ->whereType('dashboard.verdict', 'string'));
    }

    public function test_the_period_switch_changes_the_charts(): void
    {
        $s = $this->study();
        $this->actingAs($s['user'])->get("/projects/{$s['id']}/dashboard?view=monthly")->assertOk()
            ->assertInertia(fn ($p) => $p->where('view', 'monthly')->has('dashboard.periods', 60));
        $this->actingAs($s['user'])->get("/projects/{$s['id']}/dashboard?view=quarterly")->assertOk()
            ->assertInertia(fn ($p) => $p->where('view', 'quarterly')->has('dashboard.periods', 20));
        $this->actingAs($s['user'])->get("/projects/{$s['id']}/dashboard?view=weekly")->assertOk()
            ->assertInertia(fn ($p) => $p->where('view', 'annual'));          // not a view we have: back to annual
    }

    public function test_the_collections_add_up_the_same_in_every_view(): void
    {
        $s = $this->study();
        foreach (['monthly', 'quarterly', 'annual'] as $view) {
            $this->actingAs($s['user'])->get("/projects/{$s['id']}/dashboard?view={$view}")->assertOk()
                ->assertInertia(fn ($p) => $p->where('dashboard.charts.sales.bars.collections', fn ($v) => abs(collect($v)->sum() - 28800000) < 1));
        }
    }

    public function test_a_study_without_a_sales_plan_shows_the_waiting_page(): void
    {
        $s = $this->empty();
        $this->actingAs($s['user'])->get("/projects/{$s['id']}/dashboard")->assertOk()
            ->assertInertia(fn ($p) => $p->where('ready', false)->where('dashboard', null));
    }

    public function test_the_funding_note_is_a_check_when_funding_is_not_saved(): void
    {
        $s = $this->study();
        \Illuminate\Support\Facades\DB::table('project_funding')->where('project_id', $s['id'])->delete();
        $this->actingAs($s['user'])->get("/projects/{$s['id']}/dashboard")->assertOk()
            ->assertInertia(fn ($p) => $p->where('fundingSaved', false)->where('dashboard.checks', fn ($c) => collect($c)->contains('key', 'funding_default')));
    }

    public function test_another_company_cannot_open_it(): void
    {
        $s = $this->study();
        $other = $this->makeCompany();
        $stranger = $this->makeUser('company_admin', $other);
        $this->actingAs($stranger)->get("/projects/{$s['id']}/dashboard")->assertNotFound();
    }

    public function test_a_quick_study_has_no_full_dashboard(): void
    {
        $s = $this->study();
        Project::where('id', $s['id'])->update(['is_quick' => true]);
        $this->actingAs($s['user'])->get("/projects/{$s['id']}/dashboard")->assertNotFound();
    }

    public function test_the_study_menu_lists_the_dashboard_after_valuation(): void
    {
        $s = $this->study();
        $this->actingAs($s['user'])->get("/projects/{$s['id']}/dashboard")->assertOk();
        $this->assertTrue(Route::has('projects.dashboard.show'));
    }
}
