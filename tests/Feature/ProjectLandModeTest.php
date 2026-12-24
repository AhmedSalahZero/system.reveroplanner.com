<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  ProjectLandModeTest — a project with phases buys its land either
//  per phase or as ONE whole land split by shares. Worked example:
//  100,000 m² for 500,000,000 (5,000 per m²); phase 1 = 60% =
//  60,000 m² for 300,000,000; phase 2 = 40%.
// ══════════════════════════════════════════════════════════════════
class ProjectLandModeTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private function compound($company, array $over = []): int
    {
        return $this->insertRow('projects', array_merge([
            'company_id' => $company->id, 'name' => 'Compound', 'setup_type' => 'compound',
            'project_types' => json_encode(['residential']), 'start_month' => '2026-01-01',
            'duration_months' => 60, 'currency' => 'EGP',
        ], $over));
    }

    private function phase(int $project, string $name): int
    {
        return $this->insertRow('compound_lands', ['project_id' => $project, 'name' => $name, 'land_area_sqm' => 10, 'total_land_cost' => 10, 'payment_mode' => 'cash']);
    }

    private function wholeProject(): array
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->compound($company, ['land_mode' => 'whole']);

        return [$user, $id, $company];
    }

    /** The whole land's area (Land & Setup) and its cash cost (Land Cost), the way a person enters them. */
    private function setWhole($user, int $id, int|float $area, int|float $cost): void
    {
        $this->actingAs($user)->put("/projects/{$id}/compound-lands-whole", ['land_area_sqm' => $area])->assertSessionHasNoErrors();
        $this->actingAs($user)->put("/projects/{$id}/land-cost", [
            'pay_cash' => true, 'pay_units' => false, 'pay_sales' => false,
            'lands' => [['key' => 'project', 'total_land_cost' => $cost, 'land_purchase_month_offset' => 0, 'payment_mode' => 'cash', 'cash_month_offset' => 0]],
        ])->assertSessionHasNoErrors();
    }

    public function test_a_project_starts_with_each_phase_having_its_own_land(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->compound($company);

        $this->actingAs($user)->get("/projects/{$id}/compound-lands")
            ->assertInertia(fn ($p) => $p->where('project.land_mode', 'per_phase')->where('modeLock', null)->where('wholeLand', null));
    }

    public function test_the_mode_can_be_changed_while_nothing_depends_on_it(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->compound($company);

        $this->actingAs($user)->put("/projects/{$id}/compound-lands-mode", ['land_mode' => 'whole'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('projects', ['id' => $id, 'land_mode' => 'whole']);
        $this->actingAs($user)->put("/projects/{$id}/compound-lands-mode", ['land_mode' => 'per_phase'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('projects', ['id' => $id, 'land_mode' => 'per_phase']);
    }

    public function test_an_unknown_mode_is_refused(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->compound($company);

        $this->actingAs($user)->put("/projects/{$id}/compound-lands-mode", ['land_mode' => 'free'])->assertSessionHasErrors('land_mode');
    }

    public function test_the_mode_is_locked_once_land_use_is_entered(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->compound($company);
        $this->insertRow('project_land_uses', ['project_id' => $id, 'category' => 'residential', 'land_share_percent' => 100]);

        $this->actingAs($user)->put("/projects/{$id}/compound-lands-mode", ['land_mode' => 'whole'])->assertSessionHasErrors('land_mode');
        $this->assertDatabaseHas('projects', ['id' => $id, 'land_mode' => 'per_phase']);
        $this->actingAs($user)->get("/projects/{$id}/compound-lands")->assertInertia(fn ($p) => $p->where('modeLock', 'land_use'));
    }

    public function test_the_mode_is_locked_once_phases_have_shares_and_free_again_at_zero(): void
    {
        [$user, $id] = $this->wholeProject();
        $p1 = $this->phase($id, 'Phase 1');
        $rest = $this->phase($id, 'Rest');
        $this->setWhole($user, $id, 100000, 500000000);
        $this->actingAs($user)->put("/projects/{$id}/compound-lands-split", ['shares' => [['id' => $p1, 'share' => 60], ['id' => $rest, 'share' => 40]]]);

        $this->actingAs($user)->put("/projects/{$id}/compound-lands-mode", ['land_mode' => 'per_phase'])->assertSessionHasErrors('land_mode');
        $this->actingAs($user)->get("/projects/{$id}/compound-lands")->assertInertia(fn ($p) => $p->where('modeLock', 'shares'));

        $this->actingAs($user)->put("/projects/{$id}/compound-lands-split", ['shares' => [['id' => $p1, 'share' => 0], ['id' => $rest, 'share' => 0]]]);
        $this->actingAs($user)->put("/projects/{$id}/compound-lands-mode", ['land_mode' => 'per_phase'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('projects', ['id' => $id, 'land_mode' => 'per_phase']);
    }

    public function test_the_whole_land_is_split_by_share_with_the_same_cost_per_sqm(): void
    {
        [$user, $id] = $this->wholeProject();
        $p1 = $this->phase($id, 'Phase 1');
        $p2 = $this->phase($id, 'Phase 2');

        $this->setWhole($user, $id, 100000, 500000000);
        $this->actingAs($user)->put("/projects/{$id}/compound-lands-split", ['shares' => [['id' => $p1, 'share' => 60], ['id' => $p2, 'share' => 40]]])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('compound_lands', ['id' => $p1, 'land_area_sqm' => 60000, 'total_land_cost' => 300000000]);
        $this->assertDatabaseHas('compound_lands', ['id' => $p2, 'land_area_sqm' => 40000, 'total_land_cost' => 200000000]);
    }

    public function test_changing_the_whole_land_re_splits_the_phases(): void
    {
        [$user, $id] = $this->wholeProject();
        $p1 = $this->phase($id, 'Phase 1');
        $rest = $this->phase($id, 'Rest');
        $this->setWhole($user, $id, 100000, 500000000);
        $this->actingAs($user)->put("/projects/{$id}/compound-lands-split", ['shares' => [['id' => $p1, 'share' => 50], ['id' => $rest, 'share' => 50]]]);

        $this->setWhole($user, $id, 200000, 800000000);
        $this->assertDatabaseHas('compound_lands', ['id' => $p1, 'land_area_sqm' => 100000, 'total_land_cost' => 400000000]);
    }

    public function test_saving_the_land_page_of_a_compound_project_re_splits_the_area_and_returns_to_the_land_list(): void
    {
        [$user, $id] = $this->wholeProject();
        $p1 = $this->phase($id, 'Phase 1');
        $rest = $this->phase($id, 'Rest');
        $this->setWhole($user, $id, 100000, 500000000);
        $this->actingAs($user)->put("/projects/{$id}/compound-lands-split", ['shares' => [['id' => $p1, 'share' => 10], ['id' => $rest, 'share' => 90]]]);

        $this->actingAs($user)->put("/projects/{$id}/land", ['land_area_sqm' => 200000])
            ->assertRedirect("/projects/{$id}/compound-lands");
        $this->assertDatabaseHas('compound_lands', ['id' => $p1, 'land_area_sqm' => 20000, 'total_land_cost' => 50000000]);
    }

    public function test_saving_the_land_cost_re_splits_the_cost_between_the_phases(): void
    {
        [$user, $id] = $this->wholeProject();
        $p1 = $this->phase($id, 'Phase 1');
        $rest = $this->phase($id, 'Rest');
        $this->setWhole($user, $id, 100000, 500000000);
        $this->actingAs($user)->put("/projects/{$id}/compound-lands-split", ['shares' => [['id' => $p1, 'share' => 10], ['id' => $rest, 'share' => 90]]]);

        $this->setWhole($user, $id, 100000, 600000000);
        $this->assertDatabaseHas('compound_lands', ['id' => $p1, 'total_land_cost' => 60000000]);
    }

    public function test_a_new_phase_in_whole_mode_needs_only_a_name(): void
    {
        [$user, $id] = $this->wholeProject();

        $this->actingAs($user)->post("/projects/{$id}/compound-lands", ['name' => 'Phase 1'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('compound_lands', ['project_id' => $id, 'name' => 'Phase 1', 'land_share_percent' => 0]);
    }

    public function test_saving_a_phase_in_whole_mode_cannot_change_its_area_or_cost(): void
    {
        [$user, $id] = $this->wholeProject();
        $p1 = $this->phase($id, 'Phase 1');
        $rest = $this->phase($id, 'Rest');
        $this->setWhole($user, $id, 1000, 5000);
        $this->actingAs($user)->put("/projects/{$id}/compound-lands-split", ['shares' => [['id' => $p1, 'share' => 50], ['id' => $rest, 'share' => 50]]]);

        $this->actingAs($user)->put("/projects/{$id}/compound-lands/{$p1}", [
            'name' => 'Phase 1', 'land_area_sqm' => 999999,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('compound_lands', ['id' => $p1, 'land_area_sqm' => 500, 'total_land_cost' => 2500]);
    }

    public function test_bad_shares_and_foreign_phases_are_handled(): void
    {
        [$user, $id, $company] = $this->wholeProject();
        $mine = $this->phase($id, 'Mine');
        $otherId = $this->compound($company, ['name' => 'Other', 'land_mode' => 'whole']);
        $foreign = $this->phase($otherId, 'Foreign');

        $this->actingAs($user)->put("/projects/{$id}/compound-lands-split", ['shares' => [['id' => $mine, 'share' => 120]]])->assertSessionHasErrors('shares.0.share');
        $this->actingAs($user)->put("/projects/{$id}/compound-lands-split", ['shares' => [['id' => $foreign, 'share' => 50]]]);
        $this->assertDatabaseHas('compound_lands', ['id' => $foreign, 'land_share_percent' => null]);
    }

    public function test_whole_land_and_split_need_whole_mode(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->compound($company);

        $this->actingAs($user)->put("/projects/{$id}/compound-lands-whole", ['land_area_sqm' => 1, 'total_land_cost' => 1])->assertNotFound();
        $this->actingAs($user)->put("/projects/{$id}/compound-lands-split", ['shares' => []])->assertNotFound();
    }

    public function test_another_company_cannot_use_any_of_it(): void
    {
        $user = $this->makeUser('company_admin', $this->makeCompany());
        $foreign = $this->compound($this->makeCompany(), ['land_mode' => 'whole']);

        $this->actingAs($user)->put("/projects/{$foreign}/compound-lands-mode", ['land_mode' => 'per_phase'])->assertNotFound();
        $this->actingAs($user)->put("/projects/{$foreign}/compound-lands-whole", ['land_area_sqm' => 1, 'total_land_cost' => 1])->assertNotFound();
        $this->actingAs($user)->put("/projects/{$foreign}/compound-lands-split", ['shares' => []])->assertNotFound();
    }

    // ── phases renamed and deleted, shares ───────────────────────
    public function test_shares_that_do_not_total_100_are_refused(): void
    {
        [$user, $id] = $this->wholeProject();
        $p1 = $this->phase($id, 'Phase 1');
        $this->setWhole($user, $id, 1000, 5000);

        $this->actingAs($user)->put("/projects/{$id}/compound-lands-split", ['shares' => [['id' => $p1, 'share' => 80]]])->assertSessionHasErrors('shares');
        $this->assertDatabaseHas('compound_lands', ['id' => $p1, 'total_land_cost' => 0]);
    }

    public function test_a_phase_can_be_renamed_in_whole_mode(): void
    {
        [$user, $id] = $this->wholeProject();
        $p1 = $this->phase($id, 'Phase 1');

        $this->actingAs($user)->put("/projects/{$id}/compound-lands/{$p1}", ['name' => 'North'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('compound_lands', ['id' => $p1, 'name' => 'North']);
    }

    public function test_a_deleted_phase_hands_its_land_and_expense_share_to_the_others_in_proportion(): void
    {
        [$user, $id] = $this->wholeProject();
        [$a, $b, $c] = [$this->phase($id, 'A'), $this->phase($id, 'B'), $this->phase($id, 'C')];
        $this->setWhole($user, $id, 1000, 10000);
        $this->actingAs($user)->put("/projects/{$id}/compound-lands-split", ['shares' => [['id' => $a, 'share' => 50], ['id' => $b, 'share' => 30], ['id' => $c, 'share' => 20]]])->assertSessionHasNoErrors();
        $this->insertRow('project_setup_expenses', ['project_id' => $id, 'name' => 'Permit', 'amount' => 1000,
            'phase_shares' => json_encode([$a => 50, $b => 30, $c => 20])]);

        $this->actingAs($user)->delete("/projects/{$id}/compound-lands/{$c}")->assertSessionHasNoErrors();

        $this->assertDatabaseHas('compound_lands', ['id' => $a, 'land_share_percent' => 62.5, 'total_land_cost' => 6250]);
        $this->assertDatabaseHas('compound_lands', ['id' => $b, 'land_share_percent' => 37.5, 'total_land_cost' => 3750]);
        $shares = json_decode(\DB::table('project_setup_expenses')->where('project_id', $id)->value('phase_shares'), true);
        $this->assertEquals([$a => 62.5, $b => 37.5], $shares);
    }

    public function test_an_expense_entered_before_any_phase_goes_to_the_first_phase(): void
    {
        [$user, $id] = $this->wholeProject();
        $this->insertRow('project_setup_expenses', ['project_id' => $id, 'name' => 'Permit', 'amount' => 1000]);

        $this->actingAs($user)->post("/projects/{$id}/compound-lands", ['name' => 'Phase 1'])->assertSessionHasNoErrors();

        $p1 = (int) \DB::table('compound_lands')->where('project_id', $id)->value('id');
        $this->assertEquals([$p1 => 100], json_decode(\DB::table('project_setup_expenses')->where('project_id', $id)->value('phase_shares'), true));
    }
}
