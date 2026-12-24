<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Services\LandCostService;
use App\Services\PlanTables;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use App\Models\InstallmentCollectionPlan;
use Illuminate\Support\Facades\Schema;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;

class PlanPagesTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private function study(array $projectValues = []): array
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->insertRow('projects', $projectValues + [
            'company_id' => $company->id, 'name' => 'Palm', 'project_types' => json_encode(['residential']),
            'setup_type' => 'single_building', 'start_month' => '2026-01-01', 'duration_months' => 60, 'currency' => 'EGP',
            'land_pay_cash' => 1, 'land_pay_units' => 0, 'land_pay_sales' => 0,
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
            'sales_start_after' => 0, 'sales_period_months' => 4, 'spread' => 'even', 'sell_through_percent' => 100, 'installment_plan_id' => $plan,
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

        return ['company' => $company, 'user' => $user, 'id' => $id, 'plan' => $plan, 'project' => Project::findOrFail($id)];
    }


    /** Half of the 24 flats sold (14,400,000), the other half rented at 10,000 a month from month 12. */
    private function both(): array
    {
        $s = $this->study();
        $building = (int) DB::table('project_buildings')->where('project_id', $s['id'])->value('id');
        $key = LandCostService::optionKey(null, $building, 'Flat 120', null, 'residential', 120.0);
        DB::table('sales_plans')->where('project_id', $s['id'])->update([
            'unit_rows' => json_encode([['key' => $key, 'units_for_sale' => 12, 'price_per_sqm' => 10000, 'installment_plan_id' => null]]),
        ]);
        $this->insertRow('rent_plans', [
            'project_id' => $s['id'], 'compound_land_id' => null, 'rent_start_after' => 12, 'leasing_period_months' => 1, 'spread' => 'even',
            'collection' => 'monthly', 'lease_years' => 1, 'insurance_months' => 2, 'rent_increase_percent' => 0,
            'unit_rows' => json_encode([['key' => $key, 'units_for_rent' => null, 'rent_per_unit' => 10000, 'rent_per_sqm' => null]]),
        ]);

        return $s;
    }

    public function test_every_list_form_and_table_page_opens(): void
    {
        $s = $this->both();
        $this->actingAs($s['user']);
        foreach ([
            'sales-plan' => 'SalesPlan/Index', 'sales-plan/edit' => 'SalesPlan/Edit', 'sales-plan/schedule' => 'SalesPlan/Schedule', 'sales-plan/collections' => 'SalesPlan/Collections',
            'rent-plan' => 'RentPlan/Index', 'rent-plan/edit' => 'RentPlan/Edit', 'rent-plan/schedule' => 'RentPlan/Schedule', 'rent-plan/collections' => 'RentPlan/Collections',
            'soft-costs' => 'SoftCosts/Index', 'soft-costs/edit' => 'SoftCosts/Edit',
        ] as $url => $page) {
            $this->get("/projects/{$s['id']}/$url")->assertOk()->assertInertia(fn ($p) => $p->component("Projects/$page"));
        }
    }

    public function test_the_sales_tables_add_up(): void
    {
        $p = $this->both()['project'];
        $schedule = PlanTables::table($p, 'sales', 'schedule');
        $cash = PlanTables::table($p, 'sales', 'collections');

        $this->assertEquals(12, $schedule['total']['units']);
        $this->assertEquals(1440, $schedule['total']['area']);
        $this->assertEqualsWithDelta(14400000, $schedule['total']['value'], 1);
        $this->assertEqualsWithDelta(2880000, $cash['total']['down'], 1);                 // 20% on signing
        $this->assertEqualsWithDelta(11520000, $cash['total']['delivery'], 1);           // 80% on delivery
        $this->assertEqualsWithDelta(14400000, $cash['total']['collected'], 1);

        $monthly = PlanTables::table($p, 'sales', 'schedule', 'all', 'monthly');
        $this->assertSame('01/2026', $monthly['rows'][0]['period']);
        $this->assertCount(4, $monthly['rows']);
        $this->assertEquals(3, $monthly['rows'][0]['values']['units']);
        $plan = PlanTables::salesPlans($p)[0];
        $this->assertEquals($schedule['total'], PlanTables::table($p, 'sales', 'schedule', 'plan-' . $plan['id'])['total']);
    }

    public function test_the_rent_tables_add_up_and_run_over_the_study(): void
    {
        $p = $this->both()['project'];
        $schedule = PlanTables::table($p, 'rent', 'schedule');
        $cash = PlanTables::table($p, 'rent', 'collections');

        $this->assertEqualsWithDelta(120000 * 60, $schedule['total']['earned'], 1);
        $this->assertNull($schedule['total']['units_leased']);
        $this->assertSame('2027', $schedule['rows'][0]['period']);
        $this->assertEquals(12, $schedule['rows'][0]['values']['units_leased']);
        $this->assertEqualsWithDelta($cash['total']['received'] + $cash['total']['deposit_in'] - $cash['total']['deposit_out'], $cash['total']['net'], 1);
    }

    public function test_the_tables_download_as_excel_in_both_languages(): void
    {
        $s = $this->both();
        $this->actingAs($s['user']);
        foreach (['sales-plan', 'rent-plan'] as $plan) {
            foreach (['schedule', 'collections'] as $report) {
                foreach (['en', 'ar'] as $lang) {
                    $res = $this->get("/projects/{$s['id']}/$plan/excel/$report?lang=$lang&view=monthly")->assertOk();
                    $this->assertStringStartsWith('PK', $res->streamedContent());
                }
            }
        }
        $this->get("/projects/{$s['id']}/sales-plan/excel/other")->assertNotFound();
    }

    public function test_any_sales_plan_is_deleted_from_the_list_even_the_only_one(): void
    {
        $s = $this->both();
        $this->actingAs($s['user']);
        $first = (int) DB::table('sales_plans')->where('project_id', $s['id'])->value('id');

        $this->delete("/projects/{$s['id']}/sales-plan/$first")->assertRedirect("/projects/{$s['id']}/sales-plan")->assertSessionHas('success');
        $this->assertSame(0, DB::table('sales_plans')->where('project_id', $s['id'])->count());
        $this->assertEquals(0, PlanTables::table($s['project']->fresh(), 'sales', 'schedule')['total']['units'] ?? 0);
        $this->get("/projects/{$s['id']}/sales-plan")->assertOk();
    }

    public function test_nobody_reaches_another_companys_tables_or_deletes_its_rows(): void
    {
        $s = $this->both();
        $expense = $this->insertRow('soft_cost_plans', ['project_id' => $s['id'], 'category' => 'general_expense', 'amount_type' => 'monthly', 'amount' => 1]);
        $sales = (int) DB::table('sales_plans')->where('project_id', $s['id'])->value('id');
        $other = $this->study();
        $this->actingAs($other['user']);

        foreach (['sales-plan', 'sales-plan/schedule', 'sales-plan/excel/collections', 'rent-plan', 'rent-plan/collections', 'soft-costs'] as $url) {
            $this->get("/projects/{$s['id']}/$url")->assertNotFound();
        }
        // neither through their study nor through my own
        foreach ([$s['id'], $other['id']] as $project) {
            $this->delete("/projects/$project/soft-costs/$expense")->assertNotFound();
            $this->delete("/projects/$project/sales-plan/$sales")->assertNotFound();
        }
        $this->assertSame(1, DB::table('soft_cost_plans')->where('project_id', $s['id'])->count());

        $this->actingAs($s['user'])->delete("/projects/{$s['id']}/soft-costs/$expense")->assertRedirect("/projects/{$s['id']}/soft-costs");
        $this->assertSame(0, DB::table('soft_cost_plans')->where('project_id', $s['id'])->count());
    }
}
