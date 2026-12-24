<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Magic ReveroPlanner — Expense Items Table
//
//  Line items within an Expense Category. coa_code is free text for
//  accounting-system integration (Chart of Accounts), optional.
//  is_employee_expense flags items that should be included in the
//  employee/payroll expense projection later — the same idea
//  Manpower Departments/Titles hook into via their own
//  expense_category_id.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('expense_category_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('coa_code')->nullable();
            $table->boolean('is_employee_expense')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_items');
    }
};
