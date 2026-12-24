<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Expense Items — switch from a user-managed Category FK to the
//  fixed CostCenter enum, and drop coa_code (no longer used).
//  See App\Enums\CostCenter for the 5 fixed values.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_items', function (Blueprint $table) {
            $table->dropForeign(['expense_category_id']);
            $table->dropColumn(['expense_category_id', 'coa_code']);

            $table->enum('cost_center', [
                'cost_of_service', 'other_opex', 'marketing_expenses', 'sales_expenses', 'general_expense',
            ])->after('company_id');
        });
    }

    public function down(): void
    {
        Schema::table('expense_items', function (Blueprint $table) {
            $table->dropColumn('cost_center');

            $table->foreignId('expense_category_id')->nullable()->after('company_id')->constrained()->cascadeOnDelete();
            $table->string('coa_code')->nullable();
        });
    }
};
