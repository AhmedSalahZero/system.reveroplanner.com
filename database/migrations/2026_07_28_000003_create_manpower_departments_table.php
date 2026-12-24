<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Magic ReveroPlanner — Manpower Departments Table
//
//  HQ departments (PR, Digital, Admin & General, ...). Each carries
//  its own default Expense Category, shown as a tag in Settings —
//  purely a default for new Titles created under it though; a Title
//  can be assigned a different category than its department (see
//  manpower_titles migration). No separate "Business Unit" concept —
//  deliberately not modeled per the workflow discussion.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manpower_departments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('expense_category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manpower_departments');
    }
};
