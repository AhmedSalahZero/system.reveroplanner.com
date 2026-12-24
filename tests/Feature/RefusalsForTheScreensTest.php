<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsFullCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  Which boxes the server can refuse, form by form, kept in tests/Fixtures/refusals.json for tests/js/guards/refusals*.test.js:
//  a refusal whose message is on no screen looks like a Save button that does nothing.
//
//  Every form of a full company is sent again with one box changed at a time: empty, below zero, far too big, far too long.
//  To write the file again:  UPDATE_FIXTURES=1 php vendor/bin/phpunit -c phpunit.local.xml --filter RefusalsForTheScreensTest
// ══════════════════════════════════════════════════════════════════
class RefusalsForTheScreensTest extends TestCase
{
    use BuildsFullCompany, RefreshDatabase;

    private const FILE = __DIR__ . '/../Fixtures/refusals.json';

    public function test_the_saved_list_is_what_the_server_refuses(): void
    {
        $c = $this->fullCompany('Palm');
        $super = $this->makeUser('super_admin');
        $company = ['name' => 'Palm Developments', 'trade_name' => 'Palm', 'legal_structure' => 'Branch', 'established_year' => 2010, 'tax_type' => 'none', 'currency' => 'EGP', 'fiscal_year_start' => '01',
            'registration_number' => 'R1', 'tax_id' => 'T1', 'subscription_start_date' => '2026-02-01', 'subscription_duration_months' => 12, 'country' => 'Egypt', 'city' => 'Cairo', 'address' => 'Road 90',
            'phone' => '0100', 'email' => 'palm@example.test', 'website' => 'https://palm.test', 'notes' => 'None', 'status' => 'active'];
        $forms = [...$c['sent'], ['method' => 'post', 'route' => 'companies.store', 'params' => [], 'data' => $company], ['method' => 'put', 'route' => 'companies.update', 'params' => [$c['company']], 'data' => $company]];
        $found = [];
        $done = [];
        foreach (array_reverse($forms) as $form) {       // the last one of a kind is the edit of a saved record
            $address = strtoupper($form['method']) . ' ' . preg_replace('/\d+/', '#', route($form['route'], $form['params'], false));
            $shape = $address . md5(json_encode(array_keys(Arr::dot($form['data']))));
            if (isset($done[$shape]) || $form['data'] === []) {
                continue;
            }
            $done[$shape] = true;
            $this->actingAs(str_starts_with($form['route'], 'companies.') ? $super : $c['admin']);
            foreach (Arr::dot($form['data']) as $box => $value) {
                if (is_array($value) || is_bool($value) || preg_match('/\.[1-9]\d*(\.|$)/', (string) $box)) {
                    continue;       // the first row speaks for the others
                }
                foreach (is_string($value) && ! is_numeric($value) ? ['', str_repeat('x', 300)] : ['', -5, 9_999_999_999_999] as $bad) {
                    $data = $form['data'];
                    Arr::set($data, $box, $bad);
                    DB::beginTransaction();
                    // a number too big for the database crashes some forms: that is N24 in known-issues.php, not a refusal
                    $this->call(strtoupper($form['method']), route($form['route'], $form['params']), $data);
                    DB::rollBack();
                    foreach (array_keys(session('errors')?->getMessages() ?? []) as $key) {
                        $found[$address][preg_replace('/\.\d+(?=\.|$)/', '.0', $key)] ??= $box . ' = ' . mb_substr(json_encode($bad), 0, 20);
                    }
                    session()->forget('errors');
                }
            }
        }
        ksort($found);
        array_walk($found, fn (&$keys) => ksort($keys));

        if (getenv('UPDATE_FIXTURES')) {
            file_put_contents(self::FILE, json_encode($found, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
        }
        $this->assertGreaterThan(30, count($found));
        $this->assertSame(json_decode(file_get_contents(self::FILE), true), json_decode(json_encode($found), true), 'the server refuses other boxes than the saved ones: write the file again');
    }
}
