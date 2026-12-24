<?php

// ══════════════════════════════════════════════════════════════════
//  StudyCopyService
//
//  A full copy of a study: the Study Info row and everything saved under it (land, land use, properties,
//  price cards and factors, sales, rent, construction, soft cost, funding, valuation). It is all or
//  nothing (one database transaction).
//
//  Records point at each other by number (phase, property, price factor), also inside saved lists,
//  so every such number is changed to the number of the copied record.
//
//  A NEW TABLE THAT HOLDS STUDY DATA MUST BE ADDED HERE (StudyFixesTest fails until it is).
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

use App\Models\Project;
use Illuminate\Support\Facades\DB;

class StudyCopyService
{
    /** Tables with a project_id that need no special handling beyond re-pointing phases and properties. */
    private const PLAIN = [
        'price_cards', 'project_funding', 'project_valuation', 'project_land_sales_shares', 'project_land_unit_swaps',
        'project_land_uses', 'project_setup_expenses',
        'rent_plans', 'sales_plans', 'soft_cost_plans', 'construction_plans',
    ];

    /** Every table with a project_id column that copy() handles. */
    public const TABLES = [
        'compound_lands', 'project_buildings', 'project_lands', 'price_adjustment_factors', ...self::PLAIN,
    ];

    /**
     * @param  array<string, mixed>  $overrides  values of the new Study Info row (name, status …)
     */
    public static function copy(Project $project, array $overrides = []): Project
    {
        return DB::transaction(function () use ($project, $overrides) {
            $copy = $project->replicate(['is_active']);
            $copy->forceFill($overrides)->save();

            $old = (int) $project->id;
            $new = (int) $copy->id;

            $phases = self::rows('compound_lands', 'project_id', [$old], fn () => ['project_id' => $new]);
            $compoundBuildings = self::rows('compound_buildings', 'compound_land_id', array_keys($phases),
                fn ($r) => ['compound_land_id' => $phases[$r['compound_land_id']]]);
            $projectBuildings = self::rows('project_buildings', 'project_id', [$old], fn () => ['project_id' => $new]);
            self::floorsAndUnits('compound', $compoundBuildings);
            self::floorsAndUnits('project', $projectBuildings);

            self::rows('project_lands', 'project_id', [$old], fn () => ['project_id' => $new]);

            $factors = self::rows('price_adjustment_factors', 'project_id', [$old], fn () => ['project_id' => $new]);

            // a study has phases (compound) or its own buildings; properties are numbered accordingly
            $buildings = $project->setup_type === 'compound' ? $compoundBuildings : $projectBuildings;
            $maps = ['phases' => $phases, 'buildings' => $buildings, 'factors' => $factors];

            foreach (self::PLAIN as $table) {
                self::rows($table, 'project_id', [$old], fn ($r) => ['project_id' => $new] + self::repoint($r, $maps));
            }

            self::copyOwnPaymentPlans($old, $new);

            return $copy;
        });
    }

    private static function floorsAndUnits(string $kind, array $buildings): void
    {
        $floorKey = "{$kind}_building_floor_id";
        $buildingKey = "{$kind}_building_id";

        $floors = self::rows("{$kind}_building_floors", $buildingKey, array_keys($buildings),
            fn ($r) => [$buildingKey => $buildings[$r[$buildingKey]]]);
        // units of a floor
        self::rows("{$kind}_building_units", $floorKey, array_keys($floors),
            fn ($r) => [$floorKey => $floors[$r[$floorKey]]] + ($r[$buildingKey] ? [$buildingKey => $buildings[$r[$buildingKey]]] : []));
        // the single unit of a building sold as a whole (no floor)
        self::rows("{$kind}_building_units", $buildingKey, array_keys($buildings),
            fn ($r) => [$buildingKey => $buildings[$r[$buildingKey]]], fn ($q) => $q->whereNull($floorKey));
    }

    /** Copies the rows whose $column is one of $ids, and returns [old id => new id]. */
    private static function rows(string $table, string $column, array $ids, callable $changes, ?callable $filter = null): array
    {
        if ($ids === []) {
            return [];
        }
        $map = [];
        $query = DB::table($table)->whereIn($column, $ids)->orderBy('id');
        if ($filter) {
            $filter($query);
        }
        foreach ($query->get() as $row) {
            $row = (array) $row;
            $oldId = $row['id'];
            $data = $changes($row) + $row;
            unset($data['id']);
            $map[$oldId] = (int) DB::table($table)->insertGetId($data);
        }

        return $map;
    }

    /** The changed columns of a row so that it points at the copied phases, properties and price factors. */
    private static function repoint(array $row, array $maps): array
    {
        ['phases' => $phases, 'buildings' => $buildings, 'factors' => $factors] = $maps;
        $phase = fn ($id) => $phases[(int) $id] ?? $id;
        $building = fn ($id) => $buildings[(int) $id] ?? $id;
        // "phase#property#unit…" keys of the Sales Plan and Rent Plan rows
        $unitKey = function (string $key) use ($phase, $building) {
            $p = explode('#', $key, 3);

            return count($p) === 3 ? ($p[0] === '0' ? '0' : $phase($p[0])) . '#' . $building($p[1]) . '#' . $p[2] : $key;
        };

        $out = [];
        $json = function (string $column, callable $change) use ($row, &$out) {
            $value = isset($row[$column]) ? json_decode((string) $row[$column], true) : null;
            if (is_array($value) && $value !== []) {
                $out[$column] = json_encode($change($value));
            }
        };

        foreach (['compound_land_id', 'phase_id'] as $column) {
            if (! empty($row[$column])) {
                $out[$column] = $phase($row[$column]);
            }
        }
        if (! empty($row['building_id'])) {
            $out['building_id'] = $building($row['building_id']);
        }
        $json('building_ids', fn ($v) => array_map(fn ($id) => (int) $building($id), $v));
        $json('unit_rows', fn ($v) => array_map(function ($line) use ($unitKey) {
            if (isset($line['key'])) {
                $line['key'] = $unitKey((string) $line['key']);
            }

            return $line;
        }, $v));
        $json('property_rows', fn ($v) => array_map(function ($line) use ($building) {
            if (isset($line['building_id'])) {
                $line['building_id'] = (int) $building($line['building_id']);
            }

            return $line;
        }, $v));
        $json('adjust_weights', fn ($v) => array_map(function ($w) use ($factors) {
            if (isset($w['factor_id'])) {
                $w['factor_id'] = $factors[(int) $w['factor_id']] ?? $w['factor_id'];
            }

            return $w;
        }, $v));

        // lists keyed by a number: the manual split is by phase (whole study) or by property (one phase),
        // the shares of an expense are by phase
        $rekey = function (array $v, callable $change) {
            $new = [];
            foreach ($v as $k => $x) {
                $new[$change($k)] = $x;
            }

            return (object) $new;
        };
        $byPhase = ($row['scope'] ?? 'project') === 'project';
        $json('manual_split', fn ($v) => $rekey($v, $byPhase ? $phase : $building));
        $json('phase_shares', fn ($v) => $rekey($v, $phase));
        $json('custom_shares', fn ($v) => $rekey($v, $phase));

        return $out;
    }

    /** A quick study owns its payment plans (named "QS<study> …"): the copy gets its own. */
    private static function copyOwnPaymentPlans(int $old, int $new): void
    {
        $plans = DB::table('installment_collection_plans')->where('name', 'like', "QS{$old} %")->whereNull('deleted_at')->get();
        foreach ($plans as $plan) {
            $data = (array) $plan;
            $was = (int) $data['id'];
            unset($data['id']);
            $data['name'] = "QS{$new} " . substr($data['name'], strlen("QS{$old} "));
            $is = (int) DB::table('installment_collection_plans')->insertGetId($data);
            DB::table('sales_plans')->where('project_id', $new)->where('installment_plan_id', $was)->update(['installment_plan_id' => $is]);
        }
    }
}
