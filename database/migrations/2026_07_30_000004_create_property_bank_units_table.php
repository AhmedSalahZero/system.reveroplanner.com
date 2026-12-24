<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Property Bank Units — the level that changed the most across the
//  redesign. Final, confirmed field set:
//
//  category / property_type_id — NEW. A unit now carries a real,
//  single Category (chosen from its parent floor's allowed set) and
//  a Type (FK to property_types, filtered to that category) — e.g.
//  Category=Residential, Type=Apartment. This is the actual,
//  meaningful assignment; the floor's own `categories` array is just
//  the menu it's chosen from.
//
//  position — NEW. Front/Back/Side/Front-Corner — a FIXED enum
//  describing the unit's place on the BUILDING'S OWN geometry only.
//  Deliberately excludes anything site-relative (e.g. no "Garden-
//  Facing") — Property Bank doesn't know the site yet. Purely
//  descriptive, carries no price.
//
//  uniqueness_price_percent — REMOVED (was present in the first
//  Property Bank pass, confirmed as a mistake). Unique Count alone
//  stays (a physical fact: how many of this row are the special
//  ones); how much that's worth is a project-level decision against
//  a real Property Unique Factor + rate, entered later, not here.
//
//  garden_sqm / roof_sqm — both nullable, but the UI only shows
//  garden_sqm when the parent floor's floor_type is 'ground_floor',
//  and roof_sqm when it's 'roof_floor'. Both columns still exist
//  unconditionally in the DB — the condition is a display rule, not
//  a schema rule, so no migration is needed if that display rule
//  ever changes.
//
//  parking_sqm / parking_slot_count — area drives all math; slot
//  count is a nullable, display-only convenience field alongside it.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_bank_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_bank_floor_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('property_bank_id')->nullable()->constrained()->cascadeOnDelete();

            $table->enum('category', ['residential', 'commercial', 'administrative', 'medical']);
            $table->foreignId('property_type_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('position', ['front', 'back', 'side', 'front_corner'])->nullable();

            $table->string('name');
            $table->unsignedInteger('count');
            $table->unsignedInteger('unique_count')->default(0);
            $table->decimal('saleable_area_sqm', 10, 2);

            $table->decimal('garden_sqm', 10, 2)->nullable();
            $table->decimal('roof_sqm', 10, 2)->nullable();
            $table->decimal('parking_sqm', 10, 2)->nullable();
            $table->unsignedInteger('parking_slot_count')->nullable();
            $table->decimal('storage_sqm', 10, 2)->nullable();
            $table->decimal('other_sqm', 10, 2)->nullable();
            $table->string('other_label')->nullable();

            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_bank_units');
    }
};
