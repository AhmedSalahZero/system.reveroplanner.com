<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Price Adjustment Factors belong to ONE STUDY, not to the company.
//  (Cement may have a base price of 5,000 in Project A and 7,000 in Project B.)
//  The few factors made while testing at company level belong to no study, so they are removed,
//  and construction plans that pointed at them stop following prices.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        DB::table('price_adjustment_factors')->delete();
        DB::table('construction_plans')->update(['adjust_prices' => false, 'adjust_weights' => null]);

        Schema::table('price_adjustment_factors', function (Blueprint $table) {
            $table->foreignId('project_id')->after('company_id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('price_adjustment_factors', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_id');
        });
    }
};
