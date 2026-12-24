<?php

namespace Tests\Feature;

use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  CompanySubscriptionTest — Save and Edit of a company, including the
//  subscription start / duration / calculated end date.
// ══════════════════════════════════════════════════════════════════
class CompanySubscriptionTest extends TestCase
{
    use RefreshDatabase, MakesAccounts;

    private function payload(array $o = []): array
    {
        return array_merge(['name' => 'Delta Real Estate', 'status' => 'active'], $o);
    }

    public function test_save_with_a_subscription_stores_the_calculated_end_date(): void
    {
        $super = $this->makeUser('super_admin');

        $this->actingAs($super)
            ->post('/companies', $this->payload(['subscription_start_date' => '2026-01-31', 'subscription_duration_months' => 1]))
            ->assertRedirect(route('companies.index', absolute: false));

        $company = Company::where('name', 'Delta Real Estate')->firstOrFail();
        $this->assertSame('2026-01-31', $company->subscription_start_date->toDateString());
        $this->assertSame(1, $company->subscription_duration_months);
        $this->assertSame('2026-02-28', $company->subscription_end_date->toDateString());
    }

    public function test_save_without_a_subscription_leaves_all_three_dates_empty(): void
    {
        $this->actingAs($this->makeUser('super_admin'))->post('/companies', $this->payload());

        $company = Company::where('name', 'Delta Real Estate')->firstOrFail();
        $this->assertNull($company->subscription_start_date);
        $this->assertNull($company->subscription_duration_months);
        $this->assertNull($company->subscription_end_date);
    }

    public function test_a_start_date_without_a_duration_is_refused_and_the_other_way_round(): void
    {
        $super = $this->makeUser('super_admin');

        $this->actingAs($super)->post('/companies', $this->payload(['subscription_start_date' => '2026-01-01']))
            ->assertSessionHasErrors('subscription_duration_months');
        $this->actingAs($super)->post('/companies', $this->payload(['subscription_duration_months' => 12]))
            ->assertSessionHasErrors('subscription_start_date');

        $this->assertSame(0, Company::count());
    }

    public function test_duration_must_be_between_1_and_60_months(): void
    {
        $super = $this->makeUser('super_admin');

        foreach ([0, 61, -3] as $months) {
            $this->actingAs($super)
                ->post('/companies', $this->payload(['subscription_start_date' => '2026-01-01', 'subscription_duration_months' => $months]))
                ->assertSessionHasErrors('subscription_duration_months');
        }
        foreach ([1, 60] as $months) {
            $this->actingAs($super)
                ->post('/companies', $this->payload(['name' => "C$months", 'subscription_start_date' => '2026-01-01', 'subscription_duration_months' => $months]))
                ->assertSessionHasNoErrors();
        }
    }

    public function test_name_and_status_are_required_and_status_must_be_known(): void
    {
        $super = $this->makeUser('super_admin');

        $this->actingAs($super)->post('/companies', ['status' => 'active'])->assertSessionHasErrors('name');
        $this->actingAs($super)->post('/companies', ['name' => 'X'])->assertSessionHasErrors('status');
        $this->actingAs($super)->post('/companies', ['name' => 'X', 'status' => 'banana'])->assertSessionHasErrors('status');
    }

    public function test_edit_changes_the_company_and_recalculates_the_end_date(): void
    {
        $super = $this->makeUser('super_admin');
        $company = $this->makeCompany([
            'name' => 'Old Name', 'subscription_start_date' => '2026-01-01',
            'subscription_duration_months' => 12, 'subscription_end_date' => '2027-01-01',
        ]);

        $this->actingAs($super)->put("/companies/{$company->id}", $this->payload([
            'name' => 'New Name', 'status' => 'suspended',
            'subscription_start_date' => '2026-03-01', 'subscription_duration_months' => 24,
        ]))->assertRedirect(route('companies.index', absolute: false));

        $company->refresh();
        $this->assertSame('New Name', $company->name);
        $this->assertSame('suspended', $company->status);
        $this->assertSame('2028-03-01', $company->subscription_end_date->toDateString());
    }

    public function test_edit_can_remove_the_subscription(): void
    {
        $company = $this->makeCompany([
            'subscription_start_date' => '2026-01-01', 'subscription_duration_months' => 12, 'subscription_end_date' => '2027-01-01',
        ]);

        $this->actingAs($this->makeUser('super_admin'))->put("/companies/{$company->id}", $this->payload(['name' => $company->name]));

        $this->assertNull($company->refresh()->subscription_end_date);
    }

    public function test_the_edit_page_gives_dates_as_plain_year_month_day(): void
    {
        $company = $this->makeCompany([
            'subscription_start_date' => '2026-01-01', 'subscription_duration_months' => 12, 'subscription_end_date' => '2027-01-01',
        ]);

        $this->actingAs($this->makeUser('super_admin'))->get("/companies/{$company->id}/edit")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Companies/Edit')
                ->where('company.subscription_start_date', '2026-01-01')
                ->where('company.subscription_end_date', '2027-01-01'));
    }

    public function test_the_company_users_page_receives_the_subscription_for_the_top_bar_chip(): void
    {
        $company = $this->makeCompany([
            'subscription_start_date' => now()->subMonths(11)->toDateString(), 'subscription_duration_months' => 12,
            'subscription_end_date' => now()->addDays(10)->toDateString(),
        ]);

        $this->actingAs($this->makeUser('company_admin', $company))->get('/projects')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('subscription.state', 'warning')->where('subscription.remaining_days', 10));
    }
}
