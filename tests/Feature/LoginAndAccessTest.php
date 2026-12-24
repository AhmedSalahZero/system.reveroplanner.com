<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\MakesAccounts;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  LoginAndAccessTest — who can sign in and who can open what.
// ══════════════════════════════════════════════════════════════════
class LoginAndAccessTest extends TestCase
{
    use RefreshDatabase, MakesAccounts;

    public function test_the_login_page_opens(): void
    {
        $this->get('/login')->assertOk();
    }

    public function test_a_company_admin_signs_in_with_the_right_password(): void
    {
        $user = $this->makeUser('company_admin');

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('home', absolute: false));

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_wrong_password_is_refused_with_a_message_on_the_email_box(): void
    {
        $user = $this->makeUser();

        $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'nope'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_a_suspended_account_cannot_sign_in(): void
    {
        $user = $this->makeUser('user', null, ['is_active' => false]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_an_unverified_account_is_sent_to_verification_instead_of_signing_in(): void
    {
        Notification::fake();
        Mail::fake();
        $user = $this->makeUser('user', null, ['email_verified_at' => null]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('needs_verification');

        $this->assertGuest();
    }

    public function test_a_guest_is_sent_to_the_login_page(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/projects')->assertRedirect('/login');
        $this->get('/loan-engine')->assertRedirect('/login');
        $this->get('/companies')->assertRedirect('/login');
    }

    public function test_a_company_admin_can_open_the_company_pages(): void
    {
        $admin = $this->makeUser('company_admin');

        foreach (['/projects', '/loan-engine', '/installment-calculator', '/expense-planner', '/price-test', '/settings/installment-plans', '/company/users'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    public function test_a_company_admin_cannot_open_the_platform_companies_pages(): void
    {
        $admin = $this->makeUser('company_admin');

        $this->actingAs($admin)->get('/companies')->assertForbidden();
        $this->actingAs($admin)->get('/companies/create')->assertForbidden();
        $this->actingAs($admin)->post('/companies', ['name' => 'Hack', 'status' => 'active'])->assertForbidden();
    }

    public function test_a_super_admin_sees_companies_and_is_sent_there_until_a_company_is_opened(): void
    {
        $super = $this->makeUser('super_admin');

        $this->actingAs($super)->get('/companies')->assertOk();
        $this->actingAs($super)->get('/projects')->assertRedirect(route('companies.index', absolute: false));
    }

    public function test_a_super_admin_who_opened_a_company_can_work_inside_it_and_exit(): void
    {
        $super = $this->makeUser('super_admin');
        $company = $this->makeCompany();

        $this->actingAs($super)->post("/companies/{$company->id}/open");
        $this->actingAs($super)->get('/projects')->assertOk();

        $this->actingAs($super)->post('/company/exit');
        $this->actingAs($super)->get('/projects')->assertRedirect(route('companies.index', absolute: false));
    }

    public function test_sign_out_ends_the_session(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }
}
