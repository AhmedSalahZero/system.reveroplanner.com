<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Two ways to buy the land of a project with phases:
//   per_phase — every phase has its own land, area, cost and terms
//               (how compounds have always worked: the default)
//   whole     — one land is bought as a whole and split between the
//               phases by a share (%). Cost and area of each phase are
//               worked out from the whole land, so every phase has
//               the same cost per m².
//  Nothing here is a calendar date.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('land_mode', 12)->default('per_phase')->after('setup_type');
        });
        Schema::table('compound_lands', function (Blueprint $table) {
            $table->decimal('land_share_percent', 7, 3)->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('compound_lands', fn (Blueprint $t) => $t->dropColumn('land_share_percent'));
        Schema::table('projects', fn (Blueprint $t) => $t->dropColumn('land_mode'));
    }
};
