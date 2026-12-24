<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  project_buildings — add `count`: a building row can now represent
//  several IDENTICAL buildings (e.g. "10 Villas", same plot area,
//  same Permitted %, same floor/unit layout) rather than requiring
//  10 separate rows. Plot Area, Construction Area (footprint), and
//  every floor/unit total downstream are "per building" as entered,
//  with a parallel "total" (× count) computed everywhere — never
//  stored, same derived-value rule as everything else on this page.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_buildings', function (Blueprint $table) {
            $table->unsignedInteger('count')->default(1)->after('plot_area_sqm');
        });
    }

    public function down(): void
    {
        Schema::table('project_buildings', function (Blueprint $table) {
            $table->dropColumn('count');
        });
    }
};
