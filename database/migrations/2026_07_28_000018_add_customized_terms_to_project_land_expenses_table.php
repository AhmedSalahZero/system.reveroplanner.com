<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Project Land Expenses — two additions:
//
//  1. payment_mode gains 'customized' (same reasoning/approach as
//     the project_lands migration alongside this one).
//
//  2. expense_item_id — an optional link into the company's Expense
//     Items library (Settings -> Costs & Expenses). The `name`
//     column is KEPT and remains the source of truth for display —
//     selecting an item just fills it in, and it stays editable /
//     works fine with no item selected at all. This is deliberately
//     a soft link (nullOnDelete, name denormalized) so nothing
//     breaks if the library item is later renamed or removed.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_land_expenses', function (Blueprint $table) {
            $table->foreignId('expense_item_id')->nullable()->after('name')
                ->constrained()->nullOnDelete();
            $table->json('customized_rows')->nullable()->after('installment_start_month_offset');
        });

        Schema::table('project_land_expenses', function (Blueprint $table) {
            $table->dropColumn('payment_mode');
        });
        Schema::table('project_land_expenses', function (Blueprint $table) {
            $table->enum('payment_mode', ['cash', 'installments', 'customized'])->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('project_land_expenses', function (Blueprint $table) {
            $table->dropForeign(['expense_item_id']);
            $table->dropColumn(['expense_item_id', 'customized_rows']);
        });
        Schema::table('project_land_expenses', function (Blueprint $table) {
            $table->dropColumn('payment_mode');
        });
        Schema::table('project_land_expenses', function (Blueprint $table) {
            $table->enum('payment_mode', ['cash', 'installments']);
        });
    }
};
