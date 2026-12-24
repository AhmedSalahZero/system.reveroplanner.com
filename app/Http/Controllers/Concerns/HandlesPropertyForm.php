<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Project;
use App\Models\PropertyType;
use App\Support\CompanyRules;
use App\Support\PropertyMeasures;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// ══════════════════════════════════════════════════════════════════
//  HandlesPropertyForm
//
//  ONE set of rules for a property, whether it is saved in the Property Bank,
//  in a single-building study or in a phase of a compound. The three screens
//  are the same form, so the three controllers validate the same way:
//
//   - a property has one or more USES (categories); at least one;
//   - a floor offers some of them (at least one, never a use the property lacks);
//   - a unit has one use taken from its floor, a Type of that use, an optional Position;
//   - the units of a floor can never hold more saleable area than the floor.
//
//  A project property may only use the uses the study was set up with
//  ($allowedUses); the bank may use all four. Count and the uniqueness price
//  belong to a project property only.
// ══════════════════════════════════════════════════════════════════
trait HandlesPropertyForm
{
    public const USES = ['residential', 'commercial', 'administrative', 'medical'];

    public const POSITIONS = ['front', 'back', 'side', 'front_corner'];

    /**
     * @param  list<string>  $allowedUses
     * @param  string        $wholeKey  'template_unit' (bank) or 'building_unit' (projects)
     * @param  bool          $project   a project property also has Count and the uniqueness price
     */
    protected function propertyRules(array $allowedUses, string $wholeKey, bool $project): array
    {
        $rules = [
            'name'                           => ['required', 'string', 'max:255'],
            'categories'                     => ['required', 'array', 'min:1'],
            'categories.*'                   => ['distinct', Rule::in($allowedUses)],
            'plot_area_sqm'                  => ['required', 'numeric', 'min:0.01'],
            'permitted_construction_percent' => ['required', 'numeric', 'min:0.01', 'max:100'],
            'selling_structure'              => ['required', Rule::in(['per_floor', 'whole_building'])],

            $wholeKey => ['nullable', 'array'],
            ...$this->unitRules($wholeKey, $allowedUses, $project, true),

            'floors'                            => ['array'],
            'floors.*.floor_type_id'            => ['required', 'integer', CompanyRules::exists('floor_types')],
            'floors.*.count'                    => ['required', 'integer', 'min:1'],
            'floors.*.construction_percent'     => ['required', 'numeric', 'min:0.01', 'max:100'],
            'floors.*.categories'               => ['required', 'array', 'min:1'],
            'floors.*.categories.*'             => [Rule::in($allowedUses)],   // no 'distinct': it would compare across ALL floors
            'floors.*.saleable_conversion_mode' => ['required', Rule::in(['markup', 'divide'])],
            'floors.*.saleable_conversion_value' => ['required', 'numeric', 'min:0'],

            'floors.*.units' => ['array'],
            ...$this->unitRules('floors.*.units.*', $allowedUses, $project, false),
        ];

        if ($project) {
            $rules['count'] = ['required', 'integer', 'min:1'];
        }

        return $rules;
    }

    private function unitRules(string $prefix, array $allowedUses, bool $project, bool $whole): array
    {
        // The whole-building unit is only needed when the property is sold as one unit; a
        // per-floor save leaves it empty, so its fields must also allow null.
        $req = $whole ? ['required_if:selling_structure,whole_building', 'nullable'] : ['required'];

        $rules = [
            "$prefix.category"           => [...$req, Rule::in($allowedUses)],
            "$prefix.property_type_id"   => [...$req, 'integer', CompanyRules::exists('property_types')],
            "$prefix.position"           => ['nullable', Rule::in(self::POSITIONS)],
            "$prefix.name"               => [...$req, 'string', 'max:255'],
            "$prefix.unique_count"       => ['nullable', 'integer', 'min:0'],
            "$prefix.saleable_area_sqm"  => [...$req, 'numeric', 'min:0.01'],
            "$prefix.garden_sqm"         => ['nullable', 'numeric', 'min:0'],
            "$prefix.roof_sqm"           => ['nullable', 'numeric', 'min:0'],
            "$prefix.parking_sqm"        => ['nullable', 'numeric', 'min:0'],
            "$prefix.parking_slot_count" => ['nullable', 'integer', 'min:0'],
            "$prefix.storage_sqm"        => ['nullable', 'numeric', 'min:0'],
            "$prefix.other_sqm"          => ['nullable', 'numeric', 'min:0'],
            "$prefix.other_label"        => ['nullable', 'string', 'max:255'],
        ];

        // which stored unit this row was, so that what was typed for it follows a rename
        if ($project) {
            $rules["$prefix.id"] = ['nullable', 'integer'];
        }

        // The count of a whole-building unit always mirrors the property's own count.
        if (! $whole) {
            $rules["$prefix.count"] = ['required', 'integer', 'min:1'];
        } elseif (! $project) {
            $rules["$prefix.count"] = ['nullable', 'integer', 'min:1'];
        }

        // The uniqueness price is a project decision (a real Property Unique Factor, entered later).
        $rules["$prefix.uniqueness_price_percent"] = ['nullable', 'numeric'];

        return $rules;
    }

    /**
     * The rules that need the whole request, not one field: uses of floors and units, the
     * Type matching the use, the unique count, and the floor capacity.
     *
     * @param  int|null  $propertyCount  the property's own Count (projects) — a unit cannot have more unique units than that
     */
    protected function checkProperty(array $v, string $wholeKey, ?int $propertyCount = null): void
    {
        $uses = $v['categories'];
        $whole = $v['selling_structure'] === 'whole_building' ? ($v[$wholeKey] ?? null) : null;
        $typeUse = $this->typeUses($v, $wholeKey);

        if ($whole) {
            if (! in_array($whole['category'], $uses, true)) {
                $this->fail("$wholeKey.category", 'settings.unit_category_not_in_property');
            }
            $this->checkType($wholeKey, $whole, $typeUse);
            if ($propertyCount !== null && ($whole['unique_count'] ?? 0) > $propertyCount) {
                $this->fail("$wholeKey.unique_count", 'projects.unique_count_exceeds_count');
            }
        }

        foreach ($v['floors'] ?? [] as $fi => $floor) {
            if (array_diff($floor['categories'], $uses)) {
                $this->fail("floors.$fi.categories", 'settings.floor_category_not_in_property');
            }
            foreach ($floor['units'] ?? [] as $ui => $unit) {
                if (! in_array($unit['category'], $floor['categories'], true)) {
                    $this->fail("floors.$fi.units.$ui.category", 'settings.unit_category_not_in_floor');
                }
                $this->checkType("floors.$fi.units.$ui", $unit, $typeUse);
                if (($unit['unique_count'] ?? 0) > $unit['count']) {
                    $this->fail("floors.$fi.units.$ui.unique_count", 'projects.unique_count_exceeds_count');
                }
            }
        }

        $this->checkFloorCapacities($v);
    }

    /** @param array<int, string> $typeUse property type id => its use */
    private function checkType(string $key, array $unit, array $typeUse): void
    {
        if (($typeUse[(int) ($unit['property_type_id'] ?? 0)] ?? null) !== $unit['category']) {
            $this->fail("$key.property_type_id", 'settings.unit_type_not_in_category');
        }
    }

    /** @return array<int, string> the property types used in this save: id => use */
    private function typeUses(array $v, string $wholeKey): array
    {
        $ids = [(int) ($v[$wholeKey]['property_type_id'] ?? 0)];
        foreach ($v['floors'] ?? [] as $floor) {
            foreach ($floor['units'] ?? [] as $u) {
                $ids[] = (int) ($u['property_type_id'] ?? 0);
            }
        }

        return PropertyType::whereIn('id', array_unique($ids))->pluck('category', 'id')->all();
    }

    /** A floor's units can never claim more saleable area than the floor itself can supply. */
    private function checkFloorCapacities(array $v): void
    {
        $footprint = round($v['plot_area_sqm'] * $v['permitted_construction_percent'] / 100, 2);

        foreach ($v['floors'] ?? [] as $fi => $floor) {
            $construction = round($footprint * $floor['construction_percent'] / 100 * $floor['count'], 2);

            $saleable = $floor['saleable_conversion_mode'] === 'markup'
                ? round($construction * (1 + $floor['saleable_conversion_value'] / 100), 2)
                : ($floor['saleable_conversion_value'] > 0 ? round($construction / $floor['saleable_conversion_value'], 2) : 0.0);

            $allocated = collect($floor['units'] ?? [])->sum(fn ($u) => round($u['count'] * $u['saleable_area_sqm'], 2));

            if ($allocated > $saleable + 0.01) {
                throw ValidationException::withMessages([
                    "floors.$fi.units" => __('settings.floor_capacity_exceeded', [
                        'allocated' => number_format($allocated, 2),
                        'capacity'  => number_format($saleable, 2),
                    ]),
                ]);
            }
        }
    }

    private function fail(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => __($message)]);
    }

    /** The uses the study was set up with (all four when none were chosen). */
    protected function allowedUses(Project $project): array
    {
        $uses = array_values(array_intersect(self::USES, (array) ($project->project_types ?? [])));

        return $uses ?: self::USES;
    }

    /** The lists every property screen needs: Positions, Floor Types, and Types per use. */
    protected function propertyOptions(Request $request): array
    {
        $company = $request->activeCompany();
        $types = $company->propertyTypes()->orderBy('sort_order')->orderBy('name')->get(['id', 'category', 'name']);

        return [
            'categories'              => self::USES,
            'positions'               => self::POSITIONS,
            'floorTypes'              => $company->floorTypes()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'propertyTypesByCategory' => collect(self::USES)->mapWithKeys(fn ($c) => [$c => $types->where('category', $c)->values()]),
        ];
    }

    /** One unit as the shared form wants it (older rows without a use take their floor's). */
    protected function unitView($u, string $useColumn, $floor = null): array
    {
        $use = $useColumn === 'category' ? $u->category : PropertyMeasures::unitUse($u, $floor);

        return [
            'id'                       => $u->id,
            'category'                 => $use,
            'property_type_id'         => $u->property_type_id,
            'position'                 => $u->position,
            'name'                     => $u->name,
            'count'                    => $u->count,
            'unique_count'             => $u->unique_count,
            'uniqueness_price_percent' => $u->uniqueness_price_percent,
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

    /** The columns of a unit that are saved as they are (the use is mapped by the caller). */
    protected function unitColumns(array $u): array
    {
        return [
            'property_type_id'         => $u['property_type_id'],
            'position'                 => $u['position'] ?? null,
            'name'                     => $u['name'],
            'count'                    => $u['count'] ?? 1,
            'unique_count'             => $u['unique_count'] ?? 0,
            'uniqueness_price_percent' => $u['uniqueness_price_percent'] ?? null,
            'saleable_area_sqm'        => $u['saleable_area_sqm'],
            'garden_sqm'               => $u['garden_sqm'] ?? null,
            'roof_sqm'                 => $u['roof_sqm'] ?? null,
            'parking_sqm'              => $u['parking_sqm'] ?? null,
            'parking_slot_count'       => $u['parking_slot_count'] ?? null,
            'storage_sqm'              => $u['storage_sqm'] ?? null,
            'other_sqm'                => $u['other_sqm'] ?? null,
            'other_label'              => $u['other_label'] ?? null,
        ];
    }
}
