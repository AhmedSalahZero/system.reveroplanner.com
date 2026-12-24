<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Property Bank — Settings library, company-wide. Each row is a
//  COMPLETE, ready-to-use building template (e.g. "Topaz Residential
//  Building Type A"): its own Land Plot Area, Permitted Construction
//  %, Property Category, Selling Structure, every floor, every unit
//  — identical shape to project_buildings, but living at company
//  level with no project attached.
//
//  `categories` (JSON array) replaces the earlier `building_type_id`
//  FK entirely — confirmed explicitly: a "Building Type" library
//  (Tower/Villa/Kiosk/Gas Station) added nothing a real estate
//  developer thinks in; Property Category (Residential/Commercial/
//  Administrative/Medical, multi-select — a property can be mixed-
//  use) is the correct replacement. Same JSON-array pattern as
//  Project::project_types.
//
//  Deliberately EXCLUDED, both confirmed explicitly:
//   - `count` — "how many identical buildings" is a per-project
//     usage decision, not a property of the template.
//   - Any price field whatsoever — Property Bank records physical
//     fact only, never a price (see spec doc §2).
//
//  Deliberately built standalone in this pass — NOT yet wired to a
//  "clone into project" action.
//
//  footprint_sqm (renamed in the UI to "Property Footprint Area") is
//  NOT stored — always derived from plot_area_sqm ×
//  permitted_construction_percent, same "derived, never stored" rule
//  as project_buildings.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_banks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();

            $table->string('name');
            $table->json('categories');
            $table->decimal('plot_area_sqm', 12, 2);
            $table->decimal('permitted_construction_percent', 5, 2);
            $table->enum('selling_structure', ['per_floor', 'whole_building'])->default('per_floor');

            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_banks');
    }
};
