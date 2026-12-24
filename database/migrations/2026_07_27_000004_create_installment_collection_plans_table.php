<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Magic ReveroPlanner — Installment Collection Plans Table
//
//  A named, reusable payment-plan template, defined once per company
//  under Settings and then attached to any Saleable Area in any
//  project — the same "5-year plan" preset should work whether the
//  unit sells for 2M or 5M, and regardless of when that particular
//  unit's sale actually happens. That's why every amount here is a
//  PERCENTAGE of price (not a fixed currency amount) and every date
//  is a MONTH OFFSET relative to that unit's own sale/contract date
//  (not a calendar date) — the opposite convention from
//  InstallmentScheduleGenerator's own fields (fixed amount + "MM/YYYY"),
//  which is a single concrete schedule for one specific case. See
//  App\Services\InstallmentCollectionPlanScheduler for the adapter
//  that converts between the two without touching the ported engine.
//
//  installment_rows / annual / delivery / maintenance mirror the
//  same shape InstallmentScheduleGenerator already knows how to
//  expand (count of occurrences at an interval) — just in
//  percentage + month-offset form instead of amount + calendar date.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installment_collection_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();

            $table->string('name');
            $table->text('description')->nullable();

            // ── Signing & reservation (single events) ───────────────
            $table->decimal('signing_pct', 6, 2)->nullable()->default(0);
            $table->unsignedInteger('signing_month')->nullable()->default(0);
            $table->decimal('reservation_pct', 6, 2)->nullable()->default(0);
            $table->unsignedInteger('reservation_month')->nullable()->default(0);

            // ── Regular installments (repeater) ──────────────────────
            // [{pct, count, start_month, interval}, ...] — pct is PER
            // OCCURRENCE (e.g. "60 installments of 1.2% each"), same
            // semantics as one row of InstallmentScheduleGenerator's
            // installment_rows once expanded.
            $table->json('installment_rows')->nullable();

            // ── Optional annual / delivery / maintenance tranches ───
            $table->boolean('has_annual')->default(false);
            $table->decimal('annual_pct', 6, 2)->nullable();
            $table->unsignedInteger('annual_start_month')->nullable();
            $table->unsignedInteger('annual_count')->nullable();

            $table->boolean('has_delivery')->default(false);
            $table->decimal('delivery_pct', 6, 2)->nullable();
            $table->unsignedInteger('delivery_start_month')->nullable();
            $table->unsignedInteger('delivery_count')->nullable();
            $table->enum('delivery_interval', ['monthly', 'quarterly', 'semi_annually'])->nullable()->default('monthly');

            $table->boolean('has_maintenance')->default(false);
            $table->decimal('maintenance_pct', 6, 2)->nullable();
            $table->unsignedInteger('maintenance_start_month')->nullable();
            $table->unsignedInteger('maintenance_count')->nullable();
            $table->enum('maintenance_interval', ['monthly', 'quarterly', 'semi_annually'])->nullable()->default('monthly');

            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installment_collection_plans');
    }
};
