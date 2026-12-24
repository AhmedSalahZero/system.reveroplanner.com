<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Service items shared by several phases — the main gate, a central
//  clubhouse. ONE line for the whole project, its cost split between the
//  phases by %. Each phase's part is then shared between that phase's sold
//  activities like any other service item.
//   phase_shares : {compound_land_id: percent}, adds up to 100
//   basis        : land_area | bua | sellable_area | equal (null = project default)
//  (no custom % here: the activities differ from phase to phase)
//  Nothing here is a calendar date.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_shared_service_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('kind', 20)->default('other');
            $table->string('cost_method', 16)->default('lump_sum');
            $table->decimal('amount', 18, 2)->default(0);
            $table->decimal('quantity_sqm', 16, 2)->nullable();
            $table->string('basis', 16)->nullable();
            $table->json('phase_shares');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_shared_service_items');
    }
};
