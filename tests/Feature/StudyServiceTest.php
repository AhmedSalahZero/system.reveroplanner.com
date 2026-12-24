<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Services\StudyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ═════════════════════════════════════════════════════════════════
//  StudyServiceTest — the saved steps of a study turned into accounting numbers.
//
//  A study starting 01/2026 with ONE property "Tower": 2 towers × 3 floors × 4 flats of 120 m² = 24 flats,
//  priced 10,000 per m² by a Price Card, worth 24 × 120 × 10,000 = 28,800,000.
//  Sold evenly over 4 months from month 0 (7,200,000 a month), paid 20% at the sale and 80% six months
//  later (the delivery payment). No Construction step yet, so each sale is delivered 6 months after it:
//  revenue 7,200,000 in each of months 6, 7, 8 and 9.
// ═════════════════════════════════════════════════════════════════
class StudyServiceTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private function study(): Project
    {
        $company = $this->makeCompany();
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
            'sales_start_after' => 0, 'sales_period_months' => 4, 'spread' => 'even', 'sell_through_percent' => 100,
            'installment_plan_id' => $plan,
        ]);

        return Project::findOrFail($id);
    }

    /** The land: 2,400,000 bought in month 1, paid in cash 2 months later (month 3). */
    private function land(Project $project, array $over = []): void
    {
        $this->insertRow('project_lands', array_merge([
            'project_id' => $project->id, 'land_area_sqm' => 5000, 'total_land_cost' => 2400000,
            'land_purchase_month_offset' => 1, 'payment_mode' => 'cash', 'cash_month_offset' => 2,
        ], $over));
    }

    public function test_the_land_is_incurred_when_bought_and_paid_by_its_terms(): void
    {
        $project = $this->study();
        $this->land($project);

        $r = StudyService::landSchedule($project)['0'];

        $this->assertEqualsWithDelta(2400000, $r['incurred'][1], 0.01);
        $this->assertEqualsWithDelta(0, $r['cash'][1], 0.01);
        $this->assertEqualsWithDelta(2400000, $r['cash'][3], 0.01);
    }

    public function test_land_paid_in_units_or_sales_share_is_not_money(): void
    {
        $project = $this->study();
        $this->land($project);
        $project->update(['land_pay_cash' => false]);

        $this->assertSame([], StudyService::landSchedule($project->fresh()));
    }

    public function test_a_setup_expense_is_incurred_in_its_month_and_paid_by_its_terms(): void
    {
        $project = $this->study();
        $this->insertRow('project_setup_expenses', [
            'project_id' => $project->id, 'name' => 'Permit', 'month_offset' => 0, 'amount' => 100000,
            'payment_mode' => 'cash', 'cash_month_offset' => 1,
        ]);

        $r = StudyService::setupSchedule($project)['0'];

        $this->assertEqualsWithDelta(100000, $r['incurred'][0], 0.01);
        $this->assertEqualsWithDelta(100000, $r['cash'][1], 0.01);
    }

    public function test_the_land_waits_in_inventory_and_leaves_as_cost_of_sales_with_each_delivery(): void
    {
        $project = $this->study();
        $this->land($project);

        $r = StudyService::phaseInventory($project, null);

        // 2,400,000 of land in inventory from month 1; four equal sales delivered in months 6 to 9 take a quarter each
        $this->assertEqualsWithDelta(0, $r['inventory'][0], 0.01);
        $this->assertEqualsWithDelta(2400000, $r['inventory'][5], 0.01);
        $this->assertEqualsWithDelta(600000, $r['cost_of_sales'][6], 0.01);
        $this->assertEqualsWithDelta(600000, $r['cost_of_sales'][9], 0.01);
        $this->assertEqualsWithDelta(1800000, $r['inventory'][6], 0.01);
        $this->assertEqualsWithDelta(0, $r['inventory'][9], 0.01);
        $this->assertEqualsWithDelta(2400000, $r['cost_parts']['land'], 0.01);
        $this->assertEqualsWithDelta(28800000, $r['revenue']['totals']['revenue'], 0.01);
    }

    public function test_a_study_with_no_cost_has_an_empty_inventory(): void
    {
        $r = StudyService::phaseInventory($this->study(), null);

        $this->assertEqualsWithDelta(0, $r['totals']['cost'], 0.001);
        $this->assertEqualsWithDelta(0, $r['totals']['cost_of_sales'], 0.001);
    }

    public function test_revenue_is_booked_when_each_sale_is_delivered(): void
    {
        $r = StudyService::phaseRevenue($this->study(), null);

        $this->assertEqualsWithDelta(28800000, $r['totals']['sales_booked'], 0.01);
        $this->assertEqualsWithDelta(7200000, $r['revenue'][6], 0.01);
        $this->assertEqualsWithDelta(7200000, $r['revenue'][9], 0.01);
        $this->assertEqualsWithDelta(0, $r['revenue'][5], 0.01);
        $this->assertEqualsWithDelta(28800000, $r['totals']['revenue'], 0.01);
        $this->assertFalse($r['construction_linked']);
        $this->assertSame(4, $r['warnings']['no_construction_end']);
    }

    public function test_the_money_paid_before_delivery_is_a_customer_advance(): void
    {
        $r = StudyService::phaseRevenue($this->study(), null);

        // by month 3 the four sales have paid 20% each: 4 × 1,440,000
        $this->assertEqualsWithDelta(5760000, $r['advances'][3], 0.01);
        $this->assertEqualsWithDelta(0, $r['receivables'][9], 0.01);
        $this->assertEqualsWithDelta(28800000, $r['totals']['collections'], 0.01);
    }

    public function test_a_study_with_no_construction_has_no_frozen_cost(): void
    {
        $r = StudyService::frozenCost($this->study(), null);

        $this->assertEqualsWithDelta(0, $r['cost'], 0.001);
        $this->assertSame([], $r['by_property']);
    }
}
