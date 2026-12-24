<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Project Buildings — hasMany from Project (not a singleton like
//  ProjectLand), even though the single-building flow only ever
//  shows/manages exactly one. This is deliberate: Multi-Building,
//  Compound, and Complex setups all need multiple buildings per
//  project, and this table already supports that without changes —
//  only the UI (one page, one implicit building) is scoped down for
//  now, matching the "build as we go" agreement.
//
//  footprint_sqm is NOT stored — always derived from the parent
//  land's land_area_sqm × permitted_construction_percent, computed
//  where needed (model accessor), same reasoning as Project's
//  end_month: a stored, independently-editable derived value is a
//  staleness risk for no real benefit here.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_buildings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();

            $table->string('name')->default('Main Building');
            $table->decimal('permitted_construction_percent', 5, 2);

            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_buildings');
    }
};
