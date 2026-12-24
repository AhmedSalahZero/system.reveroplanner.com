<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Project Lands — three additions:
//
//  1. land_purchase_month_offset — a new intermediate anchor.
//     Land payment timing (cash/installments/loan/customized) is
//     relative to WHEN THE LAND IS PURCHASED, not directly to the
//     project's start_month. So the chain is now:
//     project.start_month -> land_purchase_month_offset -> each
//     payment field's own offset. Every offset still ultimately
//     resolves to a real calendar month; there's just one more link.
//
//  2. Loan: down payment. loan_amount is no longer a raw input — a
//     down_payment_percent is entered, down_payment_amount is
//     derived from land cost, and loan_amount is derived as the
//     remainder. loan_amount is kept as a column (still useful to
//     have the resolved number stored, not just computed on the
//     fly), but the source of truth for editing is now
//     down_payment_percent.
//
//  3. payment_mode gains a 4th value, 'customized' — a free-form
//     repeater of {month_offset, percent, amount} rows, stored as
//     JSON (customized_rows) rather than a child table, since these
//     rows have no identity or reference elsewhere in the app —
//     exactly the same reasoning as project_types on `projects`.
//     No doctrine/dbal in this project, so the enum is widened via
//     drop+recreate rather than ->change().
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_lands', function (Blueprint $table) {
            $table->unsignedInteger('land_purchase_month_offset')->default(0)->after('project_id');
            $table->decimal('loan_down_payment_percent', 6, 2)->nullable()->after('payment_mode');
            $table->json('customized_rows')->nullable()->after('loan_disbursement_month_offset');
        });

        Schema::table('project_lands', function (Blueprint $table) {
            $table->dropColumn('payment_mode');
        });
        Schema::table('project_lands', function (Blueprint $table) {
            $table->enum('payment_mode', ['cash', 'installments', 'loan', 'customized'])
                ->after('loan_down_payment_percent'); // placed back near its related fields
        });
    }

    public function down(): void
    {
        Schema::table('project_lands', function (Blueprint $table) {
            $table->dropColumn(['land_purchase_month_offset', 'loan_down_payment_percent', 'customized_rows']);
        });
        Schema::table('project_lands', function (Blueprint $table) {
            $table->dropColumn('payment_mode');
        });
        Schema::table('project_lands', function (Blueprint $table) {
            $table->enum('payment_mode', ['cash', 'installments', 'loan']);
        });
    }
};
