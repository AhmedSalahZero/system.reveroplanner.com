<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectFunding;
use App\Services\StudyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FundingTest — the peak need of a study and how it is covered.
//
//  Worked example — a study starting 01/2026 for 60 months, ONE property "Tower": 24 flats of 120 m²
//  at 10,000 per m² = 28,800,000, sold evenly over months 0 to 3 (7,200,000 a month), paying 20% at the
//  sale (1,440,000 a month in months 0 to 3) and 80% six months later (5,760,000 a month in months 6 to 9).
//  A land of 10,000,000 is bought and paid in cash in month 0.
//
//  Cash of the project:  month 0  −10,000,000 + 1,440,000 = −8,560,000;  months 1-3 +1,440,000 each.
//  The deepest point is month 0: the need is 8,560,000.
// ══════════════════════════════════════════════════════════════════
class FundingTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    /** @return array{user: \App\Models\User, project: Project, id: int} */
    private function study(bool $withLand = true): array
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
            'sales_start_after' => 0, 'sales_period_months' => 4, 'spread' => 'even', 'sell_through_percent' => 100,
            'installment_plan_id' => $plan,
        ]);
        if ($withLand) {
            $this->insertRow('project_lands', [
                'project_id' => $id, 'land_area_sqm' => 5000, 'total_land_cost' => 10000000,
                'land_purchase_month_offset' => 0, 'payment_mode' => 'cash', 'cash_month_offset' => 0,
            ]);
        }

        return ['user' => $user, 'project' => Project::findOrFail($id), 'id' => $id];
    }

    private function body(array $over = []): array
    {
        return $over + [
            'loan_percent' => 0, 'cushion_percent' => 0, 'equity_month_offset' => 0,
            'loan_annual_rate' => 0, 'loan_term_months' => 12, 'loan_installment_interval' => 'monthly', 'loan_disbursement_month_offset' => 0,
            'loan_schedule_type' => 'normal', 'loan_grace_months' => 0, 'loan_step_pct' => null, 'loan_step_interval' => 'annual', 'loan_payment_timing' => 'end',
        ];
    }

    // ── the calculation ──────────────────────────────────────────

    public function test_the_need_is_the_deepest_point_of_the_cash(): void
    {
        $s = $this->study();

        $cash = StudyService::operatingCash($s['project']);

        $this->assertEqualsWithDelta(-8560000, $cash['net'][0], 0.01);
        $this->assertEqualsWithDelta(1440000, $cash['net'][1], 0.01);
        $this->assertEqualsWithDelta(10000000, -$cash['parts']['land'][0], 0.01);
        $this->assertEqualsWithDelta(28800000, array_sum($cash['parts']['collections']), 0.01);
    }

    public function test_with_all_equity_the_equity_is_the_need_and_the_cash_never_runs_short(): void
    {
        $s = $this->study();

        $f = StudyService::funding($s['project'], $this->body());

        $this->assertEqualsWithDelta(8560000, $f['need'], 0.01);
        $this->assertSame(0, $f['peak_month']);
        $this->assertEqualsWithDelta(8560000, $f['equity'], 0.01);
        $this->assertEqualsWithDelta(0, $f['gap'], 0.01);
        $this->assertSame([], $f['short_months']);
        $this->assertEqualsWithDelta(0, $f['min_cash'], 0.01);
    }

    public function test_the_cushion_is_added_to_the_equity_and_stays_in_the_bank(): void
    {
        $s = $this->study();

        $f = StudyService::funding($s['project'], $this->body(['cushion_percent' => 10]));

        $this->assertEqualsWithDelta(856000, $f['cushion'], 0.01);
        $this->assertEqualsWithDelta(8560000 + 856000, $f['monthly']['equity_in'][0], 0.01);
        $this->assertEqualsWithDelta(856000, $f['min_cash'], 0.01);
    }

    public function test_a_loan_at_no_interest_covers_its_share_and_the_interest_free_repayments_raise_the_need(): void
    {
        $s = $this->study();

        $f = StudyService::funding($s['project'], $this->body(['loan_percent' => 60, 'loan_term_months' => 12]));

        $this->assertTrue($f['converged']);
        $this->assertGreaterThanOrEqual(8560000, $f['need']);
        // the loan is 60% of the need before the loan (8,560,000); the equity is the 40% left, plus whatever the repayments add
        $this->assertEqualsWithDelta(8560000 * 0.6, $f['loan'], 0.05);
        $this->assertGreaterThanOrEqual(8560000 * 0.4 - 0.05, $f['equity']);
        $this->assertEqualsWithDelta($f['equity'] + $f['loan'], $f['need'], 0.1);
        // the equity is paid in first, the loan after it, and both add up to what was chosen
        $this->assertEqualsWithDelta($f['equity'], array_sum($f['monthly']['equity_in']), 0.1);
        $this->assertEqualsWithDelta($f['loan'], array_sum($f['monthly']['loan_draw']), 0.1);
        $this->assertTrue($f['equity_to'] <= $f['loan_from']);
        $this->assertEqualsWithDelta(0, $f['gap'], 0.05);
        $this->assertSame([], $f['short_months']);
        $this->assertEqualsWithDelta($f['loan'], array_sum($f['monthly']['loan_principal']), 0.1);
    }

    public function test_a_study_with_no_costs_needs_no_funding(): void
    {
        $s = $this->study(false);

        $f = StudyService::funding($s['project'], $this->body());

        $this->assertEqualsWithDelta(0, $f['need'], 0.01);
        $this->assertNull($f['peak_month']);
    }

    // ── what is saved ────────────────────────────────────────────

    public function test_a_study_with_nothing_saved_opens_on_the_defaults(): void
    {
        $this->assertSame(40.0, ProjectFunding::forProject($this->study()['project'])['equity_percent']);
    }

    public function test_the_page_opens_with_the_need_and_the_defaults(): void
    {
        $s = $this->study();

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/funding")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Projects/Funding/Edit')
                ->where('saved', false)
                ->where('settings.equity_percent', 40)
                ->where('settings.loan_percent', 60)
                ->where('settings.cushion_percent', 10)
                ->has('funding.need')
                ->has('funding.monthly.cash')
                ->missing('funding.settings'));
    }

    public function test_saving_keeps_the_choices(): void
    {
        $s = $this->study();

        $this->actingAs($s['user'])->put("/projects/{$s['id']}/funding", $this->body(['loan_percent' => 70, 'cushion_percent' => 5, 'loan_annual_rate' => 18]))
            ->assertRedirect("/projects/{$s['id']}/funding");

        $row = ProjectFunding::where('project_id', $s['id'])->first();
        $this->assertSame(30.0, $row->equity_percent);
        $this->assertSame(70.0, $row->loan_percent);
        $this->assertSame(18.0, $row->loan_annual_rate);
        $this->assertCount(1, ProjectFunding::all());

        // saving again changes the same row
        $this->actingAs($s['user'])->put("/projects/{$s['id']}/funding", $this->body(['loan_percent' => 50]));
        $this->assertCount(1, ProjectFunding::all());
        $this->assertSame(50.0, ProjectFunding::where('project_id', $s['id'])->first()->equity_percent);
    }

    public function test_a_loan_type_that_has_no_grace_does_not_keep_one(): void
    {
        $s = $this->study();

        $this->actingAs($s['user'])->put("/projects/{$s['id']}/funding", $this->body(['loan_schedule_type' => 'normal', 'loan_grace_months' => 6, 'loan_step_pct' => 5]));

        $row = ProjectFunding::where('project_id', $s['id'])->first();
        $this->assertSame(0, $row->loan_grace_months);
        $this->assertNull($row->loan_step_pct);
    }

    public function test_wrong_values_are_refused(): void
    {
        $s = $this->study();

        $this->actingAs($s['user'])->put("/projects/{$s['id']}/funding", $this->body(['loan_percent' => 120, 'loan_term_months' => 0, 'loan_schedule_type' => 'nonsense']))
            ->assertSessionHasErrors(['loan_percent', 'loan_term_months', 'loan_schedule_type']);
        $this->assertDatabaseCount('project_funding', 0);
    }

    public function test_the_preview_answers_without_saving(): void
    {
        $s = $this->study();

        $this->actingAs($s['user'])->postJson("/projects/{$s['id']}/funding/preview", $this->body())
            ->assertOk()
            ->assertJsonPath('converged', true)
            ->assertJsonMissingPath('settings');

        $this->assertDatabaseCount('project_funding', 0);
    }

    public function test_guests_and_other_companies_are_kept_out(): void
    {
        $s = $this->study();
        $stranger = $this->makeUser('company_admin', $this->makeCompany());

        $this->get("/projects/{$s['id']}/funding")->assertRedirect('/login');
        $this->put("/projects/{$s['id']}/funding", $this->body())->assertRedirect('/login');
        $this->post("/projects/{$s['id']}/funding/preview", $this->body())->assertRedirect('/login');

        $this->actingAs($stranger)->get("/projects/{$s['id']}/funding")->assertNotFound();
        $this->actingAs($stranger)->put("/projects/{$s['id']}/funding", $this->body())->assertNotFound();
        $this->actingAs($stranger)->postJson("/projects/{$s['id']}/funding/preview", $this->body())->assertNotFound();
        $this->assertDatabaseCount('project_funding', 0);
    }
}
