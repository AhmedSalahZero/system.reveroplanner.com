<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Services\LandCostService;
use App\Services\PlanTables;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use App\Http\Middleware\ReadDatabaseOnce;
use App\Models\InstallmentCollectionPlan;
use Illuminate\Support\Facades\Schema;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;

class ResultPagesReadOnceTest extends TestCase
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


    private function phases(int $count): array
    {
        $s = $this->both();
        DB::table('projects')->where('id', $s['id'])->update(['setup_type' => 'compound']);
        $sales = (array) DB::table('sales_plans')->where('project_id', $s['id'])->first();
        $rent = (array) DB::table('rent_plans')->where('project_id', $s['id'])->first();
        $b = (array) DB::table('project_buildings')->where('project_id', $s['id'])->first();
        $f = (array) DB::table('project_building_floors')->where('project_building_id', $b['id'])->first();
        $u = (array) DB::table('project_building_units')->where('project_building_floor_id', $f['id'])->first();
        for ($i = 1; $i <= $count; $i++) {
            $land = $this->insertRow('compound_lands', ['project_id' => $s['id'], 'name' => "Phase $i"]);
            unset($sales['id'], $rent['id']);
            $bid = $this->insertRow('compound_buildings', ['compound_land_id' => $land, 'name' => 'Tower', 'plot_area_sqm' => 500, 'count' => 2, 'permitted_construction_percent' => 50, 'selling_structure' => 'per_floor']);
            $fid = $this->insertRow('compound_building_floors', ['compound_building_id' => $bid, 'count' => 3, 'construction_percent' => 100, 'saleable_conversion_value' => 1.2, 'project_type' => 'residential']);
            $this->insertRow('compound_building_units', ['compound_building_floor_id' => $fid, 'name' => 'Flat 120', 'count' => 4, 'saleable_area_sqm' => 120, 'sort_order' => 0]);
            $key = LandCostService::optionKey($land, $bid, 'Flat 120', null, 'residential', 120.0);
            DB::table('sales_plans')->insert(['compound_land_id' => $land, 'unit_rows' => json_encode([['key' => $key, 'units_for_sale' => 12, 'price_per_sqm' => 10000, 'installment_plan_id' => null]])] + $sales);
            DB::table('rent_plans')->insert(['compound_land_id' => $land, 'unit_rows' => json_encode([['key' => $key, 'units_for_rent' => null, 'rent_per_unit' => 10000, 'rent_per_sqm' => null]])] + $rent);
        }
        DB::table('sales_plans')->where('project_id', $s['id'])->whereNull('compound_land_id')->delete();
        DB::table('rent_plans')->where('project_id', $s['id'])->whereNull('compound_land_id')->delete();

        return $s;
    }

    public function test_result_pages_read_each_thing_once_and_show_the_same_figures(): void
    {
        $s = $this->phases(3);
        $this->actingAs($s['user']);
        $count = 0;
        DB::listen(function () use (&$count) { $count++; });

        foreach (['dashboard', 'cash-flow', 'balance-sheet', 'valuation', 'soft-costs'] as $u) {
            $this->withoutMiddleware(ReadDatabaseOnce::class);
            $every = $this->get("/projects/{$s['id']}/$u")->assertOk()->viewData('page')['props'];
            $this->withMiddleware(ReadDatabaseOnce::class);
            $count = 0;
            $once = $this->get("/projects/{$s['id']}/$u")->assertOk()->viewData('page')['props'];

            $this->assertLessThan(80, $count, $u);
            $this->assertEquals(json_decode(json_encode($every), true), json_decode(json_encode($once), true), $u);
        }
    }

    public function test_a_change_is_seen_at_once_and_the_memory_is_emptied_afterwards(): void
    {
        $s = $this->phases(1);
        $name = fn () => DB::table('projects')->where('id', $s['id'])->value('name');

        DB::connection()->readOnce(function () use ($s, $name) {
            $this->assertSame('Palm', $name());
            DB::table('projects')->where('id', $s['id'])->update(['name' => 'Oasis']);
            $this->assertSame('Oasis', $name());
        });

        $count = 0;
        DB::listen(function () use (&$count) { $count++; });
        $name();
        $name();
        $this->assertSame(2, $count);                                    // switched off outside a page
    }
}
