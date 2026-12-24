<?php

namespace Tests\Feature;

use App\Models\InstallmentCollectionPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  InstallmentPlanTest — Settings > Installment Plans (the reusable
//  customer payment plans): the list shows my plans with a summary,
//  create / edit / delete work, wrong percentages and months are
//  refused, and the live preview answers with the dated rows.
// ══════════════════════════════════════════════════════════════════
class InstallmentPlanTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private function admin(): array
    {
        $company = $this->makeCompany();

        return [$company, $this->makeUser('company_admin', $company)];
    }

    private function plan(array $over = []): array
    {
        return array_merge([
            'name' => '10% down, 90% over 9 months',
            'description' => 'A simple plan',
            'signing_pct' => 10, 'signing_month' => 0,
            'installment_rows' => [['pct' => 10, 'count' => 9, 'start_month' => 1, 'interval' => 'monthly']],
        ], $over);
    }

    public function test_the_list_shows_my_plans_and_the_create_page_opens(): void
    {
        [$company, $user] = $this->admin();
        $this->insertRow('installment_collection_plans', ['company_id' => $company->id, 'name' => 'Plan A']);
        $other = $this->makeCompany();
        $this->insertRow('installment_collection_plans', ['company_id' => $other->id, 'name' => 'Not Mine']);

        $this->actingAs($user)->get('/settings/installment-plans')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Settings/InstallmentPlans/Index')
                ->has('plans', 1)->where('plans.0.name', 'Plan A')->has('plans.0.summary'));

        $this->actingAs($user)->get('/settings/installment-plans/create')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Settings/InstallmentPlans/Create'));
    }

    public function test_saving_creates_a_plan_in_my_company(): void
    {
        [$company, $user] = $this->admin();

        $this->actingAs($user)->post('/settings/installment-plans', $this->plan())
            ->assertRedirect('/settings/installment-plans')->assertSessionHas('success');

        $plan = InstallmentCollectionPlan::where('company_id', $company->id)->firstOrFail();
        $this->assertSame('10% down, 90% over 9 months', $plan->name);
        $this->assertEquals(10.0, $plan->signing_pct);
        $this->assertSame(9, (int) $plan->installment_rows[0]['count']);
    }

    public function test_the_edit_page_opens_with_the_saved_values_and_saving_changes_them(): void
    {
        [$company, $user] = $this->admin();
        $this->actingAs($user)->post('/settings/installment-plans', $this->plan());
        $plan = InstallmentCollectionPlan::where('company_id', $company->id)->firstOrFail();

        $this->actingAs($user)->get("/settings/installment-plans/{$plan->id}/edit")->assertOk()
            ->assertInertia(fn ($p) => $p->component('Settings/InstallmentPlans/Edit')
                ->where('plan.id', $plan->id)->where('plan.name', '10% down, 90% over 9 months')
                ->has('plan.installment_rows', 1));

        // 28% at signing + 9 × 8% = 100%
        $this->actingAs($user)->put("/settings/installment-plans/{$plan->id}", $this->plan(['name' => 'Renamed', 'signing_pct' => 28,
            'installment_rows' => [['pct' => 8, 'count' => 9, 'start_month' => 1, 'interval' => 'monthly']]]))
            ->assertRedirect('/settings/installment-plans')->assertSessionHas('success');
        $this->assertSame('Renamed', $plan->fresh()->name);
        $this->assertEquals(28.0, $plan->fresh()->signing_pct);
    }

    public function test_a_plan_can_be_deleted(): void
    {
        [$company, $user] = $this->admin();
        $this->actingAs($user)->post('/settings/installment-plans', $this->plan());
        $plan = InstallmentCollectionPlan::where('company_id', $company->id)->firstOrFail();

        $this->actingAs($user)->delete("/settings/installment-plans/{$plan->id}")
            ->assertRedirect('/settings/installment-plans')->assertSessionHas('success');
        $this->assertNull(InstallmentCollectionPlan::find($plan->id));
    }

    public function test_wrong_values_are_refused_with_a_message_on_the_right_box(): void
    {
        [, $user] = $this->admin();

        $this->actingAs($user)->post('/settings/installment-plans', $this->plan(['name' => '']))->assertSessionHasErrors('name');
        $this->actingAs($user)->post('/settings/installment-plans', $this->plan(['signing_pct' => 150]))->assertSessionHasErrors('signing_pct');
        $this->actingAs($user)->post('/settings/installment-plans', $this->plan(['signing_month' => -1]))->assertSessionHasErrors('signing_month');
        $this->actingAs($user)->post('/settings/installment-plans', $this->plan(['signing_month' => 700]))->assertSessionHasErrors('signing_month');
        $this->actingAs($user)->post('/settings/installment-plans', $this->plan([
            'installment_rows' => [['pct' => 50, 'count' => 4, 'start_month' => 1, 'interval' => 'weekly']],
        ]))->assertSessionHasErrors('installment_rows.0.interval');
        $this->assertSame(0, InstallmentCollectionPlan::count());
    }

    public function test_the_preview_answers_with_dated_rows_and_needs_no_name(): void
    {
        [, $user] = $this->admin();
        $body = $this->plan();
        unset($body['name'], $body['description']);

        $res = $this->actingAs($user)->postJson('/settings/installment-plans/preview', $body)->assertOk();
        $res->assertJsonPath('success', true);
        $rows = $res->json('rows');
        $this->assertNotEmpty($rows);
        foreach ($rows as $row) {
            $this->assertArrayHasKey('month', $row);
            $this->assertArrayHasKey('amount', $row);
        }
        $months = array_column($rows, 'month');
        $sorted = $months;
        sort($sorted);
        $this->assertSame($sorted, $months, 'rows come back in date order');
    }

    public function test_the_preview_refuses_impossible_percentages(): void
    {
        [, $user] = $this->admin();

        $this->actingAs($user)->postJson('/settings/installment-plans/preview', ['signing_pct' => 400])->assertStatus(422);
    }

    public function test_a_guest_is_sent_to_login(): void
    {
        $this->get('/settings/installment-plans')->assertRedirect('/login');
    }

    public function test_a_plan_that_does_not_collect_exactly_100_percent_is_refused(): void
    {
        [, $user] = $this->admin();

        foreach ([80, 110] as $total) {
            $this->actingAs($user)->post('/settings/installment-plans', $this->plan([
                'installment_rows' => [['pct' => ($total - 10) / 10, 'count' => 10, 'start_month' => 1, 'interval' => 'monthly']],
            ]))->assertSessionHasErrors('plan_total');
        }
        $this->assertSame(0, InstallmentCollectionPlan::count());
    }
}
