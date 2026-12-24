<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Magic ReveroPlanner — Add admin_user_limit + created_by to users
//
//  Ports the open item flagged in the roadmap: vero-property lets a
//  Company Admin be given an OPTIONAL cap on how many users THEY
//  personally can create ("how many users can this specific Company
//  Admin create"). Two columns are needed to support this:
//
//    admin_user_limit → only meaningful when role = company_admin.
//                        Null = unlimited (the default — most
//                        Company Admins won't have a cap at all).
//    created_by        → which user actually created this account.
//                        Needed to count "how many has this specific
//                        admin created so far" against their limit —
//                        without this we could only count company-
//                        wide totals, not per-admin ones.
//
//  Deliberately NOT porting vero-property's other rule — a hardcoded
//  "max 3 Company Admins per company" cap — since that wasn't part
//  of what was asked for here. Worth a separate decision later if
//  wanted.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('admin_user_limit')->nullable()->after('job_title');
            $table->foreignId('created_by')->nullable()->after('company_id')
                ->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn('admin_user_limit');
        });
    }
};
