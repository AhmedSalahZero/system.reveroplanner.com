<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A phase can have several rent plans, each with its own name, units, rents and start. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rent_plans', function (Blueprint $table) {
            $table->string('name', 120)->nullable()->after('compound_land_id');
            $table->unsignedSmallInteger('sort')->default(0)->after('name');
        });

        // The new index comes first: MySQL does not let the only index behind a foreign key be removed.
        Schema::table('rent_plans', function (Blueprint $table) {
            $table->index(['project_id', 'compound_land_id'], 'rent_plans_project_phase_index');
        });
        Schema::table('rent_plans', function (Blueprint $table) {
            $table->dropUnique(['project_id', 'compound_land_id']);
        });

        // Name the plans that are already there: Rent plan 1, 2 … in each study.
        $count = [];
        foreach (DB::table('rent_plans')->orderBy('project_id')->orderBy('id')->get(['id', 'project_id']) as $row) {
            $n = $count[$row->project_id] = ($count[$row->project_id] ?? 0) + 1;
            DB::table('rent_plans')->where('id', $row->id)->update(['name' => "Rent plan $n"]);
        }
    }

    /** Only possible while no phase has two plans. */
    public function down(): void
    {
        Schema::table('rent_plans', function (Blueprint $table) {
            $table->unique(['project_id', 'compound_land_id']);
        });
        Schema::table('rent_plans', function (Blueprint $table) {
            $table->dropIndex('rent_plans_project_phase_index');
            $table->dropColumn(['name', 'sort']);
        });
    }
};
