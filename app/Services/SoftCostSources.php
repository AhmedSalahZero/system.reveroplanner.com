<?php

// ══════════════════════════════════════════════════════════════════
//  SoftCostSources — gathers, from the other steps of the study, what a soft cost needs:
//
//    inventory  per phase, one SLICE for every property and use (residential, commercial …):
//               land share, built-up area, saleable area, units (frozen ones included), sales value
//               (frozen units bring none) and the construction cost of that slice
//    series     per phase: monthly construction cost, monthly sales, monthly cash collected, land cost
//
//  Nothing is stored: it is read on every request, so a later change in Properties, Construction or the
//  Sales Plan shows at once. Soft cost reads these steps and never changes them.
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

use App\Models\Project;
use App\Support\PropertyMeasures;

class SoftCostSources
{
    /** @return array{inventory: array, series: array} */
    public static function forProject(Project $project): array
    {
        $construction = ConstructionService::compute($project, $project->constructionPlans()->get()->map(fn ($p) => $p->toArray())->all());
        $built = collect($construction['phases'])->keyBy(fn ($ph) => (string) ($ph['id'] ?? 0));

        $landByPhase = self::landCost($project);
        $salesPlans = $project->salesPlans()->orderBy('sort')->orderBy('id')->get()->groupBy(fn ($p) => $p->compound_land_id ?? 0);

        $inventory = [];
        $series = [];
        foreach (self::phases($project) as $ph) {
            $pk = (string) ($ph['id'] ?? 0);
            $sales = SalesPlanInventory::forPhase($project, $ph['id']);

            ['prices' => $prices, 'unpriced' => $missing] = SalesPlanAllocator::prices($sales, $salesPlans->get($ph['id'] ?? 0, collect())->map(fn ($m) => $m->toPlan())->values()->all());

            $perType = [];   // building id => category => [units, sales (what can be sold), sales_all (with the landowner's units), unpriced…]
            foreach ($sales['unit_types'] as $t) {
                $x = &$perType[$t['building_id']][$t['project_type']];
                $x ??= ['units' => 0, 'sales' => 0.0, 'sales_all' => 0.0, 'unpriced' => false, 'unpriced_all' => false];
                $x['units'] += (int) $t['total'];
                $area = (int) $t['free'] * (float) $t['saleable_area_sqm'];
                $x['sales'] += $area * (float) $prices[$t['key']];
                $x['unpriced'] = $x['unpriced'] || ($area > 0 && isset($missing[$t['key']]));
                $area = (int) $t['total'] * (float) $t['saleable_area_sqm'];
                $x['sales_all'] += $area * (float) $prices[$t['key']];
                $x['unpriced_all'] = $x['unpriced_all'] || ($area > 0 && isset($missing[$t['key']]));
                unset($x);
            }

            $slices = [];
            $totalBua = 0.0;
            foreach ($ph['buildings'] as $b) {
                $cats = PropertyMeasures::byCategory(collect([$b]));
                foreach (array_keys($perType[$b->id] ?? []) as $c) {
                    $cats[$c] ??= ['bua' => 0.0, 'sellable' => 0.0];
                }
                $propBua = array_sum(array_column($cats, 'bua'));
                $propCost = (float) (collect($built[$pk]['properties'] ?? [])->firstWhere('id', (int) $b->id)['total'] ?? 0);
                foreach ($cats as $cat => $m) {
                    $slices[] = [
                        'building_id' => (int) $b->id, 'building_name' => (string) $b->name, 'category' => (string) $cat,
                        'bua' => (float) $m['bua'], 'sellable' => (float) $m['sellable'],
                        'units' => (int) ($perType[$b->id][$cat]['units'] ?? 0), 'sales' => round((float) ($perType[$b->id][$cat]['sales'] ?? 0), 2),
                        'sales_all' => round((float) ($perType[$b->id][$cat]['sales_all'] ?? 0), 2),
                        'unpriced' => $perType[$b->id][$cat]['unpriced'] ?? false, 'unpriced_all' => $perType[$b->id][$cat]['unpriced_all'] ?? false,
                        'land' => 0.0,
                        'construction' => $propBua > 0 ? round($propCost * (float) $m['bua'] / $propBua, 2) : 0.0,
                    ];
                    $totalBua += (float) $m['bua'];
                }
            }
            foreach ($slices as &$s) {
                $s['land'] = $totalBua > 0 ? round($ph['land_sqm'] * $s['bua'] / $totalBua, 2) : 0.0;
            }
            unset($s);

            $inventory[] = ['id' => $ph['id'], 'name' => $ph['name'], 'land_sqm' => $ph['land_sqm'], 'slices' => $slices];

            [$monthlySales, $monthlyCash] = self::salesSeries($project, $ph['id'], $sales, $salesPlans->get($ph['id'] ?? 0, collect()));
            $series[$pk] = [
                'construction' => $built[$pk]['work'] ?? [], 'sales' => $monthlySales, 'collection' => $monthlyCash,
                'land' => (float) ($landByPhase[$pk] ?? 0),
            ] + self::rentSeries($project, $ph['id']);
        }

        return ['inventory' => $inventory, 'series' => $series];
    }

    /** The phases with their properties (models) and land area. A study without phases is one phase. */
    private static function phases(Project $project): array
    {
        $with = ['floors.units', 'wholeUnit'];
        if ($project->setup_type === 'compound') {
            return $project->compoundLands()->with(['buildings' => fn ($q) => $q->with($with)])->orderBy('id')->get()
                ->map(fn ($l) => ['id' => (int) $l->id, 'name' => (string) $l->name, 'land_sqm' => (float) ($l->land_area_sqm ?? 0), 'buildings' => $l->buildings])->values()->all();
        }
        $project->loadMissing('land');

        return [['id' => null, 'name' => (string) $project->name, 'land_sqm' => (float) ($project->land?->land_area_sqm ?? 0), 'buildings' => $project->buildings()->with($with)->get()]];
    }

    /** The land money of each phase (only when the land is paid in cash). */
    private static function landCost(Project $project): array
    {
        if (! $project->land_pay_cash) {
            return [];
        }
        if ($project->setup_type === 'compound') {
            $lands = $project->compoundLands()->get();
            if ($project->land_mode === 'whole') {
                $total = (float) ($project->land()->first()?->total_land_cost ?? 0);
                $area = (float) $lands->sum('land_area_sqm');

                return $lands->mapWithKeys(fn ($l) => [(string) $l->id => $area > 0 ? round($total * (float) $l->land_area_sqm / $area, 2) : round($total / max(1, $lands->count()), 2)])->all();
            }

            return $lands->mapWithKeys(fn ($l) => [(string) $l->id => (float) $l->total_land_cost])->all();
        }

        return ['0' => (float) ($project->land()->first()?->total_land_cost ?? 0)];
    }

    /**
     * The phase's rent, month by month: `rent` earned and `rent_cash` collected (refundable deposits are left out),
     * and the share of each property in it (by the monthly rent of its units).
     *
     * @return array{rent: float[], rent_cash: float[], rent_by_building: array<int, float>}
     */
    private static function rentSeries(Project $project, ?int $phaseId): array
    {
        $due = [];
        $cash = [];
        $monthly = [];
        foreach (RentPlanService::computePhase($project, $phaseId) as $res) {
            foreach ($res['rent_due'] as $m => $v) {
                $due[$m] = ($due[$m] ?? 0.0) + $v;
            }
            foreach ($res['rent_cash'] as $m => $v) {
                $cash[$m] = ($cash[$m] ?? 0.0) + $v;
            }
            foreach ($res['inventory']['unit_types'] as $t) {
                $b = (int) $t['building_id'];
                $monthly[$b] = ($monthly[$b] ?? 0.0) + (float) ($res['rows'][$t['key']]['monthly'] ?? 0);
            }
        }
        $all = array_sum($monthly);

        return [
            'rent' => $due, 'rent_cash' => $cash,
            'rent_by_building' => $all > 0 ? array_map(fn ($v) => $v / $all, $monthly) : [],
        ];
    }

    /** The phase's monthly sales and cash collected, from its saved sales plans. @return array{0: float[], 1: float[]} */
    private static function salesSeries(Project $project, ?int $phaseId, array $inventory, $models): array
    {
        if ($models->isEmpty()) {
            return [[], []];
        }
        $plans = $models->map(fn ($m) => $m->toPlan())->values()->all();
        $res = SalesPlanService::computePhaseFrom($project, $inventory, $plans, null, ConstructionService::phaseProgress($project, $phaseId));
        $sales = $cash = [];
        foreach ($res['plans'] as $r) {
            foreach ($r['sales'] as $m => $v) {
                $sales[$m] = ($sales[$m] ?? 0.0) + $v;
            }
            foreach ($r['collections'] as $m => $v) {
                $cash[$m] = ($cash[$m] ?? 0.0) + $v;
            }
        }

        return [array_values($sales), array_values($cash)];
    }
}
