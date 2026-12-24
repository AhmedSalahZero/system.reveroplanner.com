<?php

namespace App\Services;

use App\Models\CompoundLand;
use App\Models\Project;
use App\Support\PermitCheck;
use App\Support\PropertyMeasures;
use Illuminate\Validation\ValidationException;

// ══════════════════════════════════════════════════════════════════
//  PermitGuard
//
//  Reads the saved properties of a study (or of one phase) and compares the
//  building area of each use with the Land Use permit (see PermitCheck).
//   figures()      -> the numbers shown on the Properties page
//   assertWithin() -> after a property is saved inside a transaction: when one of
//                     ITS uses is now over its permit, stop with a plain message,
//                     which rolls the save back. Uses it does not touch are never
//                     blamed, and a use with no permit entered is never checked.
// ══════════════════════════════════════════════════════════════════
class PermitGuard
{
    /** @return array<string, array{permit: ?float, used: float, left: ?float, over: bool}> keyed by use */
    public function figures(Project $project, ?CompoundLand $phase = null): array
    {
        $landArea = $phase ? $phase->land_area_sqm : $project->land?->land_area_sqm;

        $uses = $project->landUses()
            ->when($phase, fn ($q) => $q->where('compound_land_id', $phase->id), fn ($q) => $q->whereNull('compound_land_id'))
            ->get()->map->only(['category', 'land_share_percent', 'construction_percent', 'max_floors', 'count_basements', 'count_roofs'])->all();

        $owner = $phase ?: $project;
        $buildings = $owner->buildings()->with(['floors.floorType', 'floors.units', 'wholeUnit'])->get();

        $slices = array_map(fn (array $s) => [
            'category'   => $s['category'],
            'bua'        => $s['bua'],
            'floor_name' => $s['floor']?->floorType?->name,
        ], PropertyMeasures::slices($buildings));

        return PermitCheck::evaluate($landArea === null ? null : (float) $landArea, $uses, $slices);
    }

    /** @param list<string> $touchedUses the uses of the property that was just saved */
    public function assertWithin(Project $project, ?CompoundLand $phase, array $touchedUses): void
    {
        $figures = $this->figures($project, $phase);
        $errors = [];

        foreach ($touchedUses as $use) {
            $f = $figures[$use] ?? null;
            if ($f && $f['over']) {
                $errors[] = __('projects.over_permit', [
                    'use'    => __('projects.uses.' . $use),
                    'built'  => number_format($f['used'], 0),
                    'permit' => number_format($f['permit'], 0),
                ]);
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['permit' => implode(' ', $errors)]);
        }
    }
}
