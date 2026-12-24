<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  What the browser is told with every page, and the settings the app starts with when a server's .env leaves them out.
//  The .env of the server itself is not here: see the list in README.md of this folder.
// ══════════════════════════════════════════════════════════════════
class HeadersAndConfigTest extends TestCase
{
    use MakesAccounts, RefreshDatabase;

    /** The value a config file falls back to when the server says nothing. */
    private function fallback(string $file, string $variable): mixed
    {
        [$env, $server, $process] = [$_ENV[$variable] ?? null, $_SERVER[$variable] ?? null, getenv($variable)];
        unset($_ENV[$variable], $_SERVER[$variable]);
        putenv($variable);
        try {
            return require config_path("$file.php");
        } finally {
            $env === null ?: $_ENV[$variable] = $env;
            $server === null ?: $_SERVER[$variable] = $server;
            $process === false ?: putenv("$variable=$process");
        }
    }

    public function test_the_safe_settings_are_the_ones_without_a_server_file(): void
    {
        $this->assertFalse($this->fallback('app', 'APP_DEBUG')['debug']);
        $this->assertTrue($this->fallback('session', 'SESSION_HTTP_ONLY')['http_only']);
        $this->assertContains($this->fallback('session', 'SESSION_SAME_SITE')['same_site'], ['lax', 'strict']);
        $this->assertLessThanOrEqual(480, $this->fallback('session', 'SESSION_LIFETIME')['lifetime']);
        $this->assertLessThanOrEqual(60, config('auth.passwords.users.expire'));
    }

    public function test_no_page_is_kept_in_the_browser(): void
    {
        $this->actingAs($this->makeUser('company_admin'));
        foreach (['/projects', '/settings/floor-types', '/loan-engine'] as $url) {
            $this->assertStringContainsString('no-store', (string) $this->get($url)->headers->get('Cache-Control'), $url);
        }
    }

    public function test_an_error_on_the_server_tells_nothing_about_the_code(): void
    {
        config(['app.debug' => false]);
        $this->actingAs($this->makeUser('company_admin'));
        \Illuminate\Support\Facades\Route::get('/security-test-crash', fn () => throw new \RuntimeException('secret detail'))->middleware('web');
        foreach ([$this->get('/security-test-crash'), $this->getJson('/security-test-crash')] as $response) {
            $response->assertStatus(500);
            $this->assertStringNotContainsString('secret detail', $response->getContent());
            $this->assertStringNotContainsString(base_path(), $response->getContent());
        }
    }

    public function test_every_answer_carries_the_protection_headers(): void
    {
        $guest = [$this->get('/login'), $this->get('/no-such-page'), $this->get('/up')];
        $this->actingAs($this->makeUser('company_admin'));
        foreach ([...$guest, $this->get('/projects'), $this->get('/statistica/template'), $this->getJson('/projects/999999')] as $response) {
            $this->assertSame('SAMEORIGIN', $response->headers->get('X-Frame-Options'));      // no other website can show REVERO inside its own page
            $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
            $this->assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'));
        }
    }

    public function test_the_page_asks_no_other_website_for_its_styles_or_fonts(): void
    {
        // a network that blocks that website would leave the sign-in page empty
        $own = preg_quote(url('/'), '~');
        $this->assertDoesNotMatchRegularExpression('~<(link|script)[^>]+(href|src)="(?!' . $own . ')(https?:)?//~', $this->get('/login')->getContent());
        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertDoesNotMatchRegularExpression('~(@import|url\()\s*(url\()?[\'"]?(https?:)?//~', $css);
        $this->assertStringContainsString('@fontsource/inter', $css);
        $this->assertStringContainsString('@fontsource/cairo', $css);
    }
}
