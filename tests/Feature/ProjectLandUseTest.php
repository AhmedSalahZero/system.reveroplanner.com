<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  ProjectLandUseTest — Land Use & Permits: the page opens, saving
//  replaces the set, a phase keeps its own set, and one company can
//  never reach another company's project.
// ══════════════════════════════════════════════════════════════════
class ProjectLandUseTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private function project($company, array $over = []): int
    {
        return $this->insertRow('projects', array_merge([
            'company_id' => $company->id,
            'name' => 'Palm',
            'project_types' => json_encode(['residential', 'commercial']),
            'setup_type' => 'single_building',
            'start_month' => '2026-01-01',
            'duration_months' => 60,
            'currency' => 'EGP',
        ], $over));
    }

    private function row(string $category = 'residential', float $share = 100, array $over = []): array
    {
        return array_merge([
            'category' => $category, 'land_share_percent' => $share, 'construction_percent' => 60,
            'max_floors' => 4, 'count_basements' => true, 'count_roofs' => false,
        ], $over);
    }

    public function test_the_page_opens_with_the_land_area_and_saved_rows(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company);
        $this->insertRow('project_lands', ['project_id' => $id, 'land_area_sqm' => 100000, 'total_land_cost' => 500000000, 'payment_mode' => 'cash']);

        $this->actingAs($user)->get("/projects/{$id}/land-use")
            ->assertOk()
            ->assertInertia(fn ($p) => $p->component('Projects/LandUse/Edit')
                ->where('landArea', 100000)
                ->where('suggested', ['residential', 'commercial'])
                ->where('rows', []));
    }

    public function test_saving_stores_the_rows_and_replaces_the_old_set(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company);

        $this->actingAs($user)->put("/projects/{$id}/land-use", ['rows' => [$this->row('residential', 60), $this->row('commercial', 40)]])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('project_land_uses', 2);
        $this->assertDatabaseHas('project_land_uses', ['project_id' => $id, 'category' => 'residential', 'max_floors' => 4, 'count_basements' => 1]);

        $this->actingAs($user)->put("/projects/{$id}/land-use", ['rows' => [$this->row('residential', 100)]])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('project_land_uses', 1);
    }

    public function test_shares_that_do_not_add_to_100_are_still_saved(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company);

        $this->actingAs($user)->put("/projects/{$id}/land-use", ['rows' => [$this->row('residential', 70), $this->row('commercial', 70)]])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('project_land_uses', 2);
    }

    public function test_bad_values_are_refused(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company);

        $this->actingAs($user)->put("/projects/{$id}/land-use", ['rows' => [$this->row('garden', 50)]])->assertSessionHasErrors('rows.0.category');
        $this->actingAs($user)->put("/projects/{$id}/land-use", ['rows' => [$this->row('residential', 120)]])->assertSessionHasErrors('rows.0.land_share_percent');
        $this->actingAs($user)->put("/projects/{$id}/land-use", ['rows' => [$this->row('residential', 50, ['max_floors' => 0])]])->assertSessionHasErrors('rows.0.max_floors');
        $this->actingAs($user)->put("/projects/{$id}/land-use", ['rows' => [$this->row('residential', 50), $this->row('residential', 50)]])->assertSessionHasErrors();
        $this->assertDatabaseCount('project_land_uses', 0);
    }

    public function test_every_activity_but_service_needs_construction_above_zero_and_one_floor(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company);
        $put = fn (array $rows) => $this->actingAs($user)->put("/projects/{$id}/land-use", ['rows' => $rows]);

        $put([$this->row('residential', 100, ['max_floors' => null])])->assertSessionHasErrors('rows.0.max_floors');
        $put([$this->row('residential', 100, ['construction_percent' => null])])->assertSessionHasErrors('rows.0.construction_percent');
        $put([$this->row('commercial', 100, ['construction_percent' => 0])])->assertSessionHasErrors('rows.0.construction_percent');
        $put([$this->row('medical', 100, ['max_floors' => 0])])->assertSessionHasErrors('rows.0.max_floors');
        $this->assertDatabaseCount('project_land_uses', 0);

        // Service & Common Areas keeps both optional
        $put([$this->row('service', 100, ['construction_percent' => null, 'max_floors' => null])])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('project_land_uses', 1);
        // ...but if a floor count is typed it still must be at least 1
        $put([$this->row('service', 100, ['max_floors' => 0])])->assertSessionHasErrors('rows.0.max_floors');
    }

    public function test_a_maximum_bua_is_no_longer_stored_and_an_old_one_is_not_sent_to_the_page(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company);
        $this->insertRow('project_land_uses', ['project_id' => $id, 'category' => 'residential', 'land_share_percent' => 100, 'max_bua' => 123456]);

        $this->actingAs($user)->get("/projects/{$id}/land-use")
            ->assertInertia(fn ($p) => $p->where('rows.0.category', 'residential')->missing('rows.0.max_bua'));

        $this->actingAs($user)->put("/projects/{$id}/land-use", ['rows' => [$this->row('residential', 100, ['max_bua' => 999])]])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('project_land_uses', ['max_bua' => 999]);
        $this->assertDatabaseMissing('project_land_uses', ['max_bua' => 123456]);
    }

    public function test_the_page_offers_only_the_chosen_project_types_and_service(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company);   // residential + commercial

        $this->actingAs($user)->get("/projects/{$id}/land-use")
            ->assertInertia(fn ($p) => $p->where('allowed', ['residential', 'commercial', 'service']));
    }

    public function test_each_phase_keeps_its_own_set(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company, ['setup_type' => 'compound']);
        $p1 = $this->insertRow('compound_lands', ['project_id' => $id, 'name' => 'Phase 1', 'land_area_sqm' => 60000, 'total_land_cost' => 1, 'payment_mode' => 'cash']);
        $p2 = $this->insertRow('compound_lands', ['project_id' => $id, 'name' => 'Phase 2', 'land_area_sqm' => 40000, 'total_land_cost' => 1, 'payment_mode' => 'cash']);

        $this->actingAs($user)->put("/projects/{$id}/land-use?phase={$p1}", ['rows' => [$this->row('residential', 100)]])->assertSessionHasNoErrors();
        $this->actingAs($user)->put("/projects/{$id}/land-use?phase={$p2}", ['rows' => [$this->row('commercial', 100)]])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('project_land_uses', ['compound_land_id' => $p1, 'category' => 'residential']);
        $this->assertDatabaseHas('project_land_uses', ['compound_land_id' => $p2, 'category' => 'commercial']);

        $this->actingAs($user)->get("/projects/{$id}/land-use?phase={$p2}")
            ->assertInertia(fn ($p) => $p->where('phaseId', $p2)->where('landArea', 40000)->has('rows', 1)->where('rows.0.category', 'commercial'));
    }

    public function test_a_phase_of_another_project_is_never_used(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company, ['setup_type' => 'compound']);
        $mine = $this->insertRow('compound_lands', ['project_id' => $id, 'name' => 'Mine', 'land_area_sqm' => 1000, 'total_land_cost' => 1, 'payment_mode' => 'cash']);
        $otherProject = $this->project($company, ['name' => 'Other', 'setup_type' => 'compound']);
        $foreign = $this->insertRow('compound_lands', ['project_id' => $otherProject, 'name' => 'Foreign', 'land_area_sqm' => 5, 'total_land_cost' => 1, 'payment_mode' => 'cash']);

        $this->actingAs($user)->put("/projects/{$id}/land-use?phase={$foreign}", ['rows' => [$this->row()]])->assertNotFound();
        $this->assertDatabaseMissing('project_land_uses', ['compound_land_id' => $mine]);      // nor on the first phase of this project
        $this->assertDatabaseMissing('project_land_uses', ['compound_land_id' => $foreign]);
    }

    public function test_another_company_cannot_open_or_change_it(): void
    {
        $mine = $this->makeCompany();
        $theirs = $this->makeCompany();
        $user = $this->makeUser('company_admin', $mine);
        $foreign = $this->project($theirs);

        $this->actingAs($user)->get("/projects/{$foreign}/land-use")->assertNotFound();
        $this->actingAs($user)->put("/projects/{$foreign}/land-use", ['rows' => [$this->row()]])->assertNotFound();
        $this->assertDatabaseCount('project_land_uses', 0);
    }

    public function test_a_guest_is_sent_to_login(): void
    {
        $company = $this->makeCompany();
        $id = $this->project($company);
        $this->get("/projects/{$id}/land-use")->assertRedirect('/login');
    }

    // ── Sharing the service land (moved here from the old Service & Common Areas page) ──

    public function test_the_page_sends_the_basis_and_the_property_areas(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company, ['service_default_basis' => 'bua']);
        $this->insertRow('project_lands', ['project_id' => $id, 'land_area_sqm' => 100000, 'total_land_cost' => 500000000, 'payment_mode' => 'cash']);

        $this->actingAs($user)->get("/projects/{$id}/land-use")
            ->assertInertia(fn ($p) => $p->where('defaultBasis', 'bua')->has('fromProperties'));
    }

    public function test_saving_stores_the_basis_and_the_planned_areas(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company);

        $this->actingAs($user)->put("/projects/{$id}/land-use", [
            'default_basis' => 'sellable_area',
            'rows' => [
                $this->row('residential', 90, ['planned_bua' => 120000, 'planned_sellable' => 90000]),
                $this->row('service', 10, ['construction_percent' => null, 'max_floors' => null, 'planned_bua' => 5, 'planned_sellable' => 5]),
            ],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('projects', ['id' => $id, 'service_default_basis' => 'sellable_area']);
        $this->assertDatabaseHas('project_land_uses', ['project_id' => $id, 'category' => 'residential', 'planned_bua' => 120000, 'planned_sellable' => 90000]);
        // the service row has nothing to share by
        $this->assertDatabaseHas('project_land_uses', ['project_id' => $id, 'category' => 'service', 'planned_bua' => null, 'planned_sellable' => null]);
    }

    public function test_the_saved_areas_come_back_on_the_page(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company);
        $this->insertRow('project_lands', ['project_id' => $id, 'land_area_sqm' => 100000, 'total_land_cost' => 1, 'payment_mode' => 'cash']);
        $this->actingAs($user)->put("/projects/{$id}/land-use", ['rows' => [$this->row('residential', 100, ['planned_bua' => 4000])]]);

        $this->actingAs($user)->get("/projects/{$id}/land-use")
            ->assertInertia(fn ($p) => $p->where('rows.0.planned_bua', 4000));
    }

    public function test_saving_without_a_basis_keeps_the_one_chosen_before(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company, ['service_default_basis' => 'equal']);

        $this->actingAs($user)->put("/projects/{$id}/land-use", ['rows' => [$this->row()]])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('projects', ['id' => $id, 'service_default_basis' => 'equal']);
    }

    public function test_an_unknown_basis_or_a_negative_area_is_refused(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company);

        $this->actingAs($user)->put("/projects/{$id}/land-use", ['default_basis' => 'custom', 'rows' => [$this->row()]])->assertSessionHasErrors('default_basis');
        $this->actingAs($user)->put("/projects/{$id}/land-use", ['rows' => [$this->row('residential', 100, ['planned_bua' => -1])]])->assertSessionHasErrors('rows.0.planned_bua');
    }

    public function test_each_phase_keeps_its_own_planned_areas(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company, ['setup_type' => 'compound']);
        $a = $this->insertRow('compound_lands', ['project_id' => $id, 'name' => 'Phase 1', 'land_area_sqm' => 60000, 'total_land_cost' => 1]);
        $b = $this->insertRow('compound_lands', ['project_id' => $id, 'name' => 'Phase 2', 'land_area_sqm' => 40000, 'total_land_cost' => 1]);

        $this->actingAs($user)->put("/projects/{$id}/land-use?phase={$a}", ['rows' => [$this->row('residential', 100, ['planned_bua' => 11])]]);
        $this->actingAs($user)->put("/projects/{$id}/land-use?phase={$b}", ['rows' => [$this->row('residential', 100, ['planned_bua' => 22])]]);

        $this->assertDatabaseHas('project_land_uses', ['compound_land_id' => $a, 'planned_bua' => 11]);
        $this->assertDatabaseHas('project_land_uses', ['compound_land_id' => $b, 'planned_bua' => 22]);
    }
}
