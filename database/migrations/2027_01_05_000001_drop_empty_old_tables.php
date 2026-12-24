<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Removes four tables the app no longer reads. Their entries were copied into the newer tables
//  (setup expenses, construction plans) by earlier updates. A table that still holds a row is LEFT
//  ALONE: nothing is ever deleted by this update.
// ══════════════════════════════════════════════════════════════════
return new class extends Migration
{
    private const OLD = ['project_land_expenses', 'compound_land_expenses', 'project_service_items', 'project_shared_service_items'];

    public function up(): void
    {
        foreach (self::OLD as $table) {
            if (Schema::hasTable($table) && ! DB::table($table)->exists()) {
                Schema::drop($table);
            }
        }
    }

    public function down(): void
    {
        // the tables are not recreated: nothing reads them
    }
};
