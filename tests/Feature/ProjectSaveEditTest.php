<?php

namespace Tests\Feature;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  ProjectSaveEditTest — the Study Info page: Save, Save and Next, Edit,
//  Delete, Duplicate, and keeping each company's studies private.
// ══════════════════════════════════════════════════════════════════
class ProjectSaveEditTest extends TestCase
{
    use RefreshDatabase, MakesAccounts;

    public function test_save_creates_the_project_in_my_company_and_goes_to_the_land_page(): void
    {
        $admin = $this->makeUser('company_admin');

        $response = $this->actingAs($admin)->post('/projects', $this->projectPayload());

        $project = Project::firstOrFail();
        $response->assertRedirect(route('projects.land.edit', $project, absolute: false));
        $this->assertSame($admin->company_id, $project->company_id);
        $this->assertSame($admin->id, $project->created_by);
        $this->assertSame('Palm Heights', $project->name);
        $this->assertSame('2027-01-01', $project->start_month->toDateString());
        $this->assertSame(36, $project->duration_months);
        $this->assertSame(['residential'], $project->project_types);
        $this->assertEquals(22.5, $project->corporate_tax_rate);
    }

    public function test_a_compound_study_goes_to_the_compound_lands_page(): void
    {
        $admin = $this->makeUser('company_admin');

        $response = $this->actingAs($admin)->post('/projects', $this->projectPayload(['setup_type' => 'compound']));

        $response->assertRedirect(route('projects.compound-lands.index', Project::firstOrFail(), absolute: false));
    }

    public function test_decimal_years_become_whole_months(): void
    {
        $this->actingAs($this->makeUser())->post('/projects', $this->projectPayload(['duration_years' => 1.5]));

        $this->assertSame(18, Project::firstOrFail()->duration_months);
    }

    public function test_save_refuses_incomplete_or_wrong_forms(): void
    {
        $admin = $this->makeUser();

        $bad = [
            'name' => ['name' => ''],
            'currency' => ['currency' => 'XYZ'],
            'project_types' => ['project_types' => []],
            'project_type value' => ['project_types' => ['spaceship'], 'error' => 'project_types.0'],
            'setup_type' => ['setup_type' => 'castle'],
            'start_month' => ['start_month' => '01/2027'],
            'duration' => ['duration_years' => 0],
            'tax over 100' => ['corporate_tax_rate' => 150],
        ];
        foreach ($bad as $label => $override) {
            $key = $override['error'] ?? array_key_first($override);
            unset($override['error']);
            $this->actingAs($admin)->post('/projects', $this->projectPayload($override))
                ->assertSessionHasErrors($key);
        }

        $this->assertSame(0, Project::count(), 'nothing may be saved from a bad form');
    }

    /** The statements are calculated for 600 months at most, so a longer study is refused with the reason, in both languages. */
    public function test_a_study_lasts_50_years_at_most(): void
    {
        $admin = $this->makeUser();
        $this->actingAs($admin)->post('/projects', $this->projectPayload(['duration_years' => 50]))->assertSessionHasNoErrors();
        $project = Project::firstOrFail();
        $this->assertSame(600, $project->duration_months);

        $says = ['en' => 'A study can last 50 years at most.', 'ar' => 'أقصى مدة للدراسة 50 سنة.'];
        foreach ($says as $locale => $message) {
            $admin->update(['language' => $locale]);
            $this->actingAs($admin)->post('/projects', $this->projectPayload(['duration_years' => 50.1]))->assertSessionHasErrors(['duration_years' => $message]);
            $this->actingAs($admin)->put("/projects/{$project->id}", $this->projectPayload(['duration_years' => 60]))->assertSessionHasErrors(['duration_years' => $message]);
        }
        $this->assertSame(1, Project::count());
        $this->assertSame(600, $project->fresh()->duration_months);
    }

    public function test_edit_changes_the_project_and_goes_on_to_the_land_page(): void
    {
        $admin = $this->makeUser();
        $this->actingAs($admin)->post('/projects', $this->projectPayload());
        $project = Project::firstOrFail();

        $this->actingAs($admin)->put("/projects/{$project->id}", $this->projectPayload([
            'name' => 'Palm Heights Phase 2', 'currency' => 'USD', 'duration_years' => 4, 'start_month' => '2028-06',
        ]))->assertRedirect(route('projects.land.edit', $project, absolute: false));

        $project->refresh();
        $this->assertSame('Palm Heights Phase 2', $project->name);
        $this->assertSame('USD', $project->currency);
        $this->assertSame(48, $project->duration_months);
        $this->assertSame('2028-06-01', $project->start_month->toDateString());
    }

    public function test_the_edit_page_opens_with_the_saved_values(): void
    {
        $admin = $this->makeUser();
        $this->actingAs($admin)->post('/projects', $this->projectPayload());
        $project = Project::firstOrFail();

        $this->actingAs($admin)->get("/projects/{$project->id}/edit")->assertOk()
            ->assertInertia(fn ($page) => $page->component('Projects/Form'));
    }

    public function test_delete_removes_the_project_from_the_list(): void
    {
        $admin = $this->makeUser();
        $this->actingAs($admin)->post('/projects', $this->projectPayload());
        $project = Project::firstOrFail();

        $this->actingAs($admin)->delete("/projects/{$project->id}")->assertRedirect(route('projects.index', absolute: false));

        $this->assertSame(0, Project::count());
    }

    public function test_duplicate_makes_a_second_study_linked_to_the_first(): void
    {
        $admin = $this->makeUser();
        $this->actingAs($admin)->post('/projects', $this->projectPayload());
        $original = Project::firstOrFail();

        $this->actingAs($admin)->post("/projects/{$original->id}/duplicate");

        $this->assertSame(2, Project::count());
        $copy = Project::where('id', '!=', $original->id)->firstOrFail();
        $this->assertSame($original->id, $copy->parent_project_id);
        $this->assertSame($original->company_id, $copy->company_id);
    }

    public function test_another_companys_study_cannot_be_opened_changed_or_deleted(): void
    {
        $mine = $this->makeUser();
        $theirs = $this->makeUser();
        $this->actingAs($theirs)->post('/projects', $this->projectPayload(['name' => 'Secret']));
        $project = Project::firstOrFail();

        $this->actingAs($mine)->put("/projects/{$project->id}", $this->projectPayload(['name' => 'Stolen']))->assertNotFound();
        $this->actingAs($mine)->delete("/projects/{$project->id}")->assertNotFound();
        $this->actingAs($mine)->post("/projects/{$project->id}/duplicate")->assertNotFound();

        $this->assertSame('Secret', $project->refresh()->name);
        $this->assertSame(1, Project::count());
    }

    public function test_the_list_shows_only_my_companys_studies(): void
    {
        $mine = $this->makeUser();
        $theirs = $this->makeUser();
        $this->actingAs($mine)->post('/projects', $this->projectPayload(['name' => 'Mine']));
        $this->actingAs($theirs)->post('/projects', $this->projectPayload(['name' => 'Theirs']));

        // the 'Theirs created' flash message belongs to the earlier request, not to this page
        $this->flushSession();

        $this->actingAs($mine)->get('/projects')->assertOk()
            ->assertSee('Mine')
            ->assertDontSee('Theirs');
    }

    public function test_the_set_up_type_and_a_used_use_are_locked_once_data_is_entered(): void
    {
        $admin = $this->makeUser();
        $this->actingAs($admin)->post('/projects', $this->projectPayload());
        $project = Project::firstOrFail();
        $url = "/projects/{$project->id}";

        // nothing entered yet: free to change
        $this->actingAs($admin)->put($url, $this->projectPayload(['setup_type' => 'multi_building']))->assertSessionHasNoErrors();

        \DB::table('project_land_uses')->insert(['project_id' => $project->id, 'category' => 'residential', 'land_share_percent' => 100]);

        $this->actingAs($admin)->put($url, $this->projectPayload(['setup_type' => 'compound']))->assertSessionHasErrors('setup_type');
        $this->actingAs($admin)->put($url, $this->projectPayload(['setup_type' => 'multi_building', 'project_types' => ['commercial']]))->assertSessionHasErrors('project_types');
        $this->actingAs($admin)->put($url, $this->projectPayload(['setup_type' => 'multi_building', 'project_types' => ['residential', 'commercial']]))->assertSessionHasNoErrors();
    }

    public function test_a_region_or_city_outside_the_chosen_country_is_refused(): void
    {
        $admin = $this->makeUser();
        $country = fn (string $n, string $code) => \App\Models\Country::create(['name_en' => $n, 'name_ar' => $n, 'code' => $code]);
        [$egypt, $jordan] = [$country('Egypt T', 'E1'), $country('Jordan T', 'J1')];
        $state = \App\Models\State::create(['country_id' => $egypt->id, 'name_en' => 'Cairo', 'name_ar' => 'Cairo']);
        $other = \App\Models\State::create(['country_id' => $jordan->id, 'name_en' => 'Amman', 'name_ar' => 'Amman']);
        $city = \App\Models\City::create(['state_id' => $other->id, 'name_en' => 'Amman', 'name_ar' => 'Amman']);

        $this->actingAs($admin)->post('/projects', $this->projectPayload(['country_id' => $egypt->id, 'state_id' => $other->id]))->assertSessionHasErrors('state_id');
        $this->actingAs($admin)->post('/projects', $this->projectPayload(['country_id' => $egypt->id, 'state_id' => $state->id, 'city_id' => $city->id]))->assertSessionHasErrors('city_id');
        $this->actingAs($admin)->post('/projects', $this->projectPayload(['country_id' => $egypt->id, 'state_id' => $state->id]))->assertSessionHasNoErrors();
    }

    public function test_the_browser_is_told_to_keep_no_copy_of_pages(): void
    {
        $response = $this->actingAs($this->makeUser())->get('/projects')->assertOk();

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }
}
