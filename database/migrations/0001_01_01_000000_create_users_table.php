<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Magic ReveroPlanner — Users Table
//
//  Roles:
//    super_admin   → platform owner. Not tied to any company
//                    (company_id stays null). Can create companies
//                    and Company Admins, and can "open" any company
//                    to work inside it with full access.
//    company_admin → tied to one company (company_id set). Can
//                    create Users within that company, plus
//                    everything a User can do.
//    user          → tied to one company (company_id set). Can
//                    create/edit projects within that company.
//
//  company_id has no foreign key constraint here — the companies
//  table doesn't exist yet at this point in migration order. The
//  constraint itself is added in a later migration, once companies
//  exists.
//
//  Languages:
//    en → English (LTR)
//    ar → Arabic  (RTL)
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();

            // ── Identity ───────────────────────────────────────
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();

            // ── Role & Company ──────────────────────────────────
            $table->enum('role', ['super_admin', 'company_admin', 'user'])->default('user');
            $table->unsignedBigInteger('company_id')->nullable()->index();

            // ── Preferences ─────────────────────────────────────
            $table->enum('language', ['en', 'ar'])->default('en');
            $table->enum('theme', ['navy', 'dark'])->default('navy');

            // ── Status ────────────────────────────────────────
            $table->boolean('is_active')->default(true);

            // ── Contact ────────────────────────────────────────
            $table->string('phone')->nullable();

            $table->timestamps();
        });

        // ── Password Reset ─────────────────────────────────────
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        // ── Sessions ───────────────────────────────────────────
        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
