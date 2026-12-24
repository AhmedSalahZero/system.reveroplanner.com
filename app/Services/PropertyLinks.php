<?php

// ══════════════════════════════════════════════════════════════════
//  PropertyLinks
//
//  Price cards, land swaps and the Sales / Rent Plan rows point at a unit
//  type by what it is: name, floor type, use and area. So when a property is
//  edited, those links are moved to the new description of the same unit
//  (matched by the unit's id in the form). A unit type that is removed while
//  something is typed for it is reported first, so the person can decide.
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

use App\Models\Project;
use App\Support\PropertyMeasures;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PropertyLinks
{
    /** Refuse (until confirmed) a save that removes a unit type in use; returns the unit types that change. */
    public static function review(Project $project, $building, array $v, bool $confirmed): array
    {
        $before = self::stored($building);
        $after = self::typed($v);
        $keys = array_column($after, 'key');

        $moved = $lost = [];
        foreach (collect($before)->groupBy('key') as $key => $units) {
            if (in_array($key, $keys, true)) {
                continue;
            }
            $ids = $units->pluck('id')->all();
            $next = collect($after)->first(fn ($u) => $u['id'] !== null && in_array($u['id'], $ids, true));
            if ($next) {
                $moved[$key] = $next;
            } else {
                $used = self::usedIn($project, $building, $units[0]);
                if ($used !== []) {
                    $lost[] = $units[0]['unit_name'] . ' (' . implode(', ', $used) . ')';
                }
            }
        }

        // The page was opened before another save, which gave the units new ids: whether a unit was renamed or removed on it
        // cannot be told, so what is typed for it is not given up.
        $sent = array_filter(array_column($after, 'id'));
        if ($lost !== [] && array_diff($sent, array_column($before, 'id')) !== []) {
            throw ValidationException::withMessages(['version' => __('projects.changed_since_opened')]);
        }
        if ($lost !== [] && ! $confirmed) {
            throw ValidationException::withMessages(['links_in_use' => __('projects.links_in_use', ['list' => implode('; ', $lost)])]);
        }

        return $moved;
    }

    /** Point everything typed for the old unit types at their new description. */
    public static function carry(Project $project, $building, array $moved): void
    {
        if ($moved === []) {
            return;
        }
        $phase = self::phaseOf($building);
        $full = fn (string $sig) => $phase . '#' . $building->id . '#' . $sig;

        $map = [];
        foreach ($moved as $old => $new) {
            $map[$full($old)] = $full($new['key']);
        }
        foreach (['sales_plans', 'rent_plans'] as $table) {
            foreach (DB::table($table)->where('project_id', $project->id)->get(['id', 'unit_rows']) as $plan) {
                $rows = json_decode((string) $plan->unit_rows, true) ?: [];
                $changed = false;
                foreach ($rows as &$row) {
                    if (isset($row['key'], $map[$row['key']])) {
                        $row['key'] = $map[$row['key']];
                        $changed = true;
                    }
                }
                unset($row);
                if ($changed) {
                    DB::table($table)->where('id', $plan->id)->update(['unit_rows' => json_encode($rows)]);
                }
            }
        }

        $swaps = DB::table('project_land_unit_swaps')->where('project_id', $project->id)->where('building_id', $building->id)->get()
            ->filter(fn ($s) => (int) ($s->phase_id ?? 0) === $phase);
        foreach ($swaps as $s) {
            $new = $moved[self::keyOf($s)] ?? null;
            if ($new) {
                DB::table('project_land_unit_swaps')->where('id', $s->id)->update(self::columns($new));
            }
        }

        // a price card is shared by every property that has the same unit type
        $everywhere = LandCostService::unitTotals($project)
            ->map(fn ($r) => LandCostService::signatureKey($r['unit_name'], $r['floor_type_id'], $r['project_type'], $r['saleable_area_sqm']))->all();
        $cards = DB::table('price_cards')->where('project_id', $project->id)->get()->keyBy(fn ($c) => self::keyOf($c));
        foreach ($moved as $old => $new) {
            $card = $cards->get($old);
            if (! $card || $cards->has($new['key'])) {
                continue;
            }
            if (in_array($old, $everywhere, true)) {
                $copy = self::columns($new) + (array) $card;
                unset($copy['id']);
                DB::table('price_cards')->insert($copy);
            } else {
                DB::table('price_cards')->where('id', $card->id)->update(self::columns($new));
            }
        }
    }

    /** Where a whole property is used, in words — shown before it is deleted. */
    public static function propertyUse(Project $project, $building): array
    {
        $used = [];
        foreach (self::stored($building) as $unit) {
            $used = array_merge($used, self::usedIn($project, $building, $unit));
        }
        $phase = self::phaseOf($building);
        $mine = fn ($q) => $q->where('project_id', $project->id)->where('building_id', $building->id)
            ->when($phase, fn ($q) => $q->where('compound_land_id', $phase));
        if ($mine(DB::table('construction_plans'))->exists()) {
            $used[] = __('projects.link_construction');
        }
        if ($mine(DB::table('soft_cost_plans'))->exists()) {
            $used[] = __('projects.link_soft_cost');
        }
        foreach (DB::table('sales_plans')->where('project_id', $project->id)->get(['compound_land_id', 'property_rows']) as $plan) {
            if ((int) ($plan->compound_land_id ?? 0) === $phase
                && collect(json_decode((string) $plan->property_rows, true) ?: [])->contains(fn ($r) => (int) ($r['building_id'] ?? 0) === (int) $building->id)) {
                $used[] = __('projects.link_sales');
            }
        }

        return array_values(array_unique($used));
    }

    private static function usedIn(Project $project, $building, array $unit): array
    {
        $phase = self::phaseOf($building);
        $full = $phase . '#' . $building->id . '#' . $unit['key'];
        $used = [];

        $elsewhere = LandCostService::unitTotals($project)->contains(fn ($r) => ((int) $r['building_id'] !== (int) $building->id || (int) ($r['phase_id'] ?? 0) !== $phase)
            && LandCostService::signatureKey($r['unit_name'], $r['floor_type_id'], $r['project_type'], $r['saleable_area_sqm']) === $unit['key']);
        if (! $elsewhere && DB::table('price_cards')->where('project_id', $project->id)->get()->contains(fn ($c) => self::keyOf($c) === $unit['key'])) {
            $used[] = __('projects.link_price_card');
        }

        $typed = fn (string $table, array $fields) => DB::table($table)->where('project_id', $project->id)->pluck('unit_rows')
            ->contains(fn ($json) => collect(json_decode((string) $json, true) ?: [])->contains(
                fn ($r) => ($r['key'] ?? '') === $full && collect($fields)->contains(fn ($f) => ! empty($r[$f]))));
        if ($typed('sales_plans', ['units_for_sale', 'price_per_sqm', 'installment_plan_id'])) {
            $used[] = __('projects.link_sales');
        }
        if ($typed('rent_plans', ['units_for_rent', 'rent_per_unit', 'rent_per_sqm'])) {
            $used[] = __('projects.link_rent');
        }
        if (DB::table('project_land_unit_swaps')->where('project_id', $project->id)->where('building_id', $building->id)->get()
            ->contains(fn ($s) => (int) ($s->phase_id ?? 0) === $phase && self::keyOf($s) === $unit['key'])) {
            $used[] = __('projects.link_swap');
        }

        return $used;
    }

    private static function phaseOf($building): int
    {
        return (int) ($building->compound_land_id ?? 0);
    }

    private static function keyOf(object $row): string
    {
        return LandCostService::signatureKey($row->unit_name, $row->floor_type_id === null ? null : (int) $row->floor_type_id, $row->project_type, $row->saleable_area_sqm);
    }

    private static function columns(array $u): array
    {
        return ['unit_name' => $u['unit_name'], 'floor_type_id' => $u['floor_type_id'], 'project_type' => $u['project_type'], 'saleable_area_sqm' => $u['area']];
    }

    private static function unit(?int $id, string $name, ?int $floorTypeId, string $use, float $area): array
    {
        return [
            'id' => $id, 'unit_name' => $name, 'floor_type_id' => $floorTypeId, 'project_type' => $use, 'area' => $area,
            'key' => LandCostService::signatureKey($name, $floorTypeId, $use, $area),
        ];
    }

    private static function stored($building): array
    {
        $building->load(['floors.units', 'wholeUnit']);
        $out = [];
        foreach ($building->floors as $floor) {
            foreach ($floor->units as $u) {
                $out[] = self::unit((int) $u->id, $u->name, $floor->floor_type_id, PropertyMeasures::unitUse($u, $floor), (float) $u->saleable_area_sqm);
            }
        }
        if ($u = $building->wholeUnit) {
            $out[] = self::unit((int) $u->id, $u->name, null, (string) $u->project_type, (float) $u->saleable_area_sqm);
        }

        return $out;
    }

    private static function typed(array $v): array
    {
        $id = fn (array $u) => empty($u['id']) ? null : (int) $u['id'];
        $out = [];
        foreach ($v['floors'] ?? [] as $floor) {
            foreach ($floor['units'] ?? [] as $u) {
                $out[] = self::unit($id($u), $u['name'], (int) $floor['floor_type_id'], $u['category'], (float) $u['saleable_area_sqm']);
            }
        }
        $u = $v['building_unit'] ?? null;
        if (($v['selling_structure'] ?? '') === 'whole_building' && ! empty($u)) {
            $out[] = self::unit($id($u), $u['name'], null, $u['category'], (float) $u['saleable_area_sqm']);
        }

        return $out;
    }
}
