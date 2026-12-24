<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Project Lands — Land & Setup page. One row per project (a
//  compound's multi-parcel/staged land is a later extension, not
//  needed for the single-building flow we're building first).
//
//  DATES: every timing field is a *_month_offset — months relative
//  to the project's own start_month, never an absolute date. This is
//  the same rule Installment Collection Plans already follow, so
//  moving the project's start date shifts land payments too, with
//  nothing to re-enter.
//
//  Payment mode is one of three: cash (a single lump-sum month),
//  installments (reuses the existing Installment Collection Plan
//  library, anchored to a start offset), or loan (captures just the
//  essential LoanEngine inputs — amount/rate/term/disbursement — not
//  its full advanced option set, which belongs to the standalone
//  Loan Calculator tool).
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_lands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->unique()->constrained()->cascadeOnDelete();

            $table->decimal('land_area_sqm', 12, 2);
            $table->decimal('total_land_cost', 15, 2);

            $table->enum('payment_mode', ['cash', 'installments', 'loan']);

            // Cash
            $table->unsignedInteger('cash_month_offset')->nullable();

            // Installments (references the reusable library)
            $table->foreignId('installment_plan_id')->nullable()
                ->constrained('installment_collection_plans')->nullOnDelete();
            $table->unsignedInteger('installment_start_month_offset')->nullable();

            // Loan (essential inputs only)
            $table->decimal('loan_amount', 15, 2)->nullable();
            $table->decimal('loan_annual_rate', 6, 3)->nullable();
            $table->unsignedInteger('loan_term_months')->nullable();
            $table->unsignedInteger('loan_disbursement_month_offset')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_lands');
    }
};
