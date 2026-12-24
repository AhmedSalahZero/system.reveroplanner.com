<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  PropertyUnitCountTest — the "units" figure on a property list counts
//  every repeat of a floor card, not just one floor.
//   Tower: 7 units per floor x 6 floors = 42 units  (per_floor)
//   Villa: one unit per building                     = 1 unit (whole_building)
//   Empty villa (no unit described yet)              = 0 units
// ══════════════════════════════════════════════════════════════════
class PropertyUnitCountTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private function bank($company, string $name, string $structure): int
    {
        return $this->insertRow('property_banks', [
            'company_id' => $company->id, 'name' => $name,
            'categories' => json_encode(['residential']),
            'plot_area_sqm' => 4000, 'permitted_construction_percent' => 35, 'selling_structure' => $structure,
        ]);
    }

    public function test_the_property_bank_list_counts_units_on_every_repeat_of_a_floor(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $bank = $this->bank($company, 'Tower', 'per_floor');
        $floorType = $this->insertRow('floor_types', ['company_id' => $company->id, 'name' => 'Repeating Floor']);
        $floor = $this->insertRow('property_bank_floors', [
            'property_bank_id' => $bank, 'floor_type_id' => $floorType, 'count' => 6, 'construction_percent' => 100,
            'categories' => json_encode(['residential']), 'saleable_conversion_mode' => 'divide', 'saleable_conversion_value' => 1.2, 'sort_order' => 0,
        ]);
        $this->insertRow('property_bank_units', ['property_bank_floor_id' => $floor, 'category' => 'residential', 'name' => 'Apartment 140', 'count' => 4, 'saleable_area_sqm' => 140]);
        $this->insertRow('property_bank_units', ['property_bank_floor_id' => $floor, 'category' => 'residential', 'name' => 'Apartment 200', 'count' => 3, 'saleable_area_sqm' => 200]);

        $this->actingAs($user)->get('/settings/property-bank')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Settings/PropertyBank/Index')
                ->where('templates.0.name', 'Tower')
                ->where('templates.0.unit_count', 42));
    }

    public function test_a_whole_building_counts_as_one_unit_and_an_empty_one_as_none(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $villa = $this->bank($company, 'Villa', 'whole_building');
        $this->insertRow('property_bank_units', ['property_bank_id' => $villa, 'category' => 'residential', 'name' => 'Villa V1', 'count' => 1, 'saleable_area_sqm' => 330]);
        $this->bank($company, 'Empty Villa', 'whole_building');

        $this->actingAs($user)->get('/settings/property-bank')->assertOk()
            ->assertInertia(fn ($p) => $p->where('templates', fn ($t) => collect($t)->pluck('unit_count', 'name')->all() === ['Empty Villa' => 0, 'Villa' => 1]));
    }
}
