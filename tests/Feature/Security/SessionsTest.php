<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\Support\MakesAccounts;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  Two devices signed in to one account, with the real sessions table and the real cookies.
//  Whoever changes a password usually does it because someone else may know the old one, so the
//  other devices have to sign in again.
// ══════════════════════════════════════════════════════════════════
class SessionsTest extends TestCase
{
    use MakesAccounts, RefreshDatabase;

    private const OLD = 'Old-pass-word-9';

    private const NEW = 'New-pass-word-7';

    private User $person;

    /** @var array<string, array<string, string>> the cookies each device holds */
    private array $devices = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver' => 'database']);
        $this->person = $this->makeUser('user', $this->makeCompany());
        $this->person->update(['password' => Hash::make(self::OLD)]);
    }

    /** One request of one device: nothing is carried over from the request before but that device's own cookies. */
    private function on(string $device, string $method, string $url, array $data = [])
    {
        foreach (['session', 'session.store', StartSession::class] as $kept) {
            $this->app->forgetInstance($kept);
        }
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('auth.driver');
        Facade::clearResolvedInstances();

        $response = $this->call($method, $url, $data, $this->devices[$device] ?? []);
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getExpiresTime() !== 0 && $cookie->getExpiresTime() < time()) {
                unset($this->devices[$device][$cookie->getName()]);
            } else {
                $this->devices[$device][$cookie->getName()] = $cookie->getValue();
            }
        }

        return $response;
    }

    private function signIn(string $device, string $password = self::OLD, bool $remember = false, ?User $who = null): void
    {
        $this->on($device, 'POST', '/login', ['email' => ($who ?? $this->person)->email, 'password' => $password] + ($remember ? ['remember' => 'on'] : []));
    }

    private function isIn(string $device): bool
    {
        $response = $this->on($device, 'GET', '/settings/floor-types');

        return $response->getStatusCode() === 200;
    }

    /** The session cookie is gone (closed browser, or two hours later); the "remember me" cookie stays. */
    private function closeBrowser(string $device): void
    {
        $this->devices[$device] = array_filter($this->devices[$device], fn ($name) => str_starts_with($name, 'remember_'), ARRAY_FILTER_USE_KEY);
    }

    public function test_signing_in_and_out_works_per_device(): void
    {
        $this->assertFalse($this->isIn('phone'));
        $this->signIn('phone');
        $this->signIn('laptop');
        $this->assertTrue($this->isIn('phone'));
        $this->assertTrue($this->isIn('laptop'));

        $held = $this->devices['phone'];
        $this->on('phone', 'POST', '/logout');
        $this->assertFalse($this->isIn('phone'));
        $this->assertTrue($this->isIn('laptop'));

        $this->devices['thief'] = $held;       // a copy of the cookie taken before signing out
        $this->assertFalse($this->isIn('thief'));
    }

    public function test_a_wrong_password_signs_nobody_in(): void
    {
        $this->signIn('phone', 'wrong');
        $this->assertFalse($this->isIn('phone'));
    }

    public function test_the_session_number_changes_at_sign_in(): void
    {
        $this->on('phone', 'GET', '/login');
        $planted = $this->devices['phone'];
        $this->signIn('phone');
        $this->devices['attacker'] = $planted;
        $this->assertTrue($this->isIn('phone'));
        $this->assertFalse($this->isIn('attacker'));
    }

    public function test_changing_the_password_keeps_this_device_in(): void
    {
        $this->signIn('phone');
        $this->on('phone', 'PUT', '/password', ['current_password' => self::OLD, 'password' => self::NEW, 'password_confirmation' => self::NEW]);
        $this->assertTrue(Hash::check(self::NEW, $this->person->fresh()->password));
        $this->assertTrue($this->isIn('phone'));
        $this->signIn('tablet', self::OLD);
        $this->assertFalse($this->isIn('tablet'));
    }

    public function test_changing_the_password_signs_the_other_devices_out(): void
    {
        $this->signIn('stolen laptop');
        $this->assertTrue($this->isIn('stolen laptop'));
        $this->signIn('phone');
        $this->on('phone', 'PUT', '/password', ['current_password' => self::OLD, 'password' => self::NEW, 'password_confirmation' => self::NEW]);
        $this->assertTrue(Hash::check(self::NEW, $this->person->fresh()->password));
        $this->assertFalse($this->isIn('stolen laptop'));
    }

    public function test_changing_the_password_cancels_remember_me_on_the_other_devices(): void
    {
        $this->signIn('stolen laptop', self::OLD, true);
        $this->closeBrowser('stolen laptop');
        $this->assertNotEmpty($this->devices['stolen laptop']);
        $this->assertTrue($this->isIn('stolen laptop'));
        $this->closeBrowser('stolen laptop');
        $this->signIn('phone');
        $this->on('phone', 'PUT', '/password', ['current_password' => self::OLD, 'password' => self::NEW, 'password_confirmation' => self::NEW]);
        $this->assertTrue(Hash::check(self::NEW, $this->person->fresh()->password));
        $this->assertFalse($this->isIn('stolen laptop'));
    }

    public function test_a_password_set_by_the_admin_signs_the_person_out_everywhere(): void
    {
        $admin = $this->makeUser('company_admin', $this->person->company);
        $admin->update(['password' => Hash::make(self::OLD)]);
        $this->signIn('left behind');
        $this->assertTrue($this->isIn('left behind'));
        $this->signIn('office', self::OLD, false, $admin);
        $this->on('office', 'PUT', route('company-users.update', $this->person), ['name' => 'P', 'email' => $this->person->email, 'role' => 'user', 'is_active' => true, 'password' => self::NEW, 'password_confirmation' => self::NEW]);
        $this->assertTrue(Hash::check(self::NEW, $this->person->fresh()->password));
        $this->assertFalse($this->isIn('left behind'));
    }

    public function test_a_forgotten_password_signs_the_other_devices_out(): void
    {
        $this->signIn('stolen laptop', self::OLD);
        $this->assertTrue($this->isIn('stolen laptop'));
        $token = Password::createToken($this->person);
        $this->on('phone', 'POST', '/reset-password', ['token' => $token, 'email' => $this->person->email, 'password' => self::NEW, 'password_confirmation' => self::NEW]);
        $this->assertTrue(Hash::check(self::NEW, $this->person->fresh()->password));
        $this->assertTrue($this->isIn('phone'));
        $this->assertFalse($this->isIn('stolen laptop'));
    }

    public function test_a_forgotten_password_cancels_remember_me_and_its_link_works_once(): void
    {
        $this->signIn('stolen laptop', self::OLD, true);
        $this->closeBrowser('stolen laptop');
        $token = Password::createToken($this->person);
        $form = ['token' => $token, 'email' => $this->person->email, 'password' => self::NEW, 'password_confirmation' => self::NEW];
        $this->on('phone', 'POST', '/reset-password', $form);
        $this->assertFalse($this->isIn('stolen laptop'));

        $this->on('someone', 'POST', '/reset-password', ['password' => 'Third-pass-word-5', 'password_confirmation' => 'Third-pass-word-5'] + $form);
        $this->assertFalse($this->isIn('someone'));
        $this->assertTrue(Hash::check(self::NEW, $this->person->fresh()->password));
    }

    public function test_many_wrong_passwords_for_one_person_are_stopped(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->signIn('attacker', "guess-$i");
        }
        $this->signIn('attacker');      // the right one, but too late
        $this->assertFalse($this->isIn('attacker'));
    }

    public function test_a_few_colleagues_who_mistype_do_not_block_the_office(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            $this->on("desk $i", 'POST', '/login', ['email' => "person$i@example.test", 'password' => 'typo']);
        }
        $this->signIn('desk 21');
        $this->assertTrue($this->isIn('desk 21'));
    }

    public function test_the_same_person_stays_in_on_every_device_when_nothing_changed(): void
    {
        $this->signIn('phone');
        $this->signIn('laptop', self::OLD, true);
        $this->assertTrue($this->isIn('phone'));
        $this->closeBrowser('laptop');
        $this->assertTrue($this->isIn('laptop'));
        $this->assertTrue($this->isIn('phone'));
    }

    public function test_one_password_tried_on_many_people_is_stopped(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            $this->on('attacker', 'POST', '/login', ['email' => "person$i@example.test", 'password' => 'Company@2026']);
        }
        $this->signIn('attacker');      // person 61 has the password that is being tried
        $this->assertFalse($this->isIn('attacker'));
    }
}
