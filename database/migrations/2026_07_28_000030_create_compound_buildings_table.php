<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Compound Buildings — same fields/logic as project_buildings
//  (plot_area_sqm + permitted_construction_percent -> footprint,
//  count for identical buildings, building_type_id), but hasMany
//  from a CompoundLand instead of a Project directly — each building
//  is assigned to one specific land within the compound.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compound_buildings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compound_land_id')->constrained()->cascadeOnDelete();

            $table->string('name');
            $table->decimal('plot_area_sqm', 12, 2);
            $table->unsignedInteger('count')->default(1);
            $table->foreignId('building_type_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('permitted_construction_percent', 5, 2);

            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('compound_buildings');
    }
};
