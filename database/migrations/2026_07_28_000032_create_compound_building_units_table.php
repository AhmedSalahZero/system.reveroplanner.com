<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Compound Building Units — identical shape to
//  project_building_units, scoped to a compound_building_floor.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compound_building_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compound_building_floor_id')->constrained()->cascadeOnDelete();

            $table->string('name');
            $table->unsignedInteger('count');
            $table->unsignedInteger('unique_count')->default(0);
            $table->decimal('uniqueness_price_percent', 6, 2)->nullable();
            $table->decimal('saleable_area_sqm', 10, 2);

            $table->decimal('garden_sqm', 10, 2)->nullable();
            $table->decimal('parking_sqm', 10, 2)->nullable();
            $table->decimal('storage_sqm', 10, 2)->nullable();
            $table->decimal('other_sqm', 10, 2)->nullable();
            $table->string('other_label')->nullable();

            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('compound_building_units');
    }
};
