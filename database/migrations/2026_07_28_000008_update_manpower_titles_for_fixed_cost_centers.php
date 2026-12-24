<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Manpower Titles — switch from a user-managed Category FK to the
//  fixed CostCenter enum. Independent of its department's value, as
//  established earlier — never derived, always its own stored
//  column. See App\Enums\CostCenter.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manpower_titles', function (Blueprint $table) {
            $table->dropForeign(['expense_category_id']);
            $table->dropColumn('expense_category_id');

            $table->enum('cost_center', [
                'cost_of_service', 'other_opex', 'marketing_expenses', 'sales_expenses', 'general_expense',
            ])->nullable()->after('manpower_department_id');
        });
    }

    public function down(): void
    {
        Schema::table('manpower_titles', function (Blueprint $table) {
            $table->dropColumn('cost_center');

            $table->foreignId('expense_category_id')->nullable()->after('manpower_department_id')->constrained()->nullOnDelete();
        });
    }
};
