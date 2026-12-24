<?php

// ══════════════════════════════════════════════════════════════════
//  SoftCostService — every soft cost & expense plan of a study, put together.
//
//  computeFrom() is pure (no database). It takes
//    inventory  the phases, each with its SLICES — one slice per property and use (residential,
//               commercial …): land, built-up area, saleable area, units, sales value (units handed
//               to the landowner bring no sales) and the construction cost already given to it
//    series     per phase: the monthly construction cost, sales and collections, and the land cost
//    plans      the plans as typed (see SoftCostEngine::DEFAULTS)
//  and, for each plan: month by month expense and cash (SoftCostEngine) → shared between the slices
//  of its scope by the chosen base (ConstructionAllocator).
//
//  Then every slice has its construction cost + soft cost, so the result can say what a built m²
//  costs per phase, per property and per use. Only Soft Cost and Other OPEX join that cost
//  (cost of service); Marketing, Sales and General expenses are SG&A and stay beside it.
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

use App\Models\Project;

class SoftCostService
{
    public static function compute(Project $project, array $plans): array
    {
        return \App\Support\Calculated::once('SoftCostService.compute', $project, [$plans],
            static fn () => self::computeFresh($project, $plans));
    }

    private static function computeFresh(Project $project, array $plans): array
    {
        $src = SoftCostSources::forProject($project);

        return self::computeFrom($src['inventory'], $src['series'], $plans, (int) ($project->duration_months ?: 60));
    }

    public static function computeFrom(array $inventory, array $series, array $plans, int $studyMonths): array
    {
        $plans = array_values($plans);
        $slices = [];   // key => slice + phase key
        $phaseSlices = [];
        foreach ($inventory as $ph) {
            $pk = (string) ($ph['id'] ?? 0);
            foreach ($ph['slices'] as $s) {
                $k = $pk . '|' . $s['building_id'] . '|' . $s['category'];
                $slices[$k] = $s + ['phase' => $pk];
                $phaseSlices[$pk][] = $k;
            }
        }

        $out = [];
        $warnings = [];
        $sliceService = array_fill_keys(array_keys($slices), 0.0);   // soft cost + other OPEX
        $sliceSga = array_fill_keys(array_keys($slices), 0.0);
        $byCategory = array_fill_keys(SoftCostEngine::CATEGORIES, 0.0);
        $cashByCategory = array_fill_keys(SoftCostEngine::CATEGORIES, 0.0);
        $len = 0;
        $monthly = ['service_expense' => [], 'sga_expense' => [], 'service_cash' => [], 'sga_cash' => []];
        $rentTotal = 0.0;

        foreach ($plans as $i => $p) {
            $p = $p + SoftCostEngine::DEFAULTS;
            $cat = in_array($p['category'], SoftCostEngine::CATEGORIES, true) ? (string) $p['category'] : 'cost_of_service';
            $p['category'] = $cat;
            $type = in_array($p['amount_type'], SoftCostEngine::amountTypes($cat), true) ? (string) $p['amount_type'] : SoftCostEngine::amountTypes($cat)[0];
            $scope = $p['scope'];
            $phaseKey = $p['compound_land_id'] === null || $p['compound_land_id'] === '' ? '0' : (string) (int) $p['compound_land_id'];

            // ── the slices of the scope ──
            $sel = [];
            foreach ($slices as $k => $s) {
                if ($scope === 'project' || ($s['phase'] === $phaseKey && ($scope === 'phase' || (int) $s['building_id'] === (int) $p['building_id']))) {
                    $sel[] = $k;
                }
            }
            $selPhases = array_values(array_unique(array_map(fn ($k) => $slices[$k]['phase'], $sel)));

            // ── what the percentage is of: the scope's own construction, sales, collections, land ──
            $comb = ['construction' => [], 'sales' => [], 'collection' => [], 'land' => 0.0];
            foreach ($selPhases as $pk) {
                $mine = array_values(array_filter($sel, fn ($k) => $slices[$k]['phase'] === $pk));
                $all = $phaseSlices[$pk] ?? [];
                $whole = count($mine) === count($all);
                $cShare = $whole ? 1.0 : self::ratio($slices, $mine, $all, 'construction');
                $sShare = $whole ? 1.0 : self::ratio($slices, $mine, $all, 'sales');
                $lShare = $whole ? 1.0 : self::ratio($slices, $mine, $all, 'land');
                $ser = $series[$pk] ?? [];
                foreach (['construction' => $cShare, 'sales' => $sShare, 'collection' => $sShare] as $name => $share) {
                    foreach ((array) ($ser[$name] ?? []) as $m => $v) {
                        $comb[$name][$m] = ($comb[$name][$m] ?? 0.0) + (float) $v * $share;
                    }
                }
                $comb['land'] += (float) ($ser['land'] ?? 0) * $lShare;
            }

            // ── "% of sales / rent" and "% of collection": what the cost belongs to decides the base ──
            $byBase = in_array($type, ['pct_sales', 'pct_collection'], true);
            $applies = (string) ($p['applies_to'] ?? 'both');
            $onSales = ! $byBase || $applies !== 'rented';
            $onRent = $byBase && $applies !== 'sold';
            if (! $onSales) {
                $comb['sales'] = $comb['collection'] = [];
            }

            // the rent part: a % of each month's rent, from the start month for as long as the rent lasts
            $rentByPhase = [];
            $rentBase = 0.0;
            if ($onRent) {
                $rate = max(0.0, (float) $p['amount']) / 100;
                foreach ($selPhases as $pk) {
                    $ser = $series[$pk] ?? [];
                    $share = 1.0;
                    if ($scope === 'property') {
                        $share = (float) ($ser['rent_by_building'][(int) $p['building_id']] ?? 0.0);
                    }
                    foreach ((array) ($ser[$type === 'pct_sales' ? 'rent' : 'rent_cash'] ?? []) as $m => $v) {
                        if ($m >= (int) $p['start_month'] && $v * $share > 0) {
                            $rentByPhase[$pk] ??= [];
                            $rentByPhase[$pk][$m] = $v * $share * $rate;
                            $rentBase += $v * $share;
                        }
                    }
                }
            }
            $rentAmount = 0.0;
            foreach ($rentByPhase as $months) {
                foreach ($months as $m => $v) {
                    $rentAmount += $v;
                    // always an expense of the month, paid in the month (never part of the buildings' cost)
                    $monthly['sga_expense'][$m] = ($monthly['sga_expense'][$m] ?? 0.0) + $v;
                    $monthly['sga_cash'][$m] = ($monthly['sga_cash'][$m] ?? 0.0) + $v;
                    $len = max($len, $m + 1);
                }
            }
            $rentTotal += $rentAmount;

            $s = SoftCostEngine::schedule($p, $comb);
            if (! $onSales) {
                $s['expense'] = $s['cash'] = [];
                $s['total'] = $s['cash_total'] = 0.0;
                $s['last_month'] = $s['first_month'];
            }
            if ($sel === []) {
                // A phase or property that is not in the study any more costs nothing; the page says so.
                $s['expense'] = $s['cash'] = [];
                $s['total'] = $s['cash_total'] = 0.0;
            }
            $len = max($len, count($s['expense']), count($s['cash']));

            // ── shared between the slices ──
            $base = in_array($p['allocation_base'], SoftCostEngine::BASES, true) ? (string) $p['allocation_base'] : 'bua';
            // The landowner's units are designed and built like the others, but nothing is sold or collected from them:
            // they carry a part of every cost except a % of the sales or of the collections.
            $units = $byBase ? '' : '_all';
            $targets = [];
            foreach ($sel as $k) {
                $x = $slices[$k];
                $targets[$k] = ['bua' => (float) $x['bua'], 'sellable' => (float) $x['sellable'], 'units' => (float) $x['units'], 'sales' => (float) ($x['sales' . $units] ?? $x['sales']), 'land' => (float) $x['land']];
            }
            $manual = $base === 'manual' ? self::manualWeights($slices, $sel, $scope, (array) $p['manual_split']) : null;
            $alloc = ConstructionAllocator::allocate((float) $s['total'], $targets, $base, $manual);
            // shared by sales: the phases that have units without a price
            $unpriced = [];
            if ($onSales && $base === 'sales' && ! $alloc['fallback'] && count($sel) > 1) {
                $in = array_unique(array_map(fn ($k) => $slices[$k]['phase'], array_filter($sel, fn ($k) => $slices[$k]['unpriced' . $units] ?? $slices[$k]['unpriced'] ?? false)));
                $unpriced = array_values(array_column(array_filter($inventory, fn ($ph) => in_array((string) ($ph['id'] ?? 0), $in, true)), 'name'));
            }
            $rows = [];
            foreach ($alloc['shares'] as $k => $amt) {
                $rows[] = ['phase' => $slices[$k]['phase'], 'building_id' => (int) $slices[$k]['building_id'], 'category' => $slices[$k]['category'], 'amount' => $amt];
                if (SoftCostEngine::isService($cat)) {
                    $sliceService[$k] += $amt;
                } else {
                    $sliceSga[$k] += $amt;
                }
            }
            $byCategory[$cat] += $s['total'];
            $cashByCategory[$cat] += $s['cash_total'];
            $group = SoftCostEngine::isService($cat) ? 'service' : 'sga';
            foreach ($s['expense'] as $m => $v) {
                $monthly[$group . '_expense'][$m] = ($monthly[$group . '_expense'][$m] ?? 0.0) + $v;
            }
            foreach ($s['cash'] as $m => $v) {
                $monthly[$group . '_cash'][$m] = ($monthly[$group . '_cash'][$m] ?? 0.0) + $v;
            }

            $out[] = [
                'index' => $i, 'category' => $cat, 'amount_type' => $type, 'total' => $s['total'], 'cash_total' => $s['cash_total'],
                'expense' => $s['expense'], 'cash' => $s['cash'], 'first_month' => $s['first_month'], 'last_month' => $s['last_month'],
                'base_total' => $s['base_total'], 'slices' => $rows, 'base_fallback' => $alloc['fallback'], 'unpriced' => $unpriced,
            ];
            // `total` and `cash_total` are the whole plan; `sales_total` is the part that the slices share
            $j = count($out) - 1;
            $out[$j]['sales_total'] = $s['total'];
            $out[$j]['rent_total'] = round($rentAmount, 2);
            $out[$j]['rent_base'] = round($rentBase, 2);
            $out[$j]['rent_by_phase'] = $rentByPhase;
            $out[$j]['total'] = round($s['total'] + $rentAmount, 2);
            $out[$j]['cash_total'] = round($s['cash_total'] + $rentAmount, 2);

            // ── warnings (plain codes, the page says them in words) ──
            $w = [];
            $mode = SoftCostEngine::paymentMode($cat, $type, (string) $p['payment_mode']);
            if ($mode === 'custom' && abs(SoftCostEngine::rowsTotal((array) $p['payment_rows']) - 100) > 0.001) {
                $w[] = 'payment_total';
            }
            if ((float) $p['amount'] <= 0) {
                $w[] = 'no_amount';
            }
            if ($sel === []) {
                $w[] = 'no_scope';
            }
            if ($rentAmount <= 0) {                       // a plan that already takes money from rent has a base
                if (! $onSales && (float) $p['amount'] > 0) {
                    $w[] = 'no_rent';
                } elseif ($onSales) {
                    $needs = ['pct_construction' => 'no_construction', 'pct_sales' => 'no_sales', 'pct_collection' => 'no_collection', 'pct_land' => 'no_land'][$type] ?? null;
                    if ($needs && (float) $p['amount'] > 0 && $s['base_total'] <= 0) {
                        $w[] = $needs;
                    } elseif (! SoftCostEngine::isSoft($cat) && $s['base_total'] > 0 && $s['total'] <= 0 && (float) $p['amount'] > 0) {
                        $w[] = 'nothing_in_window';
                    }
                }
            }
            if ($onSales && (int) $p['start_month'] + (int) $p['duration_months'] > $studyMonths) {
                $w[] = 'beyond_study';
            }
            if ($alloc['fallback'] && $sel !== []) {
                $w[] = 'base_fallback';
            }
            if ($unpriced !== []) {
                $w[] = 'unpriced';
            }
            $warnings[$i] = $w;
        }

        $dense = function (array $a) use ($len) {
            $o = [];
            for ($m = 0; $m < $len; $m++) {
                $o[] = round($a[$m] ?? 0.0, 2);
            }

            return $o;
        };

        $rolled = self::roll($inventory, $slices, $sliceService, $sliceSga);
        $serviceTotal = round($byCategory['cost_of_service'] + $byCategory['other_opex'], 2);
        $sgaTotal = round($byCategory['marketing_expenses'] + $byCategory['sales_expenses'] + $byCategory['general_expense'] + $rentTotal, 2);

        return [
            'plans' => $out, 'warnings' => $warnings,
            'monthly' => array_map($dense, $monthly),
            'summary' => [
                'service_total' => $serviceTotal, 'sga_total' => $sgaTotal, 'rent_total' => round($rentTotal, 2),
                'by_category' => array_map(fn ($v) => round($v, 2), $byCategory),
                'cash_by_category' => array_map(fn ($v) => round($v, 2), $cashByCategory),
                'construction' => $rolled['totals']['construction'], 'bua' => $rolled['totals']['bua'], 'sellable' => $rolled['totals']['sellable'],
                'cost' => $rolled['totals']['total'], 'cost_per_bua' => $rolled['totals']['cost_per_bua'], 'cost_per_sellable' => $rolled['totals']['cost_per_sellable'],
                'months' => $len,
            ],
            'phases' => $rolled['phases'], 'types' => $rolled['types'],
        ];
    }

    /** The share of a phase's `$field` that the chosen slices hold (built-up area when the phase has none of it). */
    private static function ratio(array $slices, array $mine, array $all, string $field): float
    {
        foreach ([$field, 'bua'] as $f) {
            $total = array_sum(array_map(fn ($k) => (float) $slices[$k][$f], $all));
            if ($total > 0) {
                return array_sum(array_map(fn ($k) => (float) $slices[$k][$f], $mine)) / $total;
            }
        }

        return $all === [] ? 0.0 : count($mine) / count($all);
    }

    /**
     * The user's own %: per phase for an all-phases plan, per property for a one-phase plan.
     * Each slice takes its target's % in proportion to its built area inside that target.
     */
    private static function manualWeights(array $slices, array $sel, string $scope, array $split): array
    {
        $group = fn (string $k) => $scope === 'project' ? $slices[$k]['phase'] : (string) $slices[$k]['building_id'];
        $bua = [];
        foreach ($sel as $k) {
            $bua[$group($k)] = ($bua[$group($k)] ?? 0.0) + (float) $slices[$k]['bua'];
        }
        $count = array_count_values(array_map($group, $sel));
        $w = [];
        foreach ($sel as $k) {
            $g = $group($k);
            $pct = max(0.0, (float) ($split[$g] ?? 0));
            $w[$k] = $bua[$g] > 0 ? $pct * (float) $slices[$k]['bua'] / $bua[$g] : $pct / max(1, $count[$g]);
        }

        return $w;
    }

    /** Construction + soft cost per phase, property and use. */
    private static function roll(array $inventory, array $slices, array $service, array $sga): array
    {
        $blank = fn () => ['bua' => 0.0, 'sellable' => 0.0, 'units' => 0, 'construction' => 0.0, 'service' => 0.0, 'sga' => 0.0];
        $add = function (array &$row, array $s, string $k) use ($service, $sga) {
            $row['bua'] += (float) $s['bua'];
            $row['sellable'] += (float) $s['sellable'];
            $row['units'] += (int) $s['units'];
            $row['construction'] += (float) $s['construction'];
            $row['service'] += $service[$k];
            $row['sga'] += $sga[$k];
        };
        $fin = function (array $r) {
            $r['total'] = $r['construction'] + $r['service'];

            return [
                'bua' => round($r['bua'], 2), 'sellable' => round($r['sellable'], 2), 'units' => (int) $r['units'],
                'construction' => round($r['construction'], 2), 'soft' => round($r['service'], 2), 'sga' => round($r['sga'], 2), 'total' => round($r['total'], 2),
                'cost_per_bua' => $r['bua'] > 0 ? round($r['total'] / $r['bua'], 2) : null,
                'cost_per_sellable' => $r['sellable'] > 0 ? round($r['total'] / $r['sellable'], 2) : null,
                'cost_per_unit' => $r['units'] > 0 ? round($r['total'] / $r['units'], 2) : null,
            ];
        };

        $all = $blank();
        $allTypes = [];
        $phases = [];
        foreach ($inventory as $ph) {
            $pk = (string) ($ph['id'] ?? 0);
            $tot = $blank();
            $types = [];
            $props = [];
            foreach ($ph['slices'] as $sl) {
                $k = $pk . '|' . $sl['building_id'] . '|' . $sl['category'];
                $s = $slices[$k];
                $add($tot, $s, $k);
                $types[$s['category']] ??= $blank();
                $add($types[$s['category']], $s, $k);
                $props[$s['building_id']] ??= $blank() + ['name' => (string) $s['building_name']];
                $add($props[$s['building_id']], $s, $k);
                $allTypes[$s['category']] ??= $blank();
                $add($allTypes[$s['category']], $s, $k);
                $add($all, $s, $k);
            }
            $phases[] = ['id' => $ph['id'], 'name' => $ph['name']] + $fin($tot) + [
                'types' => array_values(array_map(fn ($c, $r) => ['category' => $c] + $fin($r), array_keys($types), $types)),
                'properties' => array_values(array_map(fn ($id, $r) => ['id' => $id, 'name' => $r['name']] + $fin($r), array_keys($props), $props)),
            ];
        }

        return [
            'phases' => $phases,
            'types' => array_values(array_map(fn ($c, $r) => ['category' => $c] + $fin($r), array_keys($allTypes), $allTypes)),
            'totals' => $fin($all),
        ];
    }
}
