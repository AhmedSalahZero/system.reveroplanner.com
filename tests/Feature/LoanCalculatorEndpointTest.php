<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  LoanCalculatorEndpointTest — the Calculate and Export Excel buttons
//  of the Loan Calculator page (the maths itself is in Tests\Unit\LoanEngineTest).
// ══════════════════════════════════════════════════════════════════
class LoanCalculatorEndpointTest extends TestCase
{
    use RefreshDatabase, MakesAccounts;

    private function calculate(array $o = [])
    {
        return $this->actingAs($this->makeUser())->postJson('/loan-engine/calculate', $this->loanPayload($o));
    }

    public function test_the_page_opens(): void
    {
        $this->actingAs($this->makeUser())->get('/loan-engine')->assertOk();
    }

    public function test_calculate_turns_percent_typed_by_the_user_into_the_right_installment(): void
    {
        // 20 typed in the box = 20% → 37,293.77 a month on 1,000,000 over 36 months.
        $r = $this->calculate()->assertOk()->assertJsonPath('success', true);
        $this->assertEqualsWithDelta(0.2, $r->json('data.params.annual_rate'), 1e-9);
        $this->assertEqualsWithDelta(37293.77, $r->json('data.params.pmt_base'), 0.01);
        $this->assertEqualsWithDelta(342575.61, $r->json('data.summary.total_interest'), 0.01);
    }

    public function test_every_schedule_type_on_the_page_is_accepted(): void
    {
        $types = ['normal', 'variable', 'step_up', 'step_down', 'grace_no_cap', 'grace_cap',
            'step_up_grace', 'step_down_grace', 'step_up_grace_no_cap', 'step_down_grace_no_cap'];

        foreach ($types as $type) {
            $this->calculate([
                'schedule_type' => $type,
                'grace_months' => str_contains($type, 'grace') ? 6 : 0,
                'step_pct' => str_starts_with($type, 'step') ? 5 : 0,
            ])->assertOk()->assertJsonPath('success', true);
        }
    }

    public function test_quarterly_step_interval_is_accepted_and_used(): void
    {
        $r = $this->calculate(['schedule_type' => 'step_down', 'step_pct' => 4, 'step_interval' => 'quarterly'])
            ->assertOk()
            ->assertJsonPath('data.params.step_interval', 'quarterly');
        $this->assertEqualsWithDelta(45122.16, $r->json('data.params.pmt_base'), 0.01);
    }

    public function test_quarterly_installments_with_a_31st_disbursement_work(): void
    {
        $r = $this->calculate(['installment_interval' => 'quarterly', 'disbursement_date' => '2026-01-31', 'term_months' => 24])->assertOk();
        $this->assertEqualsWithDelta(155082.34, $r->json('data.params.pmt_base'), 0.01);
    }

    public function test_rate_changes_during_the_loan_raise_the_interest(): void
    {
        $plain = $this->calculate()->json('data.summary.total_interest');
        $changed = $this->calculate(['corridor_changes' => [['date' => '2027-01-01', 'corridor_rate' => 22, 'margin' => 1]]])
            ->assertOk()->json('data.summary.total_interest');

        $this->assertGreaterThan($plain, $changed);
        $this->assertEqualsWithDelta(368856.86, $changed, 0.01);
    }

    public function test_a_rate_change_without_all_three_fields_is_refused(): void
    {
        $this->calculate(['corridor_changes' => [['date' => '2027-01-01']]])
            ->assertStatus(422)->assertJsonValidationErrors(['corridor_changes.0.corridor_rate', 'corridor_changes.0.margin']);
    }

    public function test_wrong_values_are_refused_with_a_message_for_that_field(): void
    {
        $cases = [
            'principal' => ['principal', 0],
            'annual_rate' => ['annual_rate', -1],
            'term_months' => ['term_months', 361],
            'payment_timing' => ['payment_timing', 'middle'],
            'installment_interval' => ['installment_interval', 'weekly'],
            'schedule_type' => ['schedule_type', 'balloon'],
            'step_interval' => ['step_interval', 'monthly'],
            'step_pct' => ['step_pct', 101],
            'disbursement_date' => ['disbursement_date', 'not a date'],
        ];
        foreach ($cases as $name => [$field, $value]) {
            $this->calculate([$field => $value])->assertStatus(422)->assertJsonValidationErrors($field);
        }
    }

    public function test_missing_required_fields_are_refused(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user)->postJson('/loan-engine/calculate', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['principal', 'annual_rate', 'term_months', 'disbursement_date', 'payment_timing', 'installment_interval', 'schedule_type']);
    }

    public function test_a_guest_cannot_calculate(): void
    {
        $this->postJson('/loan-engine/calculate', $this->loanPayload())->assertUnauthorized();
    }

    public function test_export_excel_downloads_a_spreadsheet(): void
    {
        $response = $this->actingAs($this->makeUser())->post('/loan-engine/export', $this->loanPayload());

        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('content-disposition'));
    }

    public function test_export_refuses_bad_input_like_calculate_does(): void
    {
        $this->actingAs($this->makeUser())->postJson('/loan-engine/export', $this->loanPayload(['schedule_type' => 'balloon']))
            ->assertStatus(422);
    }
}
