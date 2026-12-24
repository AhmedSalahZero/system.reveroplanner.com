<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Compound Lands — a fully separate structure from project_lands,
//  by explicit decision: Single/Multi-Building/Complex keep their
//  existing singleton Land untouched (no migration risk to what's
//  already built and tested); Compound gets its own parallel tables
//  instead of unifying the schema.
//
//  Same fields/logic as project_lands (payment modes, month-offset
//  anchoring, derived loan_amount), plus `name` since a Compound can
//  have several lands and needs to tell them apart. hasMany from
//  Project (no unique constraint) — "one land or several" is a real
//  user choice here, not a fixed structure.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compound_lands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();

            $table->string('name');
            $table->decimal('land_area_sqm', 12, 2);
            $table->decimal('total_land_cost', 15, 2);
            $table->unsignedInteger('land_purchase_month_offset')->default(0);

            $table->enum('payment_mode', ['cash', 'installments', 'loan', 'customized']);

            $table->unsignedInteger('cash_month_offset')->nullable();

            $table->foreignId('installment_plan_id')->nullable()
                ->constrained('installment_collection_plans')->nullOnDelete();
            $table->unsignedInteger('installment_start_month_offset')->nullable();

            $table->decimal('loan_down_payment_percent', 6, 2)->nullable();
            $table->decimal('loan_amount', 15, 2)->nullable();
            $table->decimal('loan_annual_rate', 6, 3)->nullable();
            $table->unsignedInteger('loan_term_months')->nullable();
            $table->enum('loan_installment_interval', ['monthly', 'quarterly', 'semi_annual'])->nullable();
            $table->unsignedInteger('loan_disbursement_month_offset')->nullable();

            $table->json('customized_rows')->nullable();

            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('compound_lands');
    }
};
