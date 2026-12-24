<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Building Types — Settings library, company-wide. Tower / Villa /
//  Kiosk / Gas Station, extensible — distinguishes buildings on a
//  Multi-Building/Complex site (a single Floor Type list wasn't
//  enough once one land can hold several very different buildings).
//  Same pattern as FloorType/GovernmentalExpenseType.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('building_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('building_types');
    }
};
