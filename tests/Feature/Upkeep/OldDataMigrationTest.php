<?php

namespace Tests\Feature\Upkeep;

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  A server that was installed in July and is updated today: the database is built one update at a time, data is
//  typed the way each old version kept it, and at the end nothing may be lost and the pages must open.
//
//  Compound "Old compound": phases A and B.
//    fees 100,000 (A) and 40,000 (B)                       -> two setup expenses, each 100% on its phase
//    roads 1,000 m² × 250 on A, a shared gate 600,000 split 70/30 -> two service plans in Construction
//  Building "Old tower": fees 90,000 on the land           -> one setup expense
//    its floor is residential, its unit has no use         -> the unit is residential
//  Two rent plans without a name, one study that was "deleted" but only hidden.
// ══════════════════════════════════════════════════════════════════
class OldDataMigrationTest extends TestCase
{
    use MakesAccounts, MakesTenantData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->beforeApplicationDestroyed(fn () => RefreshDatabaseState::$migrated = false);     // the next test builds its own database
    }

    /** Runs the updates that come before $file (all of them without it), in the order of a real update. */
    private function updateUpTo(?string $file = null): void
    {
        $paths = [];
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if ($file !== null && strcmp(basename($path), $file) >= 0) {
                break;
            }
            $paths[] = $path;
        }
        $this->assertNotEmpty($paths);
        $this->assertSame(0, Artisan::call('migrate', ['--path' => $paths, '--realpath' => true, '--force' => true]), Artisan::output());
    }

    public function test_an_old_database_is_updated_without_losing_anything(): void
    {
        Schema::dropAllTables();

        // ── the version of early August: expenses are kept with the land ──
        $this->updateUpTo('2026_08_05');
        $company = $this->insertRow('companies', ['name' => 'Old Company', 'status' => 'active']);
        $study = fn (string $name, string $setup) => $this->insertRow('projects', ['company_id' => $company, 'name' => $name, 'setup_type' => $setup, 'project_types' => '["residential"]',
            'start_month' => '2026-01-01', 'duration_months' => 48, 'currency' => 'EGP']);
        $fee = fn (float $amount) => ['name' => 'Fees', 'month_offset' => 2, 'amount' => $amount, 'payment_mode' => 'cash', 'cash_month_offset' => 2];

        $compound = $study('Old compound', 'compound');
        [$a, $b] = [$this->insertRow('compound_lands', ['project_id' => $compound, 'name' => 'A', 'land_area_sqm' => 3000]), $this->insertRow('compound_lands', ['project_id' => $compound, 'name' => 'B', 'land_area_sqm' => 1000])];
        $this->insertRow('compound_land_expenses', ['compound_land_id' => $a] + $fee(100000));
        $this->insertRow('compound_land_expenses', ['compound_land_id' => $b] + $fee(40000));

        $tower = $study('Old tower', 'single_building');
        $this->insertRow('project_land_expenses', ['project_land_id' => $this->insertRow('project_lands', ['project_id' => $tower, 'land_area_sqm' => 900])] + $fee(90000));
        $building = $this->insertRow('project_buildings', ['project_id' => $tower, 'name' => 'Tower', 'plot_area_sqm' => 500, 'count' => 1, 'permitted_construction_percent' => 60, 'selling_structure' => 'per_floor']);
        $floor = $this->insertRow('project_building_floors', ['project_building_id' => $building, 'count' => 3, 'project_type' => 'residential', 'construction_percent' => 100]);
        $unit = $this->insertRow('project_building_units', ['project_building_floor_id' => $floor, 'name' => 'Flat', 'count' => 2, 'saleable_area_sqm' => 120, 'project_type' => null]);
        $bank = $this->insertRow('property_banks', ['company_id' => $company, 'name' => 'Design', 'categories' => '["residential"]']);
        $bankFloors = [];
        foreach (['ground_floor', 'repeating_floor'] as $kind) {
            $bankFloors[$kind] = $this->insertRow('property_bank_floors', ['property_bank_id' => $bank, 'floor_type' => $kind, 'count' => 1, 'categories' => '["residential"]']);
        }

        // roads and gates, on their own tab
        $this->insertRow('project_service_items', ['project_id' => $compound, 'compound_land_id' => $a, 'name' => 'Roads', 'cost_method' => 'per_sqm', 'amount' => 250, 'quantity_sqm' => 1000]);
        $this->insertRow('project_shared_service_items', ['project_id' => $compound, 'name' => 'Gate', 'cost_method' => 'lump_sum', 'amount' => 600000, 'phase_shares' => json_encode([$a => 70, $b => 30])]);

        // ── the version of the end of December: one rent plan per phase, without a name; a deleted study is only hidden ──
        $this->updateUpTo('2027_01_02');
        $this->insertRow('rent_plans', ['project_id' => $compound, 'compound_land_id' => $a, 'unit_rows' => '[]']);
        $this->insertRow('rent_plans', ['project_id' => $compound, 'compound_land_id' => $b, 'unit_rows' => '[]']);
        $hidden = $study('Hidden', 'single_building');
        $this->insertRow('sales_plans', ['project_id' => $hidden, 'unit_rows' => '[]']);
        DB::table('projects')->where('id', $hidden)->update(['deleted_at' => now()]);

        // ── today ──
        $this->updateUpTo();

        // the expenses: every pound, in its month, on its phase
        $fees = DB::table('project_setup_expenses')->orderBy('id')->get();
        $this->assertSame([[$tower, 90000.0, 2], [$compound, 100000.0, 2], [$compound, 40000.0, 2]],
            $fees->map(fn ($f) => [(int) $f->project_id, (float) $f->amount, (int) $f->cash_month_offset])->all());
        $shares = $fees->map(fn ($f) => json_decode((string) $f->phase_shares, true))->all();
        $this->assertNull($shares[0]);
        $this->assertEquals([$a => 100, $b => 0], $shares[1]);
        $this->assertEquals([$a => 0, $b => 100], $shares[2]);

        // the services: 250,000 for the roads and 600,000 for the gate
        $services = DB::table('construction_plans')->where('project_id', $compound)->orderBy('sort')->get();
        $this->assertSame(['Roads', 'Gate'], $services->pluck('activity_name')->all());
        $this->assertSame([250000.0, 600000.0], $services->map(fn ($s) => (float) $s->rate * (float) ($s->quantity_sqm ?? 1))->all());
        $this->assertSame([$a, null], $services->pluck('compound_land_id')->all());
        $this->assertEquals([$a => 70, $b => 30], json_decode((string) $services[1]->manual_split, true));

        // the property: the use of the floor goes down to its units, the bank uses the company's floor types
        $this->assertSame('residential', DB::table('project_building_units')->where('id', $unit)->value('project_type'));
        $this->assertSame(['["residential"]', '["residential"]'], [DB::table('project_buildings')->where('id', $building)->value('categories'), DB::table('project_building_floors')->where('id', $floor)->value('categories')]);
        foreach (['ground_floor' => 'Ground Floor', 'repeating_floor' => 'Repeating Floor'] as $kind => $name) {
            $type = DB::table('floor_types')->where('id', DB::table('property_bank_floors')->where('id', $bankFloors[$kind])->value('floor_type_id'))->first();
            $this->assertSame([$name, $company], [$type->name, (int) $type->company_id]);
        }

        $this->assertSame(['Rent plan 1', 'Rent plan 2'], DB::table('rent_plans')->orderBy('id')->pluck('name')->all());
        $this->assertSame(['Old compound', 'Old tower'], DB::table('projects')->orderBy('id')->pluck('name')->all());
        $this->assertSame(0, DB::table('sales_plans')->where('project_id', $hidden)->count());
        foreach (['project_land_expenses', 'compound_land_expenses', 'project_service_items', 'project_shared_service_items'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "$table still holds what was typed, so it stays");
        }

        // and the old studies open in today's pages
        $this->actingAs($this->makeUser('company_admin', \App\Models\Company::findOrFail($company)));
        foreach ([$compound, $tower] as $id) {
            foreach (['setup-expenses', 'construction', 'properties', 'dashboard', 'results-statement', 'balance-sheet', 'cash-flow', 'valuation', 'reports'] as $page) {
                $this->followingRedirects()->get("/projects/$id/$page")->assertOk();
            }
        }
        $this->actingAs(auth()->user())->delete("/projects/$compound")->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('project_service_items')->count() + DB::table('project_shared_service_items')->count() + DB::table('compound_lands')->count());
    }

    /** The update of 19 December once filled the company's lists with today's code, which also writes to a list made on 25 December. */
    public function test_a_database_older_than_19_december_with_a_company_in_it_is_updated(): void
    {
        Schema::dropAllTables();
        $this->updateUpTo('2026_12_19');
        $this->insertRow('companies', ['name' => 'Old Company', 'status' => 'active']);
        $this->updateUpTo();
        $this->assertSame(count(glob(database_path('migrations/*.php'))), DB::table('migrations')->count());
        // and the company has every ready-made list once
        foreach (['construction_activities' => \App\Support\CompanyDefaults::ACTIVITIES, 'governmental_expense_types' => \App\Support\CompanyDefaults::GOVERNMENTAL,
            'service_types' => \App\Support\CompanyDefaults::SERVICE_TYPES, 'floor_types' => \App\Support\CompanyDefaults::FLOOR_TYPES] as $table => $names) {
            $this->assertEqualsCanonicalizing($names, DB::table($table)->pluck('name')->all(), $table);
        }
    }

    /** A server where that update stopped half way: its tables are there with a part of the lists, and it is not marked as done. */
    public function test_an_update_that_stopped_half_way_is_finished(): void
    {
        Schema::dropAllTables();
        $this->updateUpTo('2026_12_19');
        $company = $this->insertRow('companies', ['name' => 'Old Company', 'status' => 'active']);
        (require database_path('migrations/2026_12_19_000001_create_construction_activities_and_statistica.php'))->up();
        foreach (\App\Support\CompanyDefaults::ACTIVITIES as $i => $name) {
            $this->insertRow('construction_activities', ['company_id' => $company, 'name' => $name, 'sort_order' => $i]);
        }
        $this->updateUpTo();
        $this->assertSame(count(glob(database_path('migrations/*.php'))), DB::table('migrations')->count());
        foreach (['construction_activities' => \App\Support\CompanyDefaults::ACTIVITIES, 'service_types' => \App\Support\CompanyDefaults::SERVICE_TYPES] as $table => $names) {
            $this->assertEqualsCanonicalizing($names, DB::table($table)->pluck('name')->all(), $table);
        }
    }

    public function test_an_update_that_runs_twice_changes_nothing(): void
    {
        Artisan::call('migrate:fresh', ['--force' => true]);
        $tables = Schema::getTableListing(Schema::getCurrentSchemaName(), false);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertStringContainsString('Nothing to migrate', Artisan::output());
        $this->assertSame($tables, Schema::getTableListing(Schema::getCurrentSchemaName(), false));
        $this->assertSame(count(glob(database_path('migrations/*.php'))), DB::table('migrations')->count());
    }
}
