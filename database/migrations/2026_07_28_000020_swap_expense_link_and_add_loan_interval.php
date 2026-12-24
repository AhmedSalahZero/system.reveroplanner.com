<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  1. project_land_expenses: replace expense_item_id (Cost Center
//     library — wrong list, per clarification) with
//     governmental_expense_type_id (the dedicated new library).
//  2. project_lands: add loan_installment_interval — LoanEngine
//     needs this (monthly/quarterly/semi_annual) and it was missed
//     when the Loan mode inputs were first simplified down.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_land_expenses', function (Blueprint $table) {
            $table->dropForeign(['expense_item_id']);
            $table->dropColumn('expense_item_id');
            $table->foreignId('governmental_expense_type_id')->nullable()->after('name')
                ->constrained()->nullOnDelete();
        });

        Schema::table('project_lands', function (Blueprint $table) {
            $table->enum('loan_installment_interval', ['monthly', 'quarterly', 'semi_annual'])
                ->default('monthly')->after('loan_term_months');
        });
    }

    public function down(): void
    {
        Schema::table('project_lands', function (Blueprint $table) {
            $table->dropColumn('loan_installment_interval');
        });

        Schema::table('project_land_expenses', function (Blueprint $table) {
            $table->dropForeign(['governmental_expense_type_id']);
            $table->dropColumn('governmental_expense_type_id');
            $table->foreignId('expense_item_id')->nullable()->after('name')
                ->constrained()->nullOnDelete();
        });
    }
};
