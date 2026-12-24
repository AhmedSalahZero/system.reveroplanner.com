<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Project Building Floors — Building Composition repeater rows.
//  Each row: a Floor Type (from the reusable library), how many,
//  what % of the footprint it covers, and how gross construction
//  area converts to net saleable area.
//
//  construction_sqm and saleable_sqm are NOT stored — always
//  derived from the parent building's footprint × construction_
//  percent × count, then the conversion — same "derived, not stored"
//  reasoning as project_buildings.footprint_sqm.
//
//  saleable_conversion_mode: 'markup' means saleable = construction
//  × (1 + value/100) — construction is the loss-inclusive gross and
//  saleable is LARGER (adding balconies/terraces counted extra, a
//  developer convention in some markets). 'divide' means saleable =
//  construction / value — the far more common convention (an
//  efficiency factor shrinking gross to net). Both are offered
//  because different developers describe this differently — same
//  "let the user pick the basis" pattern as Price Card margin basis.
//
//  project_type is per-row (not just per-project) — a single
//  building can mix residential/commercial/administrative/medical
//  across its floor types, confirmed in the workflow discussion.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_building_floors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_building_id')->constrained()->cascadeOnDelete();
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
        Schema::dropIfExists('project_building_floors');
    }
};
