<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Property Types — Settings library, company-wide. Nested under one
//  of the 4 FIXED categories (residential/commercial/administrative/
//  medical) — Category itself is a hardcoded enum, not a DB-driven
//  library, because it's load-bearing structurally across the whole
//  app (Study Info, Sales, Pricing). Only the Types INSIDE a category
//  are company-editable (e.g. Office/Co-working Space/Meeting Room
//  under Administrative), matching the reference screenshot exactly.
//
//  Whether a company can ever add a 5th category beyond the fixed 4
//  is an explicitly open, unresolved question (see the Property Bank
//  spec doc, §9) — NOT decided by this migration either way. This
//  table only holds Types; Category stays a plain string column
//  here, validated against the fixed 4 in the controller, not a
//  foreign key to anything.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->enum('category', ['residential', 'commercial', 'administrative', 'medical']);
            $table->string('name');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_types');
    }
};
