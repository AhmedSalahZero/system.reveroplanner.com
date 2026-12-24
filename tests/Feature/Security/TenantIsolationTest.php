<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  TenantIsolationTest — one company must never see or change another
//  company's data.
//
//  Company A and company B each get one record of every kind (study, land,
//  building, price card, plans, settings lists, users …). Then a company A
//  admin tries to open, change, delete and copy every one of B's records by
//  its ID, and B's names must never appear on any of A's pages.
// ══════════════════════════════════════════════════════════════════
class TenantIsolationTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private array $a;

    private array $b;

    private $adminA;

    protected function setUp(): void
    {
        parent::setUp();

        $companyA = $this->makeCompany(['name' => 'ZZA company']);
        $companyB = $this->makeCompany(['name' => 'ZZB company']);
        $this->adminA = $this->makeUser('company_admin', $companyA, ['name' => 'ZZA-admin']);
        $this->a = $this->seedTenant('ZZA', $companyA);
        $this->b = $this->seedTenant('ZZB', $companyB);
    }

    /**
     * label => [method, url, table touched, id key of the record in $b].
     * {key} = company B's record, {a:key} = company A's record.
     */
    public static function foreignRecordAttempts(): array
    {
        return [
            // ── studies ──
            'open a study to edit' => ['GET', '/projects/{project}/edit', 'projects', 'project'],
            'change a study' => ['PUT', '/projects/{project}', 'projects', 'project'],
            'delete a study' => ['DELETE', '/projects/{project}', 'projects', 'project'],
            'copy a study' => ['POST', '/projects/{project}/duplicate', 'projects', 'project'],
            'open the land page' => ['GET', '/projects/{project}/land', 'projects', 'project'],
            'save the land page' => ['PUT', '/projects/{project}/land', 'project_lands', 'project'],
            'open the land cost page' => ['GET', '/projects/{project}/land-cost', 'projects', 'project'],
            'save the land cost page' => ['PUT', '/projects/{project}/land-cost', 'project_land_unit_swaps', 'project'],
            'open the sales plan page' => ['GET', '/projects/{project}/sales-plan', 'sales_plans', 'project'],
            'save the sales plan page' => ['PUT', '/projects/{project}/sales-plan', 'sales_plans', 'project'],
            'preview the sales plan' => ['POST', '/projects/{project}/sales-plan/preview', 'sales_plans', 'project'],
            'open the rent plan page' => ['GET', '/projects/{project}/rent-plan', 'rent_plans', 'project'],
            'save the rent plan page' => ['PUT', '/projects/{project}/rent-plan', 'rent_plans', 'project'],
            'preview the rent plan' => ['POST', '/projects/{project}/rent-plan/preview', 'rent_plans', 'project'],
            // ── buildings ──
            'open the buildings list' => ['GET', '/projects/{project}/buildings', 'project_buildings', 'project'],
            'add a building' => ['POST', '/projects/{project}/buildings', 'project_buildings', 'project'],
            'open a building' => ['GET', '/projects/{project}/buildings/{building}/edit', 'project_buildings', 'building'],
            'change a building' => ['PUT', '/projects/{project}/buildings/{building}', 'project_buildings', 'building'],
            'delete a building' => ['DELETE', '/projects/{project}/buildings/{building}', 'project_buildings', 'building'],
            'use B building under A study (open)' => ['GET', '/projects/{a:project}/buildings/{building}/edit', 'project_buildings', 'building'],
            'use B building under A study (delete)' => ['DELETE', '/projects/{a:project}/buildings/{building}', 'project_buildings', 'building'],
            // ── compound ──
            'open compound lands' => ['GET', '/projects/{cproject}/compound-lands', 'compound_lands', 'cproject'],
            'add a compound land' => ['POST', '/projects/{cproject}/compound-lands', 'compound_lands', 'cproject'],
            'open a compound land' => ['GET', '/projects/{cproject}/compound-lands/{cland}/edit', 'compound_lands', 'cland'],
            'change a compound land' => ['PUT', '/projects/{cproject}/compound-lands/{cland}', 'compound_lands', 'cland'],
            'delete a compound land' => ['DELETE', '/projects/{cproject}/compound-lands/{cland}', 'compound_lands', 'cland'],
            'open compound buildings' => ['GET', '/projects/{cproject}/compound-lands/{cland}/buildings', 'compound_buildings', 'cland'],
            'add a compound building' => ['POST', '/projects/{cproject}/compound-lands/{cland}/buildings', 'compound_buildings', 'cland'],
            'open a compound building' => ['GET', '/projects/{cproject}/compound-lands/{cland}/buildings/{cbuilding}/edit', 'compound_buildings', 'cbuilding'],
            'change a compound building' => ['PUT', '/projects/{cproject}/compound-lands/{cland}/buildings/{cbuilding}', 'compound_buildings', 'cbuilding'],
            'delete a compound building' => ['DELETE', '/projects/{cproject}/compound-lands/{cland}/buildings/{cbuilding}', 'compound_buildings', 'cbuilding'],
            // ── price cards ──
            'open price cards' => ['GET', '/projects/{project}/price-cards', 'price_cards', 'project'],
            'open new price card' => ['GET', '/projects/{project}/price-cards/create', 'price_cards', 'project'],
            'add a price card' => ['POST', '/projects/{project}/price-cards', 'price_cards', 'project'],
            'open a price card' => ['GET', '/projects/{project}/price-cards/{pricecard}/edit', 'price_cards', 'pricecard'],
            'change a price card' => ['PUT', '/projects/{project}/price-cards/{pricecard}', 'price_cards', 'pricecard'],
            'delete a price card' => ['DELETE', '/projects/{project}/price-cards/{pricecard}', 'price_cards', 'pricecard'],
            // ── settings lists ──
            'open an installment plan' => ['GET', '/settings/installment-plans/{plan}/edit', 'installment_collection_plans', 'plan'],
            'change an installment plan' => ['PUT', '/settings/installment-plans/{plan}', 'installment_collection_plans', 'plan'],
            'delete an installment plan' => ['DELETE', '/settings/installment-plans/{plan}', 'installment_collection_plans', 'plan'],
            'change an expense item' => ['PUT', '/settings/expense-items/{expense}', 'expense_items', 'expense'],
            'delete an expense item' => ['DELETE', '/settings/expense-items/{expense}', 'expense_items', 'expense'],
            'change a governmental expense type' => ['PUT', '/settings/governmental-expense-types/{govtype}', 'governmental_expense_types', 'govtype'],
            'delete a governmental expense type' => ['DELETE', '/settings/governmental-expense-types/{govtype}', 'governmental_expense_types', 'govtype'],
            'change a floor type' => ['PUT', '/settings/floor-types/{floortype}', 'floor_types', 'floortype'],
            'delete a floor type' => ['DELETE', '/settings/floor-types/{floortype}', 'floor_types', 'floortype'],
            'change a property type' => ['PUT', '/settings/property-types/{propertytype}', 'property_types', 'propertytype'],
            'delete a property type' => ['DELETE', '/settings/property-types/{propertytype}', 'property_types', 'propertytype'],
            'open a property bank template' => ['GET', '/settings/property-bank/{propertybank}/edit', 'property_banks', 'propertybank'],
            'change a property bank template' => ['PUT', '/settings/property-bank/{propertybank}', 'property_banks', 'propertybank'],
            'delete a property bank template' => ['DELETE', '/settings/property-bank/{propertybank}', 'property_banks', 'propertybank'],
            'change a construction activity' => ['PUT', '/settings/construction-activities/{activity}', 'construction_activities', 'activity'],
            'delete a construction activity' => ['DELETE', '/settings/construction-activities/{activity}', 'construction_activities', 'activity'],
            'change a service type' => ['PUT', '/settings/service-types/{type}', 'service_types', 'type'],
            'delete a service type' => ['DELETE', '/settings/service-types/{type}', 'service_types', 'type'],
            // ── statistica ──
            'open a price series' => ['GET', '/statistica/{series}', 'statistica_series', 'series'],
            'change a price series' => ['PUT', '/statistica/{series}', 'statistica_series', 'series'],
            'delete a price series' => ['DELETE', '/statistica/{series}', 'statistica_series', 'series'],
            'add a value to a price series' => ['POST', '/statistica/{series}/entries', 'statistica_entries', 'series'],
            'change a price value' => ['PUT', '/statistica/{series}/entries/{entry}', 'statistica_entries', 'entry'],
            'delete a price value' => ['DELETE', '/statistica/{series}/entries/{entry}', 'statistica_entries', 'entry'],
            'bulk delete price values' => ['POST', '/statistica/{series}/entries/bulk-delete', 'statistica_entries', 'series'],
            'import values into a price series' => ['POST', '/statistica/{series}/import', 'statistica_entries', 'series'],
            // ── people ──
            'open a user to edit' => ['GET', '/company/users/{user}/edit', 'users', 'user'],
            'change a user' => ['PUT', '/company/users/{user}', 'users', 'user'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('foreignRecordAttempts')]
    public function test_company_a_cannot_reach_company_b_records(string $method, string $template, string $table, string $idKey): void
    {
        $url = $this->fill($template);
        $before = DB::table($table)->count();

        $payload = in_array($method, ['PUT', 'POST'], true)
            ? ['name' => 'HACKED', 'email' => 'hacked@example.test', 'role' => 'user', 'is_active' => 1]
            : [];

        $response = $this->actingAs($this->adminA)->call($method, $url, $payload);

        $this->assertContains(
            $response->getStatusCode(),
            [403, 404],
            "$method $url must be refused for another company, got {$response->getStatusCode()}"
        );

        // Nothing may have changed, whatever the status was.
        $this->assertSame($before, DB::table($table)->count(), "$method $url changed the number of rows in $table");
        if (Schema::hasColumn($table, 'name')) {
            $this->assertSame(0, DB::table($table)->where('name', 'HACKED')->count(), "$method $url wrote data into $table");
        }
    }

    /** B's names must never show on A's pages. */
    #[\PHPUnit\Framework\Attributes\DataProvider('listPages')]
    public function test_company_b_names_never_appear_on_company_a_pages(string $template): void
    {
        $response = $this->actingAs($this->adminA)->get($this->fill($template));

        $response->assertOk();
        // the names, not the three letters: a random page token can contain "ZZB" by chance
        $response->assertDontSee('ZZB-', false)->assertDontSee('ZZB company', false);
    }

    public static function listPages(): array
    {
        return array_map(fn ($u) => [$u], [
            '/',
            '/projects',
            '/settings/installment-plans',
            '/settings/expense-items',
            '/settings/governmental-expense-types',
            '/settings/floor-types',
            '/settings/property-bank',
            '/settings/property-types',
            '/settings/construction-activities',
            '/settings/service-types',
            '/statistica',
            '/statistica/compare',
            '/statistica/multivariate-forecast',
            '/company/users',
            '/projects/{a:project}/buildings',
            '/projects/{a:cproject}/compound-lands',
            '/projects/{a:project}/land-cost',
            '/projects/{a:cproject}/land-cost',
            '/projects/{a:project}/sales-plan',
            '/projects/{a:cproject}/sales-plan',
            '/projects/{a:project}/rent-plan',
            '/projects/{a:cproject}/rent-plan',
            '/installment-calculator',
            '/expense-planner',
            '/price-test',
            '/loan-engine',
        ]);
    }

    public function test_the_pages_really_do_show_company_a_own_records(): void
    {
        // Guards against the isolation tests above passing just because a page is empty.
        $this->actingAs($this->adminA)->get('/projects')->assertSee('ZZA-project');
        $this->actingAs($this->adminA)->get('/settings/installment-plans')->assertSee('ZZA-plan');
        $this->actingAs($this->adminA)->get('/settings/expense-items')->assertSee('ZZA-expense');
        $this->actingAs($this->adminA)->get('/company/users')->assertSee('ZZA-user');
    }

    public function test_a_super_admin_inside_one_company_sees_only_that_company(): void
    {
        $super = $this->makeUser('super_admin');

        $session = ['active_company_id' => $this->a['company']];

        $this->actingAs($super)->withSession($session)->get('/projects')
            ->assertOk()->assertSee('ZZA-project')->assertDontSee('ZZB-', false);

        // …and cannot reach company B's study by ID while company A is open.
        $this->actingAs($super)->withSession($session)
            ->get("/projects/{$this->b['project']}/edit")->assertNotFound();
    }

    private function fill(string $template): string
    {
        return preg_replace_callback('/\{(?:(a):)?(\w+)\}/', function ($m) {
            $set = $m[1] === 'a' ? $this->a : $this->b;

            return (string) $set[$m[2]];
        }, $template);
    }
}
