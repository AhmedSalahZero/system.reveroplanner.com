<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Valuation: the two rates the user types (cost of equity, cap rate), one row per study,
//  and "this cost belongs to: units for sale / units for rent / both" on every soft cost line.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_valuation', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('cost_of_equity', 6, 2)->default(20);   // % a year
            $table->decimal('cap_rate', 6, 2)->default(9);          // % a year, for the units kept for rent
            $table->timestamps();
        });

        Schema::table('soft_cost_plans', function (Blueprint $table) {
            $table->string('applies_to', 8)->default('both')->after('payment_rows');   // sold | rented | both
        });
    }

    public function down(): void
    {
        Schema::table('soft_cost_plans', fn (Blueprint $table) => $table->dropColumn('applies_to'));
        Schema::dropIfExists('project_valuation');
    }
};
