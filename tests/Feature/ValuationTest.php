<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Services\StudyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  ValuationTest — the free cash flow to equity (FCFE) discounted at the cost of equity.
//
//  The study of the Balance Sheet: 24 flats sold for 28,800,000 (20% at the sale in months 0-3, 80% six months
//  later, so delivered in months 6-9), land 10,000,000 paid in month 0, no loan, no cushion.
//     month 0 needs 8,560,000 from the owners (1,440,000 collected - 10,000,000 land)
//     the owners put in 8,560,000 and take out 27,360,000 in total: net 18,800,000, 3.1963 for each 1 put in.
//  At a cost of equity of 0% the value today is that net 18,800,000.
// ══════════════════════════════════════════════════════════════════
class ValuationTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private function study(float $agent = 0): array
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->insertRow('projects', [
            'company_id' => $company->id, 'name' => 'Palm', 'project_types' => json_encode(['residential']),
            'setup_type' => 'single_building', 'start_month' => '2026-01-01', 'duration_months' => 60, 'currency' => 'EGP',
        ]);
        $b = $this->insertRow('project_buildings', [
            'project_id' => $id, 'name' => 'Tower', 'plot_area_sqm' => 500, 'count' => 2, 'permitted_construction_percent' => 50, 'selling_structure' => 'per_floor',
        ]);
        $f = $this->insertRow('project_building_floors', [
            'project_building_id' => $b, 'count' => 3, 'construction_percent' => 100, 'saleable_conversion_value' => 1.2, 'project_type' => 'residential',
        ]);
        $this->insertRow('project_building_units', [
            'project_building_floor_id' => $f, 'name' => 'Flat 120', 'count' => 4, 'saleable_area_sqm' => 120, 'sort_order' => 0,
        ]);
        $this->insertRow('price_cards', [
            'project_id' => $id, 'unit_name' => 'Flat 120', 'project_type' => 'residential', 'saleable_area_sqm' => 120,
            'selling_structure' => 'per_floor', 'pricing_method' => 'direct', 'manual_price_per_sqm' => 10000,
        ]);
        $plan = $this->insertRow('installment_collection_plans', [
            'company_id' => $company->id, 'name' => 'Std', 'signing_pct' => 20, 'signing_month' => 0,
            'has_delivery' => 1, 'delivery_pct' => 80, 'delivery_start_month' => 6, 'delivery_count' => 1, 'delivery_interval' => 'monthly',
        ]);
        $this->insertRow('sales_plans', [
            'project_id' => $id, 'compound_land_id' => null, 'name' => 'Sales plan 1', 'pricing_mode' => 'unit', 'launch_mode' => 'date',
            'sales_start_after' => 0, 'sales_period_months' => 4, 'spread' => 'even', 'sell_through_percent' => 100, 'installment_plan_id' => $plan, 'agent_percent' => $agent, 'agent_base' => 'sales', 'agent_pay' => 'monthly',
        ]);
        $this->insertRow('project_lands', [
            'project_id' => $id, 'land_area_sqm' => 5000, 'total_land_cost' => 10000000,
            'land_purchase_month_offset' => 0, 'payment_mode' => 'cash', 'cash_month_offset' => 0,
        ]);
        $this->insertRow('project_funding', [
            'project_id' => $id, 'equity_percent' => 100, 'loan_percent' => 0, 'cushion_percent' => 0, 'equity_month_offset' => 0,
            'loan_annual_rate' => 0, 'loan_term_months' => 12, 'loan_installment_interval' => 'monthly', 'loan_disbursement_month_offset' => 0,
            'loan_schedule_type' => 'normal', 'loan_grace_months' => 0, 'loan_step_interval' => 'annual', 'loan_payment_timing' => 'end',
        ]);

        return ['user' => $user, 'project' => Project::findOrFail($id), 'id' => $id, 'company' => $company];
    }

    private function row(array $v, string $key): array
    {
        foreach ($v['rows'] as $r) {
            if ($r['key'] === $key) {
                return $r['values'];
            }
        }
        $this->fail("no row $key");
    }

    private function loan(array $s, array $over = []): void
    {
        \DB::table('project_funding')->where('project_id', $s['id'])->update($over + [
            'loan_percent' => 60, 'equity_percent' => 40, 'loan_annual_rate' => 12, 'loan_term_months' => 12,
        ]);
    }

    public function test_the_owners_put_in_the_first_month_need_and_take_out_the_rest(): void
    {
        $s = $this->study();
        $v = StudyService::valuation($s['project'], ['cost_of_equity' => 0, 'cap_rate' => 9]);
        $k = $v['kpis'];

        $this->assertEqualsWithDelta(-8560000, $this->row($v, 'fcfe')[0], 0.01);
        $this->assertEqualsWithDelta(8560000, $k['equity_put_in'], 0.01);
        $this->assertEqualsWithDelta(27360000, $k['equity_taken_out'], 0.01);
        $this->assertEqualsWithDelta(18800000, $k['net_fcfe'], 0.01);
        $this->assertEqualsWithDelta(3.1963, $k['multiple'], 0.0001);
        $this->assertEqualsWithDelta(18800000, $k['npv'], 0.01);              // no discounting at 0%
        $this->assertSame([], $v['warnings']);
        $this->assertFalse($k['has_rent']);
        $this->assertEqualsWithDelta(0, $k['terminal_value'], 0.01);          // units for sale: no value after the last collection
    }

    public function test_a_higher_cost_of_equity_gives_a_lower_value_and_the_irr_is_where_it_reaches_zero(): void
    {
        $p = $this->study()['project'];
        $low = StudyService::valuation($p, ['cost_of_equity' => 10, 'cap_rate' => 9]);
        $high = StudyService::valuation($p, ['cost_of_equity' => 30, 'cap_rate' => 9]);

        $this->assertGreaterThan($high['kpis']['npv'], $low['kpis']['npv']);
        $this->assertGreaterThan(0, $high['kpis']['npv']);
        $this->assertEqualsWithDelta($low['kpis']['equity_irr'], $high['kpis']['equity_irr'], 0.000001);    // the IRR does not depend on the rate typed

        $atIrr = StudyService::valuation($p, ['cost_of_equity' => round($low['kpis']['equity_irr'] * 100, 2), 'cap_rate' => 9]);
        $this->assertEqualsWithDelta(0, $atIrr['kpis']['npv'], 2000);          // rounded to 0.01% the value is almost nothing
    }

    public function test_the_discounted_payback_is_later_than_the_plain_one(): void
    {
        $p = $this->study()['project'];
        $v = StudyService::valuation($p, ['cost_of_equity' => 20, 'cap_rate' => 9]);

        $this->assertNotNull($v['kpis']['discounted_payback']);
        $plain = null;
        $run = 0.0;
        foreach ($this->row($v, 'fcfe') as $m => $x) {
            $run += $x;
            if ($run >= 0 && $m > 0) {
                $plain = $m;
                break;
            }
        }
        $this->assertGreaterThanOrEqual($plain, $v['kpis']['discounted_payback']);
    }

    public function test_tax_is_taken_out_of_the_owners_cash(): void
    {
        $s = $this->study();
        Project::where('id', $s['id'])->update(['corporate_tax_rate' => 20]);

        $v = StudyService::valuation(Project::findOrFail($s['id']), ['cost_of_equity' => 0, 'cap_rate' => 9]);

        $this->assertEqualsWithDelta(-3760000, array_sum($this->row($v, 'tax')), 0.01);
        $this->assertEqualsWithDelta(15040000, $v['kpis']['net_fcfe'], 0.01);
    }

    public function test_the_loan_is_inside_the_cash_flow_and_the_cash_in_the_bank_is_not_added_again(): void
    {
        $s = $this->study();
        $this->loan($s, ['cushion_percent' => 0]);
        $p = Project::findOrFail($s['id']);

        $v = StudyService::valuation($p, ['cost_of_equity' => 0, 'cap_rate' => 9]);
        $cf = StudyService::cashFlow($p);
        $equity = array_sum(collect($cf['rows'])->firstWhere('key', 'equity_in')['values']);

        $this->assertGreaterThan(0, array_sum($this->row($v, 'loan_draw')));
        $this->assertLessThan(0, array_sum($this->row($v, 'loan_interest')));
        // what the owners take out less what they put in is exactly the cash that ends up in the bank beyond the equity
        $this->assertEqualsWithDelta($cf['kpis']['closing_cash'] - $equity, $v['kpis']['net_fcfe'], 0.05);
        $this->assertEqualsWithDelta(0, $v['kpis']['debt_at_end'], 0.05);
        $this->assertLessThan(18800000, $v['kpis']['net_fcfe']);              // the interest is a cost to the owners
    }

    public function test_what_the_owners_put_in_is_the_equity_and_the_cushion_even_with_a_loan(): void
    {
        $s = $this->study();
        $this->loan($s, ['cushion_percent' => 5]);
        $p = Project::findOrFail($s['id']);

        $v = StudyService::valuation($p, ['cost_of_equity' => 0, 'cap_rate' => 9]);
        $cf = StudyService::cashFlow($p);
        $equity = array_sum(collect($cf['rows'])->firstWhere('key', 'equity_in')['values']);
        $k = $v['kpis'];

        $this->assertEqualsWithDelta($equity, $k['equity_put_in'], 0.05);                                  // not the sum of the negative months
        $this->assertEqualsWithDelta($k['equity_put_in'] + $k['net_fcfe'], $k['equity_taken_out'], 0.05); // the gain is unchanged
        $this->assertEqualsWithDelta($k['equity_taken_out'] / $k['equity_put_in'], $k['multiple'], 0.001);
    }

    public function test_the_cushion_goes_in_at_the_start_and_comes_back_at_the_end_and_costs_value(): void
    {
        $s = $this->study();
        $p = Project::findOrFail($s['id']);
        $without = StudyService::valuation($p, ['cost_of_equity' => 18, 'cap_rate' => 9]);

        \DB::table('project_funding')->where('project_id', $s['id'])->update(['cushion_percent' => 10]);
        $with = StudyService::valuation($p, ['cost_of_equity' => 18, 'cap_rate' => 9]);

        $cushion = -$this->row($with, 'cushion_in')[0];
        $this->assertGreaterThan(0, $cushion);
        $this->assertEqualsWithDelta($cushion, $this->row($with, 'cushion_back')[59], 0.01);
        $this->assertEqualsWithDelta($without['kpis']['net_fcfe'], $with['kpis']['net_fcfe'], 0.05);     // not added: it goes in and comes out
        $this->assertLessThan($without['kpis']['npv'], $with['kpis']['npv']);                            // but idle money has a cost
    }

    public function test_every_collection_of_sold_units_is_counted_even_after_the_study_ends(): void
    {
        $s = $this->study();
        Project::where('id', $s['id'])->update(['duration_months' => 8]);       // customers still pay in months 8 and 9

        $v = StudyService::valuation(Project::findOrFail($s['id']), ['cost_of_equity' => 0, 'cap_rate' => 9]);

        $this->assertSame(8, $v['study_months']);
        $this->assertSame(10, $v['months']);
        $this->assertEqualsWithDelta(11520000, $v['kpis']['late_collections'], 0.01);
        $this->assertEqualsWithDelta(5760000, $this->row($v, 'project_cash_flow')[8], 0.01);
        $this->assertEqualsWithDelta(5760000, $this->row($v, 'project_cash_flow')[9], 0.01);
        $this->assertEqualsWithDelta(18800000, $v['kpis']['net_fcfe'], 0.01);   // all 28,800,000 comes in
        $this->assertSame('late_collections', $v['warnings'][0]['code']);
        $this->assertSame(9, $v['warnings'][0]['last_month']);
    }

    public function test_the_cap_rate_does_nothing_when_there_are_no_units_for_rent(): void
    {
        $p = $this->study()['project'];

        $a = StudyService::valuation($p, ['cost_of_equity' => 15, 'cap_rate' => 5]);
        $b = StudyService::valuation($p, ['cost_of_equity' => 15, 'cap_rate' => 12]);

        $this->assertEqualsWithDelta($a['kpis']['npv'], $b['kpis']['npv'], 0.001);
        $this->assertEqualsWithDelta(0, StudyService::rentCostCash($p, 60)[10], 0.001);
    }

    public function test_the_page_opens_for_the_owner_only_and_saves_the_rates(): void
    {
        $s = $this->study();
        $stranger = $this->makeUser('company_admin', $this->makeCompany());

        $this->get("/projects/{$s['id']}/valuation")->assertRedirect('/login');
        $this->actingAs($stranger)->get("/projects/{$s['id']}/valuation")->assertNotFound();
        $this->actingAs($s['user'])->get("/projects/{$s['id']}/valuation")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Projects/Valuation/Edit')
                ->where('saved', false)->where('rates.cost_of_equity', 20)->where('rates.cap_rate', 9)->where('fundingSaved', true)
                ->has('valuation.rows')->has('valuation.kpis.npv'));

        $this->actingAs($s['user'])->put("/projects/{$s['id']}/valuation", ['cost_of_equity' => 25, 'cap_rate' => 8.5])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('project_valuation', ['project_id' => $s['id'], 'cost_of_equity' => 25, 'cap_rate' => 8.5]);
        $this->actingAs($s['user'])->get("/projects/{$s['id']}/valuation")
            ->assertInertia(fn ($page) => $page->where('saved', true)->where('rates.cost_of_equity', 25)->where('valuation.inputs.cost_of_equity', 25));
    }

    public function test_silly_rates_and_strangers_are_refused_and_the_preview_saves_nothing(): void
    {
        $s = $this->study();
        $stranger = $this->makeUser('company_admin', $this->makeCompany());

        $this->actingAs($s['user'])->putJson("/projects/{$s['id']}/valuation", ['cost_of_equity' => 150, 'cap_rate' => 9])->assertJsonValidationErrors('cost_of_equity');
        $this->actingAs($s['user'])->putJson("/projects/{$s['id']}/valuation", ['cost_of_equity' => 20, 'cap_rate' => -1])->assertJsonValidationErrors('cap_rate');
        $this->actingAs($stranger)->postJson("/projects/{$s['id']}/valuation/preview", ['cost_of_equity' => 20, 'cap_rate' => 9])->assertNotFound();

        $this->actingAs($s['user'])->postJson("/projects/{$s['id']}/valuation/preview", ['cost_of_equity' => 0, 'cap_rate' => 9])
            ->assertOk()->assertJsonPath('inputs.cost_of_equity', 0);
        $this->assertDatabaseMissing('project_valuation', ['project_id' => $s['id']]);
    }
}
