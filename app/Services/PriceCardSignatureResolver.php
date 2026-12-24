<?php

// ══════════════════════════════════════════════════════════════════
//  PriceCardSignatureResolver
//
//  A Price Card is defined by a MATCHING SIGNATURE — Unit Name +
//  Saleable Area + Floor Type + "Type" (residential/commercial/
//  administrative/medical) — not by which building or land the unit
//  physically sits on. This scans every ProjectBuildingUnit AND
//  CompoundBuildingUnit in a project (Compound is a fully separate,
//  parallel tree — per the standing architectural decision — so both
//  trees are read here, flagged as needed back in the roadmap's "What's
//  Next" section) and groups them by that signature.
//
//  Nothing here is persisted. Coverage (which/how many units
//  currently match a signature) is recomputed on every request, so a
//  later edit to Building Composition is reflected immediately — the
//  same "derived values are never stored, never cached" rule as
//  Payment Schedule previews.
//
//  Total unit count per group scales the same way every other total
//  in this app does: unit.count × floor.count (per_floor only) ×
//  building.count.
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

use App\Support\PropertyMeasures;
use App\Models\Project;
use Illuminate\Support\Collection;

class PriceCardSignatureResolver
{
    /**
     * @return Collection<int, array{
     *     key: string, unit_name: string, floor_type_id: ?int,
     *     floor_type_name: ?string, project_type: string,
     *     saleable_area_sqm: float, selling_structure: string,
     *     building_count: int, total_units: int,
     * }>
     */
    public function groups(Project $project): Collection
    {
        $rows = collect();

        // ── Regular Buildings tree (Single/Multi-Building/Complex) ──
        foreach ($project->buildings()->with(['floors.floorType', 'floors.units', 'wholeUnit'])->get() as $building) {
            foreach ($building->floors as $floor) {
                foreach ($floor->units as $unit) {
                    $rows->push($this->perFloorRow($unit, $floor, $building->id, $building->count));
                }
            }
            if ($building->wholeUnit) {
                $rows->push($this->wholeBuildingRow($building->wholeUnit, $building->id, $building->count));
            }
        }

        // ── Compound tree — fully separate/parallel structure ───────
        foreach ($project->compoundLands()->with([
            'buildings.floors.floorType', 'buildings.floors.units', 'buildings.wholeUnit',
        ])->get() as $land) {
            foreach ($land->buildings as $building) {
                foreach ($building->floors as $floor) {
                    foreach ($floor->units as $unit) {
                        $rows->push($this->perFloorRow($unit, $floor, 'compound-' . $building->id, $building->count));
                    }
                }
                if ($building->wholeUnit) {
                    $rows->push($this->wholeBuildingRow($building->wholeUnit, 'compound-' . $building->id, $building->count));
                }
            }
        }

        return $rows
            ->groupBy('key')
            ->map(function (Collection $group) {
                $first = $group->first();

                return [
                    'key'               => $first['key'],
                    'unit_name'         => $first['unit_name'],
                    'floor_type_id'     => $first['floor_type_id'],
                    'floor_type_name'   => $first['floor_type_name'],
                    'project_type'      => $first['project_type'],
                    'saleable_area_sqm' => $first['saleable_area_sqm'],
                    'selling_structure' => $first['selling_structure'],
                    'building_count'    => $group->pluck('building_id')->unique()->count(),
                    'total_units'       => $group->sum('total_units'),
                ];
            })
            ->values();
    }

    /**
     * Recompute coverage for one specific signature (used on the
     * Detail page, where the card already knows its own signature).
     */
    public function coverageFor(Project $project, string $unitName, ?int $floorTypeId, string $projectType, float $saleableAreaSqm): array
    {
        $match = $this->groups($project)->first(fn (array $g) => $g['unit_name'] === $unitName
            && $g['floor_type_id'] === $floorTypeId
            && $g['project_type'] === $projectType
            && abs($g['saleable_area_sqm'] - $saleableAreaSqm) < 0.01);

        return $match ?? ['building_count' => 0, 'total_units' => 0];
    }

    private function perFloorRow($unit, $floor, $buildingId, int $buildingCount): array
    {
        $use = PropertyMeasures::unitUse($unit, $floor);
        $key = implode('|', [$unit->name, $floor->floor_type_id ?? 'null', $use, $unit->saleable_area_sqm]);

        return [
            'key'               => $key,
            'unit_name'         => $unit->name,
            'floor_type_id'     => $floor->floor_type_id,
            'floor_type_name'   => $floor->floorType?->name,
            'project_type'      => $use,
            'saleable_area_sqm' => (float) $unit->saleable_area_sqm,
            'selling_structure' => 'per_floor',
            'building_id'       => $buildingId,
            'total_units'       => (int) $unit->count * (int) $floor->count * $buildingCount,
        ];
    }

    private function wholeBuildingRow($unit, $buildingId, int $buildingCount): array
    {
        $key = implode('|', [$unit->name, 'null', $unit->project_type, $unit->saleable_area_sqm]);

        return [
            'key'               => $key,
            'unit_name'         => $unit->name,
            'floor_type_id'     => null,
            'floor_type_name'   => null,
            'project_type'      => $unit->project_type,
            'saleable_area_sqm' => (float) $unit->saleable_area_sqm,
            'selling_structure' => 'whole_building',
            'building_id'       => $buildingId,
            // A whole-building unit's own count already mirrors its
            // building's count (see ProjectBuildingController) — not
            // multiplied again here.
            'total_units'       => (int) $unit->count,
        ];
    }
}
