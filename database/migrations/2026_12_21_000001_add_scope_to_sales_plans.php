<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Sales Plans — several per selling phase.
//
//  A phase can have as many sales plans as it needs (residential towers
//  start after 3 months, the commercial part after 12 …). Each plan has a
//  name, an order, and a SCOPE: which categories (residential, commercial …)
//  and which properties (buildings) it sells. Empty scope = everything.
//
//  The plan that was saved before this change becomes "Sales plan 1" and
//  keeps selling everything, so nothing is lost.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_plans', function (Blueprint $table) {
            $table->string('name', 120)->default('Sales plan 1')->after('compound_land_id');
            $table->unsignedSmallInteger('sort')->default(0)->after('name');
            $table->json('categories')->nullable()->after('sort');     // null = every category
            $table->json('building_ids')->nullable()->after('categories'); // null = every property
        });
    }

    public function down(): void
    {
        Schema::table('sales_plans', function (Blueprint $table) {
            $table->dropColumn(['name', 'sort', 'categories', 'building_ids']);
        });
    }
};
