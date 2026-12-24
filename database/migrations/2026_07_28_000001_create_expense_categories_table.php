<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Magic ReveroPlanner — Expense Categories Table
//
//  Company-level, reusable groupings for expense line items (Cost of
//  Service, Sales & Marketing, Admin & General, ...). Also referenced
//  by Manpower Departments/Titles (see those migrations) — a
//  department or title's payroll cost rolls up into one of these
//  same categories, so both settings screens share one list rather
//  than each keeping their own.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_categories');
    }
};
