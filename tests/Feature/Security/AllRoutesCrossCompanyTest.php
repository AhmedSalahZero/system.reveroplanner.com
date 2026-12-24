<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as Router;
use Tests\Support\BuildsFullCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  A person of company A puts the number of a record of company B in the address.
//
//  The addresses are read from the router, so a new one is attacked by itself. An address with a kind of record
//  this test does not know fails, until the record is added to BuildsFullCompany.
//
//  Each address is tried with every verb it takes, with a form that is valid for its owner:
//    all the numbers of B; A's own study with a record of B inside it; A's own record under another study of A.
//  The answer must be "not found" or "forbidden", and nothing may be written on the way.
//  The owner then sends the same thing and must get through: otherwise the refusal would prove nothing.
// ══════════════════════════════════════════════════════════════════
class AllRoutesCrossCompanyTest extends TestCase
{
    use BuildsFullCompany, RefreshDatabase;

    /** Addresses whose number is not a record of a company. */
    private const NOT_COMPANY_DATA = ['countries.states', 'states.cities', 'storage.local', 'storage.local.upload', 'password.reset', 'verification.verify'];

    private const TYPES = ['floor-types' => 'floor_types', 'property-types' => 'property_types', 'service-types' => 'service_types', 'governmental-expense-types' => 'governmental_expense_types'];

    /** @return list<Route> */
    private function routes(): array
    {
        return array_values(array_filter(iterator_to_array(Router::getRoutes()),
            fn (Route $r) => $r->parameterNames() !== [] && ! in_array($r->getName(), self::NOT_COMPANY_DATA, true)));
    }

    private function study(Route $route): string
    {
        return match (true) {
            str_contains($route->uri(), 'compound-lands') => 'compound',
            str_starts_with($route->uri(), 'quick-studies') => 'quick',
            default => 'buildings',
        };
    }

    /** The record numbers of a company for one address. */
    private function numbers(Route $route, array $company): array
    {
        $known = $company['params'][$this->study($route)];
        $out = [];
        foreach ($route->parameterNames() as $name) {
            $out[$name] = $name === 'type' ? $company['lists'][self::TYPES[explode('/', $route->uri())[1]] ?? ''] ?? null : $known[$name] ?? null;
            $this->assertNotNull($out[$name], "{$route->uri()}: add {{$name}} to BuildsFullCompany, so that this address is attacked too");
        }

        return $out;
    }

    /** A form the owner of the record could send to this address. */
    private function form(Route $route, array $company): array
    {
        foreach (array_reverse($company['sent']) as $sent) {
            if ($sent['route'] === $route->getName()) {
                return $sent['data'];
            }
        }

        return ['name' => 'Taken', 'email' => 'taken@example.test', 'role' => 'user', 'is_active' => true, 'price_percent' => 1, 'cost_percent' => 1, 'plans' => [],
            'entry_date' => '2026-03-01', 'value' => 1, 'ids' => [$company['params']['buildings']['entry']], 'category' => 'commodities', 'frequency' => 'monthly'];
    }

    /** Send it, undo it, and say what came back and what was written. */
    private function fire(User $who, string $verb, Route $route, array $numbers, array $form, array $session = []): array
    {
        DB::beginTransaction();
        if (preg_match('/compound-lands-(whole|split)/', $route->uri())) {
            DB::table('projects')->where('setup_type', 'compound')->update(['land_mode' => 'whole']);       // these two answer only then
        }
        $this->writes = [];
        $response = $this->actingAs($who)->withSession($session)->call($verb, route($route->getName(), $numbers), $verb === 'GET' ? [] : $form);
        DB::rollBack();
        $this->flushSession();

        return [$response->getStatusCode(), $this->writes];
    }

    private array $writes = [];

    private function watchWrites(): void
    {
        DB::listen(function ($query) {
            if (preg_match('/^\s*(insert|update|delete|replace)\b/i', $query->sql)) {
                $this->writes[] = $query->sql;
            }
        });
    }

    private function verbs(Route $route): array
    {
        return array_values(array_diff($route->methods(), ['HEAD', 'OPTIONS']));
    }

    public function test_no_address_opens_the_records_of_another_company(): void
    {
        [$a, $b] = [$this->fullCompany('AAA'), $this->fullCompany('BBB')];
        $this->watchWrites();
        $people = [
            'admin of A' => [$a['admin'], []],
            'user of A' => [$this->makeUser('user', $a['admin']->company), []],
            'super admin working in A' => [$this->makeUser('super_admin'), ['active_company_id' => $a['company']]],
        ];

        $through = [];
        $tried = 0;
        foreach ($this->routes() as $route) {
            [$own, $theirs] = [$this->numbers($route, $a), $this->numbers($route, $b)];
            $attacks = ['the records of B' => $theirs];
            if (count(array_diff(array_keys($own), ['report'])) > 1) {
                $attacks['a record of B inside a study of A'] = [array_key_first($own) => reset($own)] + $theirs;
                $other = $a['params'][$this->study($route) === 'buildings' ? 'compound' : 'buildings']['project'];
                if (isset($own['project'])) {
                    $attacks['a record of A under another study of A'] = ['project' => $other] + $own;
                }
            }
            foreach ($people as $who => [$person, $session]) {
                if (str_starts_with($route->uri(), 'companies') && $who === 'super admin working in A') {
                    continue;       // the companies pages are the super admin's own
                }
                foreach ($this->verbs($route) as $verb) {
                    foreach ($attacks as $what => $numbers) {
                        $tried++;
                        [$status, $writes] = $this->fire($person, $verb, $route, $numbers, $this->form($route, $b), $session);
                        if (! in_array($status, [403, 404], true) || $writes !== []) {
                            $through[] = "$who, $what: $verb {$route->uri()} -> $status" . ($writes ? ' and wrote: ' . $writes[0] : '');
                        }
                    }
                }
            }
        }

        $this->assertGreaterThan(400, $tried);
        $this->assertSame([], $through);
    }

    public function test_the_owner_gets_through_on_the_same_addresses(): void
    {
        $b = $this->fullCompany('BBB');
        $super = $this->makeUser('super_admin');
        $refused = [];
        foreach ($this->routes() as $route) {
            $companies = str_starts_with($route->uri(), 'companies');
            foreach ($this->verbs($route) as $verb) {
                [$status] = $this->fire($companies ? $super : $b['admin'], $verb, $route, $this->numbers($route, $b), $this->form($route, $b));
                if (! in_array($status, [200, 302, 422], true)) {
                    $refused[] = "$verb {$route->uri()} -> $status";
                }
            }
        }
        $this->assertSame([], $refused);
    }
}
