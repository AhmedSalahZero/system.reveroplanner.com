<?php

// ══════════════════════════════════════════════════════════════════
//  InstallmentPlanUsage
//
//  Which studies use a saved payment (installment) plan. A plan that is in use must not be deleted:
//  the sales that point at it would silently be counted as 100% cash on signing.
//
//  Looked for in: the sales plans (the phase's plan and the plan of any row), the land and the
//  phase lands paid by installments, and the governmental & setup expenses paid by installments.
//  Deleted studies do not count.
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

use App\Models\InstallmentCollectionPlan;
use App\Models\Project;
use Illuminate\Support\Facades\DB;

class InstallmentPlanUsage
{
    /** @return string[] names of the studies that use the plan */
    public static function studies(InstallmentCollectionPlan $plan): array
    {
        $id = (int) $plan->id;
        $ids = [];

        foreach (['project_lands', 'compound_lands', 'project_setup_expenses'] as $table) {
            $ids = array_merge($ids, DB::table($table)
                ->where('installment_plan_id', $id)->where('payment_mode', 'installments')
                ->pluck('project_id')->all());
        }

        $sales = DB::table('sales_plans')
            ->join('projects', 'projects.id', '=', 'sales_plans.project_id')
            ->where('projects.company_id', $plan->company_id)
            ->get(['sales_plans.project_id', 'sales_plans.installment_plan_id', 'unit_rows', 'property_rows', 'use_rows']);
        foreach ($sales as $row) {
            $used = (int) $row->installment_plan_id === $id;
            foreach (['unit_rows', 'property_rows', 'use_rows'] as $column) {
                foreach ((array) json_decode((string) $row->{$column}, true) as $line) {
                    $used = $used || (int) ($line['installment_plan_id'] ?? 0) === $id;
                }
            }
            if ($used) {
                $ids[] = $row->project_id;
            }
        }

        return Project::where('company_id', $plan->company_id)->whereIn('id', array_unique($ids))
            ->orderBy('name')->pluck('name')->all();
    }
}
