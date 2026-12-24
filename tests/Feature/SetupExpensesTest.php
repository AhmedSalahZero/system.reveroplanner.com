<?php

namespace Tests\Feature;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  SetupExpensesTest — Governmental & Setup Expenses on their own page.
//  No phases: one simple list. With phases: every expense carries its own
//  split between the phases (phase_shares), which must add to exactly 100.
//  Comes after Service & Common Areas; saving goes on to Properties.
// ══════════════════════════════════════════════════════════════════
class SetupExpensesTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private function project($company, array $over = []): int
    {
        return $this->insertRow('projects', array_merge([
            'company_id' => $company->id, 'name' => 'Palm', 'project_types' => json_encode(['residential']),
            'setup_type' => 'single_building', 'start_month' => '2026-01-01', 'duration_months' => 60, 'currency' => 'EGP',
        ], $over));
    }

    private function phase(int $projectId, string $name, array $over = []): int
    {
        return $this->insertRow('compound_lands', array_merge([
            'project_id' => $projectId, 'name' => $name, 'land_area_sqm' => 1000, 'total_land_cost' => 1000000, 'payment_mode' => 'cash',
        ], $over));
    }

    private function expense(array $over = []): array
    {
        return array_merge([
            'name' => 'Building permit', 'month_offset' => 1, 'amount' => 100000, 'payment_mode' => 'cash', 'cash_month_offset' => 1,
        ], $over);
    }

    /** a compound project with phases at 60% / 40% of one whole land */
    private function phased(): array
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company, ['setup_type' => 'compound', 'land_mode' => 'whole']);
        $this->insertRow('project_lands', ['project_id' => $id, 'land_area_sqm' => 2000, 'total_land_cost' => 5000000, 'payment_mode' => 'cash']);
        $p1 = $this->phase($id, 'Phase 1', ['land_share_percent' => 60]);
        $p2 = $this->phase($id, 'Phase 2', ['land_share_percent' => 40]);

        return [$user, $id, $p1, $p2, $company];
    }

    public function test_the_page_opens_for_a_study_without_phases(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company);
        $this->insertRow('project_lands', ['project_id' => $id, 'land_area_sqm' => 100, 'total_land_cost' => 7000000, 'payment_mode' => 'cash']);

        $this->actingAs($user)->get("/projects/{$id}/setup-expenses")
            ->assertOk()
            ->assertInertia(fn ($p) => $p->component('Projects/SetupExpenses/Edit')
                ->where('phases', [])->where('landCost', fn ($x) => (float) $x === (float) 7000000)->where('expenses', []));
    }

    public function test_a_simple_list_is_saved_replaced_and_goes_on_to_the_price_cards(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company);

        $this->actingAs($user)->put("/projects/{$id}/setup-expenses", ['expenses' => [$this->expense(), $this->expense(['name' => 'Design', 'amount' => 50000])]])
            ->assertSessionHasNoErrors()->assertRedirect("/projects/{$id}/price-cards");
        $this->assertDatabaseCount('project_setup_expenses', 2);
        $this->assertDatabaseHas('project_setup_expenses', ['project_id' => $id, 'name' => 'Design', 'phase_shares' => null, 'sort_order' => 1]);

        $this->actingAs($user)->put("/projects/{$id}/setup-expenses", ['expenses' => [$this->expense(['name' => 'Only one'])]])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('project_setup_expenses', 1);

        $this->actingAs($user)->put("/projects/{$id}/setup-expenses", ['expenses' => []])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('project_setup_expenses', 0);
    }

    public function test_bad_expenses_are_refused(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company);
        $put = fn (array $e) => $this->actingAs($user)->put("/projects/{$id}/setup-expenses", ['expenses' => [$e]]);

        $put($this->expense(['name' => '']))->assertSessionHasErrors('expenses.0.name');
        $put($this->expense(['amount' => -5]))->assertSessionHasErrors('expenses.0.amount');
        $put($this->expense(['payment_mode' => 'loan']))->assertSessionHasErrors('expenses.0.payment_mode');
        $put($this->expense(['payment_mode' => 'installments']))->assertSessionHasErrors('expenses.0.installment_plan_id');
        $this->assertDatabaseCount('project_setup_expenses', 0);
    }

    public function test_new_expenses_start_at_the_phases_land_share(): void
    {
        [$user, $id, $p1, $p2] = $this->phased();

        $this->actingAs($user)->get("/projects/{$id}/setup-expenses")
            ->assertInertia(fn ($p) => $p->where('phases.0.share', fn ($x) => (float) $x === (float) 60)->where('phases.1.share', fn ($x) => (float) $x === (float) 40)->where('landCost', fn ($x) => (float) $x === (float) 5000000));
    }

    public function test_without_a_land_split_the_phases_start_equal(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company, ['setup_type' => 'compound', 'land_mode' => 'per_phase']);
        $this->phase($id, 'A');
        $this->phase($id, 'B');
        $this->phase($id, 'C');

        $this->actingAs($user)->get("/projects/{$id}/setup-expenses")
            ->assertInertia(fn ($p) => $p->where('phases.0.share', fn ($x) => (float) $x === (float) 33.34)->where('phases.1.share', fn ($x) => (float) $x === (float) 33.33)->where('phases.2.share', fn ($x) => (float) $x === (float) 33.33)
                ->where('landCost', fn ($x) => (float) $x === (float) 3000000));
    }

    public function test_every_expense_keeps_its_own_split_between_the_phases(): void
    {
        [$user, $id, $p1, $p2] = $this->phased();

        $this->actingAs($user)->put("/projects/{$id}/setup-expenses", [
            'expenses' => [
                $this->expense(['name' => 'Building permit', 'phase_shares' => [['id' => $p1, 'share' => 60], ['id' => $p2, 'share' => 40]]]),
                $this->expense(['name' => 'Design fee', 'phase_shares' => [['id' => $p1, 'share' => 100], ['id' => $p2, 'share' => 0]]]),
                $this->expense(['name' => 'Registration', 'phase_shares' => [['id' => $p1, 'share' => 30], ['id' => $p2, 'share' => 70]]]),
            ],
        ])->assertSessionHasNoErrors()->assertRedirect("/projects/{$id}/price-cards");

        $this->actingAs($user)->get("/projects/{$id}/setup-expenses")->assertInertia(fn ($p) => $p->has('expenses', 3)
            ->where('expenses.0.phase_shares.0.id', $p1)->where('expenses.0.phase_shares.0.share', fn ($x) => (float) $x === (float) 60)
            ->where('expenses.1.phase_shares.1.share', fn ($x) => (float) $x === (float) 0)
            ->where('expenses.2.phase_shares.1.id', $p2)->where('expenses.2.phase_shares.1.share', fn ($x) => (float) $x === (float) 70));
    }

    public function test_splits_that_do_not_add_to_exactly_100_are_refused(): void
    {
        [$user, $id, $p1, $p2] = $this->phased();
        $put = fn (array $shares) => $this->actingAs($user)->put("/projects/{$id}/setup-expenses", ['expenses' => [$this->expense(['phase_shares' => $shares])]]);

        $put([['id' => $p1, 'share' => 60], ['id' => $p2, 'share' => 30]])->assertSessionHasErrors('expenses.0.phase_shares');
        $put([['id' => $p1, 'share' => 70], ['id' => $p2, 'share' => 40]])->assertSessionHasErrors('expenses.0.phase_shares');
        $put([['id' => $p1, 'share' => 100]])->assertSessionHasErrors('expenses.0.phase_shares');   // a phase is missing
        $this->actingAs($user)->put("/projects/{$id}/setup-expenses", ['expenses' => [$this->expense()]])->assertSessionHasErrors('expenses.0.phase_shares');
        $this->assertDatabaseCount('project_setup_expenses', 0);
    }

    public function test_one_bad_expense_stops_the_whole_save(): void
    {
        [$user, $id, $p1, $p2] = $this->phased();
        $good = $this->expense(['phase_shares' => [['id' => $p1, 'share' => 50], ['id' => $p2, 'share' => 50]]]);
        $bad = $this->expense(['name' => 'Bad', 'phase_shares' => [['id' => $p1, 'share' => 50], ['id' => $p2, 'share' => 10]]]);

        $this->actingAs($user)->put("/projects/{$id}/setup-expenses", ['expenses' => [$good, $bad]])->assertSessionHasErrors('expenses.1.phase_shares');
        $this->assertDatabaseCount('project_setup_expenses', 0);
    }

    public function test_a_phase_of_another_project_cannot_get_a_percentage(): void
    {
        [$user, $id, $p1, $p2, $company] = $this->phased();
        $other = $this->project($company, ['name' => 'Other', 'setup_type' => 'compound']);
        $foreign = $this->phase($other, 'Foreign');

        $this->actingAs($user)->put("/projects/{$id}/setup-expenses", [
            'expenses' => [$this->expense(['phase_shares' => [['id' => $p1, 'share' => 50], ['id' => $foreign, 'share' => 50]]])],
        ])->assertSessionHasErrors('expenses.0.phase_shares');
        $this->assertDatabaseCount('project_setup_expenses', 0);
    }

    public function test_a_phase_added_later_shows_at_zero_percent_on_old_expenses(): void
    {
        [$user, $id, $p1, $p2] = $this->phased();
        $this->actingAs($user)->put("/projects/{$id}/setup-expenses", ['expenses' => [$this->expense(['phase_shares' => [['id' => $p1, 'share' => 60], ['id' => $p2, 'share' => 40]]])]]);
        $p3 = $this->phase($id, 'Phase 3');

        $this->actingAs($user)->get("/projects/{$id}/setup-expenses")->assertInertia(fn ($p) => $p->has('expenses.0.phase_shares', 3)
            ->where('expenses.0.phase_shares.2.id', $p3)->where('expenses.0.phase_shares.2.share', fn ($x) => (float) $x === (float) 0));
    }

    public function test_the_old_page_level_choice_is_gone_from_the_database(): void
    {
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('projects', 'setup_expense_scope'));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('compound_lands', 'expense_share_percent'));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('project_setup_expenses', 'compound_land_id'));
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasColumn('project_setup_expenses', 'phase_shares'));
    }

    public function test_the_expenses_stay_when_a_phase_is_deleted(): void
    {
        [$user, $id, $p1, $p2] = $this->phased();
        $this->actingAs($user)->put("/projects/{$id}/setup-expenses", ['expenses' => [$this->expense(['phase_shares' => [['id' => $p1, 'share' => 60], ['id' => $p2, 'share' => 40]]])]]);

        $this->actingAs($user)->delete("/projects/{$id}/compound-lands/{$p1}");
        $this->assertDatabaseCount('project_setup_expenses', 1);   // and the page shows only the phase that is left
        $this->actingAs($user)->get("/projects/{$id}/setup-expenses")->assertInertia(fn ($p) => $p->has('expenses.0.phase_shares', 1));
    }

    public function test_a_study_without_a_phase_also_goes_on_to_the_price_cards(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company, ['setup_type' => 'compound', 'land_mode' => 'per_phase']);

        $this->actingAs($user)->put("/projects/{$id}/setup-expenses", ['expenses' => [$this->expense()]])
            ->assertSessionHasNoErrors()->assertRedirect("/projects/{$id}/price-cards");
    }

    public function test_another_company_cannot_open_or_change_it(): void
    {
        $mine = $this->makeCompany();
        $theirs = $this->makeCompany();
        $user = $this->makeUser('company_admin', $mine);
        $foreign = $this->project($theirs);

        $this->actingAs($user)->get("/projects/{$foreign}/setup-expenses")->assertNotFound();
        $this->actingAs($user)->put("/projects/{$foreign}/setup-expenses", ['expenses' => [$this->expense()]])->assertNotFound();
        $this->assertDatabaseCount('project_setup_expenses', 0);
    }

    public function test_a_guest_is_sent_to_login(): void
    {
        $company = $this->makeCompany();
        $id = $this->project($company);

        $this->get("/projects/{$id}/setup-expenses")->assertRedirect('/login');
        $this->put("/projects/{$id}/setup-expenses", ['expenses' => []])->assertRedirect('/login');
    }

    public function test_the_land_pages_no_longer_take_expenses_and_the_single_land_goes_on_to_land_use(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company);

        $this->actingAs($user)->put("/projects/{$id}/land", [
            'land_area_sqm' => 1000, 'total_land_cost' => 1000000, 'land_purchase_month_offset' => 0,
            'payment_mode' => 'cash', 'cash_month_offset' => 0,
            'expenses' => [$this->expense()],
        ])->assertRedirect("/projects/{$id}/land-use");
        $this->assertDatabaseCount('project_setup_expenses', 0);

        $this->actingAs($user)->get("/projects/{$id}/land")
            ->assertInertia(fn ($p) => $p->missing('governmentalExpenseTypes')->missing('land.expenses'));
    }

    public function test_the_compound_land_list_shows_the_total_area_and_no_cost(): void
    {
        [$user, $id] = $this->phased();

        $this->actingAs($user)->get("/projects/{$id}/compound-lands")
            ->assertInertia(fn ($p) => $p->where('totalArea', fn ($x) => (float) $x === (float) 2000)->missing('totalCost')->missing('expenseTotal'));
    }

    public function test_a_phase_page_saves_and_goes_on_to_its_land_use(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company, ['setup_type' => 'compound', 'land_mode' => 'per_phase']);
        $p1 = $this->phase($id, 'Phase 1');

        $this->actingAs($user)->put("/projects/{$id}/compound-lands/{$p1}", [
            'name' => 'Phase 1', 'land_area_sqm' => 1000, 'total_land_cost' => 1000000, 'land_purchase_month_offset' => 0,
            'payment_mode' => 'cash', 'cash_month_offset' => 0,
        ])->assertRedirect("/projects/{$id}/land-use?phase={$p1}");
    }

    public function test_the_properties_pages_know_whether_land_use_is_filled(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company, ['setup_type' => 'compound', 'land_mode' => 'per_phase']);
        $p1 = $this->phase($id, 'Phase 1');

        $this->actingAs($user)->get("/projects/{$id}/compound-lands/{$p1}/buildings")
            ->assertInertia(fn ($p) => $p->where('landUseFilled', false));

        $this->insertRow('project_land_uses', ['project_id' => $id, 'compound_land_id' => $p1, 'category' => 'residential', 'land_share_percent' => 100]);
        $this->actingAs($user)->get("/projects/{$id}/compound-lands/{$p1}/buildings")
            ->assertInertia(fn ($p) => $p->where('landUseFilled', true));

        $single = $this->project($company, ['name' => 'Single']);
        $this->actingAs($user)->get("/projects/{$single}/buildings")->assertInertia(fn ($p) => $p->where('landUseFilled', false));
    }
}
