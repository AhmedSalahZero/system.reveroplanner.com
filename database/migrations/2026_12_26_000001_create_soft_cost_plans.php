<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Soft Cost & Expenses plans (many per study): one expense item of
//  the company (Settings → Costs & Expenses) with its scope, amount,
//  timing and payment terms.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('soft_cost_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('category', 30);                          // cost_of_service | other_opex | marketing_expenses | sales_expenses | general_expense
            $table->foreignId('expense_item_id')->nullable()->constrained('expense_items')->nullOnDelete();
            $table->string('item_name', 255)->default('');           // kept in case the item is later deleted
            $table->unsignedInteger('sort')->default(0);

            // Scope: all phases, one phase, or one property of a phase.
            $table->string('scope', 12)->default('phase');           // project | phase | property
            $table->foreignId('compound_land_id')->nullable()->constrained('compound_lands')->nullOnDelete();
            $table->unsignedBigInteger('building_id')->nullable();
            $table->string('allocation_base', 12)->default('bua');   // land | bua | sellable | units | sales | manual
            $table->json('manual_split')->nullable();                // target id => %

            // Amount
            $table->string('amount_type', 20)->default('lump_sum');  // lump_sum | pct_construction | pct_sales | pct_land | pct_collection | monthly | one_time
            $table->decimal('amount', 18, 4)->default(0);            // money, or a % for the pct_ types

            // Time
            $table->unsignedInteger('start_month')->default(0);
            $table->unsignedInteger('duration_months')->default(12); // one_time: months it is amortized over

            // Payment
            $table->string('payment_mode', 20)->default('cash');     // cash | custom | monthly | quarterly_advance | annual_advance
            $table->json('payment_rows')->nullable();                // [{percent, days}] when custom

            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'category']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('soft_cost_plans');
    }
};
