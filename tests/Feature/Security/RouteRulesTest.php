<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\ResolveActiveCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as Router;
use Tests\Support\BuildsFullCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  Rules every address keeps, read from the router. A new address that breaks one fails here.
// ══════════════════════════════════════════════════════════════════
class RouteRulesTest extends TestCase
{
    use BuildsFullCompany, RefreshDatabase;

    /** Open to people who are not signed in. */
    private const PUBLIC = ['login', 'password.request', 'password.email', 'password.reset', 'password.store', 'guest.locale',
        'verification.notice', 'verification.verify-code', 'verification.resend', 'sanctum.csrf-cookie', 'storage.local', 'storage.local.upload', 'POST login', 'GET up'];

    /** Signed in, but not inside a company: about the person or a public list. */
    private const PERSONAL = ['logout', 'password.update', 'verification.verify', 'password.confirm', 'POST confirm-password', 'preferences.theme', 'preferences.locale'];

    /** @return list<Route> */
    private function routes(): array
    {
        return array_values(iterator_to_array(Router::getRoutes()));
    }

    private function label(Route $route): string
    {
        return $route->getName() ?? $route->methods()[0] . ' ' . $route->uri();
    }

    public function test_every_address_needs_a_sign_in_unless_it_is_on_the_public_list(): void
    {
        $open = array_filter($this->routes(), fn (Route $r) => ! in_array('auth', $r->gatherMiddleware(), true));
        $found = array_map($this->label(...), $open);
        sort($found);
        $expected = self::PUBLIC;
        sort($expected);
        $this->assertSame($expected, array_values($found));
    }

    public function test_every_signed_in_address_is_inside_a_company_or_for_the_super_admin(): void
    {
        $loose = [];
        foreach ($this->routes() as $route) {
            $all = Router::gatherRouteMiddleware($route);
            if (in_array('auth', $route->gatherMiddleware(), true) && ! in_array(ResolveActiveCompany::class, $all, true) && ! in_array(EnsureSuperAdmin::class, $all, true)
                && ! in_array($this->label($route), self::PERSONAL, true)) {
                $loose[] = $this->label($route);
            }
        }
        $this->assertSame([], $loose);
    }

    public function test_addresses_that_guess_or_send_mail_are_slowed_down(): void
    {
        foreach (['password.email', 'password.store', 'verification.verify-code', 'verification.resend'] as $name) {
            $this->assertNotEmpty(preg_grep('/^throttle:/', Router::getRoutes()->getByName($name)->gatherMiddleware()), "$name has no limit");
        }
    }

    public function test_opening_a_page_writes_nothing(): void
    {
        $company = $this->fullCompany('AAA');
        $super = $this->makeUser('super_admin');
        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (preg_match('/^\s*(insert|update|delete|replace|truncate|alter|drop)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });

        [$opened, $wrong] = [0, []];
        foreach ($this->routes() as $route) {
            if (! in_array('GET', $route->methods(), true) || in_array($this->label($route), self::PUBLIC, true) || in_array($this->label($route), self::PERSONAL, true)) {
                continue;
            }
            $study = str_contains($route->uri(), 'compound-lands') ? 'compound' : (str_starts_with($route->uri(), 'quick-studies') ? 'quick' : 'buildings');
            $known = ['country' => 1, 'state' => 1] + $company['params'][$study];
            $numbers = array_intersect_key($known, array_flip($route->parameterNames()));
            $writes = [];
            $status = $this->actingAs(str_starts_with($route->uri(), 'companies') ? $super : $company['admin'])->get(route($route->getName(), $numbers))->getStatusCode();
            $opened++;
            if ($status >= 500 || $writes !== []) {
                $wrong[] = "{$route->uri()} -> $status " . ($writes[0] ?? '');
            }
        }
        $this->assertGreaterThan(50, $opened);
        $this->assertSame([], $wrong);
    }

    public function test_a_link_cannot_move_the_super_admin_to_another_company(): void
    {
        [$first, $other] = [$this->makeCompany(), $this->makeCompany()];
        $this->actingAs($this->makeUser('super_admin'))->withSession(['active_company_id' => $first->id]);
        $this->get("/companies/{$other->id}/open");        // the address of a picture in an email or on another website is enough
        $this->assertSame($first->id, session('active_company_id'));
        $this->post("/companies/{$other->id}/open")->assertRedirect(route('home'));
        $this->assertSame($other->id, session('active_company_id'));
    }
}
