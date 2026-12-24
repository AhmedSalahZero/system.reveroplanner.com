<?php

namespace Tests\Feature;

use App\Models\ConstructionActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  ConstructionActivityTest — Settings › Construction Activities:
//  the page lists only my company's activities, add / rename / delete
//  work and say what happened, and bad input is refused.
// ══════════════════════════════════════════════════════════════════
class ConstructionActivityTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private function admin(): array
    {
        $company = $this->makeCompany();

        return [$company, $this->makeUser('company_admin', $company)];
    }

    public function test_the_page_lists_only_my_companys_activities(): void
    {
        [$company, $user] = $this->admin();
        $other = $this->makeCompany();
        $this->insertRow('construction_activities', ['company_id' => $company->id, 'name' => 'Structure']);
        $this->insertRow('construction_activities', ['company_id' => $company->id, 'name' => 'Finishing']);
        $this->insertRow('construction_activities', ['company_id' => $other->id, 'name' => 'Not Mine']);

        $this->actingAs($user)->get('/settings/construction-activities')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Settings/ConstructionActivities/Index')->has('activities', 2))
            ->assertDontSee('Not Mine');
    }

    public function test_an_activity_can_be_added_renamed_and_deleted(): void
    {
        [$company, $user] = $this->admin();

        $this->actingAs($user)->post('/settings/construction-activities', ['name' => 'Facades'])
            ->assertRedirect('/settings/construction-activities')->assertSessionHas('success');
        $activity = ConstructionActivity::where('company_id', $company->id)->where('name', 'Facades')->firstOrFail();

        $this->actingAs($user)->put("/settings/construction-activities/{$activity->id}", ['name' => 'Facades & cladding'])
            ->assertRedirect('/settings/construction-activities')->assertSessionHas('success');
        $this->assertSame('Facades & cladding', $activity->fresh()->name);

        $this->actingAs($user)->delete("/settings/construction-activities/{$activity->id}")
            ->assertRedirect('/settings/construction-activities')->assertSessionHas('success');
        $this->assertNull(ConstructionActivity::find($activity->id));
    }

    public function test_an_empty_name_is_refused_on_the_name_box(): void
    {
        [, $user] = $this->admin();

        $this->actingAs($user)->post('/settings/construction-activities', ['name' => ''])->assertSessionHasErrors('name');
    }

    public function test_a_new_activity_belongs_to_my_company(): void
    {
        [$company, $user] = $this->admin();
        $other = $this->makeCompany();

        $this->actingAs($user)->post('/settings/construction-activities', ['name' => 'Piling']);

        $this->assertSame(1, ConstructionActivity::where('company_id', $company->id)->where('name', 'Piling')->count());
        $this->assertSame(0, ConstructionActivity::where('company_id', $other->id)->count());
    }

    public function test_another_companys_activity_cannot_be_changed_or_deleted(): void
    {
        [, $user] = $this->admin();
        $other = $this->makeCompany();
        $id = $this->insertRow('construction_activities', ['company_id' => $other->id, 'name' => 'Theirs']);

        $this->actingAs($user)->put("/settings/construction-activities/{$id}", ['name' => 'Mine now'])->assertNotFound();
        $this->actingAs($user)->delete("/settings/construction-activities/{$id}")->assertNotFound();

        $this->assertSame('Theirs', ConstructionActivity::find($id)->name);
    }

    public function test_a_signed_out_visitor_is_sent_to_login(): void
    {
        $this->get('/settings/construction-activities')->assertRedirect('/login');
        $this->post('/settings/construction-activities', ['name' => 'X'])->assertRedirect('/login');
    }
}
