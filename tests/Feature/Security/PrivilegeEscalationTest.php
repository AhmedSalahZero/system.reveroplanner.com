<?php

namespace Tests\Feature\Security;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\MakesAccounts;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  PrivilegeEscalationTest — can anybody make themselves, or someone
//  else, more powerful than they are allowed to be, or smuggle a field
//  the screen never offers (role, company, owner)?
// ══════════════════════════════════════════════════════════════════
class PrivilegeEscalationTest extends TestCase
{
    use MakesAccounts, RefreshDatabase;

    private function newUserForm(array $overrides = []): array
    {
        return array_merge([
            'name' => 'New Person',
            'email' => 'new.person@example.test',
            'role' => 'user',
            'password' => 'Passw0rd!x',
            'password_confirmation' => 'Passw0rd!x',
        ], $overrides);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Mail::fake();
    }

    public function test_a_company_admin_cannot_create_a_super_admin(): void
    {
        $admin = $this->makeUser('company_admin');

        $this->actingAs($admin)->post('/company/users', $this->newUserForm(['role' => 'super_admin']))
            ->assertSessionHasErrors('role');

        $this->assertNull(User::where('email', 'new.person@example.test')->first());
    }

    public function test_a_company_admin_cannot_change_a_user_into_a_super_admin(): void
    {
        $company = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $company);
        $user = $this->makeUser('user', $company);

        $this->actingAs($admin)->put("/company/users/{$user->id}", [
            'name' => $user->name, 'email' => $user->email, 'role' => 'super_admin', 'is_active' => 1,
        ])->assertSessionHasErrors('role');

        $this->assertSame('user', $user->fresh()->role);
    }

    public function test_a_new_user_always_lands_in_the_creators_own_company(): void
    {
        $companyA = $this->makeCompany();
        $companyB = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $companyA);

        $this->actingAs($admin)->post('/company/users', $this->newUserForm(['company_id' => $companyB->id, 'created_by' => 999]))
            ->assertSessionHasNoErrors();

        $created = User::where('email', 'new.person@example.test')->firstOrFail();
        $this->assertSame($companyA->id, $created->company_id, 'company_id sent by the browser must be ignored');
        $this->assertSame($admin->id, $created->created_by, 'created_by must be the person who is signed in');
    }

    public function test_an_edit_cannot_move_a_user_to_another_company(): void
    {
        $companyA = $this->makeCompany();
        $companyB = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $companyA);
        $user = $this->makeUser('user', $companyA);

        $this->actingAs($admin)->put("/company/users/{$user->id}", [
            'name' => 'Renamed', 'email' => $user->email, 'role' => 'user', 'is_active' => 1,
            'company_id' => $companyB->id,
        ]);

        $this->assertSame($companyA->id, $user->fresh()->company_id);
    }

    public function test_a_company_admin_cannot_open_or_edit_a_super_admin(): void
    {
        $company = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $company);
        $super = $this->makeUser('super_admin');

        $this->actingAs($admin)->get("/company/users/{$super->id}/edit")->assertNotFound();
        $this->actingAs($admin)->put("/company/users/{$super->id}", [
            'name' => 'HACKED', 'email' => 'hacked@example.test', 'role' => 'user', 'is_active' => 1, 'password' => 'Passw0rd!x', 'password_confirmation' => 'Passw0rd!x',
        ])->assertNotFound();

        $this->assertNotSame('HACKED', $super->fresh()->name);
    }

    public function test_the_company_users_list_never_shows_a_super_admin_or_another_company(): void
    {
        $companyA = $this->makeCompany();
        $companyB = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $companyA);
        $this->makeUser('super_admin', null, ['name' => 'ZZ-PLATFORM-OWNER']);
        $this->makeUser('user', $companyB, ['name' => 'ZZ-OTHER-COMPANY-PERSON']);

        $this->actingAs($admin)->get('/company/users')->assertOk()
            ->assertDontSee('ZZ-PLATFORM-OWNER')
            ->assertDontSee('ZZ-OTHER-COMPANY-PERSON');
    }

    public function test_a_study_is_always_saved_in_the_signed_in_persons_company(): void
    {
        $companyA = $this->makeCompany();
        $companyB = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $companyA);

        $this->actingAs($admin)->post('/projects', $this->projectPayload([
            'company_id' => $companyB->id,
            'created_by' => 999,
            'parent_project_id' => 999,
        ]));

        $project = Project::firstOrFail();
        $this->assertSame($companyA->id, $project->company_id);
        $this->assertNotSame(999, $project->created_by);
    }

    public function test_a_study_edit_cannot_hand_the_study_to_another_company(): void
    {
        $companyA = $this->makeCompany();
        $companyB = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $companyA);

        $this->actingAs($admin)->post('/projects', $this->projectPayload());
        $project = Project::firstOrFail();

        $this->actingAs($admin)->put("/projects/{$project->id}", $this->projectPayload([
            'name' => 'Renamed', 'company_id' => $companyB->id,
        ]));

        $this->assertSame($companyA->id, $project->fresh()->company_id);
    }

    public function test_the_preference_buttons_cannot_be_used_to_change_role_or_company(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('user', $company);

        $this->actingAs($user)->patch('/preferences/theme', ['theme' => 'dark', 'role' => 'super_admin', 'company_id' => 999, 'is_active' => 0]);
        $this->actingAs($user)->patch('/preferences/locale', ['locale' => 'ar', 'role' => 'super_admin']);

        $fresh = $user->fresh();
        $this->assertSame('dark', $fresh->theme);
        $this->assertSame('ar', $fresh->language);
        $this->assertSame('user', $fresh->role);
        $this->assertSame($company->id, $fresh->company_id);
        $this->assertTrue($fresh->is_active);
    }

    public function test_the_preference_buttons_refuse_unknown_values(): void
    {
        $user = $this->makeUser('user');

        $this->actingAs($user)->patch('/preferences/theme', ['theme' => '<script>'])->assertSessionHasErrors('theme');
        $this->actingAs($user)->patch('/preferences/locale', ['locale' => 'xx'])->assertSessionHasErrors('locale');
    }

    public function test_changing_the_password_needs_the_current_password(): void
    {
        $user = $this->makeUser('user');

        $this->actingAs($user)->put('/password', [
            'current_password' => 'wrong', 'password' => 'Brand-new1', 'password_confirmation' => 'Brand-new1',
        ])->assertSessionHasErrors('current_password');

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('password', $user->fresh()->password));
    }

    public function test_a_company_admin_cannot_create_or_change_companies(): void
    {
        $company = $this->makeCompany(['name' => 'Original name']);
        $admin = $this->makeUser('company_admin', $company);

        $this->actingAs($admin)->post('/companies', ['name' => 'Evil Co', 'status' => 'active'])->assertForbidden();
        $this->actingAs($admin)->put("/companies/{$company->id}", ['name' => 'HACKED', 'status' => 'active'])->assertForbidden();

        $this->assertSame('Original name', $company->fresh()->name);
        $this->assertDatabaseMissing('companies', ['name' => 'Evil Co']);
    }

    public function test_only_a_super_admin_can_open_a_company_and_the_choice_is_not_kept_for_others(): void
    {
        $company = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $company);

        $this->actingAs($admin)->post("/companies/{$company->id}/open")->assertForbidden();
        $this->assertNull(session('active_company_id'));
    }

    public function test_a_session_value_cannot_make_a_company_admin_work_in_another_company(): void
    {
        // A company admin is tied to users.company_id. Even a forged session value must not move them.
        $companyA = $this->makeCompany();
        $companyB = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $companyA);
        $secret = $this->insertRowForSecurity($companyB->id);

        $this->actingAs($admin)->withSession(['active_company_id' => $companyB->id])
            ->get("/projects/{$secret}/edit")->assertNotFound();
    }

    private function insertRowForSecurity(int $companyId): int
    {
        return Project::forceCreate([
            'company_id' => $companyId, 'name' => 'ZZB-secret', 'currency' => 'EGP',
            'project_types' => ['residential'], 'setup_type' => 'single_building',
            'start_month' => '2027-01-01', 'duration_months' => 12,
        ])->id;
    }
}
