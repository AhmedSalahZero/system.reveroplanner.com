<?php

// ══════════════════════════════════════════════════════════════════
//  SalesPlanBuilder
//
//  Works out WHAT is for sale and what it is worth at today's prices, for
//  one selling phase, in the pricing mode the user chose. Pure arithmetic on
//  plain arrays (no database), so every number can be checked by hand.
//
//  Three modes, one idea — a unit type, a property or a use is split into
//  "for sale" and "for rent", and the part for sale is priced:
//
//    unit      each unit type: the user types how many units are for sale.
//              value of a unit = area × price/m²  + its garden/parking/storage/other
//              areas at their Price-Card % of that price  + the premium of its unique units.
//    property  each property: one average price/m² for the whole property and
//              the % of its saleable m² that is for sale.
//    area      each use (residential, commercial …): a price/m² and the % for sale.
//
//  Units handed to the landowner (frozen) are never for sale or for rent.
//  In property and area mode the unit counts are approximate (m² ÷ average unit).
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

class SalesPlanBuilder
{
    /**
     * @param  array  $inventory  see SalesPlanInventory::forPhase()
     * @param  array  $plan       the phase's saved or typed settings
     * @return array{lines: array, rows: array, counts: array}
     */
    public static function build(array $inventory, array $plan): array
    {
        $mode = $plan['pricing_mode'] ?? 'unit';
        $default = $plan['installment_plan_id'] ?? null;

        $built = match ($mode) {
            'property' => self::byProperty($inventory['properties'] ?? [], $plan['property_rows'] ?? []),
            'area'     => self::byArea($inventory['uses'] ?? [], $plan['use_rows'] ?? []),
            default    => self::byUnit($inventory['unit_types'] ?? [], $plan['unit_rows'] ?? []),
        };

        // One line per payment plan (the plan of the phase unless a row has its own).
        $lines = [];
        foreach ($built['values'] as $v) {
            $pid = $v['plan_id'] ?? $default;
            $k = $pid === null ? 'none' : (string) $pid;
            $lines[$k] ??= ['plan_id' => $pid, 'value' => 0.0];
            $lines[$k]['value'] += $v['value'];
        }

        $frozenUnits = (int) array_sum(array_map(fn ($u) => (int) ($u['frozen'] ?? 0), $inventory['unit_types'] ?? []));
        $frozenArea = array_sum(array_map(fn ($u) => (int) ($u['frozen'] ?? 0) * (float) $u['saleable_area_sqm'], $inventory['unit_types'] ?? []));

        $value = array_sum(array_column($built['values'], 'value'));
        $built['counts']['units_frozen'] = $frozenUnits;
        $built['counts']['area_frozen'] = round($frozenArea, 2);
        $built['counts']['value_today'] = round($value, 2);
        $built['counts']['avg_price_per_sqm'] = $built['counts']['area_sale'] > 0 ? round($value / $built['counts']['area_sale'], 2) : null;

        return ['lines' => array_values($lines), 'rows' => $built['rows'], 'counts' => $built['counts']];
    }

    /** The value of ONE unit of this type at the given price per m². */
    public static function unitValue(array $type, float $price): float
    {
        $total = max(1, (int) $type['total']);
        $area = (float) $type['saleable_area_sqm'];
        $value = $area * $price;

        foreach (['garden', 'parking', 'storage', 'other'] as $k) {
            $sqm = (float) ($type['addon_sqm'][$k] ?? 0) / $total;
            $value += $sqm * $price * (float) ($type['addon_pct'][$k] ?? 0) / 100;
        }

        $unique = (float) ($type['unique_units'] ?? 0) / $total;
        $value += $unique * $area * $price * (float) ($type['unique_pct'] ?? 0) / 100;

        return $value;
    }

    private static function byUnit(array $types, array $savedRows): array
    {
        $byKey = [];
        foreach ($savedRows as $r) {
            $byKey[$r['key'] ?? ''] = $r;
        }

        $rows = [];
        $values = [];
        $c = ['units_sale' => 0.0, 'units_rent' => 0.0, 'area_sale' => 0.0, 'area_rent' => 0.0];

        foreach ($types as $t) {
            $r = $byKey[$t['key']] ?? [];
            $free = (int) $t['free'];
            $forSale = isset($r['units_for_sale']) && $r['units_for_sale'] !== '' && $r['units_for_sale'] !== null
                ? max(0, min($free, (int) $r['units_for_sale'])) : $free;
            $price = isset($r['price_per_sqm']) && $r['price_per_sqm'] !== '' && $r['price_per_sqm'] !== null
                ? (float) $r['price_per_sqm'] : (float) ($t['price_per_sqm'] ?? 0);
            $price *= \App\Support\WhatIf::price();
            $perUnit = self::unitValue($t, $price);
            $value = $forSale * $perUnit;
            $area = (float) $t['saleable_area_sqm'];

            $rows[$t['key']] = [
                'for_sale' => $forSale, 'for_rent' => $free - $forSale, 'price_per_sqm' => round($price, 2),
                'value_per_unit' => round($perUnit, 2), 'value' => round($value, 2),
            ];
            $values[] = ['plan_id' => $r['installment_plan_id'] ?? null, 'value' => $value];

            $c['units_sale'] += $forSale;
            $c['units_rent'] += $free - $forSale;
            $c['area_sale'] += $forSale * $area;
            $c['area_rent'] += ($free - $forSale) * $area;
        }

        return ['rows' => $rows, 'values' => $values, 'counts' => self::roundCounts($c)];
    }

    private static function byProperty(array $properties, array $savedRows): array
    {
        $byKey = [];
        foreach ($savedRows as $r) {
            $byKey[(int) ($r['building_id'] ?? 0)] = $r;
        }

        return self::byShare($properties, $byKey, 'building_id');
    }

    private static function byArea(array $uses, array $savedRows): array
    {
        $byKey = [];
        foreach ($savedRows as $r) {
            $byKey[(string) ($r['category'] ?? '')] = $r;
        }

        return self::byShare($uses, $byKey, 'category');
    }

    /** Property and area mode share one rule: a price per m² and a % of the saleable m² for sale. */
    private static function byShare(array $items, array $byKey, string $idField): array
    {
        $rows = [];
        $values = [];
        $c = ['units_sale' => 0.0, 'units_rent' => 0.0, 'area_sale' => 0.0, 'area_rent' => 0.0];

        foreach ($items as $it) {
            $r = $byKey[$it[$idField]] ?? [];
            $pct = isset($r['sale_percent']) && $r['sale_percent'] !== '' && $r['sale_percent'] !== null
                ? max(0.0, min(100.0, (float) $r['sale_percent'])) : 100.0;
            $price = isset($r['price_per_sqm']) && $r['price_per_sqm'] !== '' && $r['price_per_sqm'] !== null
                ? (float) $r['price_per_sqm'] : (float) ($it['avg_price_per_sqm'] ?? 0);
            $price *= \App\Support\WhatIf::price();

            $freeArea = (float) $it['free_area_sqm'];
            $saleArea = $freeArea * $pct / 100;
            $value = $saleArea * $price;
            $units = (float) $it['free_units'];

            $rows[(string) $it[$idField]] = [
                'sale_percent' => $pct, 'price_per_sqm' => round($price, 2),
                'area_sale' => round($saleArea, 2), 'area_rent' => round($freeArea - $saleArea, 2),
                'units_sale' => round($units * $pct / 100), 'units_rent' => round($units) - round($units * $pct / 100),
                'value' => round($value, 2),
            ];
            $values[] = ['plan_id' => $r['installment_plan_id'] ?? null, 'value' => $value];

            $c['units_sale'] += round($units * $pct / 100);
            $c['units_rent'] += round($units) - round($units * $pct / 100);
            $c['area_sale'] += $saleArea;
            $c['area_rent'] += $freeArea - $saleArea;
        }

        return ['rows' => $rows, 'values' => $values, 'counts' => self::roundCounts($c)];
    }

    private static function roundCounts(array $c): array
    {
        return [
            'units_sale' => (int) round($c['units_sale']), 'units_rent' => (int) round($c['units_rent']),
            'area_sale'  => round($c['area_sale'], 2), 'area_rent' => round($c['area_rent'], 2),
        ];
    }
}
