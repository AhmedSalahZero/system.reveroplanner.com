<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Magic ReveroPlanner — Extend companies with vero-property's
//  Company fields
//
//  Ported field-for-field from vero-property's Company model/form,
//  with two deliberate exclusions (confirmed with the business owner):
//    - parent_id / company hierarchy — not needed, Magic ReveroPlanner
//      companies are standalone, not holding-company structures
//    - enabled_modules — vero-property-specific module-gating concept
//      that doesn't apply here
//
//  Also deliberately NOT adding an `is_active` boolean: this table
//  already has `status` enum('active','suspended') from Phase 2,
//  doing the same job. The ported form's "Company is Active" toggle
//  maps onto the existing `status` column rather than duplicating it
//  — see CompanyForm.vue.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            // ── Basic Information ───────────────────────────────
            $table->string('trade_name')->nullable()->after('name');
            $table->string('legal_structure')->nullable()->after('trade_name');
            $table->unsignedSmallInteger('established_year')->nullable()->after('legal_structure');

            // ── Tax Configuration ────────────────────────────────
            $table->enum('tax_type', ['corporate_income_tax', 'zakat'])->nullable()->after('established_year');

            // ── Financial Settings ───────────────────────────────
            $table->string('currency', 10)->nullable()->after('tax_type');
            $table->enum('fiscal_year_start', ['01','02','03','04','05','06','07','08','09','10','11','12'])
                ->nullable()->after('currency');
            $table->string('registration_number')->nullable()->after('fiscal_year_start');
            $table->string('tax_id')->nullable()->after('registration_number');

            // ── Subscription ─────────────────────────────────────
            $table->date('subscription_start_date')->nullable()->after('tax_id');
            $table->unsignedSmallInteger('subscription_duration_months')->nullable()->after('subscription_start_date');
            $table->date('subscription_end_date')->nullable()->after('subscription_duration_months');

            // ── Contact & Location ───────────────────────────────
            $table->string('country')->nullable()->after('subscription_end_date');
            $table->string('city')->nullable()->after('country');
            $table->string('address', 500)->nullable()->after('city');
            $table->string('phone')->nullable()->after('address');
            $table->string('email')->nullable()->after('phone');
            $table->string('website')->nullable()->after('email');

            // ── Notes ─────────────────────────────────────────────
            $table->text('notes')->nullable()->after('website');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn([
                'trade_name', 'legal_structure', 'established_year',
                'tax_type',
                'currency', 'fiscal_year_start', 'registration_number', 'tax_id',
                'subscription_start_date', 'subscription_duration_months', 'subscription_end_date',
                'country', 'city', 'address', 'phone', 'email', 'website',
                'notes',
            ]);
        });
    }
};
