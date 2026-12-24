<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Sales Plan — one row per selling phase of a study.
//
//  A study without phases has ONE row (compound_land_id empty). A phased
//  (compound) study has one row per phase.
//
//  Every month is stored as a NUMBER counted from the study start month
//  (0 = the first month), never as a calendar date — so when the study
//  start date changes, everything shifts by itself.
//
//  The three pricing modes (unit / property / area) each keep their own
//  typed values (unit_rows, property_rows, use_rows). Switching mode never
//  loses what was typed.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('compound_land_id')->nullable()->constrained('compound_lands')->cascadeOnDelete();

            $table->string('pricing_mode', 20)->default('unit');      // unit | property | area

            // How sales start: on a date, or when construction reaches a %
            $table->string('launch_mode', 20)->default('date');       // date | construction
            $table->decimal('launch_progress_percent', 5, 2)->default(30);
            $table->unsignedSmallInteger('launch_wait_months')->default(0);

            $table->unsignedSmallInteger('phase_start_month')->default(0);   // from the study start
            $table->unsignedSmallInteger('sales_start_after')->default(0);   // months after the phase start
            $table->unsignedSmallInteger('sales_period_months')->default(36);
            $table->string('spread', 20)->default('s_curve');         // s_curve | even | front | back | yearly
            $table->json('yearly_percents')->nullable();
            $table->decimal('sell_through_percent', 5, 2)->default(100);

            $table->decimal('price_rise_percent', 6, 2)->default(0);
            $table->unsignedSmallInteger('price_rise_every_months')->default(12);

            $table->foreignId('installment_plan_id')->nullable()->constrained('installment_collection_plans')->nullOnDelete();

            $table->decimal('agent_percent', 5, 2)->default(0);
            $table->string('agent_base', 20)->default('sales');       // sales | cash
            $table->string('agent_pay', 20)->default('monthly');      // monthly | quarterly

            $table->json('unit_rows')->nullable();
            $table->json('property_rows')->nullable();
            $table->json('use_rows')->nullable();

            $table->timestamps();

            $table->index(['project_id', 'compound_land_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_plans');
    }
};
