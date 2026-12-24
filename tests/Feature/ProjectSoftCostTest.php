<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  ProjectSoftCostTest — Soft Cost & Expenses of a study.
//
//  The study: ONE tower (plot 500 m², 50% buildable, 3 floors of 100% = 750 m² built, 18 flats of 120 m²).
//  A soft cost of 120,000 therefore costs 160 per built m².
// ══════════════════════════════════════════════════════════════════
class ProjectSoftCostTest extends TestCase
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

    // ── the page ──

    public function test_the_page_opens_empty_with_the_phases_the_company_items_and_the_five_categories(): void
    {
        $s = $this->study();
        $other = $this->makeCompany();
        $this->insertRow('expense_items', ['company_id' => $other->id, 'name' => 'Not Mine', 'cost_center' => 'cost_of_service']);

        $this->open($s)->assertOk()->assertInertia(fn ($p) => $p
            ->component('Projects/SoftCosts/Edit')
            ->has('plans', 0)->has('items', 6)->has('categories', 5)
            ->where('phases.0.properties.0.name', 'Tower')
            ->where('categories.0.value', 'cost_of_service')->where('categories.0.label', 'Soft Cost')
            ->where('result.summary.service_total', 0)->where('result.summary.bua', 750)
            ->where('sectionStatus.soft_costs', false)
        )->assertDontSee('Not Mine');
    }

    public function test_the_items_carry_their_category(): void
    {
        $s = $this->study();

        $this->open($s)->assertInertia(fn ($p) => $p
            ->where('items.0.name', 'Architectural design')->where('items.0.category', 'cost_of_service'));
    }

    // ── saving ──

    public function test_a_soft_cost_is_saved_with_its_item_and_shown_again(): void
    {
        $s = $this->study();

        $this->savePlans($s, [$this->plan($s)])->assertSessionHasNoErrors()->assertRedirect("/projects/{$s['id']}/soft-costs");

        $this->assertDatabaseHas('soft_cost_plans', ['project_id' => $s['id'], 'category' => 'cost_of_service', 'expense_item_id' => $s['design'], 'item_name' => 'Architectural design', 'amount_type' => 'lump_sum', 'payment_mode' => 'cash']);
        $this->open($s)->assertInertia(fn ($p) => $p
            ->has('plans', 1)->where('plans.0.expense_item_id', $s['design'])->where('plans.0.amount', 120000)->where('sectionStatus.soft_costs', true));
    }

    public function test_the_numbers_go_down_to_the_use_and_give_the_cost_per_square_meter(): void
    {
        $s = $this->study();
        $this->savePlans($s, [$this->plan($s)])->assertSessionHasNoErrors();

        $this->open($s)->assertInertia(fn ($p) => $p
            ->where('result.summary.service_total', 120000)->where('result.summary.sga_total', 0)
            ->where('result.phases.0.soft', 120000)->where('result.phases.0.cost_per_bua', 160)
            ->where('result.phases.0.types.0.category', 'residential')->where('result.phases.0.types.0.soft', 120000)
            ->where('result.phases.0.properties.0.soft', 120000)
            ->where('result.summary.cost_per_bua', 160)
        );
    }

    public function test_marketing_is_sga_and_is_kept_out_of_the_cost_per_square_meter(): void
    {
        $s = $this->study();
        $this->savePlans($s, [$this->plan($s), $this->plan($s, ['category' => 'marketing_expenses', 'expense_item_id' => $s['campaign'], 'amount_type' => 'one_time', 'amount' => 1200000, 'duration_months' => 12, 'payment_mode' => 'custom', 'payment_rows' => [['percent' => 50, 'days' => 0], ['percent' => 50, 'days' => 30]]])])->assertSessionHasNoErrors();

        $this->open($s)->assertInertia(fn ($p) => $p
            ->where('result.summary.service_total', 120000)->where('result.summary.sga_total', 1200000)
            ->where('result.summary.cost_per_bua', 160)
            ->where('result.monthly.sga_expense.0', 100000)->where('result.monthly.sga_cash.0', 600000)->where('result.monthly.sga_cash.1', 600000)
        );
    }

    public function test_several_plans_are_saved_in_order_and_removed_plans_are_deleted(): void
    {
        $s = $this->study();
        $this->savePlans($s, [$this->plan($s), $this->plan($s, ['expense_item_id' => $s['supervision'], 'amount' => 5000])])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('soft_cost_plans')->where('project_id', $s['id'])->count());

        $first = DB::table('soft_cost_plans')->where('project_id', $s['id'])->orderBy('id')->first();
        $this->savePlans($s, [$this->plan($s, ['id' => $first->id, 'amount' => 130000])])->assertSessionHasNoErrors();

        $this->assertSame(1, DB::table('soft_cost_plans')->where('project_id', $s['id'])->count());
        $this->assertEquals(130000, DB::table('soft_cost_plans')->where('id', $first->id)->value('amount'));
    }

    public function test_every_category_can_be_saved_with_its_own_choices(): void
    {
        $s = $this->study();

        $this->savePlans($s, [
            $this->plan($s, ['amount_type' => 'pct_construction', 'amount' => 3]),
            $this->plan($s, ['category' => 'other_opex', 'expense_item_id' => $s['running'], 'amount_type' => 'monthly', 'amount' => 20000, 'payment_mode' => 'quarterly_advance']),
            $this->plan($s, ['category' => 'sales_expenses', 'expense_item_id' => $s['brokers'], 'amount_type' => 'pct_sales', 'amount' => 2, 'payment_mode' => 'monthly']),
            $this->plan($s, ['category' => 'general_expense', 'expense_item_id' => $s['office'], 'amount_type' => 'monthly', 'amount' => 90000, 'payment_mode' => 'annual_advance']),
        ])->assertSessionHasNoErrors();

        $this->assertSame(4, DB::table('soft_cost_plans')->where('project_id', $s['id'])->count());
        $this->assertDatabaseHas('soft_cost_plans', ['category' => 'other_opex', 'payment_mode' => 'quarterly_advance']);
        $this->assertDatabaseHas('soft_cost_plans', ['category' => 'general_expense', 'payment_mode' => 'annual_advance']);
    }

    public function test_a_payment_mode_that_does_not_fit_is_saved_as_the_first_choice_not_refused(): void
    {
        $s = $this->study();

        $this->savePlans($s, [$this->plan($s, ['payment_mode' => 'quarterly_advance'])])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('soft_cost_plans', ['project_id' => $s['id'], 'payment_mode' => 'cash']);
    }

    public function test_customized_payment_rows_are_saved_and_plain_ones_are_not_kept(): void
    {
        $s = $this->study();
        $this->savePlans($s, [$this->plan($s, ['payment_mode' => 'custom', 'payment_rows' => [['percent' => 40, 'days' => 0], ['percent' => 60, 'days' => 45]]])])->assertSessionHasNoErrors();

        $this->open($s)->assertInertia(fn ($p) => $p->where('plans.0.payment_mode', 'custom')->where('plans.0.payment_rows.1.days', 45)->where('plans.0.payment_rows.1.percent', 60));

        $this->savePlans($s, [$this->plan($s, ['id' => DB::table('soft_cost_plans')->value('id'), 'payment_mode' => 'cash', 'payment_rows' => [['percent' => 100, 'days' => 5]]])])->assertSessionHasNoErrors();
        $this->open($s)->assertInertia(fn ($p) => $p->where('plans.0.payment_mode', 'cash')->has('plans.0.payment_rows', 0));
    }

    // ── what is refused ──

    public function test_an_item_is_required(): void
    {
        $s = $this->study();

        $this->savePlans($s, [$this->plan($s, ['expense_item_id' => null])])->assertSessionHasErrors('plans.0.expense_item_id');
        $this->assertSame(0, DB::table('soft_cost_plans')->count());
    }

    public function test_another_companys_item_is_refused(): void
    {
        $s = $this->study();
        $other = $this->makeCompany();
        $theirs = $this->insertRow('expense_items', ['company_id' => $other->id, 'name' => 'Theirs', 'cost_center' => 'cost_of_service']);

        $this->savePlans($s, [$this->plan($s, ['expense_item_id' => $theirs])])->assertSessionHasErrors('plans.0.expense_item_id');
        $this->assertSame(0, DB::table('soft_cost_plans')->count());
    }

    public function test_an_item_of_another_category_is_refused(): void
    {
        $s = $this->study();

        $this->savePlans($s, [$this->plan($s, ['category' => 'marketing_expenses', 'amount_type' => 'monthly', 'payment_mode' => 'monthly'])])->assertSessionHasErrors('plans.0.expense_item_id');
    }

    public function test_an_amount_type_of_the_other_family_is_refused(): void
    {
        $s = $this->study();

        $this->savePlans($s, [$this->plan($s, ['amount_type' => 'monthly'])])->assertSessionHasErrors('plans.0.amount_type');
        $this->savePlans($s, [$this->plan($s, ['category' => 'sales_expenses', 'expense_item_id' => $s['brokers'], 'amount_type' => 'lump_sum'])])->assertSessionHasErrors('plans.0.amount_type');
    }

    public function test_customized_payment_rows_must_add_up_to_100(): void
    {
        $s = $this->study();

        $this->savePlans($s, [$this->plan($s, ['payment_mode' => 'custom', 'payment_rows' => [['percent' => 50, 'days' => 0], ['percent' => 30, 'days' => 30]]])])->assertSessionHasErrors('plans.0.payment_rows');
        $this->savePlans($s, [$this->plan($s, ['payment_mode' => 'custom', 'payment_rows' => []])])->assertSessionHasErrors('plans.0.payment_rows');
    }

    public function test_a_phase_or_property_that_is_not_in_the_study_is_refused(): void
    {
        $s = $this->study();

        $this->savePlans($s, [$this->plan($s, ['compound_land_id' => 999])])->assertSessionHasErrors('plans.0.compound_land_id');
        $this->savePlans($s, [$this->plan($s, ['scope' => 'property', 'building_id' => 999])])->assertSessionHasErrors('plans.0.building_id');
        $this->savePlans($s, [$this->plan($s, ['scope' => 'property', 'building_id' => $s['building']])])->assertSessionHasNoErrors();
    }

    public function test_my_own_percentages_must_add_up_to_100(): void
    {
        $s = $this->study();

        $this->savePlans($s, [$this->plan($s, ['allocation_base' => 'manual', 'manual_split' => [(string) $s['building'] => 60]])])->assertSessionHasErrors('plans.0.manual_split');
        $this->savePlans($s, [$this->plan($s, ['allocation_base' => 'manual', 'manual_split' => [(string) $s['building'] => 100]])])->assertSessionHasNoErrors();
    }

    public function test_bad_numbers_are_refused(): void
    {
        $s = $this->study();

        $this->savePlans($s, [$this->plan($s, ['amount' => -5])])->assertSessionHasErrors('plans.0.amount');
        $this->savePlans($s, [$this->plan($s, ['duration_months' => 0])])->assertSessionHasErrors('plans.0.duration_months');
        $this->savePlans($s, [$this->plan($s, ['start_month' => -1])])->assertSessionHasErrors('plans.0.start_month');
        $this->savePlans($s, [$this->plan($s, ['allocation_base' => 'equal'])])->assertSessionHasErrors('plans.0.allocation_base');
        $this->savePlans($s, [$this->plan($s, ['category' => 'nonsense'])])->assertSessionHasErrors('plans.0.category');
    }

    // ── warnings ──

    public function test_a_percentage_of_sales_with_no_sales_plan_warns_instead_of_failing(): void
    {
        $s = $this->study();
        $this->savePlans($s, [$this->plan($s, ['category' => 'sales_expenses', 'expense_item_id' => $s['brokers'], 'amount_type' => 'pct_sales', 'amount' => 2, 'payment_mode' => 'monthly'])])->assertSessionHasNoErrors();

        $this->open($s)->assertInertia(fn ($p) => $p->where('result.warnings.0', ['no_sales'])->where('result.summary.sga_total', 0));
    }

    public function test_a_percentage_of_construction_reads_the_construction_plans(): void
    {
        $s = $this->study();
        $activity = $this->insertRow('construction_activities', ['company_id' => $s['company']->id, 'name' => 'Structure']);
        $this->insertRow('construction_plans', [
            'project_id' => $s['id'], 'construction_activity_id' => $activity, 'activity_name' => 'Structure', 'scope' => 'phase', 'compound_land_id' => null,
            'cost_mode' => 'per_m2', 'rate' => 10000, 'contingency_percent' => 0, 'start_month' => 0, 'duration_months' => 10, 'curve' => 'even',
            'down_percent' => 100, 'balance_rows' => json_encode([]),
        ]);

        // 750 m² x 10,000 = 7,500,000; 4% of it = 300,000
        $this->savePlans($s, [$this->plan($s, ['amount_type' => 'pct_construction', 'amount' => 4])])->assertSessionHasNoErrors();

        $this->open($s)->assertInertia(fn ($p) => $p
            ->where('result.summary.construction', 7500000)->where('result.summary.service_total', 300000)
            ->where('result.phases.0.total', 7800000)->where('result.summary.cost_per_bua', 10400)
            ->where('result.warnings.0', []));
    }

    // ── live numbers ──

    public function test_the_preview_gives_the_numbers_and_saves_nothing(): void
    {
        $s = $this->study();

        $this->actingAs($s['user'])->postJson("/projects/{$s['id']}/soft-costs/preview", ['plans' => [$this->plan($s)]])
            ->assertOk()->assertJsonPath('summary.service_total', 120000)->assertJsonPath('phases.0.cost_per_bua', 160);
        $this->assertSame(0, DB::table('soft_cost_plans')->count());
    }

    public function test_the_preview_survives_half_typed_plans(): void
    {
        $s = $this->study();

        $this->actingAs($s['user'])->postJson("/projects/{$s['id']}/soft-costs/preview", ['plans' => [$this->plan($s, ['amount' => '', 'expense_item_id' => '', 'amount_type' => 'nonsense', 'payment_mode' => 'x'])]])
            ->assertOk()->assertJsonPath('summary.service_total', 0);
    }

    // ── who can see it ──

    public function test_another_companys_study_is_not_found(): void
    {
        $s = $this->study();
        $other = $this->makeCompany();
        $stranger = $this->makeUser('company_admin', $other);

        $this->actingAs($stranger)->get("/projects/{$s['id']}/soft-costs/edit")->assertNotFound();
        $this->actingAs($stranger)->put("/projects/{$s['id']}/soft-costs", ['plans' => []])->assertNotFound();
        $this->actingAs($stranger)->postJson("/projects/{$s['id']}/soft-costs/preview", ['plans' => []])->assertNotFound();
    }

    public function test_a_signed_out_visitor_is_sent_to_login(): void
    {
        $s = $this->study();

        $this->get("/projects/{$s['id']}/soft-costs/edit")->assertRedirect('/login');
        $this->put("/projects/{$s['id']}/soft-costs", ['plans' => []])->assertRedirect('/login');
    }
}
