<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  project_buildings — Multi-Building/Complex support:
//
//  1. plot_area_sqm — each building now gets its own allocated plot
//     within the land (from a site plan), and its
//     permitted_construction_percent applies to THAT plot, not the
//     total land area. This replaces the earlier single-building
//     assumption where footprint borrowed the land's total area
//     directly — confirmed explicitly, since real multi-building
//     sites are planned this way.
//
//  2. building_type_id — Tower/Villa/Kiosk/Gas Station (the new
//     Building Types library), distinguishing buildings on a site
//     that can now hold more than one, especially for Complex.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_buildings', function (Blueprint $table) {
            $table->decimal('plot_area_sqm', 12, 2)->nullable()->after('name');
            $table->foreignId('building_type_id')->nullable()->after('plot_area_sqm')
                ->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('project_buildings', function (Blueprint $table) {
            $table->dropForeign(['building_type_id']);
            $table->dropColumn(['plot_area_sqm', 'building_type_id']);
        });
    }
};
