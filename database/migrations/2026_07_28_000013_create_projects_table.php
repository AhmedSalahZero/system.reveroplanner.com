<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Projects — the core Feasibility Study entity. This migration
//  covers Project Information (the first page of the study); Land,
//  Phases, Buildings, Saleable Areas, Construction, Expenses,
//  Sensitivity all attach to this table via later migrations.
//
//  DATE HANDLING — the critical "everything shifts" rule from the
//  workflow discussion: start_month is the ONE absolute anchor.
//  duration_months is stored as months (not years) so 1.5 years
//  round-trips exactly as 18, not a lossy 1.5 stored directly.
//  end_month is deliberately NOT a column — it's derived
//  (start_month + duration_months - 1, inclusive) via an accessor on
//  the model, so moving start_month can never leave a stale,
//  independently-edited end date lying around.
//
//  project_types is a JSON array (multi-select: residential,
//  commercial, administrative, medical) — a project can be more than
//  one.
//
//  parent_project_id supports "Create Modified Plan" (duplicate a
//  whole feasibility study to explore another scenario) — a
//  self-referencing nullable FK, so the Index page can group an
//  original plan with its modified copies.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('parent_project_id')->nullable()->constrained('projects')->nullOnDelete();

            // ── Identity ─────────────────────────────────────────
            $table->string('name');
            $table->enum('currency', ['EGP', 'USD', 'EUR', 'SAR', 'AED', 'QAR']);

            // ── Location ─────────────────────────────────────────
            $table->foreignId('country_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('city_id')->nullable()->constrained()->nullOnDelete();
            $table->string('location')->nullable();

            // ── Type & structure ─────────────────────────────────
            $table->json('project_types');
            $table->enum('setup_type', ['single_building', 'multi_building', 'compound', 'complex']);

            // ── Timeline anchor ──────────────────────────────────
            $table->date('start_month');
            $table->unsignedInteger('duration_months');

            // ── Tax & Payroll (per-project, filled each time) ────
            $table->decimal('corporate_tax_rate', 6, 2)->nullable();
            $table->decimal('salary_tax_rate', 6, 2)->nullable();
            $table->decimal('social_insurance_rate', 6, 2)->nullable();

            // ── Index page state ─────────────────────────────────
            $table->enum('status', ['draft', 'in_progress', 'completed'])->default('draft');
            $table->boolean('is_active')->default(false);

            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
