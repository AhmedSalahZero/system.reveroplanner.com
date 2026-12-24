<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Service & Common Areas — roads, green areas, landscape, clubhouse,
//  mosque ... They are not sold, but they take land and cost money,
//  and that cost is shared between the activities that ARE sold.
//
//  One row = one service item on one land (or one phase's land).
//   cost_method : lump_sum | per_built_sqm | per_land_sqm
//   amount      : the lump sum, or the rate per m²
//   quantity_sqm: the m² the rate is multiplied by (not for lump sum)
//   basis       : how its cost is shared — land_area | bua |
//                 sellable_area | equal | custom   (null = the default)
//   custom_shares: {category: percent} when basis is custom (adds to 100)
//  Nothing here is a calendar date. Results are never stored: the
//  screen always calculates them from these inputs.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_service_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('compound_land_id')->nullable()->constrained('compound_lands')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('kind', 20)->default('other');
            $table->string('cost_method', 16)->default('lump_sum');
            $table->decimal('amount', 18, 2)->default(0);
            $table->decimal('quantity_sqm', 16, 2)->nullable();
            $table->string('basis', 16)->nullable();
            $table->json('custom_shares')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['project_id', 'compound_land_id']);
        });

        Schema::table('project_land_uses', function (Blueprint $table) {
            $table->decimal('planned_bua', 16, 2)->nullable()->after('count_roofs');
            $table->decimal('planned_sellable', 16, 2)->nullable()->after('planned_bua');
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->string('service_default_basis', 16)->default('land_area')->after('land_mode');
        });
    }

    public function down(): void
    {
        Schema::table('projects', fn (Blueprint $t) => $t->dropColumn('service_default_basis'));
        Schema::table('project_land_uses', fn (Blueprint $t) => $t->dropColumn(['planned_bua', 'planned_sellable']));
        Schema::dropIfExists('project_service_items');
    }
};
