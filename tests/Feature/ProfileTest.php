<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\TestCase;

/**
 * The original Laravel Breeze "Profile" page (name, email, delete account) is
 * not part of REVERO — people change their password from the password route and
 * accounts are managed by the company admin. These tests pin that decision so
 * the old page does not come back by accident.
 */
class ProfileTest extends TestCase
{
    use MakesAccounts;
    use RefreshDatabase;

    public function test_the_old_breeze_profile_page_does_not_exist(): void
    {
        $this->actingAs($this->makeUser())->get('/profile')->assertNotFound();
    }

    public function test_a_user_cannot_delete_their_own_account_through_the_old_route(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->delete('/profile', ['password' => 'password'])->assertStatus(404);

        $this->assertNotNull($user->fresh());
    }
}
