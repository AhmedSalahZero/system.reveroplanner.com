<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Land Cost — how the company pays for the land.
//
//  A land can be bought for money (cash, with payment terms), against
//  finished units of the project (frozen units), as a share of sales,
//  or a mix of the three. The cash part keeps living on the land
//  records already in the database (project_lands / compound_lands:
//  amount, purchase month, payment terms) — nothing is moved, so every
//  study keeps its land cost. The two new parts get their own tables:
//
//   • project_land_unit_swaps  — units handed to the landowner. They are
//     taken out of the units available for sale or rent.
//   • project_land_sales_shares — a % of the sales given to the owner,
//     for one phase or for all phases (phase_id empty).
//
//  Three switches on the project say which parts are in use. Turning a
//  part off keeps what was typed, so it is there again when turned on.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->boolean('land_pay_cash')->default(true);
            $table->boolean('land_pay_units')->default(false);
            $table->boolean('land_pay_sales')->default(false);
        });

        Schema::create('project_land_unit_swaps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('phase_id')->nullable()->constrained('compound_lands')->cascadeOnDelete();

            // Which property (building) the units sit in, and which unit type they are
            // (the same signature a Price Card uses).
            $table->unsignedBigInteger('building_id');
            $table->string('building_name');
            $table->string('unit_name');
            $table->foreignId('floor_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('project_type');
            $table->decimal('saleable_area_sqm', 10, 2);
            $table->unsignedInteger('units');

            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('project_land_sales_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('phase_id')->nullable()->constrained('compound_lands')->cascadeOnDelete();
            $table->decimal('percent', 6, 2);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_land_sales_shares');
        Schema::dropIfExists('project_land_unit_swaps');

        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(['land_pay_cash', 'land_pay_units', 'land_pay_sales']);
        });
    }
};
