<?php

// ══════════════════════════════════════════════════════════════════
//  SalesPlanService
//
//  Puts the three parts together for ONE selling phase (and, with computePhase(),
//  for ALL the sales plans of that phase at once):
//    SalesPlanInventory (what exists)  →  SalesPlanBuilder (what is for sale, worth what)
//    →  SalesPlanEngine (when it sells, when the cash arrives).
//
//  The Sales Plan page asks it for a live preview while the user types, and
//  the Results step will ask it for the same numbers later — one place only.
//
//  When sales start by construction progress the start month comes from the
//  Construction step ($constructionMonth = the month the phase reaches the
//  typed %). Until that step exists the typed "months after the phase starts"
//  is used and the result says so (launch_pending = true).
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

use App\Models\InstallmentCollectionPlan;
use App\Models\Project;
use App\Models\SalesPlan;

class SalesPlanService
{
    public static function compute(Project $project, ?int $phaseId, array $plan, ?int $constructionMonth = null, ?array $progress = null, bool $withCohorts = false): array
    {
        $plan = $plan + SalesPlan::defaults();
        $inventory = SalesPlanInventory::forPhase($project, $phaseId);

        return self::computeFrom($project, $inventory, $plan, $constructionMonth, $progress, $withCohorts);
    }

    /**
     * Every sales plan of one phase, plus the phase total.
     *
     * Each plan sees only its own categories and properties and only the units the OTHER plans
     * left (SalesPlanAllocator). The phase total adds the plans up; what no plan sells is kept for rent.
     *
     * @param  array  $plans  the plans' settings, in order (each may carry categories / building_ids)
     * @return array{plans: array, total: array}
     */
    public static function computePhase(Project $project, ?int $phaseId, array $plans, ?int $constructionMonth = null, ?array $progress = null, bool $withCohorts = false): array
    {
        return self::computePhaseFrom($project, SalesPlanInventory::forPhase($project, $phaseId), $plans, $constructionMonth, $progress, $withCohorts);
    }

    public static function computePhaseFrom(Project $project, array $inventory, array $plans, ?int $constructionMonth = null, ?array $progress = null, bool $withCohorts = false): array
    {
        return \App\Support\Calculated::once('SalesPlanService.computePhaseFrom', $project, [$inventory, $plans, $constructionMonth, $progress, $withCohorts],
            static fn () => self::computePhaseFromFresh($project, $inventory, $plans, $constructionMonth, $progress, $withCohorts));
    }

    private static function computePhaseFromFresh(Project $project, array $inventory, array $plans, ?int $constructionMonth = null, ?array $progress = null, bool $withCohorts = false): array
    {
        $plans = array_values(array_map(fn (array $p) => $p + SalesPlan::defaults(), $plans));
        $alloc = SalesPlanAllocator::allocate($inventory, $plans);

        $results = [];
        foreach ($plans as $i => $plan) {
            $avail = ($plan['pricing_mode'] ?? 'unit') === 'unit' ? ($alloc['available'][$i] ?? []) : null;
            $view = SalesPlanInventory::scoped($inventory, $plan['categories'] ?? null, $plan['building_ids'] ?? null, $avail);
            $res = self::computeFrom($project, $view, $plan, $constructionMonth, $progress, $withCohorts);
            $res['view'] = $view;
            $results[] = $res;
        }

        return ['plans' => $results, 'total' => self::combine($inventory, $results, $alloc['rent'])];
    }

    /** The phase total of several plans' results. */
    public static function combine(array $inventory, array $results, array $rent): array
    {
        $totals = ['sales_today' => 0.0, 'sales_booked' => 0.0, 'collected' => 0.0, 'collected_in_study' => 0.0, 'collected_after' => 0.0, 'agent' => 0.0];
        $counts = ['units_sale' => 0, 'area_sale' => 0.0, 'value_today' => 0.0];
        $years = [];
        $start = null;
        $end = null;
        $last = null;
        $pending = false;
        $planTotals = [];

        foreach ($results as $r) {
            foreach ($totals as $k => $_) {
                $totals[$k] += (float) ($r['totals'][$k] ?? 0);
            }
            $counts['units_sale'] += (int) $r['counts']['units_sale'];
            $counts['area_sale'] += (float) $r['counts']['area_sale'];
            $counts['value_today'] += (float) $r['counts']['value_today'];
            foreach ($r['yearly'] as $y) {
                $years[$y['year']] ??= ['year' => $y['year'], 'sales' => 0.0, 'collections' => 0.0, 'agent_paid' => 0.0];
                $years[$y['year']]['sales'] += $y['sales'];
                $years[$y['year']]['collections'] += $y['collections'];
                $years[$y['year']]['agent_paid'] += $y['agent_paid'];
            }
            if ((float) $r['counts']['value_today'] > 0 || (int) $r['counts']['units_sale'] > 0) {
                $start = $start === null ? $r['sales_start'] : min($start, $r['sales_start']);
                $end = $end === null ? $r['sales_end'] : max($end, $r['sales_end']);
            }
            if ($r['last_cash_month'] !== null) {
                $last = $last === null ? $r['last_cash_month'] : max($last, $r['last_cash_month']);
            }
            $pending = $pending || $r['launch_pending'];
            foreach ($r['plan_totals'] as $pt) {
                $planTotals[] = $pt;
            }
        }
        ksort($years);

        $frozenUnits = (int) array_sum(array_map(fn ($t) => (int) $t['frozen'], $inventory['unit_types']));
        $frozenArea = array_sum(array_map(fn ($t) => (int) $t['frozen'] * (float) $t['saleable_area_sqm'], $inventory['unit_types']));
        $rentUnits = 0.0;
        $rentArea = 0.0;
        foreach ($inventory['unit_types'] as $t) {
            $left = (float) ($rent[$t['key']] ?? 0);
            $rentUnits += $left;
            $rentArea += $left * (float) $t['saleable_area_sqm'];
        }

        $totals = array_map(fn ($v) => round($v, 2), $totals);
        $totals['price_factor_at_start'] = $totals['sales_today'] > 0 ? round($totals['sales_booked'] / $totals['sales_today'], 6) : 1.0;

        return [
            'counts' => [
                'units_sale' => $counts['units_sale'], 'units_rent' => (int) round($rentUnits),
                'area_sale' => round($counts['area_sale'], 2), 'area_rent' => round($rentArea, 2),
                'units_frozen' => $frozenUnits, 'area_frozen' => round($frozenArea, 2),
                'value_today' => round($counts['value_today'], 2),
                'avg_price_per_sqm' => $counts['area_sale'] > 0 ? round($counts['value_today'] / $counts['area_sale'], 2) : null,
            ],
            'totals' => $totals,
            'yearly' => array_values(array_map(fn ($y) => [
                'year' => $y['year'], 'sales' => round($y['sales'], 2), 'collections' => round($y['collections'], 2), 'agent_paid' => round($y['agent_paid'], 2),
            ], $years)),
            'sales_start' => $start, 'sales_end' => $end, 'last_cash_month' => $last,
            'launch_pending' => $pending, 'plan_totals' => $planTotals,
        ];
    }

    /** Same as compute(), for a caller that already has the inventory. */
    public static function computeFrom(Project $project, array $inventory, array $plan, ?int $constructionMonth = null, ?array $progress = null, bool $withCohorts = false): array
    {
        $plan = $plan + SalesPlan::defaults();
        $built = SalesPlanBuilder::build($inventory, $plan);

        // The payment plans in use, with their events (months counted from the sale).
        $ids = collect($built['lines'])->pluck('plan_id')->filter()->unique()->values();
        $plans = InstallmentCollectionPlan::where('company_id', $project->company_id)->whereIn('id', $ids)->get()->keyBy('id');

        $lines = [];
        foreach ($built['lines'] as $l) {
            $p = $l['plan_id'] ? $plans->get($l['plan_id']) : null;
            $events = $p ? SalesPlanEngine::normaliseTypedEvents(InstallmentCollectionPlanScheduler::expandToWeightedPeriods($p)) : [];
            // the unit is delivered when the plan's delivery payment starts, counted from the sale (null = the plan has none)
            $deliveryOffset = $p && $p->has_delivery && (float) $p->delivery_pct > 0 && (int) $p->delivery_count > 0 ? (int) $p->delivery_start_month : null;
            $lines[] = [
                'delivery_offset' => $deliveryOffset,
                'label'   => $p?->name ?? '',
                'plan_id' => $p?->id,
                'value'   => (float) $l['value'],
                'events'  => $events,
                'plan_total_percent' => round(array_sum(array_column($events, 'pct')), 2),
            ];
        }

        [$salesStart, $pending] = self::salesStart($plan, $constructionMonth, $progress);
        $reached = ($plan['launch_mode'] ?? 'date') === 'construction' && ! $pending ? $salesStart - (int) $plan['launch_wait_months'] : null;

        $result = SalesPlanEngine::compute([
            'start_month'     => $project->start_month?->format('Y-m') ?? now()->format('Y-m'),
            'duration_months' => (int) $project->duration_months,
            'sales_start'     => $salesStart,
            'period'          => (int) $plan['sales_period_months'],
            'spread'          => (string) $plan['spread'],
            'yearly'          => (array) ($plan['yearly_percents'] ?? []),
            'sell_through'    => (float) $plan['sell_through_percent'],
            'rise_percent'    => (float) $plan['price_rise_percent'],
            'rise_every'      => (int) $plan['price_rise_every_months'],
            'agent_percent'   => (float) $plan['agent_percent'],
            'agent_base'      => (string) $plan['agent_base'],
            'agent_pay'       => (string) $plan['agent_pay'],
            'lines'           => $lines,
            'with_cohorts'    => $withCohorts,
        ]);

        return [
            'counts'          => $built['counts'],
            'rows'            => $built['rows'],
            'launch_pending'  => $pending,
            'construction_month' => $reached,
            'sales_start'     => $salesStart,
            'plan_totals'     => array_map(fn ($l) => ['plan_id' => $l['plan_id'], 'label' => $l['label'], 'percent' => $l['plan_total_percent'], 'value' => $l['value']], $lines),
        ] + $result;
    }

    /**
     * @param  ?int    $constructionMonth  the month the phase reaches the typed % (already worked out), or null
     * @param  ?array  $progress           the phase's cumulative construction % by month (ConstructionService::phaseProgress), or null when no construction plan covers the phase
     * @return array{0: int, 1: bool} the month sales start, and whether it is only a stand-in for the construction month
     */
    public static function salesStart(array $plan, ?int $constructionMonth = null, ?array $progress = null): array
    {
        $typed = (int) $plan['phase_start_month'] + (int) $plan['sales_start_after'];

        if (($plan['launch_mode'] ?? 'date') !== 'construction') {
            return [$typed, false];
        }

        if ($constructionMonth === null && $progress !== null) {
            $constructionMonth = ConstructionPlanEngine::monthReaching($progress, (float) ($plan['launch_progress_percent'] ?? 0));
        }

        if ($constructionMonth === null) {
            return [$typed, true];
        }

        return [$constructionMonth + (int) $plan['launch_wait_months'], false];
    }
}
