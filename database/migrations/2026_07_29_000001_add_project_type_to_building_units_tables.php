<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Price Cards need to match units by Unit Name + Saleable Area +
//  Floor Type + "Type" (residential/commercial/administrative/
//  medical) — and that Type already exists on
//  project_building_floors.project_type / compound_building_floors.
//  project_type for 'per_floor' units.
//
//  But 'whole_building' units (villas — see the Selling Structure
//  migration) attach directly to the building, not a floor, so they
//  have no Type to match on. Per the "explicit toggle, never
//  inferred" rule, this adds a real, nullable project_type column to
//  project_building_units and compound_building_units — only ever
//  set when the parent row is a whole-building unit (i.e.
//  project_building_id / compound_building_id is set instead of the
//  floor id). 'per_floor' unit rows leave it null and keep reading
//  the type from their floor, exactly as before.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_building_units', function (Blueprint $table) {
            $table->string('project_type')->nullable()->after('project_building_id');
        });

        Schema::table('compound_building_units', function (Blueprint $table) {
            $table->string('project_type')->nullable()->after('compound_building_id');
        });
    }

    public function down(): void
    {
        Schema::table('project_building_units', function (Blueprint $table) {
            $table->dropColumn('project_type');
        });

        Schema::table('compound_building_units', function (Blueprint $table) {
            $table->dropColumn('project_type');
        });
    }
};
