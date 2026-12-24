<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Support\StudyRemover;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

/** A deleted study is removed for good, with everything entered in it. Also: the currency and safety of a new quick study. */
class StudyDeletionTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private function account(array $company = []): array
    {
        $c = $this->makeCompany();
        if ($company) {
            $c->forceFill($company)->save();
        }
        $this->insertRow('installment_collection_plans', ['company_id' => $c->id, 'name' => 'Cash 100', 'signing_pct' => 100, 'signing_month' => 0, 'installment_rows' => json_encode([])]);

        return ['company' => $c, 'user' => $this->makeUser('company_admin', $c)];
    }

    private function quickStudy(array $a): Project
    {
        $this->actingAs($a['user'])->post('/quick-studies', ['name' => 'Gone'])->assertRedirect();

        return Project::where('company_id', $a['company']->id)->latest('id')->firstOrFail();
    }

    /** @return array<string, int> rows each table holds for the study */
    private function rowsOf(int $id): array
    {
        $out = [];
        foreach (['project_lands', 'project_buildings', 'price_cards', 'sales_plans', 'rent_plans', 'construction_plans', 'soft_cost_plans',
            'project_setup_expenses', 'project_funding', 'project_valuation', 'compound_lands'] as $t) {
            $out[$t] = DB::table($t)->where('project_id', $id)->count();
        }

        return $out;
    }

    public function test_a_deleted_full_study_leaves_nothing_behind(): void
    {
        $a = $this->account();
        $p = $this->quickStudy($a);                       // the quickest way to a study with data in most places
        $p->forceFill(['is_quick' => false])->save();
        $this->insertRow('rent_plans', ['project_id' => $p->id, 'compound_land_id' => null, 'unit_rows' => '[]']);
        // rows that point at both the study and one of its phases: MySQL is strict about the order they go in
        $phase = $this->insertRow('compound_lands', ['project_id' => $p->id, 'name' => 'Phase 9']);
        $this->insertRow('construction_plans', ['project_id' => $p->id, 'compound_land_id' => $phase]);
        $this->insertRow('soft_cost_plans', ['project_id' => $p->id, 'compound_land_id' => $phase]);
        $this->assertGreaterThan(5, array_sum($this->rowsOf($p->id)));
        $buildings = DB::table('project_buildings')->where('project_id', $p->id)->pluck('id');

        $this->actingAs($a['user'])->delete("/projects/{$p->id}")->assertRedirect('/projects')->assertSessionHas('success');

        $this->assertDatabaseMissing('projects', ['id' => $p->id]);
        $this->assertSame(0, array_sum($this->rowsOf($p->id)));
        $this->assertSame(0, DB::table('project_building_floors')->whereIn('project_building_id', $buildings)->count());
        $this->assertFalse(Schema::hasColumn('projects', 'deleted_at'));
    }

    public function test_every_table_that_holds_study_rows_is_emptied(): void
    {
        $tables = collect(Schema::getTableListing(Schema::getCurrentSchemaName(), false))
            ->filter(fn ($t) => Schema::hasColumn($t, 'project_id'))->sort()->values()->all();

        $this->assertSame($tables, collect(StudyRemover::TABLES)->sort()->values()->all());
    }

    public function test_the_update_removes_studies_deleted_before_it(): void
    {
        // changing the table layout ends the test's transaction, so the next test must start from a fresh database
        $this->beforeApplicationDestroyed(fn () => RefreshDatabaseState::$migrated = false);
        $a = $this->account();
        $old = $this->quickStudy($a);
        $phase = $this->insertRow('compound_lands', ['project_id' => $old->id, 'name' => 'Phase 9']);
        $this->insertRow('construction_plans', ['project_id' => $old->id, 'compound_land_id' => $phase]);
        $kept = $this->quickStudy($a);
        $copy = $this->quickStudy($a);
        $copy->forceFill(['parent_project_id' => $old->id])->save();

        $update = require database_path('migrations/2027_01_03_000001_delete_studies_for_good.php');
        $update->down();
        DB::table('projects')->where('id', $old->id)->update(['deleted_at' => now()]);
        $update->up();

        $this->assertDatabaseMissing('projects', ['id' => $old->id]);
        $this->assertSame(0, array_sum($this->rowsOf($old->id)));
        $this->assertDatabaseHas('projects', ['id' => $kept->id]);
        $this->assertDatabaseHas('projects', ['id' => $copy->id, 'parent_project_id' => null]);
        $this->assertFalse(Schema::hasColumn('projects', 'deleted_at'));
    }

    public function test_a_deleted_quick_study_takes_its_own_payment_plans_but_not_the_companys(): void
    {
        $a = $this->account();
        $p = $this->quickStudy($a);
        $this->insertRow('installment_collection_plans', ['company_id' => $a['company']->id, 'name' => "QS{$p->id} land", 'signing_pct' => 100, 'signing_month' => 0, 'installment_rows' => '[]']);

        $this->actingAs($a['user'])->delete("/quick-studies/{$p->id}")->assertRedirect('/quick-studies');

        $this->assertDatabaseMissing('projects', ['id' => $p->id]);
        $this->assertSame(0, array_sum($this->rowsOf($p->id)));
        $this->assertSame(['Cash 100'], DB::table('installment_collection_plans')->where('company_id', $a['company']->id)->pluck('name')->all());
    }

    public function test_another_company_cannot_delete_it(): void
    {
        $a = $this->account();
        $p = $this->quickStudy($a);
        $other = $this->account();

        $this->actingAs($other['user'])->delete("/quick-studies/{$p->id}")->assertNotFound();
        $this->actingAs($other['user'])->delete("/projects/{$p->id}")->assertNotFound();
        $this->assertDatabaseHas('projects', ['id' => $p->id]);
    }

    public function test_a_quick_study_starts_in_the_companys_currency_and_can_change_it(): void
    {
        $a = $this->account(['currency' => 'SAR']);
        $p = $this->quickStudy($a);
        $this->assertSame('SAR', $p->currency);
        $this->actingAs($a['user'])->get("/quick-studies/{$p->id}")->assertInertia(fn ($i) => $i->where('inputs.currency', 'SAR')->where('project.currency', 'SAR'));

        $inputs = $p->quick_inputs;
        $inputs['currency'] = 'USD';
        $this->actingAs($a['user'])->put("/quick-studies/{$p->id}", ['inputs' => $inputs])->assertSessionHasNoErrors();
        $this->assertSame('USD', $p->fresh()->currency);
    }

    public function test_without_a_company_currency_a_quick_study_is_in_egyptian_pounds(): void
    {
        $this->assertSame('EGP', $this->quickStudy($this->account(['currency' => null]))->currency);
    }

    public function test_a_quick_study_that_fails_while_being_made_is_not_left_half_saved(): void
    {
        $a = $this->account();
        Project::updating(function () {
            throw new \RuntimeException('stopped on the way');
        });
        $before = DB::table('projects')->count();

        $this->actingAs($a['user'])->post('/quick-studies', ['name' => 'Half'])->assertStatus(500);

        $this->assertSame($before, DB::table('projects')->count());
    }
}
