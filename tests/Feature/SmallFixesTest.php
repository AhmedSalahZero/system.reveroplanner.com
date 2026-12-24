<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\VerifyEmailCodeNotification;
use App\Services\QuickStudyBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  SmallFixesTest — the smaller items of the audit.
// ══════════════════════════════════════════════════════════════════
class SmallFixesTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    public function test_monthly_expenses_of_a_quick_study_end_with_the_study(): void
    {
        $q = QuickStudyBuilder::normalize(['years' => 2, 'lines' => [
            ['name' => 'General', 'type' => 'general', 'basis' => 'monthly', 'value' => 1000, 'start' => 0, 'months' => 48],
            ['name' => 'Later', 'type' => 'general', 'basis' => 'monthly', 'value' => 1000, 'start' => 6, 'months' => 48],
        ]]);

        $this->assertSame([24, 18], array_column($q['lines'], 'months'));
    }

    public function test_the_construction_total_carries_contingency_and_price_increase(): void
    {
        $q = QuickStudyBuilder::normalize(['uses' => [
            'res' => ['area' => 100, 'cons' => ['built' => 100, 'rate' => 1000, 'cont' => 10, 'infl' => 0, 'start' => 0, 'months' => 1]],
            'com' => ['area' => 0],
        ]]);
        $this->assertEqualsWithDelta(110000, QuickStudyBuilder::constructionTotal($q), 0.01);

        $q['uses']['res']['cons'] = ['infl' => 10, 'start' => 12] + $q['uses']['res']['cons'];
        $this->assertEqualsWithDelta(121000, QuickStudyBuilder::constructionTotal($q), 0.01);
    }

    public function test_asking_for_a_new_code_answers_the_same_whether_the_address_exists_or_not(): void
    {
        config(['auth_verification.enabled' => true]);
        Notification::fake();
        $user = $this->makeUser();
        $user->forceFill(['email_verified_at' => null])->save();

        $known = $this->post('/verify-email/resend', ['email' => $user->email]);
        $unknown = $this->post('/verify-email/resend', ['email' => 'nobody@example.com']);

        foreach ([$known, $unknown] as $response) {
            $response->assertSessionHasNoErrors()->assertSessionHas('status', 'verification-code-sent');
        }
        Notification::assertSentTo($user, VerifyEmailCodeNotification::class);
        Notification::assertCount(1);
    }

    public function test_a_code_for_an_unknown_address_is_just_a_wrong_code(): void
    {
        config(['auth_verification.enabled' => true]);

        $this->post('/verify-email', ['email' => 'nobody@example.com', 'code' => '123456'])
            ->assertSessionHasErrors('code')->assertSessionDoesntHaveErrors('email');
    }

    public function test_a_badly_typed_date_does_not_crash_the_statistics_page(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $series = $this->insertRow('statistica_series', ['company_id' => $company->id, 'name' => 'Steel', 'frequency' => 'monthly']);

        $this->actingAs($user)->get("/statistica/{$series}?start_date=abc&end_date=32-13-2026")->assertOk();
        $this->actingAs($user)->get("/statistica/{$series}?start_date[]=1")->assertOk();
    }

    public function test_a_new_database_change_file_is_dated_after_the_newest_one(): void
    {
        $dir = sys_get_temp_dir() . '/mig' . uniqid();
        mkdir($dir);
        touch($dir . '/2099_01_04_000001_old.php');

        $file = app('migration.creator')->create('something_new', $dir);

        $this->assertStringStartsWith('2099_01_05_', basename($file));
        array_map('unlink', glob($dir . '/*'));
        rmdir($dir);
    }

    public function test_the_empty_old_tables_are_gone(): void
    {
        foreach (['project_land_expenses', 'compound_land_expenses', 'project_service_items', 'project_shared_service_items'] as $table) {
            $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable($table), $table);
        }
    }

    public function test_a_grace_period_as_long_as_the_loan_is_refused_in_the_funding_and_the_schedule_preview(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $this->actingAs($user)->post('/projects', ['name' => 'Loan study', 'currency' => 'EGP', 'project_types' => ['residential'],
            'setup_type' => 'single_building', 'start_month' => '2027-01', 'duration_years' => 5]);
        $project = \App\Models\Project::latest('id')->value('id');
        $funding = ['loan_percent' => 50, 'cushion_percent' => 0, 'equity_month_offset' => 0, 'loan_annual_rate' => 24,
            'loan_term_months' => 24, 'loan_installment_interval' => 'monthly', 'loan_disbursement_month_offset' => 0,
            'loan_schedule_type' => 'grace_no_cap', 'loan_grace_months' => 24];
        $url = "/projects/{$project}/funding";

        $this->actingAs($user)->put($url, $funding)->assertSessionHasErrors('loan_grace_months');
        $this->actingAs($user)->postJson("{$url}/preview", $funding)->assertJsonValidationErrors('loan_grace_months');
        $this->actingAs($user)->put($url, ['loan_schedule_type' => 'step_up', 'loan_step_pct' => 0] + $funding)->assertSessionHasErrors('loan_step_pct');
        $this->actingAs($user)->put($url, ['loan_grace_months' => 23] + $funding)->assertSessionHasNoErrors();

        $this->actingAs($user)->postJson('/payment-terms/preview', ['mode' => 'loan', 'anchor_month' => '2027-01', 'total_amount' => 1000000] + $funding)
            ->assertJsonValidationErrors('loan_grace_months');
    }
}
