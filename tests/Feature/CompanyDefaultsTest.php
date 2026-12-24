<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\ConstructionActivity;
use App\Models\FloorType;
use App\Models\GovernmentalExpenseType;
use App\Models\PropertyType;
use App\Models\ServiceType;
use App\Support\CompanyDefaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  CompanyDefaultsTest — the starting lists every company receives:
//  the governmental & setup expense names and the seven construction
//  activities. They are copied once, never repeated, never put back
//  after a company deleted them, and never shared between companies.
// ══════════════════════════════════════════════════════════════════
class CompanyDefaultsTest extends TestCase
{
    use MakesAccounts, RefreshDatabase;

    public function test_the_default_lists_have_the_agreed_names(): void
    {
        $this->assertCount(11, CompanyDefaults::GOVERNMENTAL);
        $this->assertCount(7, CompanyDefaults::ACTIVITIES);
        $this->assertContains('Real estate transaction tax', CompanyDefaults::GOVERNMENTAL);
        $this->assertContains('Structure', CompanyDefaults::ACTIVITIES);
        // Only government items — brokerage, marketing, consultants and the like belong to other expense lists.
        foreach (CompanyDefaults::GOVERNMENTAL as $name) {
            $this->assertDoesNotMatchRegularExpression('/brokerage|marketing|consult|account|insurance/i', $name);
        }
    }

    public function test_seeding_gives_a_company_every_default(): void
    {
        $company = $this->makeCompany();

        CompanyDefaults::seed($company);

        $this->assertSame(11, GovernmentalExpenseType::where('company_id', $company->id)->count());
        $this->assertSame(7, ConstructionActivity::where('company_id', $company->id)->count());
        $this->assertEqualsCanonicalizing(
            CompanyDefaults::ACTIVITIES,
            ConstructionActivity::where('company_id', $company->id)->pluck('name')->all()
        );
    }

    public function test_seeding_twice_does_not_repeat_anything(): void
    {
        $company = $this->makeCompany();

        CompanyDefaults::seed($company);
        CompanyDefaults::seed($company);

        $this->assertSame(11, GovernmentalExpenseType::where('company_id', $company->id)->count());
        $this->assertSame(7, ConstructionActivity::where('company_id', $company->id)->count());
    }

    public function test_a_name_the_company_already_has_is_not_added_again_whatever_its_capitals(): void
    {
        $company = $this->makeCompany();
        ConstructionActivity::create(['company_id' => $company->id, 'name' => 'STRUCTURE', 'sort_order' => 1]);

        CompanyDefaults::seed($company);

        $this->assertSame(7, ConstructionActivity::where('company_id', $company->id)->count());
        $this->assertSame(1, ConstructionActivity::where('company_id', $company->id)->whereRaw('LOWER(name) = ?', ['structure'])->count());
    }

    public function test_a_default_the_company_deleted_is_not_put_back(): void
    {
        $company = $this->makeCompany();
        CompanyDefaults::seed($company);
        ConstructionActivity::where('company_id', $company->id)->where('name', 'Landscape')->firstOrFail()->delete();

        CompanyDefaults::seed($company);

        $this->assertSame(6, ConstructionActivity::where('company_id', $company->id)->count());
        $this->assertSame(0, ConstructionActivity::where('company_id', $company->id)->where('name', 'Landscape')->count());
    }

    public function test_each_company_gets_its_own_copy(): void
    {
        $a = $this->makeCompany();
        $b = $this->makeCompany();

        CompanyDefaults::seed($a);
        CompanyDefaults::seed($b);

        $this->assertSame(14, ConstructionActivity::whereIn('company_id', [$a->id, $b->id])->count());
        ConstructionActivity::where('company_id', $a->id)->delete();
        $this->assertSame(7, ConstructionActivity::where('company_id', $b->id)->count());
    }

    public function test_seed_all_fills_every_existing_company(): void
    {
        $a = $this->makeCompany();
        $b = $this->makeCompany();

        CompanyDefaults::seedAll();

        foreach ([$a, $b] as $company) {
            $this->assertSame(11, GovernmentalExpenseType::where('company_id', $company->id)->count());
            $this->assertSame(7, ConstructionActivity::where('company_id', $company->id)->count());
        }
    }

    public function test_a_company_created_by_the_super_admin_starts_with_the_lists(): void
    {
        $super = $this->makeUser('super_admin');

        $this->actingAs($super)->post('/companies', ['name' => 'Brand New Developer', 'status' => 'active'])
            ->assertRedirect('/companies');

        $company = Company::where('name', 'Brand New Developer')->firstOrFail();
        $this->assertSame(11, GovernmentalExpenseType::where('company_id', $company->id)->count());
        $this->assertSame(7, ConstructionActivity::where('company_id', $company->id)->count());
    }

    public function test_the_company_relations_find_the_new_lists(): void
    {
        $company = $this->makeCompany();
        CompanyDefaults::seed($company);

        $this->assertInstanceOf(Company::class, $company);
        $this->assertCount(7, $company->constructionActivities);
        $this->assertCount(0, $company->statisticaSeries);
    }
    public function test_every_company_starts_with_the_service_types_including_gates_and_fence(): void
    {
        $company = $this->makeCompany();

        CompanyDefaults::seed($company);
        CompanyDefaults::seed($company);

        $names = ServiceType::where('company_id', $company->id)->pluck('name')->all();
        $this->assertEqualsCanonicalizing(CompanyDefaults::SERVICE_TYPES, $names);
        $this->assertTrue(in_array('Gates', $names, true));
        $this->assertTrue(in_array('Fence', $names, true));
        $this->assertTrue(in_array('Landscape & green areas', $names, true));
        $this->assertFalse(in_array('Green areas', $names, true));
        $this->assertCount(10, $company->serviceTypes);
    }

    public function test_a_service_type_deleted_on_purpose_is_not_brought_back(): void
    {
        $company = $this->makeCompany();
        CompanyDefaults::seed($company);
        ServiceType::where('company_id', $company->id)->where('name', 'Parking')->firstOrFail()->delete();

        CompanyDefaults::seed($company);

        $this->assertSame(9, ServiceType::where('company_id', $company->id)->count());
    }

    // ── Floor types and the property types of each category ─────────────

    public function test_every_company_starts_with_the_agreed_floor_types(): void
    {
        $company = $this->makeCompany();

        CompanyDefaults::seed($company);
        CompanyDefaults::seed($company);

        $this->assertEqualsCanonicalizing(
            ['Basement', 'Podium', 'Mezzanine', 'Ground Floor', 'Repeating Floor', 'Service Floor', 'Roof Floor'],
            FloorType::where('company_id', $company->id)->pluck('name')->all()
        );
    }

    public function test_every_company_starts_with_property_types_in_each_of_the_four_categories(): void
    {
        $company = $this->makeCompany();

        CompanyDefaults::seed($company);
        CompanyDefaults::seed($company);

        foreach (['residential', 'commercial', 'administrative', 'medical'] as $category) {
            $names = PropertyType::where('company_id', $company->id)->where('category', $category)->pluck('name')->all();
            $this->assertEqualsCanonicalizing(CompanyDefaults::PROPERTY_TYPES[$category], $names, $category);
        }
        $this->assertContains('Apartment', CompanyDefaults::PROPERTY_TYPES['residential']);
        $this->assertContains('Shop', CompanyDefaults::PROPERTY_TYPES['commercial']);
        $this->assertContains('Office', CompanyDefaults::PROPERTY_TYPES['administrative']);
        $this->assertContains('Clinic', CompanyDefaults::PROPERTY_TYPES['medical']);
    }

    public function test_floor_and_property_types_the_company_has_or_deleted_are_not_added_again(): void
    {
        $company = $this->makeCompany();
        FloorType::create(['company_id' => $company->id, 'name' => 'ground floor', 'sort_order' => 1]);   // their own capitals
        CompanyDefaults::seed($company);
        $this->assertSame(1, FloorType::where('company_id', $company->id)->whereRaw('LOWER(name) = ?', ['ground floor'])->count());

        FloorType::where('company_id', $company->id)->where('name', 'Podium')->firstOrFail()->delete();
        PropertyType::where('company_id', $company->id)->where('name', 'Studio')->firstOrFail()->delete();
        CompanyDefaults::seed($company);

        $this->assertSame(0, FloorType::where('company_id', $company->id)->where('name', 'Podium')->count());
        $this->assertSame(0, PropertyType::where('company_id', $company->id)->where('name', 'Studio')->count());
    }

    public function test_the_same_type_name_may_exist_in_two_categories_and_each_company_has_its_own(): void
    {
        $a = $this->makeCompany();
        $b = $this->makeCompany();
        PropertyType::create(['company_id' => $a->id, 'category' => 'medical', 'name' => 'Office', 'sort_order' => 1]);   // also a default of administrative

        CompanyDefaults::seed($a);
        CompanyDefaults::seed($b);

        $this->assertSame(2, PropertyType::where('company_id', $a->id)->where('name', 'Office')->count());
        $this->assertSame(1, PropertyType::where('company_id', $b->id)->where('name', 'Office')->count());
        FloorType::where('company_id', $a->id)->delete();
        $this->assertSame(7, FloorType::where('company_id', $b->id)->count());
    }
}
