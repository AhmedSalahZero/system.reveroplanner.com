<?php

namespace App\Services;

use App\Models\Company;
use App\Support\StudyRemover;
use Illuminate\Support\Facades\DB;

/**
 * Removes a company for good: its studies, its settings lists and its users. All of it or nothing.
 *
 * Rows are removed in order, the ones that point at something before the thing they point at: MySQL can refuse
 * otherwise (error 1452). Super Admins belong to no company and are never touched.
 */
class CompanyRemover
{
    /** The company's own lists, in the order they can be removed once its studies are gone. */
    public const LISTS = [
        'price_adjustment_factors', 'property_banks', 'construction_activities', 'expense_items', 'governmental_expense_types',
        'floor_types', 'property_types', 'statistica_series', 'installment_collection_plans', 'service_types',
    ];

    public function remove(Company $company): void
    {
        DB::transaction(function () use ($company) {
            foreach (DB::table('projects')->where('company_id', $company->id)->orderBy('id')->get(['id', 'is_quick']) as $p) {
                DB::table('projects')->where('id', $p->id)->lockForUpdate()->value('id');       // a save in this study is over first, see OpenedVersion
                StudyRemover::empty((int) $p->id, (int) $company->id, (bool) $p->is_quick);
                DB::table('projects')->where('id', $p->id)->delete();
            }

            foreach (self::LISTS as $table) {
                DB::table($table)->where('company_id', $company->id)->delete();
            }

            $users = DB::table('users')->where('company_id', $company->id)->where('role', '!=', 'super_admin');
            $ids = (clone $users)->pluck('id');
            DB::table('sessions')->whereIn('user_id', $ids)->delete();
            DB::table('password_reset_tokens')->whereIn('email', (clone $users)->pluck('email'))->delete();
            DB::table('users')->whereIn('created_by', $ids)->update(['created_by' => null]);
            $users->delete();

            $company->forceDelete();
        });
    }
}
