<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Building Types are gone from the app (Property Categories and the
//  Property Bank replaced them). This removes what was left: the
//  building_type_id column on both building tables, and the table itself.
// ══════════════════════════════════════════════════════════════════
return new class extends Migration
{
    public function up(): void
    {
        foreach (['project_buildings', 'compound_buildings'] as $table) {
            if (Schema::hasColumn($table, 'building_type_id')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropConstrainedForeignId('building_type_id');
                });
            }
        }

        Schema::dropIfExists('building_types');
    }

    public function down(): void
    {
        Schema::create('building_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        foreach (['project_buildings', 'compound_buildings'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->foreignId('building_type_id')->nullable()->constrained()->nullOnDelete();
            });
        }
    }
};
