<?php

// ══════════════════════════════════════════════════════════════════
//  SalesPlanAllocator
//
//  A selling phase can have several sales plans, and the same unit type may be
//  split between them (100 of 640 flats in plan 1, the other 540 in plan 2).
//  This works out, for every plan and every unit type it covers:
//
//    claims     how many units the plan sells
//                 unit mode          the number typed; left blank = ALL that are left
//                 property / area    the % typed (blank = 100%) of the free units
//               "All that are left" goes to the first plan (in order) that left it blank
//               after every typed number is taken off; a later blank plan gets none.
//    available  how many units the plan may still take = free − what the OTHER plans claim
//
//  Whatever no plan claims is kept for rent. Pure arithmetic on plain arrays.
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

class SalesPlanAllocator
{
    /**
     * @param  array  $inventory  SalesPlanInventory::forPhase()
     * @param  array  $plans      the plans of the phase (settings as typed), in order
     * @return array{claims: array, available: array, rent: array, raw: array}
     *         claims / available / raw: [planIndex][unitKey] => units;  rent: [unitKey] => units nobody sells
     */
    public static function allocate(array $inventory, array $plans): array
    {
        $types = [];
        foreach ($inventory['unit_types'] as $t) {
            $types[$t['key']] = $t;
        }

        $claims = [];   // null = "all that is left"
        $raw = [];      // what was typed, not cut back to the free units (for validation)
        foreach ($plans as $pi => $plan) {
            $mode = $plan['pricing_mode'] ?? 'unit';
            $rows = self::rowsOf($plan, $mode);
            foreach (SalesPlanInventory::scopedTypes($inventory['unit_types'], $plan['categories'] ?? null, $plan['building_ids'] ?? null) as $t) {
                $free = (float) $t['free'];
                $r = $rows[self::rowKey($mode, $t)] ?? [];
                if ($mode === 'unit') {
                    $v = $r['units_for_sale'] ?? null;
                    $typed = ($v === null || $v === '') ? null : max(0, (int) $v);
                    $claims[$pi][$t['key']] = $typed === null ? null : min($free, (float) $typed);
                    if ($typed !== null) {
                        $raw[$pi][$t['key']] = (float) $typed;
                    }
                } else {
                    $v = $r['sale_percent'] ?? null;
                    $pct = ($v === null || $v === '') ? 100.0 : max(0.0, min(100.0, (float) $v));
                    $claims[$pi][$t['key']] = $free * $pct / 100;
                    $raw[$pi][$t['key']] = $free * $pct / 100;
                }
            }
        }

        // "All that is left" goes to the first plan that left it blank.
        $rent = [];
        foreach ($types as $key => $t) {
            $used = 0.0;
            foreach ($plans as $pi => $_) {
                $used += (float) ($claims[$pi][$key] ?? 0);
            }
            $left = max(0.0, (float) $t['free'] - $used);
            foreach ($plans as $pi => $_) {
                if (array_key_exists($key, $claims[$pi] ?? []) && $claims[$pi][$key] === null) {
                    $claims[$pi][$key] = $left;
                    $left = 0.0;
                }
            }
            $claimed = 0.0;
            foreach ($plans as $pi => $_) {
                $claimed += (float) ($claims[$pi][$key] ?? 0);
            }
            $rent[$key] = max(0.0, (float) $t['free'] - $claimed);
        }

        $available = [];
        foreach ($plans as $pi => $_) {
            foreach (array_keys($claims[$pi] ?? []) as $key) {
                $others = 0.0;
                foreach ($plans as $qi => $__) {
                    if ($qi !== $pi) {
                        $others += (float) ($claims[$qi][$key] ?? 0);
                    }
                }
                $available[$pi][$key] = max(0.0, (float) $types[$key]['free'] - $others);
            }
        }

        return ['claims' => $claims, 'available' => $available, 'rent' => $rent, 'raw' => $raw];
    }

    /**
     * Unit types that the plans, taken together, ask for more than exist.
     *
     * @return array<string, array<int, float>> unitKey → [planIndex → units that plan asked for], only for over-used keys
     */
    public static function overUsed(array $inventory, array $plans): array
    {
        $raw = self::allocate($inventory, $plans)['raw'];
        $free = [];
        foreach ($inventory['unit_types'] as $t) {
            $free[$t['key']] = (float) $t['free'];
        }

        $out = [];
        foreach ($free as $key => $f) {
            $sum = 0.0;
            $by = [];
            foreach ($raw as $pi => $list) {
                if (isset($list[$key])) {
                    $sum += $list[$key];
                    $by[$pi] = $list[$key];
                }
            }
            if ($sum > $f + 0.0001) {
                $out[$key] = $by;
            }
        }

        return $out;
    }

    /**
     * The price per m² of every unit type when a cost is shared by sales: the price its sales plans sell it at (the average
     * of what each plan sells when they differ), or its Price Card.
     *
     * `unpriced` = the unit types without a price, or that a plan sells without one (the average is of the other plans).
     *
     * @return array{prices: array<string, ?float>, unpriced: array<string, bool>}
     */
    public static function prices(array $inventory, array $plans): array
    {
        $claims = self::allocate($inventory, $plans)['claims'];
        $offers = [];   // unitKey → [[price, units]]
        $unpriced = [];
        foreach ($plans as $pi => $plan) {
            $mode = $plan['pricing_mode'] ?? 'unit';
            $rows = self::rowsOf($plan, $mode);
            $types = SalesPlanInventory::scopedTypes($inventory['unit_types'], $plan['categories'] ?? null, $plan['building_ids'] ?? null);
            // a whole property or use without a typed price is sold at the average of its Price Cards
            $average = [];
            foreach (SalesPlanInventory::regroup($types) as $groups) {
                foreach ($groups as $g) {
                    $average[(string) ($g['building_id'] ?? $g['category'])] = $g['avg_price_per_sqm'];
                }
            }
            foreach ($types as $t) {
                $k = self::rowKey($mode, $t);
                $typed = $rows[$k]['price_per_sqm'] ?? null;
                $price = $typed !== null && $typed !== '' ? (float) $typed : ($t['price_per_sqm'] ?? ($mode === 'unit' ? null : $average[$k] ?? null));
                $claimed = (float) ($claims[$pi][$t['key']] ?? 0);
                if ($price !== null) {
                    $offers[$t['key']][] = [(float) $price, $claimed];
                }
                if ($claimed > 0 && (float) $price <= 0) {
                    $unpriced[$t['key']] = true;
                }
            }
        }

        $out = [];
        foreach ($inventory['unit_types'] as $t) {
            $mine = $offers[$t['key']] ?? [];
            $units = array_sum(array_column($mine, 1));
            $price = $units > 0
                ? array_sum(array_map(fn ($o) => $o[0] * $o[1], $mine)) / $units
                : ($mine[0][0] ?? $t['price_per_sqm']);          // nothing of it is sold: rented, or given to the landowner
            $out[$t['key']] = (float) $price > 0 ? (float) $price : null;
            if ($out[$t['key']] === null) {
                $unpriced[$t['key']] = true;
            }
        }

        return ['prices' => $out, 'unpriced' => $unpriced];
    }

    private static function rowsOf(array $plan, string $mode): array
    {
        $rows = [];
        foreach ((array) ($plan[match ($mode) { 'property' => 'property_rows', 'area' => 'use_rows', default => 'unit_rows' }] ?? []) as $r) {
            $rows[(string) ($r['key'] ?? $r['building_id'] ?? $r['category'] ?? '')] = $r;
        }

        return $rows;
    }

    private static function rowKey(string $mode, array $t): string
    {
        return match ($mode) {
            'property' => (string) (int) $t['building_id'],
            'area'     => (string) $t['project_type'],
            default    => (string) $t['key'],
        };
    }
}
