<?php

// ══════════════════════════════════════════════════════════════════
//  ConstructionInventory — what there is to build, per phase and per property.
//  Nothing is stored: it is read from Properties on every request, so a later change shows at once.
//
//  Built-up area (BUA) of a property = footprint × Σ (floor construction % × floor count) × identical buildings.
//  Units are counted PER FLOOR; a villa sold as one unit counts once per building.
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

use App\Models\Project;

class ConstructionInventory
{
    /**
     * @return array<int, array{id: ?int, name: string, land_sqm: float, properties: array<int, array{id: int, name: string, count: int, bua: float, sellable: float, units: int}>}>
     */
    public static function forProject(Project $project): array
    {
        if ($project->setup_type === 'compound') {
            return $project->compoundLands()->with(['buildings.floors.units', 'buildings.wholeUnit'])->get()
                ->map(fn ($land) => [
                    'id' => (int) $land->id, 'name' => (string) $land->name, 'land_sqm' => (float) ($land->land_area_sqm ?? 0),
                    'properties' => self::properties($land->buildings),
                ])->values()->all();
        }

        $project->loadMissing('land');

        return [[
            'id' => null, 'name' => (string) $project->name, 'land_sqm' => (float) ($project->land?->land_area_sqm ?? 0),
            'properties' => self::properties($project->buildings()->with(['floors.units', 'wholeUnit'])->get()),
        ]];
    }

    private static function properties($buildings): array
    {
        $out = [];
        foreach ($buildings as $b) {
            $copies    = max(1, (int) $b->count);
            $footprint = (float) ($b->plot_area_sqm ?? 0) * (float) ($b->permitted_construction_percent ?? 0) / 100;
            $bua = $sellable = 0.0;
            $units = 0;
            foreach ($b->floors as $floor) {
                $bua += $footprint * (float) $floor->construction_percent / 100 * (int) $floor->count * $copies;
                if ($b->selling_structure !== 'whole_building') {
                    foreach ($floor->units as $u) {
                        $units += (int) $u->count * (int) $floor->count * $copies;
                        $sellable += (int) $u->count * (float) $u->saleable_area_sqm * (int) $floor->count * $copies;
                    }
                }
            }
            if ($b->selling_structure === 'whole_building' && $b->wholeUnit) {
                $units += $copies;
                $sellable += (float) $b->wholeUnit->saleable_area_sqm * $copies;
            }
            $out[] = [
                'id' => (int) $b->id, 'name' => (string) $b->name, 'count' => $copies,
                'bua' => round($bua, 2), 'sellable' => round($sellable, 2), 'units' => $units,
            ];
        }

        return $out;
    }
}
