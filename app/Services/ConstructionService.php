<?php

// ══════════════════════════════════════════════════════════════════
//  ConstructionService — every construction plan of a study, put together.
//
//  computeFrom() is pure (no database): it takes the inventory (phases and properties with their
//  built-up area), the plans as typed, and the price factors with their typed prices.
//  compute() only gathers those from the database.
//
//  For each plan:  area of its scope → base cost → monthly work and cash (ConstructionPlanEngine)
//                  → how the cost is shared between phases and properties (ConstructionAllocator).
//  Every plan has ONE timing, so each phase takes the same share of every month of that plan.
//  Per phase it then adds all its plans: cost, cost per m², and the cumulative % done by month
//  (what a sales plan that launches "by construction progress" reads).
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

use App\Models\Project;

class ConstructionService
{
    public static function compute(Project $project, array $plans): array
    {
        return \App\Support\Calculated::once('ConstructionService.compute', $project, [$plans],
            static fn () => self::computeFresh($project, $plans));
    }

    private static function computeFresh(Project $project, array $plans): array
    {
        $factors = \App\Models\PriceAdjustmentFactor::where('project_id', $project->id)->with('series.entries')->get()
            ->map(fn ($f) => [
                'id' => (int) $f->id, 'base_price' => (float) $f->base_price, 'base_date' => $f->base_date?->format('Y-m-d'),
                'tolerance_percent' => (float) $f->tolerance_percent,
                'entries' => $f->series ? $f->series->entries->map(fn ($e) => ['date' => $e->entry_date->format('Y-m-d'), 'value' => (float) $e->value])->all() : [],
            ])->keyBy('id')->all();

        $start = ($project->start_month ?? now())->format('Y-m') . '-01';

        // a what-if on the construction cost changes every rate (soft costs that are a % of construction follow)
        if (\App\Support\WhatIf::cost() !== 1.0) {
            $plans = array_map(fn ($p) => ['rate' => (float) ($p['rate'] ?? 0) * \App\Support\WhatIf::cost()] + $p, array_values($plans));
        }

        $inventory = ConstructionInventory::forProject($project);
        // the prices are read only when a cost is shared by them
        if (array_filter($plans, fn ($p) => ($p['scope'] ?? '') === 'project' && ($p['allocation_base'] ?? '') === 'sales')) {
            foreach ($inventory as $i => $ph) {
                $weight = SalesPlanInventory::salesWeight($project, $ph['id']);
                $inventory[$i]['sales'] = $weight['value'];
                $inventory[$i]['unpriced'] = $weight['unpriced'];
            }
        }

        return self::computeFrom($inventory, $plans, $factors, $start, (int) ($project->duration_months ?: 60));
    }

    /** The cumulative % of the work done by month for one phase (null when no plan covers it). */
    public static function phaseProgress(Project $project, ?int $phaseId): ?array
    {
        // Roads, a clubhouse … are not the buildings going up, so they do not count toward the launch %.
        $plans = $project->constructionPlans()->where('kind', '!=', 'service')->get()->map(fn ($p) => $p->toArray())->all();
        if ($plans === []) {
            return null;
        }
        $r = self::compute($project, $plans);
        // A phase without selling prices takes no part of a cost shared by sales, but the same work builds it:
        // its months are read as if that cost was shared by area.
        $shared = array_filter($r['plans'], fn ($p) => ($plans[$p['index']]['scope'] ?? '') === 'project' && ($plans[$p['index']]['allocation_base'] ?? '') === 'sales'
            && (float) ($p['phase_ratio'][(string) ($phaseId ?? 0)] ?? 0) <= 0);
        if ($shared !== []) {
            foreach ($shared as $p) {
                $plans[$p['index']]['allocation_base'] = 'bua';
            }
            $r = self::compute($project, $plans);
        }
        foreach ($r['phases'] as $ph) {
            if ($ph['id'] === $phaseId) {
                return $ph['total'] > 0 ? $ph['cumulative_percent'] : null;
            }
        }

        return null;
    }

    /**
     * @param  array  $inventory  ConstructionInventory::forProject()
     * @param  array  $plans      plans as typed (see ConstructionPlanEngine::DEFAULTS for the keys)
     * @param  array  $factors    id => {base_price, base_date, tolerance_percent, entries: [{date, value}]}
     */
    public static function computeFrom(array $inventory, array $plans, array $factors, string $studyStart, int $studyMonths): array
    {
        $plans = array_values($plans);
        $out = [];
        $warnings = [];

        foreach ($plans as $i => $p) {
            $p = $p + ConstructionPlanEngine::DEFAULTS;
            $isService = ($p['kind'] ?? 'building') === 'service';
            $scope = $p['scope'];
            $balance = array_values(array_filter((array) $p['balance_rows'], fn ($r) => (float) ($r['percent'] ?? 0) > 0));

            // ── the area this plan builds ──
            $targets = [];      // phase key => numbers, for sharing between phases
            $propsByPhase = []; // phase key => [property rows used]
            foreach ($inventory as $ph) {
                if ($scope === 'phase' && $ph['id'] !== ($p['compound_land_id'] === null ? null : (int) $p['compound_land_id'])) {
                    continue;
                }
                $props = $ph['properties'];
                if ($scope === 'property') {
                    if ($ph['id'] !== ($p['compound_land_id'] === null ? null : (int) $p['compound_land_id'])) {
                        continue;
                    }
                    $props = array_values(array_filter($props, fn ($x) => $x['id'] === (int) $p['building_id']));
                    if ($props === []) {
                        continue;
                    }
                }
                $key = (string) ($ph['id'] ?? 0);
                $propsByPhase[$key] = $props;
                $targets[$key] = [
                    'bua' => array_sum(array_column($props, 'bua')), 'sellable' => array_sum(array_column($props, 'sellable')),
                    'units' => array_sum(array_column($props, 'units')), 'land' => $scope === 'property' ? 0.0 : (float) $ph['land_sqm'], 'sales' => (float) ($ph['sales'] ?? 0),
                ];
            }
            $bua = array_sum(array_column($targets, 'bua'));
            $units = array_sum(array_column($targets, 'units'));
            // A service item is typed as an area and a rate (or a lump sum); a building plan is costed on what it builds.
            $base = $isService
                ? ($p['cost_mode'] === 'lump_sum' ? (float) $p['rate'] : (float) $p['rate'] * (float) ($p['quantity_sqm'] ?? 0))
                : ConstructionAllocator::baseCost((string) $p['cost_mode'], (float) $p['rate'], (float) $bua, (float) $units);

            // ── how it is shared between phases ──
            if ($scope === 'project') {
                $manual = [];
                foreach ((array) $p['manual_split'] as $k => $v) {
                    $manual[(string) ($k === '' ? 0 : $k)] = (float) $v;
                }
                $alloc = ConstructionAllocator::allocate($base, $targets, (string) $p['allocation_base'], $manual);
                $phaseAmounts = $alloc['shares'];
                $fallback = $alloc['fallback'];
            } else {
                $phaseAmounts = array_map(fn () => $base, $targets);   // one phase only
                $fallback = false;
            }
            // shared by sales: the phases that have units without a price
            $unpriced = [];
            if ($scope === 'project' && $p['allocation_base'] === 'sales' && ! $fallback && count($targets) > 1) {
                $unpriced = array_values(array_column(array_filter($inventory, fn ($ph) => $ph['unpriced'] ?? false), 'name'));
            }
            $ratio = [];
            foreach ($phaseAmounts as $k => $amt) {
                $ratio[$k] = $base > 0 ? $amt / $base : (count($phaseAmounts) ? 1 / count($phaseAmounts) : 0);
            }

            // ── price adjustment changes by month ──
            $start = max(0, (int) $p['start_month']);
            $months = max(1, (int) $p['duration_months']);
            $factorRows = [];
            if (! empty($p['adjust_prices'])) {
                foreach ((array) $p['adjust_weights'] as $w) {
                    $f = $factors[(int) ($w['factor_id'] ?? 0)] ?? null;
                    if (! $f || (float) ($w['weight'] ?? 0) <= 0) {
                        continue;
                    }
                    $prices = PriceAdjustmentEngine::monthlyPrices($f['entries'], $f['base_price'], $studyStart, $start + $months);
                    $factorRows[] = [
                        'weight' => (float) $w['weight'] / 100,
                        'change' => PriceAdjustmentEngine::changes($prices, $f['base_price'], $f['tolerance_percent'], $f['base_date'], $studyStart),
                    ];
                }
            }

            $s = ConstructionPlanEngine::schedule([
                'base' => $base, 'contingency' => (float) $p['contingency_percent'], 'inflation' => (float) $p['inflation_percent'],
                'start' => $start, 'months' => $months, 'curve' => (string) $p['curve'],
                'payment' => ['down' => (float) $p['down_percent'], 'balance' => $balance],
                'retention' => ['percent' => (float) $p['retention_percent'], 'release_after' => (int) $p['retention_release_months']],
                'factors' => $factorRows,
            ]);

            // ── how it is shared between properties inside each phase (by built-up area) ──
            $properties = [];
            foreach ($propsByPhase as $key => $props) {
                $rows = [];
                foreach ($props as $x) {
                    $rows[$x['id']] = ['bua' => $x['bua']];
                }
                $share = ConstructionAllocator::allocate((float) ($phaseAmounts[$key] ?? 0), $rows, 'bua');
                foreach ($props as $x) {
                    $properties[] = ['phase' => $key, 'id' => $x['id'], 'base' => $share['shares'][$x['id']] ?? 0.0, 'ratio' => ($ratio[$key] ?? 0) * (($phaseAmounts[$key] ?? 0) > 0 ? ($share['shares'][$x['id']] ?? 0) / $phaseAmounts[$key] : 0)];
                }
            }

            $out[] = [
                'index' => $i, 'kind' => $isService ? 'service' : 'building', 'bua' => round($bua, 2), 'units' => (int) $units, 'base' => $base,
                'totals' => $s['totals'], 'cost_per_sqm' => ! $isService && $bua > 0 ? round($s['totals']['total'] / $bua, 2) : null,
                'work' => $s['work'], 'cash' => $s['cash'], 'held' => $s['held'], 'released' => $s['released'], 'adjustment' => $s['adjustment'],
                'cumulative_percent' => $s['cumulative_percent'], 'first_month' => $s['first_month'], 'last_work_month' => $s['last_work_month'], 'last_month' => $s['last_month'],
                'phase_ratio' => $ratio, 'properties' => $properties, 'base_fallback' => $fallback, 'unpriced' => $unpriced,
            ];

            // ── warnings (plain codes, the page says them in words) ──
            $w = [];
            if (abs(ConstructionPlanEngine::paymentTotal(['down' => $p['down_percent'], 'balance' => $balance]) - 100) > 0.001) {
                $w[] = 'payment_total';
            }
            if ($p['adjust_prices'] && array_sum(array_map(fn ($r) => (float) ($r['weight'] ?? 0), (array) $p['adjust_weights'])) >= 100) {
                $w[] = 'weights_full';
            }
            if ($start + $months > $studyMonths) {
                $w[] = 'beyond_study';
            }
            if ($isService) {
                if ($p['cost_mode'] === 'per_m2' && (float) ($p['quantity_sqm'] ?? 0) <= 0) {
                    $w[] = 'no_quantity';
                }
            } elseif ($p['cost_mode'] !== 'lump_sum' && ($p['cost_mode'] === 'per_m2' ? $bua : $units) <= 0) {
                $w[] = 'no_area';
            }
            if ((float) $p['rate'] <= 0) {
                $w[] = 'no_rate';
            }
            if ($targets === []) {
                $w[] = 'no_scope';
            }
            if ($fallback) {
                $w[] = 'base_fallback';
            }
            if ($unpriced !== []) {
                $w[] = 'unpriced';
            }
            $sig = fn ($q) => implode('|', [($q['kind'] ?? 'building') === 'service' ? 'svc:' . mb_strtolower(trim((string) ($q['activity_name'] ?? ''))) : (int) ($q['construction_activity_id'] ?? 0), mb_strtolower(trim((string) ($q['sub_activity'] ?? ''))), $q['scope'] ?? 'phase', (int) ($q['compound_land_id'] ?? 0), (int) ($q['building_id'] ?? 0)]);
            foreach ($plans as $j => $q) {
                if ($j < $i && $sig($q + ConstructionPlanEngine::DEFAULTS) === $sig($p)) {
                    $w[] = 'duplicate';
                    break;
                }
            }
            $warnings[$i] = $w;
        }

        $res = self::roll($inventory, $out);
        $res['summary']['service_total'] = round(array_sum(array_map(fn ($o) => $o['kind'] === 'service' ? $o['totals']['total'] : 0, $out)), 2);

        return $res + ['plans' => $out, 'warnings' => $warnings];
    }

    /** Add all the plans together: per month, per phase and per property. */
    private static function roll(array $inventory, array $plans): array
    {
        $len = 0;
        foreach ($plans as $pl) {
            $len = max($len, count($pl['work']), count($pl['cash']));
        }
        $z = fn () => array_fill(0, $len, 0.0);
        $work = $cash = $held = $released = $adj = $z();

        $phases = [];
        foreach ($inventory as $ph) {
            $key = (string) ($ph['id'] ?? 0);
            $phases[$key] = [
                'id' => $ph['id'], 'name' => $ph['name'], 'bua' => round(array_sum(array_column($ph['properties'], 'bua')), 2),
                'work' => $z(), 'total' => 0.0, 'properties' => [],
            ];
            foreach ($ph['properties'] as $x) {
                $phases[$key]['properties'][$x['id']] = ['id' => $x['id'], 'name' => $x['name'], 'bua' => $x['bua'], 'total' => 0.0];
            }
        }

        foreach ($plans as $pl) {
            foreach ($pl['work'] as $m => $v) {
                $work[$m] += $v;
                $adj[$m] += $pl['adjustment'][$m] ?? 0;
                foreach ($pl['phase_ratio'] as $key => $r) {
                    if (isset($phases[$key])) {
                        $phases[$key]['work'][$m] += $v * $r;
                    }
                }
            }
            foreach ($pl['cash'] as $m => $v) {
                $cash[$m] += $v;
            }
            foreach ($pl['held'] as $m => $v) {
                $held[$m] += $v;
            }
            foreach ($pl['released'] as $m => $v) {
                $released[$m] += $v;
            }
            foreach ($pl['properties'] as $pr) {
                if (isset($phases[$pr['phase']]['properties'][$pr['id']])) {
                    $phases[$pr['phase']]['properties'][$pr['id']]['total'] += $pl['totals']['total'] * $pr['ratio'];
                }
            }
        }

        foreach ($phases as $key => &$ph) {
            $ph['total'] = round(array_sum($ph['work']), 2);
            $run = 0.0;
            $ph['cumulative_percent'] = array_map(function ($v) use (&$run, $ph) {
                $run += $v;

                return $ph['total'] > 0 ? round($run / $ph['total'] * 100, 4) : 0.0;
            }, $ph['work']);
            $ph['work'] = array_map(fn ($v) => round($v, 2), $ph['work']);
            $ph['cost_per_sqm'] = $ph['bua'] > 0 ? round($ph['total'] / $ph['bua'], 2) : null;
            $ph['properties'] = array_values(array_map(function ($x) {
                $x['total'] = round($x['total'], 2);
                $x['cost_per_sqm'] = $x['bua'] > 0 ? round($x['total'] / $x['bua'], 2) : null;

                return $x;
            }, $ph['properties']));
        }
        unset($ph);

        $round = fn ($a) => array_map(fn ($v) => round($v, 2), $a);
        $totalBua = array_sum(array_column($phases, 'bua'));
        $total = round(array_sum($work), 2);

        return [
            'phases' => array_values($phases),
            'monthly' => ['work' => $round($work), 'cash' => $round($cash), 'held' => $round($held), 'released' => $round($released), 'adjustment' => $round($adj)],
            'summary' => [
                'total' => $total, 'cash_total' => round(array_sum($cash), 2), 'bua' => round($totalBua, 2),
                'cost_per_sqm' => $totalBua > 0 ? round($total / $totalBua, 2) : null,
                'adjustment' => round(array_sum($adj), 2), 'retention' => round(array_sum($held), 2), 'months' => $len,
            ],
        ];
    }
}
