<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  StudyFlowTest — "Save and Next" always knows where it goes:
//  Study Info → Land → Land Use → Service Areas → Properties → Land Cost →
//  Expenses → Price Cards. Phased studies walk every phase on the pages that have one
//  list per phase before the next step. The Properties sidebar step is a
//  small redirect that finds the right page for the study.
// ══════════════════════════════════════════════════════════════════
class StudyFlowTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private function project($company, array $over = []): int
    {
        return $this->insertRow('projects', array_merge([
            'company_id' => $company->id, 'name' => 'Palm', 'project_types' => json_encode(['residential', 'commercial']),
            'setup_type' => 'single_building', 'start_month' => '2026-01-01', 'duration_months' => 60, 'currency' => 'EGP',
        ], $over));
    }

    private function phase(int $projectId, string $name): int
    {
        return $this->insertRow('compound_lands', ['project_id' => $projectId, 'name' => $name, 'land_area_sqm' => 1000, 'total_land_cost' => 1000000, 'payment_mode' => 'cash']);
    }

    /** a phased study with two phases */
    private function phased(): array
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company, ['setup_type' => 'compound', 'land_mode' => 'per_phase']);

        return [$user, $id, $this->phase($id, 'Phase 1'), $this->phase($id, 'Phase 2'), $company];
    }

    private function useRows(): array
    {
        return ['rows' => [['category' => 'residential', 'land_share_percent' => 100, 'construction_percent' => 60, 'max_floors' => 4]]];
    }

    public function test_land_use_of_a_single_study_goes_on_to_the_properties(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company);

        $this->actingAs($user)->put("/projects/{$id}/land-use", $this->useRows())
            ->assertSessionHasNoErrors()->assertRedirect("/projects/{$id}/buildings");
    }

    public function test_land_use_walks_the_phases_then_goes_on_to_the_properties(): void
    {
        [$user, $id, $p1, $p2] = $this->phased();

        $this->actingAs($user)->put("/projects/{$id}/land-use?phase={$p1}", $this->useRows())
            ->assertSessionHasNoErrors()->assertRedirect("/projects/{$id}/land-use?phase={$p2}");
        $this->actingAs($user)->put("/projects/{$id}/land-use?phase={$p2}", $this->useRows())
            ->assertSessionHasNoErrors()->assertRedirect("/projects/{$id}/compound-lands/{$p1}/buildings");
    }

    public function test_the_service_areas_page_is_gone(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->project($company);

        $this->actingAs($user)->get("/projects/{$id}/service-areas")->assertNotFound();
    }

    public function test_the_properties_step_finds_the_right_page(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);

        $single = $this->project($company);
        $this->actingAs($user)->get("/projects/{$single}/properties")->assertRedirect("/projects/{$single}/buildings");

        [$u, $id, $p1] = $this->phased();
        $this->actingAs($u)->get("/projects/{$id}/properties")->assertRedirect("/projects/{$id}/compound-lands/{$p1}/buildings");

        $none = $this->project($u->company, ['name' => 'Empty', 'setup_type' => 'compound']);
        $this->actingAs($u)->get("/projects/{$none}/properties")->assertRedirect("/projects/{$none}/compound-lands");
    }

    public function test_the_properties_step_is_closed_to_other_companies_and_guests(): void
    {
        $mine = $this->makeCompany();
        $theirs = $this->makeCompany();
        $user = $this->makeUser('company_admin', $mine);
        $foreign = $this->project($theirs);

        $this->actingAs($user)->get("/projects/{$foreign}/properties")->assertNotFound();
    }

    public function test_the_properties_step_needs_a_signed_in_person(): void
    {
        $company = $this->makeCompany();
        $id = $this->project($company);

        $this->get("/projects/{$id}/properties")->assertRedirect('/login');
    }

    public function test_the_phase_properties_page_knows_its_phases_and_the_next_one(): void
    {
        [$user, $id, $p1, $p2] = $this->phased();

        $this->actingAs($user)->get("/projects/{$id}/compound-lands/{$p1}/buildings")
            ->assertInertia(fn ($p) => $p->has('phases', 2)->where('phases.1.id', $p2)->where('nextPhaseId', $p2));
        $this->actingAs($user)->get("/projects/{$id}/compound-lands/{$p2}/buildings")
            ->assertInertia(fn ($p) => $p->where('nextPhaseId', null));
    }
}
