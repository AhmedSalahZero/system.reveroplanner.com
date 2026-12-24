<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Country;
use App\Models\State;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  PreviewsAndLookupsTest — the small helper addresses the screens call
//  while the user types:
//   - the payment schedule preview (cash, plan, loan, own rows) that the
//     land page shows under "How will you pay?"
//   - the Country > State > City lists on the study form
// ══════════════════════════════════════════════════════════════════
class PreviewsAndLookupsTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private function admin(): array
    {
        $company = $this->makeCompany();

        return [$company, $this->makeUser('company_admin', $company)];
    }

    // ── payment schedule preview ───────────────────────────────────

    public function test_cash_is_one_row_for_the_whole_amount_in_the_chosen_month(): void
    {
        [, $user] = $this->admin();

        $res = $this->actingAs($user)->postJson('/payment-terms/preview', [
            'mode' => 'cash', 'anchor_month' => '2027-01', 'total_amount' => 5000000, 'cash_month_offset' => 2,
        ])->assertOk();

        $this->assertCount(1, $res->json('rows'));
        $this->assertSame('03/2027', $res->json('rows.0.date'));
        $this->assertEquals(5000000, $res->json('rows.0.amount'));
    }

    public function test_own_rows_come_back_dated_from_the_anchor_month(): void
    {
        [, $user] = $this->admin();

        $res = $this->actingAs($user)->postJson('/payment-terms/preview', [
            'mode' => 'customized', 'anchor_month' => '2027-01', 'total_amount' => 1000,
            'customized_rows' => [['month_offset' => 0, 'amount' => 400], ['month_offset' => 12, 'amount' => 600]],
        ])->assertOk();

        $this->assertSame(['01/2027', '01/2028'], array_column($res->json('rows'), 'date'));
        $this->assertEquals([400, 600], array_column($res->json('rows'), 'amount'));
    }

    public function test_a_loan_preview_starts_with_the_disbursement_and_pays_installments(): void
    {
        [, $user] = $this->admin();

        $res = $this->actingAs($user)->postJson('/payment-terms/preview', [
            'mode' => 'loan', 'anchor_month' => '2027-01', 'total_amount' => 1000000,
            'loan_down_payment_percent' => 20, 'loan_annual_rate' => 12, 'loan_term_months' => 12,
            'loan_installment_interval' => 'monthly', 'loan_disbursement_month_offset' => 0,
        ])->assertOk();

        $rows = $res->json('rows');
        $this->assertGreaterThanOrEqual(12, count($rows));
        $this->assertEquals(-800000, $rows[0]['amount'], 'the loan is 80% of the price, paid out first');
    }

    private function loanPreview($user, array $over = []): array
    {
        return $this->actingAs($user)->postJson('/payment-terms/preview', array_merge([
            'mode' => 'loan', 'anchor_month' => '2027-01', 'total_amount' => 1000000,
            'loan_down_payment_percent' => 20, 'loan_annual_rate' => 12, 'loan_term_months' => 12,
            'loan_installment_interval' => 'monthly', 'loan_disbursement_month_offset' => 0,
        ], $over))->assertOk()->json('rows');
    }

    public function test_the_loan_rate_is_read_as_a_percent_not_as_a_multiple(): void
    {
        [, $user] = $this->admin();

        $rows = $this->loanPreview($user);

        // 800,000 over 12 months at 12% a year: an installment of about 71,000 (a rate read as 1200% would be many times that)
        $this->assertGreaterThan(70000, $rows[1]['amount']);
        $this->assertLessThan(73000, $rows[1]['amount']);
        $this->assertSame('01/2027', $rows[0]['date'], 'dates are month/year');
    }

    public function test_a_higher_rate_from_a_later_month_costs_more_than_no_change(): void
    {
        [, $user] = $this->admin();

        $plain = array_sum(array_column(array_slice($this->loanPreview($user), 1), 'amount'));
        $changed = array_sum(array_column(array_slice($this->loanPreview($user, ['loan_rate_changes' => [['month' => '2027-07', 'rate' => 30]]]), 1), 'amount'));

        $this->assertGreaterThan($plain + 5000, $changed, 'the rate goes up in July 2027, so the loan costs more');
    }

    public function test_a_lower_rate_from_a_later_month_costs_less(): void
    {
        [, $user] = $this->admin();

        $plain = array_sum(array_column(array_slice($this->loanPreview($user), 1), 'amount'));
        $changed = array_sum(array_column(array_slice($this->loanPreview($user, ['loan_rate_changes' => [['month' => '2027-07', 'rate' => 6]]]), 1), 'amount'));

        $this->assertLessThan($plain - 2000, $changed);
    }

    public function test_a_grace_loan_pays_little_at_first_and_more_afterwards(): void
    {
        [, $user] = $this->admin();

        $rows = $this->loanPreview($user, ['loan_term_months' => 24, 'loan_schedule_type' => 'grace_no_cap', 'loan_grace_months' => 6]);

        $this->assertLessThan(20000, $rows[1]['amount'], 'during the grace only the interest is paid (about 8,000)');
        $this->assertGreaterThan($rows[1]['amount'] * 3, end($rows)['amount'], 'after the grace the principal is paid too');
    }

    public function test_a_step_up_loan_ends_with_a_bigger_installment_than_it_starts(): void
    {
        [, $user] = $this->admin();

        $rows = $this->loanPreview($user, ['loan_term_months' => 24, 'loan_schedule_type' => 'step_up', 'loan_step_pct' => 10, 'loan_step_interval' => 'quarterly']);

        $this->assertGreaterThan($rows[1]['amount'] * 1.1, end($rows)['amount']);
    }

    public function test_a_quarterly_loan_lists_payments_not_the_months_in_between(): void
    {
        [, $user] = $this->admin();

        $rows = $this->loanPreview($user, ['loan_installment_interval' => 'quarterly']);

        $this->assertNotContains('Accrual', array_column($rows, 'label'));
        $this->assertGreaterThanOrEqual(4, count($rows));
    }

    public function test_a_loan_preview_refuses_a_rate_change_that_is_not_a_month(): void
    {
        [, $user] = $this->admin();

        $this->actingAs($user)->postJson('/payment-terms/preview', [
            'mode' => 'loan', 'anchor_month' => '2027-01', 'total_amount' => 1000000,
            'loan_down_payment_percent' => 20, 'loan_annual_rate' => 12, 'loan_term_months' => 12,
            'loan_rate_changes' => [['month' => 'March', 'rate' => 14]],
        ])->assertStatus(422);
    }

    public function test_a_loan_without_a_term_gives_no_rows_instead_of_an_error(): void
    {
        [, $user] = $this->admin();

        $this->actingAs($user)->postJson('/payment-terms/preview', [
            'mode' => 'loan', 'anchor_month' => '2027-01', 'total_amount' => 1000000,
        ])->assertOk()->assertJsonPath('rows', []);
    }

    public function test_an_installment_plan_of_my_company_drives_the_preview(): void
    {
        [$company, $user] = $this->admin();
        $plan = $this->insertRow('installment_collection_plans', [
            'company_id' => $company->id, 'name' => 'P', 'signing_pct' => 100, 'signing_month' => 0,
            'installment_rows' => json_encode([]),
        ]);

        $res = $this->actingAs($user)->postJson('/payment-terms/preview', [
            'mode' => 'installments', 'anchor_month' => '2027-01', 'total_amount' => 2000000,
            'installment_plan_id' => $plan, 'installment_start_month_offset' => 0,
        ])->assertOk();

        $this->assertNotEmpty($res->json('rows'));
        $this->assertEquals(2000000, array_sum(array_column($res->json('rows'), 'amount')));
    }

    public function test_another_companys_installment_plan_is_refused(): void
    {
        [, $user] = $this->admin();
        $other = $this->makeCompany();
        $foreign = $this->insertRow('installment_collection_plans', ['company_id' => $other->id, 'name' => 'Theirs']);

        $this->actingAs($user)->postJson('/payment-terms/preview', [
            'mode' => 'installments', 'anchor_month' => '2027-01', 'total_amount' => 1000, 'installment_plan_id' => $foreign,
        ])->assertStatus(422)->assertJsonValidationErrors('installment_plan_id');
    }

    public function test_the_preview_refuses_wrong_input(): void
    {
        [, $user] = $this->admin();

        $this->actingAs($user)->postJson('/payment-terms/preview', ['mode' => 'barter', 'anchor_month' => '2027-01', 'total_amount' => 1])
            ->assertStatus(422)->assertJsonValidationErrors('mode');
        $this->actingAs($user)->postJson('/payment-terms/preview', ['mode' => 'cash', 'anchor_month' => 'January', 'total_amount' => 1])
            ->assertStatus(422)->assertJsonValidationErrors('anchor_month');
        $this->actingAs($user)->postJson('/payment-terms/preview', ['mode' => 'cash', 'anchor_month' => '2027-01', 'total_amount' => -5])
            ->assertStatus(422)->assertJsonValidationErrors('total_amount');
        $this->actingAs($user)->postJson('/payment-terms/preview', [
            'mode' => 'customized', 'anchor_month' => '2027-01', 'total_amount' => 1, 'customized_rows' => [['amount' => 5]],
        ])->assertStatus(422);
    }

    public function test_a_guest_cannot_use_the_preview(): void
    {
        $this->postJson('/payment-terms/preview', ['mode' => 'cash'])->assertStatus(401);
    }

    // ── country / state / city lists ───────────────────────────────

    public function test_the_states_of_a_country_and_the_cities_of_a_state_are_listed(): void
    {
        [, $user] = $this->admin();
        $egypt = Country::create(['name_en' => 'Egypt', 'name_ar' => 'مصر']);
        $other = Country::create(['name_en' => 'Elsewhere', 'name_ar' => 'مكان آخر']);
        $cairo = State::create(['country_id' => $egypt->id, 'name_en' => 'Cairo', 'name_ar' => 'القاهرة']);
        State::create(['country_id' => $egypt->id, 'name_en' => 'Giza', 'name_ar' => 'الجيزة']);
        State::create(['country_id' => $other->id, 'name_en' => 'Far State', 'name_ar' => 'ولاية']);
        City::create(['state_id' => $cairo->id, 'name_en' => 'New Cairo', 'name_ar' => 'القاهرة الجديدة']);

        $states = $this->actingAs($user)->getJson("/countries/{$egypt->id}/states")->assertOk()->json('states');
        $this->assertEqualsCanonicalizing(['Cairo', 'Giza'], array_column($states, 'name_en'));

        $cities = $this->actingAs($user)->getJson("/states/{$cairo->id}/cities")->assertOk()->json('cities');
        $this->assertSame(['New Cairo'], array_column($cities, 'name_en'));
        $this->assertArrayHasKey('name_ar', $cities[0]);
    }

    public function test_an_unknown_country_or_state_is_not_found_and_guests_are_sent_away(): void
    {
        [, $user] = $this->admin();

        $this->actingAs($user)->getJson('/countries/999999/states')->assertNotFound();
        $this->actingAs($user)->getJson('/states/999999/cities')->assertNotFound();
        $country = Country::create(['name_en' => 'Egypt', 'name_ar' => 'مصر']);
        $state = State::create(['country_id' => $country->id, 'name_en' => 'Cairo', 'name_ar' => 'القاهرة']);
        auth()->logout();
        $this->get("/states/{$state->id}/cities")->assertRedirect('/login');
    }
}
