<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Land Use & Permits — how one piece of land is split between
//  activities (Residential, Commercial, ... and Service & Common
//  Areas) and what the permit allows on each share.
//
//  One row = one activity on one land. A normal project has one land,
//  so compound_land_id is empty. A project with phases keeps one set
//  of rows per phase (compound_land_id = the phase's land).
//
//  Nothing here is a calendar date, so nothing moves with the project
//  start month. The permit figures (footprint, permitted BUA) are NOT
//  stored — they are always calculated from the land area and these
//  inputs, so they can never drift.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_land_uses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('compound_land_id')->nullable()->constrained('compound_lands')->cascadeOnDelete();
            $table->string('category', 20);                       // residential | commercial | administrative | medical | service
            $table->decimal('land_share_percent', 7, 3)->default(0);
            $table->decimal('construction_percent', 6, 3)->nullable();  // permitted construction % of this share
            $table->unsignedSmallInteger('max_floors')->nullable();
            $table->decimal('max_bua', 16, 2)->nullable();        // typed permit BUA; empty = footprint x floors
            $table->boolean('count_basements')->default(false);   // do basements count against the permit?
            $table->boolean('count_roofs')->default(false);       // do roofs count against the permit?
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['project_id', 'compound_land_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_land_uses');
    }
};
