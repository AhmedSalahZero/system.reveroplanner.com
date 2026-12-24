<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Project Building Units — the sellable unit breakdown nested under
//  a Building Composition floor-type row (e.g. Ground Floor -> "2
//  apartments x 175m²" + "2 apartments x 150m²").
//
//  count / unique_count / uniqueness_price_percent — a unit-type row
//  doesn't have to be all-or-nothing on pricing: count is the total
//  units of this type, unique_count is how many of those get the
//  uniqueness_price_percent adjustment (e.g. 2 of 4 face the street
//  and carry a premium, the other 2 stay at base price). Confirmed
//  explicitly — this is a correction from an earlier misread where
//  the two ideas were folded into one field.
//
//  garden/parking/storage/other area — fixed set of optional add-on
//  areas per unit, each priced SEPARATELY later in Sales Projections
//  rather than folded into the unit's own saleable area.
//
//  project_type is intentionally NOT repeated here — a unit always
//  belongs to its parent floor row, which already carries its own
//  project_type (a single floor doesn't mix uses mid-floor).
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_building_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_building_floor_id')->constrained()->cascadeOnDelete();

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
        Schema::dropIfExists('project_building_units');
    }
};
