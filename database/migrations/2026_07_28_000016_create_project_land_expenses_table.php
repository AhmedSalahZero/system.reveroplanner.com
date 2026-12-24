<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Project Land Expenses — the Governmental & Setup Expenses
//  repeater (permits, architecture design, etc.). Each row can be
//  defined as a % of the land amount (auto-computing amount) or a
//  flat amount typed directly — same "pick a basis" pattern used
//  elsewhere (Price Card margin basis). No loan option here (only
//  Land itself can be loan-financed) — just cash or installments,
//  since these are typically small one-off fees.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_land_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_land_id')->constrained()->cascadeOnDelete();

            $table->string('name');
            $table->unsignedInteger('month_offset');
            $table->decimal('basis_percent', 6, 2)->nullable();
            $table->decimal('amount', 15, 2);

            $table->enum('payment_mode', ['cash', 'installments']);
            $table->unsignedInteger('cash_month_offset')->nullable();
            $table->foreignId('installment_plan_id')->nullable()
                ->constrained('installment_collection_plans')->nullOnDelete();
            $table->unsignedInteger('installment_start_month_offset')->nullable();

            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_land_expenses');
    }
};
