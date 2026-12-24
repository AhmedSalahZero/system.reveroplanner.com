<?php

// ══════════════════════════════════════════════════════════════════
//  PlanTables
//
//  The lists and the period tables of the Sales Plan and the Rent Plan. Nothing is calculated
//  differently here: the figures come from the same engines as the statements, only laid out
//  month by month (or by calendar year), for the whole study, one phase or one sales plan.
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

use App\Models\InstallmentCollectionPlan;
use App\Models\Project;
use App\Models\RentPlan;
use App\Models\SalesPlan;

class PlanTables
{
    /** The columns of each table, in order. */
    public const COLUMNS = [
        'sales' => [
            'schedule'    => ['units', 'area', 'value'],
            'collections' => ['down', 'installments', 'delivery', 'maintenance', 'collected'],
        ],
        'rent' => [
            'schedule'    => ['units_leased', 'area_leased', 'earned'],
            'collections' => ['received', 'deposit_in', 'deposit_out', 'net'],
        ],
    ];

    /** Columns that say how much there IS at the end of a period (not what happened in it). */
    private const STOCKS = ['units_leased', 'area_leased'];

    private const KINDS = [
        'signing' => 'down', 'reservation' => 'down', 'installment' => 'installments', 'annual' => 'installments',
        'delivery' => 'delivery', 'maintenance' => 'maintenance',
    ];

    /**
     * Every SAVED sales plan of the study, with what it sells and collects month by month.
     *
     * @return array<int, array>
     */
    public static function salesPlans(Project $project): array
    {
        $names = InstallmentCollectionPlan::where('company_id', $project->company_id)->pluck('name', 'id');
        $saved = $project->salesPlans()->orderBy('sort')->orderBy('id')->get()->groupBy(fn (SalesPlan $p) => $p->compound_land_id ?? 0);
        $out = [];

        foreach (SalesPlanInventory::phases($project) as $ph) {
            $models = $saved->get($ph['id'] ?? 0);
            if (! $models) {
                continue;
            }
            $plans = $models->map(fn (SalesPlan $m) => $m->toPlan() + SalesPlan::defaults())->values()->all();
            $result = SalesPlanService::computePhaseFrom(
                $project, SalesPlanInventory::forPhase($project, $ph['id']), $plans, null,
                ConstructionService::phaseProgress($project, $ph['id']), true
            );

            foreach ($models->values() as $i => $model) {
                $r = $result['plans'][$i];
                $plan = $plans[$i];
                $months = [];
                $add = function (int $m, string $key, float $v) use (&$months) {
                    $months[$m][$key] = ($months[$m][$key] ?? 0.0) + $v;
                };

                // units and area follow the selling pace; whole numbers that add up to the total
                $sold = max(0.0, min(100.0, (float) $plan['sell_through_percent'])) / 100;
                $weights = SalesPlanEngine::weights((string) $plan['spread'], (int) $plan['sales_period_months'], (array) ($plan['yearly_percents'] ?? []));
                foreach (['units' => (float) $r['counts']['units_sale'], 'area' => (float) $r['counts']['area_sale']] as $key => $total) {
                    $run = 0.0;
                    $given = 0;
                    foreach ($weights as $k => $w) {
                        $run += $total * $sold * $w;
                        $step = (int) round($run) - $given;
                        $given += $step;
                        if ($step !== 0) {
                            $add((int) $r['sales_start'] + $k, $key, $step);
                        }
                    }
                }

                foreach ($r['cohorts'] ?? [] as $c) {
                    $add((int) $c['sale_month'], 'value', (float) $c['value']);
                    foreach ($c['events'] as $e) {
                        $part = (float) $c['value'] * (float) $e['pct'] / 100;
                        $m = (int) $c['sale_month'] + (int) $e['month'];
                        $add($m, self::KINDS[$e['type'] ?? 'signing'] ?? 'installments', $part);     // no payment plan: paid when sold
                        $add($m, 'collected', $part);
                    }
                }

                $out[] = [
                    'id' => $model->id, 'name' => $model->name, 'phase_id' => $ph['id'], 'phase_name' => $ph['name'],
                    'units' => (int) round((float) $r['counts']['units_sale'] * $sold),
                    'value' => round((float) $r['totals']['sales_booked'], 2),
                    'collected' => round((float) $r['totals']['collected'], 2),
                    'first_sale' => (int) $r['sales_start'], 'last_sale' => (int) $r['sales_end'],
                    'payment_plan' => $names[$plan['installment_plan_id'] ?? 0] ?? null,
                    'months' => $months,
                ];
            }
        }

        return $out;
    }

    /**
     * One entry per saved rent plan, phase by phase.
     *
     * @return array<int, array>
     */
    public static function rentPlans(Project $project): array
    {
        $names = $project->rentPlans()->get()->values()->mapWithKeys(fn (RentPlan $p, $i) => [$p->id => $p->name ?: 'Rent plan ' . ($i + 1)]);
        $out = [];

        foreach (SalesPlanInventory::phases($project) as $ph) {
            foreach (RentPlanService::computePhase($project, $ph['id']) as $id => $r) {
                $plan = $r['plan'];
                $weights = SalesPlanEngine::weights((string) $plan['spread'], max(1, min((int) $plan['leasing_period_months'], 240)));
                $units = (float) $r['counts']['units_rent'];
                $area = (float) $r['counts']['area_rent'];
                $share = 0.0;
                $months = [];
                for ($m = 0; $m < (int) $r['months']; $m++) {
                    $share = min(1.0, $share + ($weights[$m - (int) $r['rent_start']] ?? 0.0));
                    $months[$m] = [
                        'units_leased' => round($units * $share), 'area_leased' => round($area * $share),
                        'earned' => (float) $r['rent_due'][$m], 'received' => (float) $r['rent_cash'][$m],
                        'deposit_in' => (float) $r['deposit_in'][$m], 'deposit_out' => (float) $r['deposit_out'][$m],
                        'net' => (float) $r['rent_cash'][$m] + (float) $r['deposit_in'][$m] - (float) $r['deposit_out'][$m],
                    ];
                }
                $out[] = [
                    'id' => $id, 'name' => $names[$id], 'phase_id' => $ph['id'], 'phase_name' => $ph['name'],
                    'units' => (int) $units,
                    'yearly_rent' => (float) $r['totals']['yearly_today'],
                    'first_rent' => $r['first_rent_month'],
                    'fully_leased' => $units > 0 ? (int) $r['fully_leased_month'] : null,
                    'collection' => $plan['collection'],
                    'increase' => (float) $plan['rent_increase_percent'],
                    'months' => $months,
                ];
            }
        }

        return $out;
    }

    /**
     * One table, ready for the page and for Excel.
     *
     * @param  'sales'|'rent'            $kind
     * @param  'schedule'|'collections'  $report
     * @param  string  $scope  all · phase-<id> · plan-<id>
     * @param  'monthly'|'yearly'        $view
     */
    public static function table(Project $project, string $kind, string $report, string $scope = 'all', string $view = 'yearly'): array
    {
        $sources = $kind === 'sales' ? self::salesPlans($project) : self::rentPlans($project);
        $phaseOf = fn (array $s) => (int) $s['phase_id'];

        $phases = SalesPlanInventory::phases($project);
        $scopes = [['value' => 'all', 'label' => null]];
        if (count($phases) > 1) {
            foreach ($phases as $ph) {
                $scopes[] = ['value' => 'phase-' . (int) $ph['id'], 'label' => $ph['name']];
            }
        }
        foreach ($sources as $s) {
            $label = count($phases) > 1 ? $s['name'] . ' — ' . $s['phase_name'] : $s['name'];
            $scopes[] = ['value' => 'plan-' . $s['id'], 'label' => $label];
        }
        if (! in_array($scope, array_column($scopes, 'value'), true)) {
            $scope = 'all';
        }
        $view = $view === 'monthly' ? 'monthly' : 'yearly';
        $columns = self::COLUMNS[$kind][$report];

        $months = [];
        foreach ($sources as $s) {
            if (($scope !== 'all' && str_starts_with($scope, 'phase-') && $scope !== 'phase-' . $phaseOf($s))
                || (str_starts_with($scope, 'plan-') && $scope !== 'plan-' . $s['id'])) {
                continue;
            }
            foreach ($s['months'] as $m => $values) {
                foreach ($columns as $c) {
                    $months[$m][$c] = ($months[$m][$c] ?? 0.0) + (float) ($values[$c] ?? 0);
                }
            }
        }
        ksort($months);
        $used = array_keys(array_filter($months, fn ($v) => (bool) array_filter($v, fn ($x) => abs($x) > 0.005)));

        $rows = [];
        if ($used !== []) {
            $start = SalesPlanEngine::monthIndex(StudyService::startYm($project));
            $blank = array_fill_keys($columns, 0.0);
            for ($m = min($used); $m <= max($used); $m++) {
                $at = $start + $m;
                $period = $view === 'monthly' ? sprintf('%02d/%d', $at % 12 + 1, intdiv($at, 12)) : (string) intdiv($at, 12);
                $rows[$period] ??= $blank;
                foreach ($columns as $c) {
                    $v = (float) ($months[$m][$c] ?? 0);
                    $rows[$period][$c] = in_array($c, self::STOCKS, true) ? $v : $rows[$period][$c] + $v;
                }
            }
        }

        $total = [];
        foreach ($columns as $c) {
            $total[$c] = in_array($c, self::STOCKS, true) ? null : round(array_sum(array_column($rows, $c)), 2);
        }
        $list = [];
        foreach ($rows as $period => $values) {
            $list[] = ['period' => (string) $period, 'values' => array_map(fn ($v) => round($v, 2), $values)];
        }

        return ['columns' => $columns, 'rows' => $list, 'total' => $total, 'scopes' => $scopes, 'scope' => $scope, 'view' => $view];
    }
}
