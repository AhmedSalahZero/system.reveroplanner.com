<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Property Bank Floors.
//
//  `floor_type` is a FIXED enum, not a Settings-library FK — a real
//  floor can only ever be one of these 7 (confirmed explicitly, with
//  "Podium Floor" added as the parking-deck level under towers,
//  distinct from Basement). No "add new floor type" affordance
//  anywhere, by design.
//
//  `categories` (JSON array) replaces the earlier single `project_type`
//  enum — renamed to "Category" in the UI. This is NOT the final,
//  priced assignment (that happens per UNIT — see property_bank_units)
//  — it's the menu of categories this floor's units are allowed to
//  pick from, defaulting from the parent property's own categories.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_bank_floors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_bank_id')->constrained()->cascadeOnDelete();

            $table->enum('floor_type', [
                'basement', 'podium', 'mezzanine', 'ground_floor',
                'repeating_floor', 'service_floor', 'roof_floor',
            ]);
            $table->unsignedInteger('count');
            $table->decimal('construction_percent', 5, 2);
            $table->json('categories');

            $table->enum('saleable_conversion_mode', ['markup', 'divide'])->default('divide');
            $table->decimal('saleable_conversion_value', 6, 2);

            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_bank_floors');
    }
};
