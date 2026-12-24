<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Price Adjustment Factors (company level, linked to a Statistica series)
//  and Construction Plans (many per study, one activity each).
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_adjustment_factors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('unit', 30)->default('');
            $table->foreignId('statistica_series_id')->nullable()->constrained('statistica_series')->nullOnDelete();
            $table->decimal('base_price', 18, 6)->default(0);
            $table->date('base_date')->nullable();
            $table->decimal('tolerance_percent', 6, 2)->default(5);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('construction_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('construction_activity_id')->nullable()->constrained('construction_activities')->nullOnDelete();
            $table->string('activity_name', 150)->default('');      // kept in case the activity is later deleted
            $table->string('sub_activity', 120)->nullable();
            $table->unsignedInteger('sort')->default(0);

            // Scope: the whole study (all phases), one phase, or one property of a phase.
            $table->string('scope', 12)->default('phase');           // project | phase | property
            $table->foreignId('compound_land_id')->nullable()->constrained('compound_lands')->nullOnDelete();
            $table->unsignedBigInteger('building_id')->nullable();   // a property of the phase (or of the study)
            $table->string('allocation_base', 12)->default('bua');   // how an all-phases cost is shared
            $table->json('manual_split')->nullable();                // phase id => % when allocation_base = manual

            // Cost
            $table->string('cost_mode', 10)->default('per_m2');      // per_m2 | lump_sum | per_unit
            $table->decimal('rate', 18, 2)->default(0);
            $table->decimal('contingency_percent', 6, 2)->default(0);
            $table->decimal('inflation_percent', 6, 2)->default(0);

            // Time
            $table->unsignedInteger('start_month')->default(0);      // months after the study start
            $table->unsignedInteger('duration_months')->default(12);
            $table->string('curve', 10)->default('s_curve');         // s_curve | even | front | back

            // Payment to the contractor
            $table->decimal('down_percent', 6, 2)->default(20);
            $table->json('balance_rows')->nullable();                // [{percent, days}]
            $table->decimal('retention_percent', 6, 2)->default(0);
            $table->unsignedInteger('retention_release_months')->default(12);

            // Price adjustment
            $table->boolean('adjust_prices')->default(false);
            $table->json('adjust_weights')->nullable();              // [{factor_id, weight}]

            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'compound_land_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('construction_plans');
        Schema::dropIfExists('price_adjustment_factors');
    }
};
