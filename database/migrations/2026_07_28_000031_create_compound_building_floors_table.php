<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Compound Building Floors — identical shape to
//  project_building_floors, scoped to a compound_building.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compound_building_floors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compound_building_id')->constrained()->cascadeOnDelete();
            $table->foreignId('floor_type_id')->nullable()->constrained()->nullOnDelete();

            $table->unsignedInteger('count');
            $table->decimal('construction_percent', 5, 2);

            $table->enum('saleable_conversion_mode', ['markup', 'divide'])->default('divide');
            $table->decimal('saleable_conversion_value', 6, 2);

            $table->enum('project_type', ['residential', 'commercial', 'administrative', 'medical']);

            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('compound_building_floors');
    }
};
