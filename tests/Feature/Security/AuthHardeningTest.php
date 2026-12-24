<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use App\Support\PasswordRules;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  AuthHardeningTest — brute-force limits, sessions, code locks and
//  things that must never be sent to the browser.
// ══════════════════════════════════════════════════════════════════
class AuthHardeningTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Mail::fake();
    }

    public function test_five_wrong_passwords_lock_the_login_even_for_the_right_password(): void
    {
        $user = $this->makeUser();

        for ($i = 0; $i < 5; $i++) {
            $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'wrong-'.$i])
                ->assertSessionHasErrors('email');
        }

        $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_one_persons_failed_logins_do_not_lock_someone_elses_login(): void
    {
        $victim = $this->makeUser();
        $other = $this->makeUser();

        for ($i = 0; $i < 6; $i++) {
            $this->post('/login', ['email' => $victim->email, 'password' => 'wrong-'.$i]);
        }

        $this->post('/login', ['email' => $other->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($other);
    }

    public function test_the_password_reset_request_is_rate_limited(): void
    {
        $user = $this->makeUser();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/forgot-password', ['email' => $user->email]);
        }

        $this->post('/forgot-password', ['email' => $user->email])->assertStatus(429);
    }

    public function test_a_wrong_password_and_an_unknown_email_give_the_same_message(): void
    {
        $user = $this->makeUser();

        $wrongPassword = $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'nope'])
            ->assertSessionHasErrors('email')->getSession()->get('errors')->first('email');

        $unknownEmail = $this->from('/login')->post('/login', ['email' => 'nobody@example.test', 'password' => 'nope'])
            ->assertSessionHasErrors('email')->getSession()->get('errors')->first('email');

        $this->assertSame($wrongPassword, $unknownEmail, 'The login screen must not reveal whether an email exists.');
    }

    public function test_the_session_id_changes_when_somebody_signs_in(): void
    {
        $user = $this->makeUser();

        $this->get('/login');
        $before = session()->getId();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($before, session()->getId(), 'Session fixation: the session must be renewed at sign-in.');
    }

    public function test_signing_out_ends_access_to_every_company_page(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->post('/logout')->assertRedirect('/');
        $this->assertGuest();

        $this->get('/projects')->assertRedirect('/login');
        $this->get('/settings/expense-items')->assertRedirect('/login');
    }

    public function test_the_verification_code_locks_after_five_wrong_tries(): void
    {
        $user = $this->makeUser('user', null, ['email_verified_at' => null]);
        $this->insertRow('email_verification_codes', [
            'user_id' => $user->id,
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(15),
            'attempts' => 0,
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/verify-email', ['email' => $user->email, 'code' => '00000'.$i])->assertSessionHasErrors('code');
        }

        // Now even the CORRECT code must be refused.
        $this->post('/verify-email', ['email' => $user->email, 'code' => '123456'])->assertSessionHasErrors('code');
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertGuest();
    }

    public function test_an_expired_verification_code_is_refused(): void
    {
        $user = $this->makeUser('user', null, ['email_verified_at' => null]);
        $this->insertRow('email_verification_codes', [
            'user_id' => $user->id,
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->subMinute(),
            'attempts' => 0,
        ]);

        $this->post('/verify-email', ['email' => $user->email, 'code' => '123456'])->assertSessionHasErrors('code');
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_password_hashes_and_tokens_are_never_sent_to_the_browser(): void
    {
        $company = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $company);
        $this->makeUser('user', $company);
        $hash = $admin->password;

        foreach (['/', '/projects', '/company/users', "/company/users/{$admin->id}/edit", '/settings/expense-items'] as $url) {
            $response = $this->actingAs($admin)->get($url)->assertOk();
            $response->assertDontSee($hash, false);
            $response->assertDontSee('$2y$', false);
            $response->assertDontSee('remember_token', false);
        }
    }

    public function test_password_rules_need_eight_characters_with_letters_and_numbers(): void
    {
        $rule = fn (string $p) => Validator::make(['p' => $p], ['p' => PasswordRules::defaults()])->passes();

        $this->assertFalse($rule('Ab1'), 'too short');
        $this->assertFalse($rule('abcdefgh'), 'no number');
        $this->assertFalse($rule('12345678'), 'no letter');
        $this->assertTrue($rule('Abcdefg1'));
    }

    public function test_the_session_cookie_is_not_readable_by_scripts(): void
    {
        $this->assertTrue(config('session.http_only'));
        $this->assertContains(strtolower((string) config('session.same_site')), ['lax', 'strict']);
    }
}
