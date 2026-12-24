<?php

namespace App\Services;

use App\Models\PropertyBank;
use App\Support\PropertyMeasures;
use Illuminate\Database\Eloquent\Model;

// ══════════════════════════════════════════════════════════════════
//  PropertyCopyService
//
//  A property in a project is a COPY of a Property Bank design: changing
//  one never changes the other (Property Bank edits never affect projects).
//
//  The bank, a single-building study and a phase now keep a property in
//  ONE structure — uses on the property and on every floor, and a use, a
//  Type and a Position on every unit — so a copy in either direction is a
//  straight copy: nothing is split, folded or dropped.
//  Two things stay on one side only, on purpose:
//   - Count (how many identical buildings) belongs to the project;
//   - the uniqueness price % is a project pricing decision. The bank keeps it
//     when it was there, so bank -> project -> bank loses nothing.
//  Works for project properties and phase (compound) properties: both
//  have the same floors / units / wholeUnit relations.
// ══════════════════════════════════════════════════════════════════
class PropertyCopyService
{
    /** @param Model $owner Project or CompoundLand (has buildings()) */
    public function bankToProject(PropertyBank $bank, Model $owner, int $count, int $companyId): Model
    {
        $bank->loadMissing(['floors.units', 'wholeUnit']);

        $building = $owner->buildings()->create([
            'name'                           => $bank->name,
            'categories'                     => array_values($bank->categories ?: ['residential']),
            'plot_area_sqm'                  => $bank->plot_area_sqm,
            'count'                          => max(1, $count),
            'permitted_construction_percent' => $bank->permitted_construction_percent,
            'selling_structure'              => $bank->selling_structure,
        ]);

        foreach ($bank->floors as $i => $floor) {
            $cats = array_values($floor->categories ?: $bank->categories ?: ['residential']);
            $row = $building->floors()->create([
                'floor_type_id'             => $floor->floor_type_id,
                'count'                     => $floor->count,
                'construction_percent'      => $floor->construction_percent,
                'saleable_conversion_mode'  => $floor->saleable_conversion_mode,
                'saleable_conversion_value' => $floor->saleable_conversion_value,
                'categories'                => $cats,
                'project_type'              => $cats[0],
                'sort_order'                => $i,
            ]);
            foreach ($floor->units as $j => $u) {
                $row->units()->create($this->unitValues($u) + ['project_type' => $u->category, 'sort_order' => $j]);
            }
        }

        if ($bank->selling_structure === 'whole_building' && $bank->wholeUnit) {
            $u = $bank->wholeUnit;
            $building->wholeUnit()->create(array_merge($this->unitValues($u), ['project_type' => $u->category, 'count' => max(1, $count)])); // always mirrors the building's own Count
        }

        return $building;
    }

    public function projectToBank(Model $building, int $companyId, ?string $name = null): PropertyBank
    {
        $building->loadMissing(['floors.units', 'wholeUnit']);

        $categories = $building->categories ?: $this->usesOf($building);

        $bank = PropertyBank::create([
            'company_id'                     => $companyId,
            'name'                           => $this->freeBankName($companyId, $name ?: $building->name),
            'categories'                     => array_values($categories),
            'plot_area_sqm'                  => $building->plot_area_sqm,
            'permitted_construction_percent' => $building->permitted_construction_percent,
            'selling_structure'              => $building->selling_structure,
        ]);

        foreach ($building->floors as $i => $floor) {
            $row = $bank->floors()->create([
                'floor_type_id'             => $floor->floor_type_id,
                'count'                     => $floor->count,
                'construction_percent'      => $floor->construction_percent,
                'categories'                => array_values($floor->categories ?: [$floor->project_type]),
                'saleable_conversion_mode'  => $floor->saleable_conversion_mode,
                'saleable_conversion_value' => $floor->saleable_conversion_value,
                'sort_order'                => $i,
            ]);
            foreach ($floor->units as $j => $u) {
                $row->units()->create($this->unitValues($u) + ['category' => PropertyMeasures::unitUse($u, $floor), 'sort_order' => $j]);
            }
        }

        if ($building->selling_structure === 'whole_building' && $building->wholeUnit) {
            $u = $building->wholeUnit;
            $bank->wholeUnit()->create(array_merge($this->unitValues($u), ['category' => $u->project_type, 'count' => 1])); // a design is one instance of itself
        }

        return $bank;
    }

    /** The unit columns both sides share. */
    private function unitValues($u): array
    {
        return [
            'property_type_id'         => $u->property_type_id,
            'position'                 => $u->position,
            'name'                     => $u->name,
            'count'                    => $u->count,
            'unique_count'             => $u->unique_count ?? 0,
            'uniqueness_price_percent' => $u->uniqueness_price_percent ?? null,
            'saleable_area_sqm'        => $u->saleable_area_sqm,
            'garden_sqm'               => $u->garden_sqm,
            'roof_sqm'                 => $u->roof_sqm,
            'parking_sqm'              => $u->parking_sqm,
            'parking_slot_count'       => $u->parking_slot_count,
            'storage_sqm'              => $u->storage_sqm,
            'other_sqm'                => $u->other_sqm,
            'other_label'              => $u->other_label,
        ];
    }

    /** Older rows saved before a property had its own uses. */
    private function usesOf(Model $building): array
    {
        $uses = $building->floors->pluck('project_type')->all();
        if ($building->wholeUnit) {
            $uses[] = $building->wholeUnit->project_type;
        }

        return array_values(array_unique(array_filter($uses))) ?: ['residential'];
    }

    private function freeBankName(int $companyId, string $name): string
    {
        $taken = PropertyBank::where('company_id', $companyId)->pluck('name')->all();
        if (!in_array($name, $taken, true)) {
            return $name;
        }
        $candidate = $name . ' (copy)';
        for ($i = 2; in_array($candidate, $taken, true); $i++) {
            $candidate = $name . ' (copy ' . $i . ')';
        }

        return $candidate;
    }
}
