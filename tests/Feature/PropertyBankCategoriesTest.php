<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  PropertyBankCategoriesTest — a floor (and a unit) may only use the
//  categories its PROPERTY has. A Residential-only property must never
//  be saved with a Medical floor, even if somebody bypasses the screen.
// ══════════════════════════════════════════════════════════════════
class PropertyBankCategoriesTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private int $floorTypeId = 0;

    /** @return array{0: \App\Models\User, 1: int, 2: int} */
    private function residentialOnlyProperty(): array
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $bankId = $this->insertRow('property_banks', [
            'company_id' => $company->id,
            'name' => 'Villa Super',
            'categories' => json_encode(['residential']),
            'plot_area_sqm' => 1000,
            'permitted_construction_percent' => 60,
            'selling_structure' => 'per_floor',
        ]);
        $typeId = $this->insertRow('property_types', [
            'company_id' => $company->id,
            'category' => 'residential',
            'name' => 'Apartment',
        ]);
        $this->floorTypeId = $this->insertRow('floor_types', ['company_id' => $company->id, 'name' => 'Ground Floor']);

        return [$user, $bankId, $typeId];
    }

    private function payload(int $typeId, array $floorCategories = ['residential'], string $unitCategory = 'residential', array $over = []): array
    {
        return array_merge([
            'name' => 'Villa Super',
            'categories' => ['residential'],
            'plot_area_sqm' => 1000,
            'permitted_construction_percent' => 60,
            'selling_structure' => 'per_floor',
            'template_unit' => null,
            'floors' => [[
                'floor_type_id' => $this->floorTypeId,
                'count' => 1,
                'construction_percent' => 100,
                'categories' => $floorCategories,
                'saleable_conversion_mode' => 'divide',
                'saleable_conversion_value' => 1.2,
                'units' => [[
                    'category' => $unitCategory,
                    'property_type_id' => $typeId,
                    'name' => 'Flat',
                    'count' => 1,
                    'saleable_area_sqm' => 50,
                ]],
            ]],
        ], $over);
    }

    public function test_a_floor_using_only_the_property_categories_saves(): void
    {
        [$user, $bankId, $typeId] = $this->residentialOnlyProperty();

        $this->actingAs($user)
            ->put("/settings/property-bank/{$bankId}", $this->payload($typeId))
            ->assertSessionHasNoErrors();
    }

    public function test_a_medical_floor_on_a_residential_only_property_is_refused(): void
    {
        [$user, $bankId, $typeId] = $this->residentialOnlyProperty();

        $this->actingAs($user)
            ->put("/settings/property-bank/{$bankId}", $this->payload($typeId, ['residential', 'medical']))
            ->assertSessionHasErrors('floors.0.categories');
    }

    public function test_a_unit_whose_category_is_not_on_its_floor_is_refused(): void
    {
        [$user, $bankId, $typeId] = $this->residentialOnlyProperty();
        $company = $user->company_id;
        $commercialType = $this->insertRow('property_types', ['company_id' => $company, 'category' => 'commercial', 'name' => 'Shop']);

        $payload = $this->payload($typeId, ['residential'], 'commercial');
        $payload['categories'] = ['residential', 'commercial']; // the property has it, but this floor does not
        $payload['floors'][0]['units'][0]['property_type_id'] = $commercialType;

        $this->actingAs($user)
            ->put("/settings/property-bank/{$bankId}", $payload)
            ->assertSessionHasErrors('floors.0.units.0.category');
    }

    public function test_a_whole_building_unit_outside_the_property_categories_is_refused(): void
    {
        [$user, $bankId, $typeId] = $this->residentialOnlyProperty();
        $medicalType = $this->insertRow('property_types', ['company_id' => $user->company_id, 'category' => 'medical', 'name' => 'Clinic']);

        $payload = $this->payload($typeId, ['residential'], 'residential', [
            'selling_structure' => 'whole_building',
            'floors' => [],
            'template_unit' => [
                'category' => 'medical',
                'property_type_id' => $medicalType,
                'name' => 'Whole clinic',
                'count' => 1,
                'saleable_area_sqm' => 300,
            ],
        ]);

        $this->actingAs($user)
            ->put("/settings/property-bank/{$bankId}", $payload)
            ->assertSessionHasErrors('template_unit.category');
    }
}
