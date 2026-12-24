<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  Another website makes the browser of a signed-in person send a form to REVERO.
//  Laravel skips this check while tests run, so it is switched on here.
// ══════════════════════════════════════════════════════════════════
class CsrfTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private function likeOnTheServer(): void
    {
        $this->app['env'] = 'production';
    }

    public function test_every_address_that_changes_something_refuses_a_request_without_the_token(): void
    {
        $company = $this->makeCompany();
        $ids = $this->seedTenant('AAA', $company);
        $admin = $this->makeUser('company_admin', $company);
        $this->likeOnTheServer();

        [$tried, $open] = [0, []];
        foreach (Route::getRoutes() as $route) {
            foreach (array_diff($route->methods(), ['GET', 'HEAD', 'OPTIONS']) as $verb) {
                if ($route->getName() === 'storage.local.upload') {
                    continue;       // needs a signed address instead, see below
                }
                $tried++;
                $guest = in_array('guest', $route->gatherMiddleware(), true) || ! in_array('auth', $route->gatherMiddleware(), true);
                $this->app['auth']->forgetGuards();
                $guest ?: $this->actingAs($admin);
                $status = $this->call($verb, '/' . preg_replace('/\{[^}]+\}/', (string) $ids['project'], $route->uri()))->getStatusCode();
                if ($status !== 419) {
                    $open[] = "$verb {$route->uri()} -> $status";
                }
            }
        }
        $this->assertGreaterThan(80, $tried);
        $this->assertSame([], $open);
    }

    public function test_the_same_request_with_the_token_gets_through(): void
    {
        $admin = $this->makeUser('company_admin');
        $this->likeOnTheServer();
        $this->actingAs($admin)->withSession(['_token' => 'known'])->post('/settings/floor-types', ['name' => 'Attic', '_token' => 'wrong'])->assertStatus(419);
        $this->assertDatabaseMissing('floor_types', ['name' => 'Attic']);
        $url = route('floor-types.store');
        $this->actingAs($admin)->withSession(['_token' => 'known'])->post($url, ['name' => 'Attic', '_token' => 'known'])->assertRedirect();
        $this->assertDatabaseHas('floor_types', ['name' => 'Attic']);
    }

    public function test_the_private_files_need_a_signed_address(): void
    {
        Storage::disk('local')->assertMissing('revero-security-test.txt');
        $this->likeOnTheServer();
        $this->actingAs($this->makeUser('super_admin'));
        $this->get('/storage/revero-security-test.txt')->assertForbidden();
        $this->get('/storage/..%2F..%2F.env')->assertStatus(403);
        $this->call('PUT', '/storage/revero-security-test.txt', [], [], [], [], 'planted')->assertForbidden();
        Storage::disk('local')->assertMissing('revero-security-test.txt');
    }

    public function test_only_the_super_admin_can_open_a_company_and_it_must_exist(): void
    {
        [$mine, $other] = [$this->makeCompany(), $this->makeCompany()];
        foreach (['company_admin', 'user'] as $role) {
            $this->actingAs($this->makeUser($role, $mine))->call(Route::getRoutes()->getByName('companies.open')->methods()[0], route('companies.open', $other))->assertForbidden();
            $this->assertNull(session('active_company_id'));
        }
        $verb = Route::getRoutes()->getByName('companies.open')->methods()[0];
        $this->actingAs($this->makeUser('super_admin'))->call($verb, '/companies/999999/open')->assertNotFound();
        $this->assertNull(session('active_company_id'));
        $this->call($verb, route('companies.open', $other))->assertRedirect(route('home'));
        $this->assertSame($other->id, session('active_company_id'));
    }
}
