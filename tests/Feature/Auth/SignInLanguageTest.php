<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Tests\Support\MakesAccounts;
use Tests\TestCase;

/** The language button on the sign-in pages: the choice goes to the account of the person who then signs in. */
class SignInLanguageTest extends TestCase
{
    use MakesAccounts, RefreshDatabase;

    private function person(string $language): User
    {
        return $this->makeUser('company_admin', null, ['language' => $language]);
    }

    private function signIn(User $user, string $password = 'password', string $shown = 'en')
    {
        return $this->post('/login', ['email' => $user->email, 'password' => $password, 'locale' => $shown]);
    }

    public function test_the_language_picked_before_signing_in_is_saved_and_the_messages_follow_it(): void
    {
        $user = $this->person('en');
        $this->post('/locale', ['locale' => 'ar']);
        $this->signIn($user, shown: 'ar')->assertRedirect(route('home', absolute: false));

        $this->assertSame('ar', $user->fresh()->language);
        $this->post('/statistica', ['name' => ''])->assertSessionHasErrors(['name' => __('validation.required', ['attribute' => 'الاسم'], 'ar')]);
    }

    public function test_the_last_of_two_picks_is_saved_even_after_a_wrong_password(): void
    {
        $user = $this->person('ar');
        $this->post('/locale', ['locale' => 'ar']);
        $this->post('/locale', ['locale' => 'en']);
        $this->signIn($user, 'typo')->assertSessionHasErrors('email');
        $this->assertSame('ar', $user->fresh()->language);
        $this->signIn($user);
        $this->assertSame('en', $user->fresh()->language);
    }

    public function test_the_page_opening_in_english_is_not_a_choice(): void
    {
        $user = $this->person('ar');
        $this->signIn($user);
        $this->assertSame('ar', $user->fresh()->language);
    }

    public function test_the_choice_of_one_person_does_not_reach_the_next_on_the_same_computer(): void
    {
        $this->post('/locale', ['locale' => 'ar']);
        $this->signIn($this->person('en'), shown: 'ar');
        $this->post('/logout');
        $next = $this->person('en');
        $this->signIn($next, shown: 'ar');
        $this->assertSame('en', $next->fresh()->language);
    }

    public function test_it_is_saved_after_a_forgotten_password_too(): void
    {
        $user = $this->person('en');
        $this->post('/locale', ['locale' => 'ar']);
        $this->post('/reset-password', ['token' => Password::createToken($user), 'email' => $user->email, 'password' => 'New-Pass-2026x', 'password_confirmation' => 'New-Pass-2026x'])
            ->assertRedirect(route('home'));
        $this->assertSame('ar', $user->fresh()->language);
    }

    public function test_it_is_saved_when_the_email_still_needs_its_code(): void
    {
        config(['auth_verification.enabled' => true]);
        \Illuminate\Support\Facades\Notification::fake();
        $user = $this->makeUser('company_admin', null, ['language' => 'en', 'email_verified_at' => null]);
        $this->post('/locale', ['locale' => 'ar']);
        $this->signIn($user, shown: 'ar')->assertSessionHasErrors('needs_verification');
        $this->assertGuest();
        $this->assertSame('ar', $user->fresh()->language);
    }

    public function test_another_language_or_none_is_refused(): void
    {
        foreach (['fr', null] as $value) {
            $this->post('/locale', ['locale' => $value])->assertSessionHasErrors('locale');
        }
        $user = $this->person('en');
        $this->signIn($user);
        $this->assertSame('en', $user->fresh()->language);
    }
}
