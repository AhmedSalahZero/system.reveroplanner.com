<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  A feasibility study plans salaries and equipment as expense lines, so the
//  Manpower Structure (departments + titles), the Fixed Assets list and the
//  "employee expense" tick on an expense item are gone.
// ══════════════════════════════════════════════════════════════════
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('manpower_titles');       // titles belong to departments: first
        Schema::dropIfExists('manpower_departments');
        Schema::dropIfExists('fixed_assets');

        if (Schema::hasColumn('expense_items', 'is_employee_expense')) {
            Schema::table('expense_items', function (Blueprint $table) {
                $table->dropColumn('is_employee_expense');
            });
        }
    }

    public function down(): void
    {
        // Only the tick comes back; the removed lists were never data worth restoring.
        if (! Schema::hasColumn('expense_items', 'is_employee_expense')) {
            Schema::table('expense_items', function (Blueprint $table) {
                $table->boolean('is_employee_expense')->default(false);
            });
        }
    }
};
