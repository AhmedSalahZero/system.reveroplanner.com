<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Tests\Support\MakesAccounts;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  RoleRouteMatrixTest — who may open WHAT, checked against the real route
//  list of the app (not a hand-written copy), so a route added tomorrow is
//  covered automatically — and a route that forgot its lock fails here.
// ══════════════════════════════════════════════════════════════════
class RoleRouteMatrixTest extends TestCase
{
    use MakesAccounts, RefreshDatabase;

    /** Pages that are open to everybody ON PURPOSE (login, password reset, health, file serving). */
    private const PUBLIC_URIS = [
        'up',
        'sanctum/csrf-cookie',
        'login',
        'forgot-password',
        'reset-password/{token}',
        'reset-password',
        'locale',
        'verify-email',
        'verify-email/resend',
        'storage/{path}',
    ];

    /** @return \Illuminate\Support\Collection<int, LaravelRoute> */
    private function appRoutes()
    {
        return collect(Route::getRoutes()->getRoutes())
            ->reject(fn (LaravelRoute $r) => str_starts_with($r->uri(), '_ignition'))
            ->values();
    }

    private function lockedRoutes()
    {
        return $this->appRoutes()->reject(fn (LaravelRoute $r) => in_array($r->uri(), self::PUBLIC_URIS, true));
    }

    private function methodOf(LaravelRoute $route): string
    {
        return array_values(array_diff($route->methods(), ['HEAD']))[0];
    }

    /** Put a value into every {placeholder}; {company} gets a real company id. */
    private function urlOf(LaravelRoute $route, ?int $companyId = null): string
    {
        return '/'.ltrim(preg_replace_callback('/\{(\w+)\??\}/', function ($m) use ($companyId) {
            return $m[1] === 'company' && $companyId ? (string) $companyId : '1';
        }, $route->uri()), '/');
    }

    public function test_every_route_is_open_on_purpose_or_requires_a_signed_in_user(): void
    {
        $unlocked = $this->lockedRoutes()
            ->reject(fn (LaravelRoute $r) => in_array('auth', $r->gatherMiddleware(), true))
            ->map(fn (LaravelRoute $r) => $this->methodOf($r).' /'.$r->uri())
            ->values()
            ->all();

        $this->assertSame([], $unlocked, 'These routes can be used without signing in. Lock them, or add them to PUBLIC_URIS on purpose: '.implode(', ', $unlocked));
    }

    public function test_a_guest_is_sent_to_login_from_every_locked_route(): void
    {
        $leaks = [];
        foreach ($this->lockedRoutes() as $route) {
            $response = $this->call($this->methodOf($route), $this->urlOf($route));
            $location = (string) $response->headers->get('Location');

            if (! ($response->isRedirect() && str_contains($location, '/login'))) {
                $leaks[] = $this->methodOf($route).' /'.$route->uri().' → '.$response->getStatusCode();
            }
        }

        $this->assertSame([], $leaks, 'A guest was not sent to login on: '.implode(', ', $leaks));
    }

    public function test_the_platform_pages_are_closed_to_company_admins_and_users(): void
    {
        $company = $this->makeCompany();
        $superRoutes = $this->lockedRoutes()
            ->filter(fn (LaravelRoute $r) => in_array('super_admin', $r->gatherMiddleware(), true));

        $this->assertGreaterThanOrEqual(7, $superRoutes->count(), 'The super-admin routes seem to be missing.');

        foreach (['company_admin', 'user'] as $role) {
            $person = $this->makeUser($role, $company);

            foreach ($superRoutes as $route) {
                $response = $this->actingAs($person)->call($this->methodOf($route), $this->urlOf($route, $company->id));

                $this->assertSame(
                    403,
                    $response->getStatusCode(),
                    "$role must get 403 on ".$this->methodOf($route).' /'.$route->uri()
                );
            }
        }
    }

    public function test_a_super_admin_without_an_opened_company_is_sent_to_the_companies_list_from_every_company_page(): void
    {
        $super = $this->makeUser('super_admin');
        $companyRoutes = $this->lockedRoutes()
            ->filter(fn (LaravelRoute $r) => in_array('company', $r->gatherMiddleware(), true));

        $this->assertGreaterThan(50, $companyRoutes->count(), 'The company routes seem to be missing.');

        $wrong = [];
        foreach ($companyRoutes as $route) {
            $response = $this->actingAs($super)->call($this->methodOf($route), $this->urlOf($route));

            // Routes with an {id} in them look the record up first, so with a made-up id they
            // answer 404 before the company check is reached. Both mean "not allowed in".
            $closed = $response->isRedirect() && str_ends_with((string) $response->headers->get('Location'), '/companies');
            if (! $closed && ! ($response->getStatusCode() === 404 && str_contains($route->uri(), '{'))) {
                $wrong[] = $this->methodOf($route).' /'.$route->uri().' → '.$response->getStatusCode();
            }
        }

        $this->assertSame([], $wrong, 'A super admin with no company opened reached: '.implode(', ', $wrong));
    }

    public function test_a_plain_user_can_work_but_cannot_manage_company_users(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('user', $company);
        $other = $this->makeUser('user', $company);

        $this->actingAs($user)->get('/projects')->assertOk();
        $this->actingAs($user)->get('/company/users')->assertOk();   // may look at the list …

        $this->actingAs($user)->get('/company/users/create')->assertForbidden();
        $this->actingAs($user)->post('/company/users', ['name' => 'X', 'email' => 'x@example.test', 'role' => 'user'])->assertForbidden();
        $this->actingAs($user)->get("/company/users/{$other->id}/edit")->assertForbidden();
        $this->actingAs($user)->put("/company/users/{$other->id}", ['name' => 'HACKED'])->assertForbidden();

        $this->assertNotSame('HACKED', $other->fresh()->name);
    }

    public function test_the_site_has_no_public_sign_up(): void
    {
        $this->assertFalse(Route::has('register'));
        $this->get('/register')->assertNotFound();
        $this->post('/register', ['name' => 'X', 'email' => 'x@example.test', 'password' => 'Passw0rd!x', 'password_confirmation' => 'Passw0rd!x'])->assertStatus(404);
    }

    public function test_unsigned_requests_to_the_private_file_route_are_refused(): void
    {
        $this->assertContains($this->get('/storage/anything.txt')->getStatusCode(), [403, 404]);
        $this->assertContains($this->put('/storage/anything.txt', ['x' => 'y'])->getStatusCode(), [403, 404]);
    }
}
