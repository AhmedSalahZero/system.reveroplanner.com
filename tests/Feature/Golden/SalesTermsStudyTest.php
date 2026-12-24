<?php

namespace Tests\Feature\Golden;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Oracle\Months;
use Tests\Support\BuildsGoldenStudy;
use Tests\Support\ReadsStatements;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  Golden study G8 — the other terms of a sales plan.
//
//  10 flats of 100 m² at 20,000 = 20,000,000 today, 12 months from 02/2026. Only 80% are sold: 4 flats' worth
//  (8,000,000 today) in each of months 5 and 6. Prices rise 10% every 6 months → month 6 sells at 8,800,000.
//  Paid: 30% at signing, 60% after 10 months (after the study ends), and a maintenance deposit of 10% after 10 months.
//  Agent 5% of what is collected, paid at the end of each calendar quarter.
//  Building 6,000,000 in month 0, so a sold flat is delivered on the day of its sale.
// ══════════════════════════════════════════════════════════════════
class SalesTermsStudyTest extends TestCase
{
    use BuildsGoldenStudy, ReadsStatements, RefreshDatabase;

    private function study(): int
    {
        $this->goldenAccount();
        $id = $this->saveStudy(['start_month' => '2026-02', 'duration_years' => 1, 'corporate_tax_rate' => 0]);
        $this->saveProperty($id, [['Flat', 10, 100]]);
        $this->savePrice($id, 'Flat', 100, 20000);
        $plan = $this->saveInstallmentPlan([
            'signing_pct' => 30, 'signing_month' => 0, 'installment_rows' => [['pct' => 60, 'count' => 1, 'start_month' => 10, 'interval' => 'monthly']],
            'has_maintenance' => true, 'maintenance_pct' => 10, 'maintenance_start_month' => 10, 'maintenance_count' => 1, 'maintenance_interval' => 'monthly',
        ]);
        $this->saveSales($id, ['sales_start_after' => 5, 'sales_period_months' => 2, 'sell_through_percent' => 80, 'price_rise_percent' => 10, 'price_rise_every_months' => 6,
            'agent_percent' => 5, 'agent_base' => 'cash', 'agent_pay' => 'quarterly', 'installment_plan_id' => $plan]);
        $this->saveConstruction($id, ['rate' => 6000000, 'duration_months' => 1, 'down_percent' => 100, 'balance_rows' => []]);
        $this->saveFunding($id);

        return $id;
    }

    public function test_the_cash_also_after_the_study_ends(): void
    {
        $cf = $this->cashFlow($this->study());

        $this->assertMonths(Months::make()->at(5, 2400000)->at(6, 2640000)->at(15, 4800000)->at(16, 5280000)->take(17), $this->row($cf, 'collections'), 'collections');
        $this->assertMonths(Months::make()->at(15, 800000)->at(16, 880000)->take(17), $this->row($cf, 'deposits'), 'maintenance deposit');
    }

    // Month 5 is 07/2026 and month 6 is 08/2026: that quarter ends in 09/2026 = month 7.
    // Months 15 and 16 are 05/2027 and 06/2027: that quarter ends in month 16.
    // OPEN QUESTION: the maintenance deposit is part of the cash the agent is paid on (5% of 100%, not of 90%).
    public function test_the_agent_is_paid_on_what_is_collected_at_the_end_of_the_quarter(): void
    {
        $cf = $this->cashFlow($this->study());
        $late = 5600000 + 6160000;

        $this->assertMonths(Months::make()->at(7, -0.05 * 5040000)->at(16, -0.05 * $late)->take(17), $this->row($cf, 'commission'), 'commission');
    }

    public function test_the_deposit_is_owed_and_not_earned_and_unsold_flats_keep_their_cost(): void
    {
        $id = $this->study();
        $is = $this->income($id);
        // 90% of the price is revenue; 4 of the 10 flats leave the stock in each month
        $this->assertMonths(Months::make()->at(5, 7200000)->at(6, 7920000)->take(17), $this->row($is, 'unit_sales'), 'unit sales');
        $this->assertMonths(Months::make()->at(5, -2400000)->at(6, -2400000)->take(17), $this->row($is, 'cost_of_sales'), 'cost of sales', 5);

        $bs = $this->balanceSheet($id);
        $this->assertEqualsWithDelta(1200000, $this->row($bs, 'inventory')[16], 10);
        $this->assertEqualsWithDelta(1680000, $this->row($bs, 'deposits_held')[16], 0.02);
        $this->assertEqualsWithDelta(4800000 + 5280000, $this->row($bs, 'receivables')[14], 0.02);
        $this->assertBalances($bs);
    }
}
