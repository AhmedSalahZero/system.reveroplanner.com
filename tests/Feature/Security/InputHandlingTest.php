<?php

namespace Tests\Feature\Security;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  InputHandlingTest — hostile text in forms: scripts, SQL, huge values.
// ══════════════════════════════════════════════════════════════════
class InputHandlingTest extends TestCase
{
    use MakesAccounts, RefreshDatabase;

    public function test_a_script_typed_into_a_study_name_is_shown_as_text_never_run(): void
    {
        $admin = $this->makeUser();
        $this->actingAs($admin)->post('/projects', $this->projectPayload(['name' => '<script>alert(1)</script>']));

        $page = $this->actingAs($admin)->get('/projects')->assertOk();

        $page->assertDontSee('<script>alert(1)</script>', false);
        $page->assertDontSee('<img src=x onerror=', false);
    }

    public function test_an_html_tag_with_an_event_handler_is_not_rendered_raw(): void
    {
        $admin = $this->makeUser();
        $this->actingAs($admin)->post('/projects', $this->projectPayload(['name' => '"><img src=x onerror=alert(1)>']));

        $this->actingAs($admin)->get('/projects')->assertOk()->assertDontSee('<img src=x onerror=alert(1)>', false);
    }

    public function test_sql_in_a_text_field_is_stored_as_plain_text_and_harms_nothing(): void
    {
        $admin = $this->makeUser();
        $evil = "Robert'); DROP TABLE users;--";

        $this->actingAs($admin)->post('/projects', $this->projectPayload(['name' => $evil]));

        $this->assertSame($evil, Project::firstOrFail()->name);
        $this->assertGreaterThan(0, User::count(), 'the users table must still exist and have rows');
    }

    public function test_a_name_longer_than_the_limit_is_refused(): void
    {
        $this->actingAs($this->makeUser())
            ->post('/projects', $this->projectPayload(['name' => str_repeat('a', 300)]))
            ->assertSessionHasErrors('name');

        $this->assertSame(0, Project::count());
    }

    public function test_arrays_and_objects_where_text_is_expected_are_refused_not_crashed(): void
    {
        $admin = $this->makeUser();

        $this->actingAs($admin)->post('/projects', $this->projectPayload(['name' => ['a' => 'b']]))
            ->assertSessionHasErrors('name');
        $this->actingAs($admin)->post('/projects', $this->projectPayload(['duration_years' => ['x']]))
            ->assertSessionHasErrors('duration_years');
        $this->assertSame(0, Project::count());
    }

    public function test_the_loan_calculator_refuses_absurd_numbers_instead_of_hanging(): void
    {
        $admin = $this->makeUser();

        foreach ([
            ['term_months' => 100000],
            ['term_months' => -5],
            ['principal' => -1],
            ['annual_rate' => -3],
            ['principal' => 'abc'],
            ['disbursement_date' => 'not-a-date'],
        ] as $bad) {
            $response = $this->actingAs($admin)->postJson('/loan-engine/calculate', $this->loanPayload($bad));
            $this->assertContains($response->getStatusCode(), [422], 'accepted: '.json_encode($bad));
        }
    }

    public function test_a_json_request_with_a_hostile_body_gets_an_error_not_a_server_crash(): void
    {
        $admin = $this->makeUser();

        $response = $this->actingAs($admin)->postJson('/projects', ['name' => null, 'project_types' => 'x', 'setup_type' => ['a']]);

        $this->assertLessThan(500, $response->getStatusCode());
    }
}
