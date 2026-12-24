<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route as Router;
use Tests\Support\BuildsFullCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  What the server really gives every page, kept in tests/Fixtures/pages for the JavaScript guards (tests/js/guards).
//  The pages are read from the router: a new page is picked up by itself, and this test fails until its file is made.
//
//  The values may differ between runs (record numbers, dates). The names of the fields may not: a field added, renamed
//  or removed on the server fails here, and the guards then open the page with the new one.
//  To write the files again:  UPDATE_FIXTURES=1 php vendor/bin/phpunit -c phpunit.local.xml --filter PagesForTheScreensTest
// ══════════════════════════════════════════════════════════════════
class PagesForTheScreensTest extends TestCase
{
    use BuildsFullCompany, RefreshDatabase;

    private const FOLDER = __DIR__ . '/../Fixtures/pages';

    /** Addresses that are not a page: files, lists for a drop-down, links that only redirect. */
    private const NOT_PAGES = ['countries.states', 'states.cities', 'storage.local', 'sanctum.csrf-cookie', 'verification.verify', 'statistica.template',
        'projects.sales-plan.excel', 'projects.rent-plan.excel', 'projects.reports.excel', 'projects.properties'];

    private const GUEST = ['login', 'password.request', 'password.reset', 'verification.notice'];

    public function test_the_saved_pages_are_what_the_server_gives(): void
    {
        $this->travelTo('2026-03-15 10:00:00');
        $c = $this->fullCompany('Palm');
        $super = $this->makeUser('super_admin');
        $pages = [];
        foreach (Router::getRoutes() as $route) {
            $name = $route->getName();
            if (! in_array('GET', $route->methods(), true) || $name === null || in_array($name, self::NOT_PAGES, true)) {
                continue;
            }
            $guest = in_array($name, self::GUEST, true);
            $kinds = match (true) {
                str_contains($route->uri(), 'compound-lands') => ['compound'],
                str_starts_with($route->uri(), 'quick-studies') => ['quick'],
                str_contains($route->uri(), 'projects/{project}') && ! preg_match('/buildings|priceCard/', $route->uri()) => ['buildings', 'compound'],
                default => ['buildings'],
            };
            foreach ($kinds as $kind) {
                $numbers = array_intersect_key($c['params'][$kind] + ['token' => 'abc'], array_flip($route->parameterNames())) + ($name === 'password.reset' ? ['email' => 'someone@example.test'] : []);
                if ($name === 'projects.price-cards.create') {
                    $numbers += ['unit_name' => 'Rented flat', 'project_type' => 'residential', 'saleable_area_sqm' => 100, 'selling_structure' => 'per_floor', 'floor_type_id' => $c['lists']['floor']];
                }
                $guest ? auth()->logout() : $this->actingAs(str_starts_with($route->uri(), 'companies') ? $super : $c['admin']);
                $session = $name === 'verification.notice' ? ['pending_verification_email' => 'someone@example.test'] : [];
                $open = function (string $language) use ($name, $kind, $numbers, $session, $c, $super) {
                    foreach ([$c['admin'], $super] as $person) {
                        $person->language = $language;      // each person reads the texts of the server in their own language
                    }
                    $answer = $this->withSession($session + ['locale' => $language])->get(route($name, $numbers));
                    $this->assertSame(200, $answer->getStatusCode(), "$name ($kind) did not open: add it to NOT_PAGES, or give it what it needs. " . $answer->headers->get('Location'));

                    return array_intersect_key(json_decode(json_encode($answer->viewData('page')), true), ['component' => 1, 'url' => 1, 'props' => 1]);
                };
                $file = $name . (count($kinds) > 1 ? "-$kind" : '');
                $pages[$file] = $open('en');
                $arabic = $open('ar');
                $own = fn (array $page) => array_diff_key($page['props'], array_flip(['auth', 'locale', 'csrf_token', 'translations', 'flash', 'subscription']));
                if ($own($arabic) !== $own($pages[$file])) {
                    $pages["$file.ar"] = $arabic;       // the server wrote some of its texts in Arabic
                }
                $this->flushSession();
            }
        }

        $this->assertGreaterThan(70, count($pages));
        if (getenv('UPDATE_FIXTURES')) {
            array_map('unlink', glob(self::FOLDER . '/*.json'));
            @mkdir(self::FOLDER, 0775, true);
            foreach ($pages as $file => $page) {
                file_put_contents(self::FOLDER . "/$file.json", json_encode($page, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION) . "\n");
            }
        }

        // the addresses, as the browser gets them (@routes)
        $ziggy = json_encode(['url' => 'http://localhost', 'port' => null] + (new \Tighten\Ziggy\Ziggy)->toArray(), JSON_UNESCAPED_SLASHES);
        if (getenv('UPDATE_FIXTURES')) {
            file_put_contents(self::FOLDER . '/../routes.json', $ziggy . "\n");
        }
        $this->assertSame(json_decode(file_get_contents(self::FOLDER . '/../routes.json'), true)['routes'], json_decode($ziggy, true)['routes'], 'an address was added or changed: write the files again');

        $saved = array_map(fn ($f) => basename($f, '.json'), glob(self::FOLDER . '/*.json'));
        $this->assertEqualsCanonicalizing(array_keys($pages), $saved, 'a page was added or removed: write the files again (see the top of this file)');
        $changed = [];
        foreach ($pages as $file => $page) {
            $old = json_decode(file_get_contents(self::FOLDER . "/$file.json"), true);
            if ($old['component'] !== $page['component'] || $this->fields($old['props']) !== $this->fields($page['props'])) {
                $changed[$file] = array_slice([...array_diff($this->fields($page['props']), $this->fields($old['props'])), ...array_diff($this->fields($old['props']), $this->fields($page['props']))], 0, 5);
            }
        }
        $this->assertSame([], $changed, 'the server gives these pages other fields than the saved ones: write the files again');
    }

    /** @return list<string> the names of all the fields, once each; items of a list and record numbers count as one */
    private function fields(mixed $value, string $at = ''): array
    {
        $out = [];
        foreach (is_array($value) ? $value : [] as $key => $inner) {
            $here = $at . '.' . preg_replace('/\d+/', '#', (string) $key);
            $out[$here] = $here;
            $out += array_combine($deep = $this->fields($inner, $here), $deep);
        }
        ksort($out);

        return array_values($out);
    }
}
