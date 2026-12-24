<?php

// ══════════════════════════════════════════════════════════════════
//  GeoDataSeeder
//
//  Loads real countries/states/cities data (7 countries: Egypt,
//  Saudi Arabia, UAE, United States, Kuwait, Kenya, Jordan — plus
//  their states/regions and ~1,800 cities, bilingual name_en/
//  name_ar) from database/seeders/data/*.sql, sourced from the
//  company's own production database export. Runs the three raw
//  INSERT statements directly rather than re-modeling 1,800+ rows as
//  PHP arrays — the column order in each migration matches these
//  files exactly. Idempotent: truncates first so re-running (e.g.
//  after `migrate:fresh --seed`) never duplicates rows.
// ══════════════════════════════════════════════════════════════════

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class GeoDataSeeder extends Seeder
{
    public function run(): void
    {
        Schema::disableForeignKeyConstraints();

        DB::table('cities')->truncate();
        DB::table('states')->truncate();
        DB::table('countries')->truncate();

        $this->runSqlFile('countries.sql');
        $this->runSqlFile('states.sql');
        $this->runSqlFile('cities.sql');

        Schema::enableForeignKeyConstraints();
    }

    private function runSqlFile(string $filename): void
    {
        $path = __DIR__ . '/data/' . $filename;
        DB::unprepared(file_get_contents($path));
    }
}
