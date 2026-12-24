<?php

namespace Tests\Feature;

use App\Models\ServiceType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  ServiceTypeTest — Settings › Service & Common Area Types:
//  the page lists only my company's types, add / rename / delete
//  work and say what happened, and bad input is refused.
// ══════════════════════════════════════════════════════════════════
class ServiceTypeTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private function admin(): array
    {
        $company = $this->makeCompany();

        return [$company, $this->makeUser('company_admin', $company)];
    }

    public function test_the_page_lists_only_my_companys_types(): void
    {
        [$company, $user] = $this->admin();
        $other = $this->makeCompany();
        $this->insertRow('service_types', ['company_id' => $company->id, 'name' => 'Roads']);
        $this->insertRow('service_types', ['company_id' => $company->id, 'name' => 'Gates']);
        $this->insertRow('service_types', ['company_id' => $other->id, 'name' => 'Not Mine']);

        $this->actingAs($user)->get('/settings/service-types')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Settings/ServiceTypes/Index')->has('types', 2))
            ->assertDontSee('Not Mine');
    }

    public function test_a_type_can_be_added_renamed_and_deleted(): void
    {
        [$company, $user] = $this->admin();

        $this->actingAs($user)->post('/settings/service-types', ['name' => 'Swimming pool'])
            ->assertRedirect('/settings/service-types')->assertSessionHas('success');
        $type = ServiceType::where('company_id', $company->id)->where('name', 'Swimming pool')->firstOrFail();

        $this->actingAs($user)->put("/settings/service-types/{$type->id}", ['name' => 'Main gates'])
            ->assertRedirect('/settings/service-types')->assertSessionHas('success');
        $this->assertSame('Main gates', $type->fresh()->name);

        $this->actingAs($user)->delete("/settings/service-types/{$type->id}")
            ->assertRedirect('/settings/service-types')->assertSessionHas('success');
        $this->assertNull(ServiceType::find($type->id));
    }

    public function test_an_empty_name_is_refused_on_the_name_box(): void
    {
        [, $user] = $this->admin();

        $this->actingAs($user)->post('/settings/service-types', ['name' => ''])->assertSessionHasErrors('name');
    }

    public function test_a_new_type_belongs_to_my_company(): void
    {
        [$company, $user] = $this->admin();
        $other = $this->makeCompany();

        $this->actingAs($user)->post('/settings/service-types', ['name' => 'Fence']);

        $this->assertSame(1, ServiceType::where('company_id', $company->id)->where('name', 'Fence')->count());
        $this->assertSame(0, ServiceType::where('company_id', $other->id)->count());
    }

    public function test_another_companys_type_cannot_be_changed_or_deleted(): void
    {
        [, $user] = $this->admin();
        $other = $this->makeCompany();
        $id = $this->insertRow('service_types', ['company_id' => $other->id, 'name' => 'Theirs']);

        $this->actingAs($user)->put("/settings/service-types/{$id}", ['name' => 'Mine now'])->assertNotFound();
        $this->actingAs($user)->delete("/settings/service-types/{$id}")->assertNotFound();

        $this->assertSame('Theirs', ServiceType::find($id)->name);
    }

    public function test_a_signed_out_visitor_is_sent_to_login(): void
    {
        $this->get('/settings/service-types')->assertRedirect('/login');
        $this->post('/settings/service-types', ['name' => 'X'])->assertRedirect('/login');
    }

    public function test_a_name_longer_than_120_letters_is_refused(): void
    {
        [, $user] = $this->admin();

        $this->actingAs($user)->post('/settings/service-types', ['name' => str_repeat('a', 121)])->assertSessionHasErrors('name');
    }
}
