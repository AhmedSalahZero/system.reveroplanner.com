<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Rent Plan — one row per selling/renting phase of a study.
//
//  A study without phases has ONE row (compound_land_id empty); a phased
//  (compound) study has one row per phase.
//
//  The units for rent are NOT typed here: they are what is left after the
//  Sales Plan and the landowner's (frozen) units. The rows only keep how many of
//  those are rented (blank = all that are left) and the rent of each unit type.
//
//  Months are NUMBERS counted from the study start (0 = the first month).
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rent_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('compound_land_id')->nullable()->constrained('compound_lands')->cascadeOnDelete();

            $table->unsignedSmallInteger('rent_start_after')->default(3);        // months after the construction of the phase ends
            $table->unsignedSmallInteger('leasing_period_months')->default(12);  // how long it takes to lease everything
            $table->string('spread', 20)->default('s_curve');                    // s_curve | even | front | back

            $table->string('collection', 20)->default('monthly');                // monthly | quarterly (always in advance)
            $table->unsignedSmallInteger('lease_years')->default(1);
            $table->decimal('insurance_months', 5, 2)->default(2);               // security deposit = N months of rent
            $table->decimal('rent_increase_percent', 6, 2)->default(0);          // every year of a lease

            $table->json('unit_rows')->nullable();

            $table->timestamps();

            $table->unique(['project_id', 'compound_land_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rent_plans');
    }
};
