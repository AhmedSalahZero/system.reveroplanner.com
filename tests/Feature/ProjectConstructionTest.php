<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  ProjectConstructionTest — the Construction step.
//
//  Worked example — a study starting 01/2026 with ONE property "Tower":
//    1 tower × 3 floors (100% built) × 6 flats of 120 m² on each floor; plot 500 m²,
//    permitted 50% → footprint 250 m², built area = 250 × 3 = 750 m², 18 flats.
//  A plan "Structure": 10,000 per built m², 5% contingency, no inflation, 12 months,
//  paid 20% down + 40% after 30 days + 40% after 60 days.
//    base 7,500,000 · contingency 375,000 · total 7,875,000
// ══════════════════════════════════════════════════════════════════
class ProjectConstructionTest extends TestCase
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
        $activity = $this->insertRow('construction_activities', ['company_id' => $company->id, 'name' => 'Structure']);

        return ['user' => $user, 'company' => $company, 'id' => $id, 'building' => $b, 'activity' => $activity];
    }

    private function plan(array $s, array $over = []): array
    {
        return array_replace([
            'id' => null, 'construction_activity_id' => $s['activity'], 'sub_activity' => '', 'scope' => 'phase', 'compound_land_id' => null, 'building_id' => null,
            'allocation_base' => 'bua', 'manual_split' => [], 'cost_mode' => 'per_m2', 'rate' => 10000, 'contingency_percent' => 5, 'inflation_percent' => 0,
            'start_month' => 0, 'duration_months' => 12, 'curve' => 'even', 'down_percent' => 20,
            'balance_rows' => [['percent' => 40, 'days' => 30], ['percent' => 40, 'days' => 60]],
            'retention_percent' => 0, 'retention_release_months' => 12, 'adjust_prices' => false, 'adjust_weights' => [], 'notes' => '',
        ], $over);
    }

    private function savePlans(array $s, array $plans)
    {
        return $this->actingAs($s['user'])->put("/projects/{$s['id']}/construction", ['plans' => $plans]);
    }

    public function test_the_page_opens_empty_with_the_study_inventory_and_company_activities(): void
    {
        $s = $this->study();
        $other = $this->makeCompany();
        $this->insertRow('construction_activities', ['company_id' => $other->id, 'name' => 'Not Mine']);

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/construction")->assertOk()
            ->assertInertia(fn ($p) => $p->component('Projects/Construction/Edit')
                ->has('plans', 0)
                ->has('activities', 1)->where('activities.0.name', 'Structure')
                ->where('inventory.0.properties.0.bua', 750)->where('inventory.0.properties.0.units', 18)
                ->where('defaults.down_percent', 20)
                ->where('sectionStatus.construction', false))
            ->assertDontSee('Not Mine');
    }

    public function test_saving_keeps_the_plan_and_the_page_shows_its_numbers(): void
    {
        $s = $this->study();

        $this->savePlans($s, [$this->plan($s, ['sub_activity' => ' Str-1 '])])->assertRedirect("/projects/{$s['id']}/construction");

        $this->assertDatabaseHas('construction_plans', ['project_id' => $s['id'], 'sub_activity' => 'Str-1', 'activity_name' => 'Structure', 'scope' => 'phase']);
        $this->actingAs($s['user'])->get("/projects/{$s['id']}/construction")->assertOk()
            ->assertInertia(fn ($p) => $p->has('plans', 1)->where('plans.0.sub_activity', 'Str-1')
                ->where('result.plans.0.totals.base', 7500000)->where('result.plans.0.totals.contingency', 375000)->where('result.plans.0.totals.total', 7875000)
                ->where('sectionStatus.construction', true));
    }

    public function test_a_study_can_have_several_plans_of_the_same_activity(): void
    {
        $s = $this->study();

        $this->savePlans($s, [$this->plan($s, ['sub_activity' => 'Mas-Sub-1']), $this->plan($s, ['sub_activity' => 'Mas-Sub-2', 'rate' => 5000])])->assertSessionHasNoErrors();

        $this->assertSame(2, DB::table('construction_plans')->where('project_id', $s['id'])->count());
        $this->actingAs($s['user'])->get("/projects/{$s['id']}/construction")
            ->assertInertia(fn ($p) => $p->where('result.summary.total', 7875000 + 3937500)->where('result.warnings.0', [])->where('result.warnings.1', []));
    }

    public function test_the_same_activity_sub_activity_and_scope_twice_is_a_warning_not_an_error(): void
    {
        $s = $this->study();

        $this->savePlans($s, [$this->plan($s), $this->plan($s)])->assertSessionHasNoErrors();

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/construction")
            ->assertInertia(fn ($p) => $p->where('result.warnings.0', [])->where('result.warnings.1', ['duplicate']));
    }

    public function test_saving_again_updates_by_id_and_removes_what_is_not_sent(): void
    {
        $s = $this->study();
        $this->savePlans($s, [$this->plan($s, ['sub_activity' => 'A']), $this->plan($s, ['sub_activity' => 'B'])]);
        $a = DB::table('construction_plans')->where('sub_activity', 'A')->value('id');

        $this->savePlans($s, [$this->plan($s, ['id' => $a, 'sub_activity' => 'A', 'rate' => 12000])])->assertSessionHasNoErrors();

        $this->assertSame(1, DB::table('construction_plans')->where('project_id', $s['id'])->count());
        $this->assertEquals(12000, DB::table('construction_plans')->where('id', $a)->value('rate'));
    }

    public function test_saving_an_empty_list_removes_every_plan(): void
    {
        $s = $this->study();
        $this->savePlans($s, [$this->plan($s)]);

        $this->savePlans($s, [])->assertSessionHasNoErrors();

        $this->assertSame(0, DB::table('construction_plans')->where('project_id', $s['id'])->count());
    }

    public function test_the_payment_rows_must_add_up_to_100(): void
    {
        $s = $this->study();

        $this->savePlans($s, [$this->plan($s, ['down_percent' => 30])])->assertSessionHasErrors('plans.0.down_percent');
        $this->assertSame(0, DB::table('construction_plans')->count());
    }

    public function test_one_payment_of_100_percent_is_fine(): void
    {
        $s = $this->study();

        $this->savePlans($s, [$this->plan($s, ['down_percent' => 0, 'balance_rows' => [['percent' => 100, 'days' => 0]]])])->assertSessionHasNoErrors();
    }

    public function test_an_activity_of_another_company_is_refused(): void
    {
        $s = $this->study();
        $other = $this->makeCompany();
        $theirs = $this->insertRow('construction_activities', ['company_id' => $other->id, 'name' => 'Theirs']);

        $this->savePlans($s, [$this->plan($s, ['construction_activity_id' => $theirs])])->assertSessionHasErrors('plans.0.construction_activity_id');
    }

    public function test_a_phase_or_property_that_is_not_in_the_study_is_refused(): void
    {
        $s = $this->study();

        $this->savePlans($s, [$this->plan($s, ['compound_land_id' => 999999])])->assertSessionHasErrors('plans.0.compound_land_id');
        $this->savePlans($s, [$this->plan($s, ['scope' => 'property', 'building_id' => 999999])])->assertSessionHasErrors('plans.0.building_id');
        $this->savePlans($s, [$this->plan($s, ['scope' => 'property', 'building_id' => $s['building']])])->assertSessionHasNoErrors();
    }

    public function test_price_weights_must_stay_under_100_and_use_this_studys_factors(): void
    {
        $s = $this->study();
        $mine = $this->insertRow('price_adjustment_factors', ['company_id' => $s['company']->id, 'project_id' => $s['id'], 'name' => 'Cement', 'base_price' => 1000, 'tolerance_percent' => 5]);
        $otherStudy = $this->insertRow('projects', ['company_id' => $s['company']->id, 'name' => 'Other', 'project_types' => json_encode(['residential']), 'setup_type' => 'single_building', 'start_month' => '2026-01-01', 'duration_months' => 60, 'currency' => 'EGP']);
        $theirs = $this->insertRow('price_adjustment_factors', ['company_id' => $s['company']->id, 'project_id' => $otherStudy, 'name' => 'Other study cement', 'base_price' => 1, 'tolerance_percent' => 5]);

        $this->savePlans($s, [$this->plan($s, ['adjust_prices' => true, 'adjust_weights' => [['factor_id' => $mine, 'weight' => 100]]])])->assertSessionHasErrors('plans.0.adjust_weights');
        $this->savePlans($s, [$this->plan($s, ['adjust_prices' => true, 'adjust_weights' => [['factor_id' => $theirs, 'weight' => 20]]])])->assertSessionHasErrors('plans.0.adjust_weights.0.factor_id');
        $this->savePlans($s, [$this->plan($s, ['adjust_prices' => true, 'adjust_weights' => [['factor_id' => $mine, 'weight' => 30]]])])->assertSessionHasNoErrors();
    }

    public function test_a_plan_needs_its_basic_numbers(): void
    {
        $s = $this->study();

        $this->savePlans($s, [$this->plan($s, ['duration_months' => 0, 'rate' => -5, 'curve' => 'zigzag'])])
            ->assertSessionHasErrors(['plans.0.duration_months', 'plans.0.rate', 'plans.0.curve']);
    }

    public function test_an_empty_or_zero_duration_is_refused_and_the_saved_plan_stays(): void
    {
        $s = $this->study();
        $this->savePlans($s, [$this->plan($s, ['duration_months' => 14])])->assertSessionHasNoErrors();
        foreach ([null, 0] as $months) {
            $plan = $this->plan($s, ['duration_months' => $months]);
            $this->savePlans($s, [$plan])->assertSessionHasErrors('plans.0.duration_months');
        }
        $this->assertSame([14], \App\Models\ConstructionPlan::pluck('duration_months')->map(fn ($m) => (int) $m)->all());
    }

    public function test_the_preview_answers_with_numbers_and_saves_nothing(): void
    {
        $s = $this->study();

        $this->actingAs($s['user'])->postJson("/projects/{$s['id']}/construction/preview", ['plans' => [$this->plan($s, ['rate' => 20000])]])
            ->assertOk()
            ->assertJsonPath('plans.0.totals.base', 15000000)
            ->assertJsonPath('summary.bua', 750);
        $this->assertSame(0, DB::table('construction_plans')->count());
    }

    public function test_the_preview_does_not_fail_on_a_half_typed_plan(): void
    {
        $s = $this->study();

        $this->actingAs($s['user'])->postJson("/projects/{$s['id']}/construction/preview", ['plans' => [$this->plan($s, ['rate' => '', 'construction_activity_id' => null])]])->assertOk();
    }

    public function test_the_money_paid_equals_the_cost_of_the_plan(): void
    {
        $s = $this->study();

        $r = $this->actingAs($s['user'])->postJson("/projects/{$s['id']}/construction/preview", ['plans' => [$this->plan($s)]])->assertOk()->json();

        $this->assertEqualsWithDelta(7875000, array_sum($r['monthly']['cash']), 1);
        $this->assertEqualsWithDelta(7875000, array_sum($r['monthly']['work']), 1);
    }

    public function test_another_company_cannot_open_save_or_preview_my_study(): void
    {
        $s = $this->study();
        $other = $this->makeCompany();
        $intruder = $this->makeUser('company_admin', $other);

        $this->actingAs($intruder)->get("/projects/{$s['id']}/construction")->assertNotFound();
        $this->actingAs($intruder)->put("/projects/{$s['id']}/construction", ['plans' => []])->assertNotFound();
        $this->actingAs($intruder)->postJson("/projects/{$s['id']}/construction/preview", ['plans' => []])->assertNotFound();
    }

    public function test_a_guest_is_sent_to_login(): void
    {
        $s = $this->study();
        auth()->logout();

        $this->get("/projects/{$s['id']}/construction")->assertRedirect('/login');
    }

    // ── Service & common areas ──

    private function servicePlan(array $s, array $over = []): array
    {
        return $this->plan($s, array_merge([
            'kind' => 'service', 'service_name' => 'Internal roads', 'construction_activity_id' => null,
            'cost_mode' => 'per_m2', 'rate' => 1500, 'quantity_sqm' => 8000,
        ], $over));
    }

    public function test_a_service_item_is_saved_with_its_name_area_and_rate(): void
    {
        $s = $this->study();

        $this->savePlans($s, [$this->servicePlan($s)])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('construction_plans', ['project_id' => $s['id'], 'kind' => 'service', 'activity_name' => 'Internal roads', 'construction_activity_id' => null]);
        $this->assertEquals(8000, DB::table('construction_plans')->where('project_id', $s['id'])->value('quantity_sqm'));
        // 8,000 m² x 1,500 = 12,000,000 + 5% contingency
        $this->actingAs($s['user'])->get("/projects/{$s['id']}/construction")->assertInertia(fn ($p) => $p
            ->where('plans.0.service_name', 'Internal roads')->where('plans.0.kind', 'service')
            ->where('result.plans.0.totals.base', 12000000)->where('result.plans.0.totals.total', 12600000)
            ->where('result.summary.service_total', 12600000));
    }

    public function test_a_service_lump_sum_forgets_the_area(): void
    {
        $s = $this->study();

        $this->savePlans($s, [$this->servicePlan($s, ['cost_mode' => 'lump_sum', 'rate' => 3000000, 'quantity_sqm' => 500])])->assertSessionHasNoErrors();

        $this->assertNull(DB::table('construction_plans')->where('project_id', $s['id'])->value('quantity_sqm'));
    }

    public function test_a_service_item_needs_a_name_and_cannot_be_for_one_property_or_per_unit(): void
    {
        $s = $this->study();

        $this->savePlans($s, [$this->servicePlan($s, ['service_name' => '  '])])->assertSessionHasErrors('plans.0.service_name');
        $this->savePlans($s, [$this->servicePlan($s, ['scope' => 'property', 'building_id' => $s['building']])])->assertSessionHasErrors('plans.0.scope');
        $this->savePlans($s, [$this->servicePlan($s, ['cost_mode' => 'per_unit'])])->assertSessionHasErrors('plans.0.scope');
        $this->assertSame(0, DB::table('construction_plans')->count());
    }

    public function test_a_building_plan_still_needs_an_activity(): void
    {
        $s = $this->study();

        $this->savePlans($s, [$this->plan($s, ['construction_activity_id' => null])])->assertSessionHasErrors('plans.0.construction_activity_id');
    }

    public function test_service_plans_do_not_count_toward_the_construction_progress_that_launches_sales(): void
    {
        $s = $this->study();
        $this->savePlans($s, [$this->servicePlan($s)]);
        $project = \App\Models\Project::find($s['id']);

        $this->assertNull(\App\Services\ConstructionService::phaseProgress($project, null));

        $this->savePlans($s, [$this->servicePlan($s), $this->plan($s)]);

        $this->assertNotNull(\App\Services\ConstructionService::phaseProgress($project, null));
    }

    public function test_the_preview_prices_a_half_typed_service_item(): void
    {
        $s = $this->study();

        $this->actingAs($s['user'])->postJson("/projects/{$s['id']}/construction/preview", ['plans' => [$this->servicePlan($s, ['service_name' => '', 'quantity_sqm' => ''])]])
            ->assertOk()->assertJsonPath('plans.0.kind', 'service')->assertJsonPath('warnings.0.0', fn ($v) => true);
    }
    // ── The company list of service names ──

    public function test_the_page_offers_the_company_service_names_and_no_other_companys(): void
    {
        $s = $this->study();
        $other = $this->makeCompany();
        $this->insertRow('service_types', ['company_id' => $s['company']->id, 'name' => 'Roads', 'sort_order' => 1]);
        $this->insertRow('service_types', ['company_id' => $s['company']->id, 'name' => 'Gates', 'sort_order' => 2]);
        $this->insertRow('service_types', ['company_id' => $other->id, 'name' => 'Not Mine', 'sort_order' => 1]);

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/construction")->assertOk()
            ->assertInertia(fn ($p) => $p->where('serviceTypes', ['Roads', 'Gates']));
    }

    public function test_a_new_service_name_is_added_to_the_company_list_on_save(): void
    {
        $s = $this->study();

        $this->savePlans($s, [$this->servicePlan($s, ['service_name' => 'Swimming pool'])])->assertSessionHasNoErrors();

        $this->assertSame(1, DB::table('service_types')->where('company_id', $s['company']->id)->where('name', 'Swimming pool')->count());
    }

    public function test_a_name_already_in_the_list_is_not_added_again_whatever_its_capitals(): void
    {
        $s = $this->study();
        $this->insertRow('service_types', ['company_id' => $s['company']->id, 'name' => 'Gates', 'sort_order' => 1]);

        $this->savePlans($s, [$this->servicePlan($s, ['service_name' => 'GATES'])])->assertSessionHasNoErrors();
        $this->savePlans($s, [$this->servicePlan($s, ['service_name' => ' Gates '])])->assertSessionHasNoErrors();

        $this->assertSame(1, DB::table('service_types')->where('company_id', $s['company']->id)->count());
    }

    public function test_the_same_new_name_in_two_plans_is_added_once(): void
    {
        $s = $this->study();

        $this->savePlans($s, [
            $this->servicePlan($s, ['service_name' => 'Fence']),
            $this->servicePlan($s, ['service_name' => 'fence']),
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, DB::table('service_types')->where('company_id', $s['company']->id)->count());
    }

    public function test_building_plans_and_failed_saves_add_nothing_to_the_list(): void
    {
        $s = $this->study();

        $this->savePlans($s, [$this->plan($s, ['sub_activity' => 'Mas-Sub-1'])])->assertSessionHasNoErrors();
        $this->savePlans($s, [$this->servicePlan($s, ['service_name' => 'Spa', 'down_percent' => 90])])->assertSessionHasErrors();

        $this->assertSame(0, DB::table('service_types')->where('company_id', $s['company']->id)->count());
    }

    public function test_a_new_name_goes_only_to_my_company(): void
    {
        $s = $this->study();
        $other = $this->makeCompany();

        $this->savePlans($s, [$this->servicePlan($s, ['service_name' => 'Helipad'])])->assertSessionHasNoErrors();

        $this->assertSame(0, DB::table('service_types')->where('company_id', $other->id)->count());
    }

    public function test_the_old_type_box_is_ignored_and_not_stored(): void
    {
        $s = $this->study();

        $this->savePlans($s, [$this->servicePlan($s, ['service_kind' => 'bogus'])])->assertSessionHasNoErrors();

        $this->assertNull(DB::table('construction_plans')->where('project_id', $s['id'])->value('service_kind'));
    }
}
