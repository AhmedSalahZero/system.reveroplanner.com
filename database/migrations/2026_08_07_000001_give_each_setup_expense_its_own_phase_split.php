<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Every Governmental & Setup expense now carries its own split between
//  the phases (phase_shares: {phaseId: percent}, adding up to 100), instead
//  of one choice for the whole page. The old page-level choice goes:
//    projects.setup_expense_scope, compound_lands.expense_share_percent,
//    project_setup_expenses.compound_land_id
//  Existing expenses are converted first, so nothing is lost:
//    - an expense of one phase  -> that phase 100%
//    - a whole-project expense  -> the phases' old percentages (or their
//                                  land shares, or an equal split)
// ══════════════════════════════════════════════════════════════════
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_setup_expenses', function (Blueprint $table) {
            $table->json('phase_shares')->nullable()->after('customized_rows');
        });

        $perProject = [];
        foreach (DB::table('project_setup_expenses')->orderBy('id')->get() as $e) {
            $phases = $perProject[$e->project_id] ??= DB::table('compound_lands')->where('project_id', $e->project_id)->orderBy('sort_order')->orderBy('id')->get();
            if ($phases->isEmpty()) {
                continue;
            }

            if ($e->compound_land_id) {
                $shares = [];
                foreach ($phases as $p) {
                    $shares[(string) $p->id] = $p->id == $e->compound_land_id ? 100 : 0;
                }
            } else {
                $old = $phases->mapWithKeys(fn ($p) => [(string) $p->id => (float) ($p->expense_share_percent ?? 0)]);
                if (round($old->sum(), 2) !== 100.0) {
                    $old = $phases->mapWithKeys(fn ($p) => [(string) $p->id => (float) ($p->land_share_percent ?? 0)]);
                }
                if (round($old->sum(), 2) !== 100.0) {
                    $n = $phases->count();
                    $each = floor(10000 / $n) / 100;
                    $old = $phases->values()->mapWithKeys(fn ($p, $i) => [(string) $p->id => $i === 0 ? round(100 - $each * ($n - 1), 2) : $each]);
                }
                $shares = $old->all();
            }

            DB::table('project_setup_expenses')->where('id', $e->id)->update(['phase_shares' => json_encode($shares)]);
        }

        Schema::table('project_setup_expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('compound_land_id');
        });
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('setup_expense_scope');
        });
        Schema::table('compound_lands', function (Blueprint $table) {
            $table->dropColumn('expense_share_percent');
        });
    }

    public function down(): void
    {
        Schema::table('compound_lands', function (Blueprint $table) {
            $table->decimal('expense_share_percent', 6, 2)->nullable();
        });
        Schema::table('projects', function (Blueprint $table) {
            $table->string('setup_expense_scope', 20)->default('whole');
        });
        Schema::table('project_setup_expenses', function (Blueprint $table) {
            $table->foreignId('compound_land_id')->nullable()->constrained('compound_lands')->cascadeOnDelete();
            $table->dropColumn('phase_shares');
        });
    }
};
