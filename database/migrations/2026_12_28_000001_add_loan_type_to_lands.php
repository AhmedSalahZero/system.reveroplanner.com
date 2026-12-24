<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  A land bought by loan can now use any loan type of the Loan Calculator
//  (annuity, variable, step up / down, grace) and carry the rate changes the
//  bank makes during the loan. Every land that exists keeps being an ordinary
//  annuity loan paid at the end of the period, with no rate change.
// ══════════════════════════════════════════════════════════════════
return new class extends Migration
{
    public function up(): void
    {
        foreach (['project_lands', 'compound_lands'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->string('loan_schedule_type', 30)->default('normal')->after('loan_installment_interval');
                $t->unsignedInteger('loan_grace_months')->default(0)->after('loan_schedule_type');
                $t->decimal('loan_step_pct', 6, 3)->nullable()->after('loan_grace_months');
                $t->string('loan_step_interval', 20)->default('annual')->after('loan_step_pct');
                $t->string('loan_payment_timing', 10)->default('end')->after('loan_step_interval');
                $t->json('loan_rate_changes')->nullable()->after('loan_payment_timing');
            });
        }
    }

    public function down(): void
    {
        foreach (['project_lands', 'compound_lands'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropColumn(['loan_schedule_type', 'loan_grace_months', 'loan_step_pct',
                    'loan_step_interval', 'loan_payment_timing', 'loan_rate_changes']);
            });
        }
    }
};
