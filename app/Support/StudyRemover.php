<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Empties a study before its own row is deleted.
 *
 * The database links would remove most of this by themselves, but MySQL refuses when a row points at both the study and
 * one of its phases (error 1452), so the rows are removed here, in order: whatever points at a phase goes before the phases.
 */
class StudyRemover
{
    /** Every table that holds rows of a study. The phases (compound_lands) stay last. */
    public const TABLES = [
        'construction_plans', 'soft_cost_plans', 'sales_plans', 'rent_plans', 'project_land_uses',
        'project_land_sales_shares', 'project_land_unit_swaps', 'price_adjustment_factors',
        'price_cards', 'project_buildings', 'project_lands', 'project_setup_expenses', 'project_funding', 'project_valuation',
        'compound_lands',
    ];

    /** Old tables, removed once they are empty: an installation that still has rows in them keeps them. */
    private const OLD_TABLES = ['project_service_items', 'project_shared_service_items'];

    public static function empty(int $projectId, int $companyId, bool $isQuick): void
    {
        foreach (self::TABLES as $table) {
            DB::table($table)->where('project_id', $projectId)->delete();
        }

        foreach (self::OLD_TABLES as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->where('project_id', $projectId)->delete();
            }
        }

        if ($isQuick) {       // the payment plans a quick study made for itself
            DB::table('installment_collection_plans')->where('company_id', $companyId)->where('name', 'like', "QS{$projectId} %")->delete();
        }
    }
}
