<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  SecurityFindingsTest — the security gaps found in the first review.
//
//  Every test states how the app SHOULD behave. All of them were red until the
//  gaps were fixed; they are now part of the normal suite and stay as protection.
//
//  Severity is in each test's comment:  HIGH / MEDIUM / LOW.
// ══════════════════════════════════════════════════════════════════
class SecurityFindingsTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Mail::fake();
    }

    private function assertBlocked($response, string $message): void
    {
        $this->assertTrue(
            $response->isRedirect() || in_array($response->getStatusCode(), [401, 403], true),
            $message.' (got '.$response->getStatusCode().')'
        );
    }

    // ── HIGH ─────────────────────────────────────────────────────────────

    /** The Companies screen has a "suspended" status, but nothing enforces it. */
    public function test_HIGH_a_suspended_company_cannot_sign_in(): void
    {
        $company = $this->makeCompany(['status' => 'suspended']);
        $user = $this->makeUser('company_admin', $company);

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertGuest();
    }

    public function test_HIGH_a_company_suspended_while_people_are_signed_in_loses_access_at_once(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);

        $this->actingAs($user)->get('/projects')->assertOk();

        $company->update(['status' => 'suspended']);

        $this->assertBlocked($this->actingAs($user)->get('/projects'), 'a suspended company still works');
    }

    /** is_active is only checked at the login form, so a switched-off person who is already signed in keeps working. */
    public function test_HIGH_a_person_switched_off_while_signed_in_loses_access_at_once(): void
    {
        $user = $this->makeUser('user');

        $this->actingAs($user)->get('/projects')->assertOk();

        $user->update(['is_active' => false]);

        $this->assertBlocked($this->actingAs($user)->get('/projects'), 'a deactivated person still works');
        $this->assertBlocked($this->actingAs($user)->post('/projects', $this->projectPayload()), 'a deactivated person can still save');
    }

    // ── MEDIUM ───────────────────────────────────────────────────────────

    /** A company admin with a cap on how many users they may create can lift the cap by editing themselves. */
    public function test_MEDIUM_a_capped_company_admin_cannot_lift_their_own_user_limit(): void
    {
        $company = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $company, ['admin_user_limit' => 1]);

        $this->actingAs($admin)->put("/company/users/{$admin->id}", [
            'name' => $admin->name, 'email' => $admin->email, 'role' => 'company_admin',
            'is_active' => 1, 'admin_user_limit' => 500,
        ]);

        $this->assertSame(1, $admin->fresh()->admin_user_limit, 'only a super admin may change a user limit');
    }

    public function test_MEDIUM_a_capped_company_admin_cannot_remove_the_limit_of_another_admin(): void
    {
        $company = $this->makeCompany();
        $capped = $this->makeUser('company_admin', $company, ['admin_user_limit' => 1]);
        $peer = $this->makeUser('company_admin', $company, ['admin_user_limit' => 1]);

        $this->actingAs($capped)->put("/company/users/{$peer->id}", [
            'name' => $peer->name, 'email' => $peer->email, 'role' => 'company_admin',
            'is_active' => 1, 'admin_user_limit' => null,
        ]);

        $this->assertSame(1, $peer->fresh()->admin_user_limit);
    }

    /** Stage 5: Building Types are gone from the app — their old addresses no longer exist. */
    public function test_building_types_screens_no_longer_exist(): void
    {
        [$a, $b, $admin] = $this->twoCompanies();

        $this->actingAs($admin)->get('/settings/building-types')->assertNotFound();
        $this->actingAs($admin)->post('/building-types/quick-create', ['name' => 'Tower'])->assertNotFound();
    }

    /** Nothing of Building Types is left in the database. */
    public function test_building_types_are_gone_from_the_database(): void
    {
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('building_types'));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('project_buildings', 'building_type_id'));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('compound_buildings', 'building_type_id'));
        $this->assertFalse(class_exists(\App\Models\BuildingType::class));
    }

    public function test_MEDIUM_the_land_cost_page_cannot_use_another_companys_installment_plan(): void
    {
        [$a, $b, $admin] = $this->twoCompanies();
        $this->insertRow('project_lands', ['project_id' => $a['project'], 'land_area_sqm' => 1000, 'total_land_cost' => 0, 'payment_mode' => 'cash']);

        $this->actingAs($admin)->put("/projects/{$a['project']}/land-cost", [
            'pay_cash' => true, 'pay_units' => false, 'pay_sales' => false,
            'lands' => [[
                'key' => 'project', 'total_land_cost' => 1000000, 'land_purchase_month_offset' => 0,
                'payment_mode' => 'installments', 'installment_plan_id' => $b['plan'], 'installment_start_month_offset' => 0,
            ]],
        ])->assertSessionHasErrors('lands.0.installment_plan_id');
    }

    public function test_MEDIUM_the_setup_expenses_cannot_use_another_companys_expense_type_or_plan(): void
    {
        [$a, $b, $admin] = $this->twoCompanies();

        $this->actingAs($admin)->put("/projects/{$a['project']}/setup-expenses", [
            'expenses' => [[
                'name' => 'Fee', 'governmental_expense_type_id' => $b['govtype'], 'month_offset' => 0,
                'amount' => 10, 'payment_mode' => 'cash', 'cash_month_offset' => 0,
            ]],
        ])->assertSessionHasErrors('expenses.0.governmental_expense_type_id');
    }

    public function test_MEDIUM_a_building_floor_cannot_use_another_companys_floor_type(): void
    {
        [$a, $b, $admin] = $this->twoCompanies();

        $this->actingAs($admin)->put("/projects/{$a['project']}/buildings/{$a['building']}", [
            'name' => 'Tower', 'categories' => ['residential'], 'plot_area_sqm' => 100, 'count' => 1, 'permitted_construction_percent' => 50,
            'selling_structure' => 'per_floor',
            'floors' => [[
                'floor_type_id' => $b['floortype'], 'count' => 1, 'construction_percent' => 50,
                'saleable_conversion_mode' => 'markup', 'saleable_conversion_value' => 0,
                'categories' => ['residential'], 'units' => [],
            ]],
        ])->assertSessionHasErrors('floors.0.floor_type_id');
    }

    /** Users made by an admin skip the letters-and-numbers rule that every other password screen enforces. */
    public function test_MEDIUM_an_admin_cannot_create_a_user_with_a_weak_password(): void
    {
        $admin = $this->makeUser('company_admin');

        $this->actingAs($admin)->post('/company/users', [
            'name' => 'Weak', 'email' => 'weak@example.test', 'role' => 'user',
            'password' => 'aaaaaaaa', 'password_confirmation' => 'aaaaaaaa',
        ])->assertSessionHasErrors('password');

        $this->assertNull(User::where('email', 'weak@example.test')->first());
    }

    public function test_MEDIUM_an_admin_cannot_set_a_weak_password_when_editing_a_user(): void
    {
        $company = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $company);
        $user = $this->makeUser('user', $company);

        $this->actingAs($admin)->put("/company/users/{$user->id}", [
            'name' => $user->name, 'email' => $user->email, 'role' => 'user', 'is_active' => 1,
            'password' => '12345678', 'password_confirmation' => '12345678',
        ])->assertSessionHasErrors('password');
    }

    // ── LOW ──────────────────────────────────────────────────────────────

    /** "No account with that email" lets anybody test which emails are registered. */
    public function test_LOW_the_password_reset_form_does_not_reveal_which_emails_exist(): void
    {
        $known = $this->makeUser();

        $withKnown = $this->post('/forgot-password', ['email' => $known->email]);
        $withUnknown = $this->post('/forgot-password', ['email' => 'nobody-here@example.test']);

        $this->assertSame($withKnown->getStatusCode(), $withUnknown->getStatusCode());
        $withUnknown->assertSessionHasNoErrors();
    }

    /** The loan screen accepts numbers with no upper limit. */
    public function test_LOW_the_loan_calculator_limits_rate_principal_and_grace_months(): void
    {
        $admin = $this->makeUser();

        foreach ([['annual_rate' => 100000], ['principal' => 1e18], ['grace_months' => 100000]] as $bad) {
            $this->assertSame(
                422,
                $this->actingAs($admin)->postJson('/loan-engine/calculate', $this->loanPayload($bad))->getStatusCode(),
                'accepted: '.json_encode($bad)
            );
        }
    }

    /** @return array{0:array,1:array,2:User} */
    private function twoCompanies(): array
    {
        $companyA = $this->makeCompany(['name' => 'ZZA company']);
        $companyB = $this->makeCompany(['name' => 'ZZB company']);

        return [
            $this->seedTenant('ZZA', $companyA),
            $this->seedTenant('ZZB', $companyB),
            $this->makeUser('company_admin', $companyA),
        ];
    }

    /** The "verified" gate on every page does nothing: User does not implement MustVerifyEmail. Only the login checks it. */
    public function test_LOW_the_verified_gate_really_blocks_an_unverified_session(): void
    {
        $person = $this->makeUser('company_admin', null, ['email_verified_at' => null]);

        $this->assertNotSame(200, $this->actingAs($person)->get('/projects')->getStatusCode());
    }

    /** Saving the land page without the loan interval crashes (500) instead of being accepted or refused. */
    public function test_LOW_the_land_page_without_a_loan_interval_is_not_a_server_crash(): void
    {
        [$a, , $admin] = $this->twoCompanies();

        $status = $this->actingAs($admin)->put("/projects/{$a['project']}/land", [
            'land_area_sqm' => 1000, 'total_land_cost' => 1000000, 'land_purchase_month_offset' => 0,
            'payment_mode' => 'cash', 'cash_month_offset' => 0, 'expenses' => [],
        ])->getStatusCode();

        $this->assertLessThan(500, $status);
    }

    public function test_the_user_limit_box_is_offered_only_to_a_super_admin(): void
    {
        $company = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $company);
        $super = $this->makeUser('super_admin');

        $this->actingAs($admin)->get('/company/users/create')
            ->assertInertia(fn ($page) => $page->where('can_set_user_limit', false));

        $this->flushSession();       // another person, another session: a session opened with another password is closed
        $this->actingAs($super)->withSession(['active_company_id' => $company->id])->get('/company/users/create')
            ->assertInertia(fn ($page) => $page->where('can_set_user_limit', true));
    }
}
