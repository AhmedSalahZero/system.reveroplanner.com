<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Funding — how the money the project needs is covered. One row per study.
//
//  The owner chooses the equity % and the loan % of the peak need, a cushion % that is
//  added to the equity and kept in the bank, and ONE development loan with the same terms
//  as the land loan (type, rate, term, grace, steps...). Months are NUMBERS counted from
//  the study start (0 = the first month).
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_funding', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->unique()->constrained()->cascadeOnDelete();

            $table->decimal('equity_percent', 6, 2)->default(40);
            $table->decimal('loan_percent', 6, 2)->default(60);
            $table->decimal('cushion_percent', 6, 2)->default(10);
            $table->unsignedSmallInteger('equity_month_offset')->default(0);

            $table->decimal('loan_annual_rate', 6, 3)->default(0);
            $table->unsignedInteger('loan_term_months')->default(36);
            $table->string('loan_installment_interval', 20)->default('monthly');
            $table->unsignedSmallInteger('loan_disbursement_month_offset')->default(0);
            $table->string('loan_schedule_type', 30)->default('normal');
            $table->unsignedInteger('loan_grace_months')->default(0);
            $table->decimal('loan_step_pct', 6, 3)->nullable();
            $table->string('loan_step_interval', 20)->default('annual');
            $table->string('loan_payment_timing', 10)->default('end');
            $table->json('loan_rate_changes')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_funding');
    }
};
