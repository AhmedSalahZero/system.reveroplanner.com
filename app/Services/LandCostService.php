<?php

// ══════════════════════════════════════════════════════════════════
//  LandCostService
//
//  Land Cost = what the company really gives for the land:
//    cash  +  the construction cost of the units handed over  +  a % of sales.
//
//  This service does the counting for the Land Cost page and for the
//  steps after it:
//    • unitOptions()       every unit type in every property, how many exist,
//                          how many are already handed to the landowner, how
//                          many are still free to hand over;
//    • frozenBySignature() handed-over units per Price Card unit type — the
//                          Price Cards use it to show the units left for
//                          sale or rent;
//    • summary()           the headline numbers of the three parts.
//
//  The CASH amount stays on the land records (project_lands / compound_lands).
//  The COST of the handed-over units is NOT worked out here: it is their
//  construction cost, known only once Construction is done (a later step).
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

use App\Support\PropertyMeasures;
use App\Models\Project;
use Illuminate\Support\Collection;

class LandCostService
{
    /** The same unit-type signature a Price Card uses (without the property). */
    public static function signatureKey(string $unitName, ?int $floorTypeId, string $projectType, float|string $area): string
    {
        return implode('|', [$unitName, $floorTypeId ?? 'null', $projectType, (string) (float) $area]);
    }

    /** One row per property + unit type, with how many units exist (no swaps taken off). */
    public static function unitTotals(Project $project): Collection
    {
        $with = ['floors.floorType', 'floors.units', 'wholeUnit'];
        $rows = collect();

        if ($project->setup_type === 'compound') {
            foreach ($project->compoundLands()->with(array_map(fn ($r) => 'buildings.' . $r, $with))->get() as $land) {
                foreach ($land->buildings as $building) {
                    self::collect($rows, $building, $land->id, $land->name);
                }
            }
        } else {
            foreach ($project->buildings()->with($with)->get() as $building) {
                self::collect($rows, $building, null, null);
            }
        }

        // The same unit type can sit on two floor rows of one property: count it once.
        return $rows->groupBy('key')->map(function (Collection $g) {
            $first = $g->first();
            $first['total'] = (int) $g->sum('total');

            return $first;
        })->values();
    }

    /** unitTotals() plus how many of each are already handed over (frozen) and how many are free. */
    public static function unitOptions(Project $project): Collection
    {
        $frozen = $project->landUnitSwaps()->get()->groupBy(
            fn ($s) => self::optionKey($s->phase_id, $s->building_id, $s->unit_name, $s->floor_type_id, $s->project_type, $s->saleable_area_sqm)
        )->map(fn ($g) => (int) $g->sum('units'));

        return self::unitTotals($project)->map(function (array $o) use ($frozen) {
            $o['frozen'] = (int) ($frozen[$o['key']] ?? 0);
            $o['free'] = max(0, $o['total'] - $o['frozen']);

            return $o;
        })->values();
    }

    /** Handed-over units per Price Card unit type: [ "Unit|floorType|type|area" => units ]. */
    public static function frozenBySignature(Project $project): array
    {
        $out = [];
        foreach ($project->landUnitSwaps()->get() as $s) {
            $key = self::signatureKey($s->unit_name, $s->floor_type_id, $s->project_type, $s->saleable_area_sqm);
            $out[$key] = ($out[$key] ?? 0) + (int) $s->units;
        }

        return $out;
    }

    /** The land money entered on the land record(s): the whole land, or the sum of the phases. */
    public static function cashEntered(Project $project): float
    {
        if ($project->setup_type === 'compound' && $project->land_mode !== 'whole') {
            return round((float) $project->compoundLands()->sum('total_land_cost'), 2);
        }

        return round((float) ($project->land()->first()?->total_land_cost ?? 0), 2);
    }

    public static function summary(Project $project): array
    {
        $swaps = $project->landUnitSwaps()->get();
        $shares = $project->landSalesShares()->get();
        $all = (float) $shares->whereNull('phase_id')->sum('percent');
        $perPhase = $shares->whereNotNull('phase_id')->groupBy('phase_id')->map(fn ($g) => (float) $g->sum('percent'));
        $highest = $perPhase->isEmpty() ? $all : round($all + (float) $perPhase->max(), 2);

        return [
            'cash'            => $project->land_pay_cash ? self::cashEntered($project) : 0.0,
            'units'           => $project->land_pay_units ? (int) $swaps->sum('units') : 0,
            'units_area_sqm'  => $project->land_pay_units ? round((float) $swaps->sum(fn ($s) => $s->totalAreaSqm()), 2) : 0.0,
            'sales_percent'   => $project->land_pay_sales ? $highest : 0.0,
        ];
    }

    /**
     * null when the shares are fine, else a message key (projects.*).
     * A phase can never give away more than 100% of its sales: its own rows plus the all-phases rows.
     *
     * @param  array<int, array{phase_id: ?int, percent: float|int|string}>  $rows
     */
    public static function salesShareProblem(array $rows): ?string
    {
        $all = 0.0;
        $perPhase = [];
        foreach ($rows as $r) {
            $pct = (float) $r['percent'];
            if (empty($r['phase_id'])) {
                $all += $pct;
            } else {
                $perPhase[(int) $r['phase_id']] = ($perPhase[(int) $r['phase_id']] ?? 0.0) + $pct;
            }
        }
        if ($all > 100.0001) {
            return 'land_cost_shares_over_all';
        }
        foreach ($perPhase as $pct) {
            if ($all + $pct > 100.0001) {
                return 'land_cost_shares_over_phase';
            }
        }

        return null;
    }

    public static function optionKey(?int $phaseId, int $buildingId, string $unitName, ?int $floorTypeId, string $projectType, float|string $area): string
    {
        return ($phaseId ?? 0) . '#' . $buildingId . '#' . self::signatureKey($unitName, $floorTypeId, $projectType, $area);
    }

    private static function collect(Collection $rows, $building, ?int $phaseId, ?string $phaseName): void
    {
        $count = max(1, (int) $building->count);

        foreach ($building->floors as $floor) {
            foreach ($floor->units as $unit) {
                $rows->push(self::row($phaseId, $phaseName, $building, $unit->name, $floor->floor_type_id, $floor->floorType?->name,
                    PropertyMeasures::unitUse($unit, $floor), (float) $unit->saleable_area_sqm, (int) $unit->count * (int) $floor->count * $count));
            }
        }
        if ($building->wholeUnit) {
            $u = $building->wholeUnit;
            // A whole-building unit's own count already mirrors the building's count.
            $rows->push(self::row($phaseId, $phaseName, $building, $u->name, null, null,
                (string) $u->project_type, (float) $u->saleable_area_sqm, (int) $u->count));
        }
    }

    private static function row(?int $phaseId, ?string $phaseName, $building, string $unitName, ?int $floorTypeId, ?string $floorTypeName, string $projectType, float $area, int $total): array
    {
        return [
            'key'             => self::optionKey($phaseId, (int) $building->id, $unitName, $floorTypeId, $projectType, $area),
            'phase_id'        => $phaseId,
            'phase_name'      => $phaseName,
            'building_id'     => (int) $building->id,
            'building_name'   => (string) $building->name,
            'unit_name'       => $unitName,
            'floor_type_id'   => $floorTypeId,
            'floor_type_name' => $floorTypeName,
            'project_type'    => $projectType,
            'saleable_area_sqm' => $area,
            'total'           => $total,
        ];
    }
}
