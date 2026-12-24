<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Magic ReveroPlanner — Companies Table
//
//  A Company is the top-level tenant. Every Company Admin and User
//  belongs to exactly one Company (users.company_id). The Super
//  Admin does not belong to any Company (users.company_id is null)
//  — instead they "open" a Company for a session, tracked separately
//  (see ActiveCompanyController / ResolveActiveCompany middleware).
//
//  Every project a Company creates, and everything under it
//  (saleable areas, construction plans, expenses, sensitivity,
//  sharing links), is scoped through the project's company_id —
//  this is the multi-tenant data boundary for the whole app.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->enum('status', ['active', 'suspended'])->default('active');

            // Which Super Admin created this company — audit trail only,
            // not used for access control (all Super Admins can open any
            // company).
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
