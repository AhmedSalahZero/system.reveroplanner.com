<?php

namespace Tests\Feature\Upkeep;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsFullCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  A copy has every line of the study, and deleting removes every line. The WHOLE database is counted, so a table that
//  is added later and forgotten in the copy or in the delete is caught here without anybody naming it.
// ══════════════════════════════════════════════════════════════════
class NothingLeftBehindTest extends TestCase
{
    use BuildsFullCompany, RefreshDatabase;

    /** @return array<string, int> rows per table */
    private function everything(): array
    {
        $out = [];
        foreach (Schema::getTableListing(Schema::getCurrentSchemaName(), false) as $table) {
            $out[$table] = DB::table($table)->count();
        }

        return $out;
    }

    /** @return array<string, int> the tables that changed since $before, and by how many rows */
    private function newRows(array $before): array
    {
        $changed = [];
        foreach ($this->everything() as $table => $now) {
            if ($now !== $before[$table]) {
                $changed[$table] = $now - $before[$table];
            }
        }

        return $changed;
    }

    public function test_a_copy_has_every_line_and_its_deletion_takes_them_all(): void
    {
        $full = $this->fullCompany('Palm');
        foreach (['buildings', 'compound'] as $kind) {
            $study = $full['params'][$kind]['project'];
            $start = $this->everything();

            $this->submit('post', 'projects.duplicate', [$study], []);
            $copy = (int) DB::table('projects')->max('id');
            $copied = $this->newRows($start);
            $this->assertSame(1, $copied['projects']);
            $this->assertGreaterThan(9, count($copied), $kind);

            $this->submit('delete', 'projects.destroy', [$copy], []);
            $this->assertSame($start, $this->everything(), "$kind: what a deleted copy leaves behind");

            // the study itself holds exactly as many lines as its copy did
            $this->submit('delete', 'projects.destroy', [$study], []);
            $this->assertSame($copied, array_map(fn ($n) => -$n, $this->newRows($start)), "$kind: lines the copy does not have");
        }
    }

    public function test_a_deleted_company_leaves_the_database_as_it_was(): void
    {
        $this->fullCompany('Kept');
        $super = $this->makeUser('super_admin');
        $before = $this->everything();
        $full = $this->fullCompany('Gone');
        $this->assertGreaterThan(20, count($this->newRows($before)));

        $this->actingAs($super);
        $this->submit('delete', 'companies.destroy', [$full['company']], ['confirm_name' => DB::table('companies')->where('id', $full['company'])->value('name')]);

        $this->assertSame($before, $this->everything());
    }
}
