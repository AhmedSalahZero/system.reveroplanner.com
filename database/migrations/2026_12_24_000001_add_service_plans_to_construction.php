<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Service & common areas (roads, clubhouse, mosque …) are costed in CONSTRUCTION, as plans of
//  kind "service": a name, an area and a cost per m² (or one lump sum), then the same time,
//  payment and price-change steps as any plan.
//  The costs already typed on the Service & Common Areas tab are turned into such plans, so
//  nothing is lost. The old tables stay in the database, unused.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('construction_plans', function (Blueprint $table) {
            $table->string('kind', 12)->default('building')->after('project_id');
            $table->string('service_kind', 20)->nullable()->after('kind');
            $table->decimal('quantity_sqm', 18, 2)->nullable()->after('rate');
        });

        $balance = json_encode([['percent' => 40, 'days' => 30], ['percent' => 40, 'days' => 60]]);
        $now = now();
        $sort = [];

        $make = function (int $projectId, array $values) use (&$sort, $balance, $now) {
            $sort[$projectId] = ($sort[$projectId] ?? (int) DB::table('construction_plans')->where('project_id', $projectId)->max('sort')) + 1;
            DB::table('construction_plans')->insert($values + [
                'project_id' => $projectId, 'kind' => 'service', 'sort' => $sort[$projectId], 'construction_activity_id' => null,
                'allocation_base' => 'bua', 'contingency_percent' => 5, 'inflation_percent' => 0, 'start_month' => 0, 'duration_months' => 12,
                'curve' => 's_curve', 'down_percent' => 20, 'balance_rows' => $balance, 'retention_percent' => 0, 'retention_release_months' => 12,
                'adjust_prices' => false, 'created_at' => $now, 'updated_at' => $now,
            ]);
        };
        $cost = fn ($i) => $i->cost_method === 'lump_sum'
            ? ['cost_mode' => 'lump_sum', 'rate' => $i->amount, 'quantity_sqm' => null]
            : ['cost_mode' => 'per_m2', 'rate' => $i->amount, 'quantity_sqm' => $i->quantity_sqm];

        if (Schema::hasTable('project_service_items')) {
            foreach (DB::table('project_service_items')->where('amount', '>', 0)->orderBy('id')->get() as $i) {
                $make((int) $i->project_id, $cost($i) + [
                    'activity_name' => $i->name, 'service_kind' => $i->kind, 'scope' => 'phase', 'compound_land_id' => $i->compound_land_id,
                ]);
            }
        }
        if (Schema::hasTable('project_shared_service_items')) {
            foreach (DB::table('project_shared_service_items')->where('amount', '>', 0)->orderBy('id')->get() as $i) {
                $make((int) $i->project_id, $cost($i) + [
                    'activity_name' => $i->name, 'service_kind' => $i->kind, 'scope' => 'project', 'compound_land_id' => null,
                    'allocation_base' => 'manual', 'manual_split' => $i->phase_shares,
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('construction_plans')->where('kind', 'service')->delete();
        Schema::table('construction_plans', function (Blueprint $table) {
            $table->dropColumn(['kind', 'service_kind', 'quantity_sqm']);
        });
    }
};
