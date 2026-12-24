<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Compound Land Expenses — same shape as project_land_expenses,
//  scoped to a compound_land instead of a project_land. Each
//  Compound land gets its own Governmental & Setup Expenses
//  repeater, reading from the same shared Governmental Expense Types
//  library.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compound_land_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compound_land_id')->constrained()->cascadeOnDelete();

            $table->string('name');
            $table->foreignId('governmental_expense_type_id')->nullable()
                ->constrained()->nullOnDelete();
            $table->unsignedInteger('month_offset');
            $table->decimal('basis_percent', 6, 2)->nullable();
            $table->decimal('amount', 15, 2);

            $table->enum('payment_mode', ['cash', 'installments', 'customized']);
            $table->unsignedInteger('cash_month_offset')->nullable();
            $table->foreignId('installment_plan_id')->nullable()
                ->constrained('installment_collection_plans')->nullOnDelete();
            $table->unsignedInteger('installment_start_month_offset')->nullable();
            $table->json('customized_rows')->nullable();

            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('compound_land_expenses');
    }
};
