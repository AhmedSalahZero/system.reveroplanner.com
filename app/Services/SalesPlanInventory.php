<?php

// ══════════════════════════════════════════════════════════════════
//  SalesPlanInventory
//
//  Reads what a selling phase has to sell, from Properties (Building
//  Composition), Price Cards and Land Cost:
//
//    unit_types   every unit type of every property of the phase — how many
//                 exist, how many went to the landowner (frozen), how many are
//                 free, its Price-Card price/m² and add-on rates, its garden /
//                 parking / storage / other areas and its unique units
//    properties   the same, summed per property (for "by property" pricing)
//    uses         the same, summed per use — residential, commercial … (for "by area")
//
//  A study without phases has one phase (id null). Nothing is stored here;
//  it is recomputed on every request, so a later change in Properties shows at once.
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

use App\Support\PropertyMeasures;
use App\Models\Project;

class SalesPlanInventory
{
    public const ADDONS = ['garden', 'parking', 'storage', 'other'];

    /** The selling phases: the compound's phases, or one phase for the whole study. */
    public static function phases(Project $project): array
    {
        if ($project->setup_type === 'compound') {
            return $project->compoundLands()->orderBy('id')->get()
                ->map(fn ($l) => ['id' => (int) $l->id, 'name' => (string) $l->name])->values()->all();
        }

        return [['id' => null, 'name' => (string) $project->name]];
    }

    public static function forPhase(Project $project, ?int $phaseId): array
    {
        $options = LandCostService::unitOptions($project)
            ->filter(fn (array $o) => ($o['phase_id'] ?? null) === $phaseId)
            // Units handed to the landowner only count while that part of Land Cost is switched on.
            ->map(function (array $o) use ($project) {
                if (! $project->land_pay_units) {
                    $o['frozen'] = 0;
                    $o['free'] = (int) $o['total'];
                }

                return $o;
            })->values();
        $extras = self::extras($project, $phaseId);
        $cards = $project->priceCards()->get()->keyBy(
            fn ($c) => LandCostService::signatureKey($c->unit_name, $c->floor_type_id, $c->project_type, $c->saleable_area_sqm)
        );

        $types = $options->map(function (array $o) use ($extras, $cards, $project) {
            $card = $cards->get(LandCostService::signatureKey($o['unit_name'], $o['floor_type_id'], $o['project_type'], $o['saleable_area_sqm']));
            $x = $extras[$o['key']] ?? ['addon_sqm' => [], 'unique_units' => 0, 'unique_pct' => 0.0];
            $addonPct = [];
            foreach (self::ADDONS as $k) {
                $addonPct[$k] = $card ? (float) ($card->{$k . '_percent'} ?? 0) : 0.0;
            }

            return [
                'key'               => $o['key'],
                'building_id'       => $o['building_id'],
                'building_name'     => $o['building_name'],
                'unit_name'         => $o['unit_name'],
                'floor_type_id'     => $o['floor_type_id'],
                'floor_type_name'   => $o['floor_type_name'],
                'project_type'      => $o['project_type'],
                'saleable_area_sqm' => (float) $o['saleable_area_sqm'],
                'total'             => (int) $o['total'],
                'frozen'            => min((int) $o['frozen'], (int) $o['total']),
                'free'              => (int) $o['free'],
                'has_card'          => $card !== null,
                'price_per_sqm'     => $card ? round($card->standardPricePerSqm($project->corporate_tax_rate), 2) : null,
                'addon_pct'         => $addonPct,
                'addon_sqm'         => $x['addon_sqm'],
                'unique_units'      => (int) $x['unique_units'],
                'unique_pct'        => (float) $x['unique_pct'],
            ];
        })->values()->all();

        return [
            'unit_types' => $types,
            'properties' => self::group($types, 'building_id', 'building_name'),
            'uses'       => self::group($types, 'project_type', null),
        ];
    }

    /** The unit types a plan sells: only the chosen categories and properties (null = all). */
    public static function scopedTypes(array $types, ?array $categories, ?array $buildingIds): array
    {
        $ids = $buildingIds === null ? null : array_map('intval', $buildingIds);

        return array_values(array_filter($types, fn (array $t) => ($categories === null || in_array($t['project_type'], $categories, true))
            && ($ids === null || in_array((int) $t['building_id'], $ids, true))));
    }

    /**
     * The inventory as ONE plan sees it: only its categories and properties.
     * $available (unit key → units) replaces the free units with what the other plans left,
     * and the real free count stays in free_all.
     */
    public static function scoped(array $inventory, ?array $categories, ?array $buildingIds, ?array $available = null): array
    {
        $types = array_map(function (array $t) use ($available) {
            $t['free_all'] = (int) $t['free'];
            if ($available !== null && array_key_exists($t['key'], $available)) {
                $t['free'] = (int) floor($available[$t['key']] + 1e-9);
            }

            return $t;
        }, self::scopedTypes($inventory['unit_types'], $categories, $buildingIds));

        return ['unit_types' => $types] + self::regroup($types);
    }

    /** Properties and uses summed from a list of unit types. */
    public static function regroup(array $types): array
    {
        return [
            'properties' => self::group($types, 'building_id', 'building_name'),
            'uses'       => self::group($types, 'project_type', null),
        ];
    }

    /** Sum the unit types per property (building_id) or per use (project_type). */
    private static function group(array $types, string $field, ?string $nameField): array
    {
        $out = [];
        foreach ($types as $t) {
            $id = $t[$field];
            $out[$id] ??= [
                $field => $id, 'name' => $nameField ? $t[$nameField] : $id,
                'free_units' => 0, 'frozen_units' => 0, 'free_area_sqm' => 0.0, 'priced_area' => 0.0, 'priced_value' => 0.0,
            ];
            $out[$id]['free_units'] += $t['free'];
            $out[$id]['frozen_units'] += $t['frozen'];
            $out[$id]['free_area_sqm'] += $t['free'] * $t['saleable_area_sqm'];
            if ($t['price_per_sqm'] !== null) {
                $out[$id]['priced_area'] += $t['free'] * $t['saleable_area_sqm'];
                $out[$id]['priced_value'] += $t['free'] * $t['saleable_area_sqm'] * $t['price_per_sqm'];
            }
        }

        return array_values(array_map(function (array $g) use ($field, $nameField) {
            $avg = $g['priced_area'] > 0 ? round($g['priced_value'] / $g['priced_area'], 2) : null;
            unset($g['priced_area'], $g['priced_value']);
            $g['free_area_sqm'] = round($g['free_area_sqm'], 2);
            $g['avg_price_per_sqm'] = $avg;
            if (! $nameField) {
                $g['category'] = $g['project_type'];
                unset($g['project_type']);
            } else {
                $g['building_name'] = $g['name'];
            }
            unset($g['name']);

            return $g;
        }, $out));
    }

    /**
     * Garden / parking / storage / other areas and unique units, summed per unit type
     * (same key as LandCostService::unitOptions).
     */
    private static function extras(Project $project, ?int $phaseId): array
    {
        $with = ['floors.units', 'wholeUnit'];
        $out = [];

        $buildings = collect();
        if ($project->setup_type === 'compound') {
            foreach ($project->compoundLands()->with(array_map(fn ($r) => 'buildings.' . $r, $with))->get() as $land) {
                if ((int) $land->id !== $phaseId) {
                    continue;
                }
                foreach ($land->buildings as $b) {
                    $buildings->push([$b, (int) $land->id]);
                }
            }
        } else {
            foreach ($project->buildings()->with($with)->get() as $b) {
                $buildings->push([$b, null]);
            }
        }

        foreach ($buildings as [$building, $pid]) {
            $bc = max(1, (int) $building->count);
            foreach ($building->floors as $floor) {
                foreach ($floor->units as $u) {
                    $mult = (int) $floor->count * $bc;
                    self::add($out, LandCostService::optionKey($pid, (int) $building->id, $u->name, $floor->floor_type_id, PropertyMeasures::unitUse($u, $floor), (float) $u->saleable_area_sqm), $u, (int) $u->count * $mult, (int) $u->unique_count * $mult);
                }
            }
            if ($building->wholeUnit) {
                $u = $building->wholeUnit;
                self::add($out, LandCostService::optionKey($pid, (int) $building->id, $u->name, null, (string) $u->project_type, (float) $u->saleable_area_sqm), $u, (int) $u->count, (int) $u->unique_count);
            }
        }

        foreach ($out as $k => $x) {
            $out[$k]['unique_pct'] = $x['unique_units'] > 0 ? round($x['unique_weight'] / $x['unique_units'], 4) : 0.0;
            unset($out[$k]['unique_weight']);
        }

        return $out;
    }

    private static function add(array &$out, string $key, $unit, int $units, int $unique): void
    {
        $out[$key] ??= ['addon_sqm' => array_fill_keys(self::ADDONS, 0.0), 'unique_units' => 0, 'unique_weight' => 0.0];
        foreach (self::ADDONS as $k) {
            $out[$key]['addon_sqm'][$k] += (float) ($unit->{$k . '_sqm'} ?? 0) * $units;
        }
        $out[$key]['unique_units'] += $unique;
        $out[$key]['unique_weight'] += $unique * (float) ($unit->uniqueness_price_percent ?? 0);
    }

    /**
     * A phase's weight when a construction cost is shared by sales: all its units (the landowner's are built too) at the price
     * they are sold at. `unpriced` = some of its units have no price.
     *
     * @return array{value: float, unpriced: bool}
     */
    public static function salesWeight(Project $project, ?int $phaseId): array
    {
        $inventory = self::forPhase($project, $phaseId);
        $plans = $project->salesPlans()->where('compound_land_id', $phaseId)->orderBy('sort')->orderBy('id')->get();
        ['prices' => $prices, 'unpriced' => $missing] = SalesPlanAllocator::prices($inventory, $plans->map(fn ($p) => $p->toPlan())->all());

        $value = 0.0;
        $unpriced = false;
        foreach ($inventory['unit_types'] as $t) {
            $area = (int) $t['total'] * (float) $t['saleable_area_sqm'];
            $value += $area * (float) $prices[$t['key']];
            $unpriced = $unpriced || ($area > 0 && isset($missing[$t['key']]));
        }

        return ['value' => round($value, 2), 'unpriced' => $unpriced];
    }
}
