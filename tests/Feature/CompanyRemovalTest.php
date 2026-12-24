<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Project;
use App\Services\CompanyRemover;
use App\Support\StudyRemover;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

/** Only a Super Admin deactivates or deletes a company. Deleting removes everything of that company and nothing else. */
class CompanyRemovalTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    /** A company with users, a study that has phase-linked rows, and rows in every settings list. */
    private function filledCompany(): array
    {
        $c = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $c);
        $user = $this->makeUser('user', $c, ['created_by' => $admin->id]);
        $plan = $this->insertRow('installment_collection_plans', ['company_id' => $c->id, 'name' => 'Cash 100', 'signing_pct' => 100, 'signing_month' => 0, 'installment_rows' => '[]']);
        $this->actingAs($admin)->post('/quick-studies', ['name' => 'Study'])->assertRedirect();
        $p = Project::where('company_id', $c->id)->firstOrFail();
        $phase = $this->insertRow('compound_lands', ['project_id' => $p->id, 'name' => 'Phase 9', 'installment_plan_id' => $plan]);
        $this->insertRow('construction_plans', ['project_id' => $p->id, 'compound_land_id' => $phase]);
        $this->insertRow('soft_cost_plans', ['project_id' => $p->id, 'compound_land_id' => $phase]);

        foreach (CompanyRemover::LISTS as $table) {
            if (! DB::table($table)->where('company_id', $c->id)->exists()) {
                $this->insertRow($table, array_filter(['company_id' => $c->id, 'project_id' => Schema::hasColumn($table, 'project_id') ? $p->id : null, 'name' => 'x ' . $c->id]));
            }
        }

        return ['company' => $c, 'admin' => $admin, 'user' => $user, 'project' => $p];
    }

    /** @return array<string, int> */
    private function counts(Company $c): array
    {
        $out = ['users' => DB::table('users')->where('company_id', $c->id)->count(), 'projects' => DB::table('projects')->where('company_id', $c->id)->count()];
        foreach (CompanyRemover::LISTS as $table) {
            $out[$table] = DB::table($table)->where('company_id', $c->id)->count();
        }

        return $out;
    }

    public function test_every_table_that_belongs_to_a_company_is_covered(): void
    {
        $tables = collect(Schema::getTableListing(Schema::getCurrentSchemaName(), false))
            ->filter(fn ($t) => Schema::hasColumn($t, 'company_id'))->sort()->values()->all();

        $this->assertSame($tables, collect(CompanyRemover::LISTS)->merge(['projects', 'users'])->sort()->values()->all());
    }

    public function test_deleting_a_company_removes_all_of_it_and_nothing_else(): void
    {
        $super = $this->makeUser('super_admin');
        $gone = $this->filledCompany();
        $kept = $this->filledCompany();
        $before = $this->counts($kept['company']);
        $this->assertNotContains(0, $this->counts($gone['company']));

        $this->actingAs($super)->withSession(['active_company_id' => $gone['company']->id])
            ->delete("/companies/{$gone['company']->id}", ['confirm_name' => $gone['company']->name])
            ->assertRedirect('/companies')->assertSessionHas('success')->assertSessionMissing('active_company_id');

        $this->assertDatabaseMissing('companies', ['id' => $gone['company']->id]);
        $this->assertSame([0], array_values(array_unique($this->counts($gone['company']))));
        $this->assertDatabaseMissing('users', ['id' => $gone['user']->id]);
        foreach (StudyRemover::TABLES as $table) {
            $this->assertSame(0, DB::table($table)->where('project_id', $gone['project']->id)->count(), $table);
        }
        $this->assertSame($before, $this->counts($kept['company']));
        $this->assertDatabaseHas('users', ['id' => $super->id]);
    }

    public function test_the_name_must_be_typed_correctly(): void
    {
        $c = $this->makeCompany();
        $super = $this->makeUser('super_admin');

        $this->actingAs($super)->delete("/companies/{$c->id}")->assertSessionHasErrors('confirm_name');
        $this->actingAs($super)->delete("/companies/{$c->id}", ['confirm_name' => 'Wrong'])->assertSessionHasErrors('confirm_name');
        $this->assertDatabaseHas('companies', ['id' => $c->id]);
    }

    public function test_only_a_super_admin_can_delete_or_deactivate(): void
    {
        $a = $this->filledCompany();
        $c = $a['company'];

        foreach ([$a['admin'], $a['user']] as $person) {
            $this->actingAs($person)->delete("/companies/{$c->id}", ['confirm_name' => $c->name])->assertForbidden();
            $this->actingAs($person)->post("/companies/{$c->id}/status", ['status' => 'suspended'])->assertForbidden();
        }
        $this->assertDatabaseHas('companies', ['id' => $c->id, 'status' => 'active']);
    }

    public function test_deactivating_keeps_the_data_and_signs_the_users_out_until_activated_again(): void
    {
        $a = $this->filledCompany();
        $c = $a['company'];
        $super = $this->makeUser('super_admin');
        $before = $this->counts($c);

        $this->actingAs($super)->post("/companies/{$c->id}/status", ['status' => 'suspended'])->assertRedirect('/companies');
        $this->actingAs($a['admin'])->get('/quick-studies')->assertRedirect('/login');
        $this->assertSame($before, $this->counts($c));

        $this->actingAs($super)->post("/companies/{$c->id}/status", ['status' => 'active']);
        $this->actingAs($a['admin'])->get('/quick-studies')->assertOk();
    }
}
