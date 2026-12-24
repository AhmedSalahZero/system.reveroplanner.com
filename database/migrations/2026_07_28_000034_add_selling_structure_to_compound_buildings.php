<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

// ══════════════════════════════════════════════════════════════════
//  Same Selling Structure fix as project_buildings/
//  project_building_units (see that migration's docblock for the
//  full reasoning), applied to the Compound Buildings tables.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('compound_buildings', function (Blueprint $table) {
            $table->enum('selling_structure', ['per_floor', 'whole_building'])
                ->default('per_floor')->after('permitted_construction_percent');
        });

        Schema::table('compound_building_units', function (Blueprint $table) {
            $table->foreignId('compound_building_id')->nullable()
                ->after('compound_building_floor_id')->constrained()->cascadeOnDelete();
        });

        DB::statement('ALTER TABLE compound_building_units MODIFY compound_building_floor_id BIGINT UNSIGNED NULL');
    }

    public function down(): void
    {
        DB::statement('DELETE FROM compound_building_units WHERE compound_building_floor_id IS NULL');
        DB::statement('ALTER TABLE compound_building_units MODIFY compound_building_floor_id BIGINT UNSIGNED NOT NULL');

        Schema::table('compound_building_units', function (Blueprint $table) {
            $table->dropForeign(['compound_building_id']);
            $table->dropColumn('compound_building_id');
        });

        Schema::table('compound_buildings', function (Blueprint $table) {
            $table->dropColumn('selling_structure');
        });
    }
};
