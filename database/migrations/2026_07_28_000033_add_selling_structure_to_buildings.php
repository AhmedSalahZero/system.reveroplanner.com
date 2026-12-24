<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

// ══════════════════════════════════════════════════════════════════
//  Selling Structure — the business problem: a Villa's Ground Floor
//  and First Floor are two rows in Building Composition (correctly,
//  for construction costing), but the company sells the whole villa
//  as ONE unit, not two half-units per floor. A tower's floors, in
//  contrast, genuinely ARE separate sales boundaries — different
//  apartments on different floors.
//
//  Fix: project_buildings gets `selling_structure` — 'per_floor'
//  (today's behavior, unchanged: each floor's Unit Description rows
//  are separately sellable) or 'whole_building' (floors stay for
//  construction/area breakdown only; ONE Unit Description attaches
//  to the BUILDING itself, not any floor — the building's existing
//  `count` already means "how many identical villas", so nothing
//  new is needed there).
//
//  Rather than a new table, project_building_units gets a second,
//  nullable parent column (project_building_id) alongside the
//  existing project_building_floor_id (also made nullable) — a unit
//  row belongs to EXACTLY ONE of the two, depending on its building's
//  selling_structure. Same fields either way (Name, Saleable Area,
//  Unique Count, Uniqueness %, Garden/Parking/Storage/Other) — the
//  parent is the only thing that changes.
//
//  project_building_floor_id is widened to nullable via a raw MODIFY
//  statement (not Blueprint::nullable()->change(), which needs
//  doctrine/dbal — not installed in this project) so existing rows
//  and their data are preserved, unlike the enum-widening migrations
//  earlier which had to drop+recreate.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_buildings', function (Blueprint $table) {
            $table->enum('selling_structure', ['per_floor', 'whole_building'])
                ->default('per_floor')->after('permitted_construction_percent');
        });

        Schema::table('project_building_units', function (Blueprint $table) {
            $table->foreignId('project_building_id')->nullable()
                ->after('project_building_floor_id')->constrained()->cascadeOnDelete();
        });

        DB::statement('ALTER TABLE project_building_units MODIFY project_building_floor_id BIGINT UNSIGNED NULL');
    }

    public function down(): void
    {
        DB::statement('DELETE FROM project_building_units WHERE project_building_floor_id IS NULL');
        DB::statement('ALTER TABLE project_building_units MODIFY project_building_floor_id BIGINT UNSIGNED NOT NULL');

        Schema::table('project_building_units', function (Blueprint $table) {
            $table->dropForeign(['project_building_id']);
            $table->dropColumn('project_building_id');
        });

        Schema::table('project_buildings', function (Blueprint $table) {
            $table->dropColumn('selling_structure');
        });
    }
};
