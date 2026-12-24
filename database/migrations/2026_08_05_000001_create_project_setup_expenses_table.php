<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Governmental & Setup Expenses get their own page and their own table.
//
//  One list per project. With phases the user chooses:
//    'whole'     — enter the expenses once for the whole project, then give
//                  each phase a percentage (compound_lands.expense_share_percent)
//    'per_phase' — each phase has its own list (compound_land_id is set)
//
//  The expenses already entered on the land pages are copied across, so
//  nothing is lost. The old tables stay in the database, untouched.
// ══════════════════════════════════════════════════════════════════
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_setup_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('compound_land_id')->nullable()->constrained('compound_lands')->cascadeOnDelete();

            $table->string('name');
            $table->foreignId('governmental_expense_type_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('month_offset')->default(0);
            $table->decimal('basis_percent', 6, 2)->nullable();
            $table->decimal('amount', 15, 2)->default(0);

            $table->enum('payment_mode', ['cash', 'installments', 'customized'])->default('cash');
            $table->unsignedInteger('cash_month_offset')->nullable();
            $table->foreignId('installment_plan_id')->nullable()->constrained('installment_collection_plans')->nullOnDelete();
            $table->unsignedInteger('installment_start_month_offset')->nullable();
            $table->json('customized_rows')->nullable();

            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->string('setup_expense_scope', 20)->default('whole')->after('land_mode');
        });
        Schema::table('compound_lands', function (Blueprint $table) {
            $table->decimal('expense_share_percent', 6, 2)->nullable();
        });

        $cols = ['name', 'governmental_expense_type_id', 'month_offset', 'basis_percent', 'amount', 'payment_mode',
            'cash_month_offset', 'installment_plan_id', 'installment_start_month_offset', 'customized_rows', 'sort_order'];

        // Whole-project / single-land expenses -> project level
        $wholeProjects = [];
        foreach (DB::table('project_land_expenses')->orderBy('id')->get() as $e) {
            $projectId = DB::table('project_lands')->where('id', $e->project_land_id)->value('project_id');
            if (!$projectId) {
                continue;
            }
            $row = ['project_id' => $projectId, 'compound_land_id' => null, 'created_at' => now(), 'updated_at' => now()];
            foreach ($cols as $c) {
                $row[$c] = $e->{$c};
            }
            DB::table('project_setup_expenses')->insert($row);
            $wholeProjects[$projectId] = true;
        }

        // Phase expenses: stay with their phase, unless the project also has whole-land
        // expenses (then everything becomes project level so no money is lost).
        $phaseProjects = [];
        foreach (DB::table('compound_land_expenses')->orderBy('id')->get() as $e) {
            $projectId = DB::table('compound_lands')->where('id', $e->compound_land_id)->value('project_id');
            if (!$projectId) {
                continue;
            }
            $perPhase = empty($wholeProjects[$projectId]);
            $row = ['project_id' => $projectId, 'compound_land_id' => $perPhase ? $e->compound_land_id : null, 'created_at' => now(), 'updated_at' => now()];
            foreach ($cols as $c) {
                $row[$c] = $e->{$c};
            }
            DB::table('project_setup_expenses')->insert($row);
            if ($perPhase) {
                $phaseProjects[$projectId] = true;
            }
        }
        foreach (array_keys($phaseProjects) as $projectId) {
            DB::table('projects')->where('id', $projectId)->update(['setup_expense_scope' => 'per_phase']);
        }
    }

    public function down(): void
    {
        Schema::table('compound_lands', function (Blueprint $table) {
            $table->dropColumn('expense_share_percent');
        });
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('setup_expense_scope');
        });
        Schema::dropIfExists('project_setup_expenses');
    }
};
