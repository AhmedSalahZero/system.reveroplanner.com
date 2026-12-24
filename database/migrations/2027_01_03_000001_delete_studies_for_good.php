<?php

use App\Support\StudyRemover;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Deleting a study now removes it for good. The studies deleted before this were only hidden: they are removed here,
 * with everything entered in them. THIS CANNOT BE UNDONE.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('projects', 'deleted_at')) {
            return;
        }

        foreach (DB::table('projects')->whereNotNull('deleted_at')->get(['id', 'company_id', 'is_quick']) as $p) {
            DB::transaction(function () use ($p) {
                StudyRemover::empty((int) $p->id, (int) $p->company_id, (bool) $p->is_quick);
                DB::table('projects')->where('id', $p->id)->delete();
            });
        }

        Schema::table('projects', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }

    /** Brings the column back, not the studies. */
    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->softDeletes();
        });
    }
};
