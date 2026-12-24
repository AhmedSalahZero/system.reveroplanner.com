<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\TestCase;

class UserRulesTest extends TestCase
{
    use MakesAccounts;
    use RefreshDatabase;

    private function put_(User $actor, User $target, array $over)
    {
        return $this->actingAs($actor)->put("/company/users/{$target->id}", $over + [
            'name' => $target->name, 'email' => $target->email, 'role' => $target->role, 'is_active' => true,
        ]);
    }

    private function team(?int $limit = 2): array
    {
        $company = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $company);
        $admin->forceFill(['admin_user_limit' => $limit])->save();

        return [$company, $admin];
    }

    public function test_a_limited_admin_cannot_promote_a_user_to_admin(): void
    {
        [$company, $admin] = $this->team();
        $person = $this->makeUser('user', $company);

        $this->put_($admin, $person, ['role' => 'company_admin'])->assertSessionHasErrors('role');

        $this->assertSame('user', $person->fresh()->role);
    }

    public function test_a_limited_admin_cannot_change_another_admins_password(): void
    {
        [$company, $admin] = $this->team();
        $boss = $this->makeUser('company_admin', $company);
        $before = $boss->password;

        $this->put_($admin, $boss, ['password' => 'Newpass!2345xyz', 'password_confirmation' => 'Newpass!2345xyz'])->assertSessionHasErrors('name');

        $this->assertSame($before, $boss->fresh()->password);
    }

    public function test_an_unlimited_admin_can_promote_a_user(): void
    {
        [$company, $admin] = $this->team(null);
        $person = $this->makeUser('user', $company);

        $this->put_($admin, $person, ['role' => 'company_admin'])->assertSessionHasNoErrors();

        $this->assertSame('company_admin', $person->fresh()->role);
    }

    public function test_nobody_can_switch_off_their_own_account(): void
    {
        [$company, $admin] = $this->team(null);
        $this->makeUser('company_admin', $company);

        $this->put_($admin, $admin, ['is_active' => false])->assertSessionHasErrors('is_active');

        $this->assertTrue((bool) $admin->fresh()->is_active);
    }

    public function test_the_last_active_admin_cannot_be_demoted(): void
    {
        [, $admin] = $this->team(null);

        $this->put_($admin, $admin, ['role' => 'user'])->assertSessionHasErrors('role');

        $this->assertSame('company_admin', $admin->fresh()->role);
    }

    public function test_one_of_two_admins_can_be_demoted(): void
    {
        [$company, $admin] = $this->team(null);
        $second = $this->makeUser('company_admin', $company);

        $this->put_($admin, $second, ['role' => 'user'])->assertSessionHasNoErrors();

        $this->assertSame('user', $second->fresh()->role);
    }
}
