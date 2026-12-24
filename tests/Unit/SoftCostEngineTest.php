<?php

namespace Tests\Unit;

use App\Services\SoftCostEngine;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  SoftCostEngineTest — ONE soft cost / expense plan, month by month (no database).
//  Worked example (the user's): a marketing campaign of 1,200,000 in Jan 2027, amortized over 12 months
//  = 100,000 a month; paid 50% at 0 days and 50% at 30 days = 600,000 in Jan and 600,000 in Feb.
//  The amortization never depends on the payment terms.
// ══════════════════════════════════════════════════════════════════
class SoftCostEngineTest extends TestCase
{
    private function plan(array $o = []): array
    {
        return $o + ['category' => 'cost_of_service', 'amount_type' => 'lump_sum', 'amount' => 1200000, 'start_month' => 0, 'duration_months' => 12, 'payment_mode' => 'cash', 'payment_rows' => []];
    }

    private function series(): array
    {
        return ['construction' => [1000, 1000, 1000, 1000], 'sales' => [0, 500, 500, 1000], 'collection' => [0, 100, 300, 600], 'land' => 5000.0];
    }

    // ── the user's example ──

    public function test_a_one_time_campaign_is_amortized_while_the_cash_follows_the_payment_terms(): void
    {
        $r = SoftCostEngine::schedule($this->plan([
            'category' => 'marketing_expenses', 'amount_type' => 'one_time', 'amount' => 1200000, 'duration_months' => 12,
            'payment_mode' => 'custom', 'payment_rows' => [['percent' => 50, 'days' => 0], ['percent' => 50, 'days' => 30]],
        ]), []);

        $this->assertSame(1200000.0, $r['total']);
        $this->assertSame(12, count(array_filter($r['expense'], fn ($v) => $v == 100000.0)));
        $this->assertSame(100000.0, $r['expense'][0]);
        $this->assertSame(100000.0, $r['expense'][11]);
        $this->assertSame(600000.0, $r['cash'][0]);
        $this->assertSame(600000.0, $r['cash'][1]);
        $this->assertSame(0.0, $r['cash'][2]);
        $this->assertSame(1200000.0, $r['cash_total']);
    }

    public function test_a_one_time_amount_paid_in_cash_leaves_in_the_first_month_whatever_the_amortization(): void
    {
        $r = SoftCostEngine::schedule($this->plan(['category' => 'marketing_expenses', 'amount_type' => 'one_time', 'amount' => 1200000, 'start_month' => 2, 'duration_months' => 6, 'payment_mode' => 'cash']), []);

        $this->assertSame(200000.0, $r['expense'][2]);
        $this->assertSame(200000.0, $r['expense'][7]);
        $this->assertSame(1200000.0, $r['cash'][2]);
        $this->assertSame(0.0, $r['cash'][3]);
        $this->assertSame(0.0, $r['expense'][1]);
    }

    // ── soft cost ──

    public function test_a_soft_cost_lump_sum_is_spread_evenly_and_paid_as_it_is_incurred(): void
    {
        $r = SoftCostEngine::schedule($this->plan(['amount' => 600000, 'start_month' => 3, 'duration_months' => 6]), []);

        $this->assertSame(600000.0, $r['total']);
        $this->assertSame(100000.0, $r['expense'][3]);
        $this->assertSame(100000.0, $r['expense'][8]);
        $this->assertSame(0.0, $r['expense'][2]);
        $this->assertSame($r['expense'], $r['cash']);
        $this->assertSame(3, $r['first_month']);
    }

    public function test_a_soft_cost_percent_of_construction_takes_the_whole_construction_cost(): void
    {
        $r = SoftCostEngine::schedule($this->plan(['amount_type' => 'pct_construction', 'amount' => 3, 'duration_months' => 4]), $this->series());

        $this->assertSame(4000.0, $r['base_total']);
        $this->assertSame(120.0, $r['total']);
        $this->assertSame(30.0, $r['expense'][0]);
    }

    public function test_a_soft_cost_percent_of_sales_collection_and_land(): void
    {
        $sales = SoftCostEngine::schedule($this->plan(['amount_type' => 'pct_sales', 'amount' => 2, 'duration_months' => 2]), $this->series());
        $collection = SoftCostEngine::schedule($this->plan(['amount_type' => 'pct_collection', 'amount' => 10, 'duration_months' => 2]), $this->series());
        $land = SoftCostEngine::schedule($this->plan(['amount_type' => 'pct_land', 'amount' => 4, 'duration_months' => 1]), $this->series());

        $this->assertSame(40.0, $sales['total']);
        $this->assertSame(100.0, $collection['total']);
        $this->assertSame(200.0, $land['total']);
        $this->assertSame(5000.0, $land['base_total']);
    }

    public function test_a_soft_cost_with_customized_payment_pays_rates_after_their_due_days(): void
    {
        $r = SoftCostEngine::schedule($this->plan(['amount' => 1000, 'duration_months' => 1, 'payment_mode' => 'custom', 'payment_rows' => [['percent' => 30, 'days' => 0], ['percent' => 70, 'days' => 60]]]), []);

        $this->assertSame(300.0, $r['cash'][0]);
        $this->assertSame(700.0, $r['cash'][2]);
        $this->assertSame(1000.0, $r['cash_total']);
    }

    // ── running expenses ──

    public function test_a_monthly_recurring_amount_runs_inside_its_months_only(): void
    {
        $r = SoftCostEngine::schedule($this->plan(['category' => 'general_expense', 'amount_type' => 'monthly', 'amount' => 50000, 'start_month' => 2, 'duration_months' => 3, 'payment_mode' => 'monthly']), []);

        $this->assertSame(150000.0, $r['total']);
        $this->assertSame(0.0, $r['expense'][1]);
        $this->assertSame(50000.0, $r['expense'][2]);
        $this->assertSame(50000.0, $r['expense'][4]);
        $this->assertSame($r['expense'], $r['cash']);
    }

    public function test_a_percentage_of_sales_counts_only_the_sales_inside_its_window(): void
    {
        // 2% of the sales of months 1 and 2 only (500 + 500)
        $r = SoftCostEngine::schedule($this->plan(['category' => 'sales_expenses', 'amount_type' => 'pct_sales', 'amount' => 2, 'start_month' => 1, 'duration_months' => 2, 'payment_mode' => 'monthly']), $this->series());

        $this->assertSame(20.0, $r['total']);
        $this->assertSame(10.0, $r['expense'][1]);
        $this->assertSame(10.0, $r['expense'][2]);
        $this->assertSame(3, count($r['expense']));   // nothing after the window
        $this->assertSame(2000.0, $r['base_total']);
    }

    public function test_a_percentage_of_collection_and_of_construction_follow_each_month(): void
    {
        $c = SoftCostEngine::schedule($this->plan(['category' => 'other_opex', 'amount_type' => 'pct_collection', 'amount' => 10, 'start_month' => 1, 'duration_months' => 3, 'payment_mode' => 'monthly']), $this->series());
        $k = SoftCostEngine::schedule($this->plan(['category' => 'other_opex', 'amount_type' => 'pct_construction', 'amount' => 5, 'start_month' => 0, 'duration_months' => 4, 'payment_mode' => 'monthly']), $this->series());

        $this->assertSame(100.0, $c['total']);
        $this->assertSame(30.0, $c['expense'][2]);
        $this->assertSame(200.0, $k['total']);
        $this->assertSame(50.0, $k['expense'][3]);
    }

    public function test_quarterly_in_advance_pays_three_months_at_the_start_of_each_block(): void
    {
        $r = SoftCostEngine::schedule($this->plan(['category' => 'general_expense', 'amount_type' => 'monthly', 'amount' => 100, 'start_month' => 0, 'duration_months' => 7, 'payment_mode' => 'quarterly_advance']), []);

        $this->assertSame(700.0, $r['total']);
        $this->assertSame(300.0, $r['cash'][0]);
        $this->assertSame(0.0, $r['cash'][1]);
        $this->assertSame(300.0, $r['cash'][3]);
        $this->assertSame(100.0, $r['cash'][6]);
        $this->assertSame(700.0, $r['cash_total']);
        // the expense itself is still month by month
        $this->assertSame(100.0, $r['expense'][1]);
    }

    public function test_annually_in_advance_pays_twelve_months_at_the_start_of_each_block(): void
    {
        $r = SoftCostEngine::schedule($this->plan(['category' => 'general_expense', 'amount_type' => 'monthly', 'amount' => 10, 'start_month' => 2, 'duration_months' => 24, 'payment_mode' => 'annual_advance']), []);

        $this->assertSame(120.0, $r['cash'][2]);
        $this->assertSame(120.0, $r['cash'][14]);
        $this->assertSame(0.0, $r['cash'][3]);
        $this->assertSame(240.0, $r['cash_total']);
    }

    public function test_a_running_expense_can_be_paid_with_customized_rows(): void
    {
        $r = SoftCostEngine::schedule($this->plan(['category' => 'marketing_expenses', 'amount_type' => 'monthly', 'amount' => 100, 'duration_months' => 2, 'payment_mode' => 'custom', 'payment_rows' => [['percent' => 100, 'days' => 30]]]), []);

        $this->assertSame(0.0, $r['cash'][0]);
        $this->assertSame(100.0, $r['cash'][1]);
        $this->assertSame(100.0, $r['cash'][2]);
    }

    // ── the choices ──

    public function test_each_family_offers_its_own_amount_types_and_payment_modes(): void
    {
        $this->assertSame(SoftCostEngine::SOFT_TYPES, SoftCostEngine::amountTypes('cost_of_service'));
        $this->assertSame(SoftCostEngine::RUNNING_TYPES, SoftCostEngine::amountTypes('marketing_expenses'));
        $this->assertSame(SoftCostEngine::RUNNING_TYPES, SoftCostEngine::amountTypes('other_opex'));
        $this->assertSame(['cash', 'custom'], SoftCostEngine::paymentModes('cost_of_service', 'lump_sum'));
        $this->assertSame(['cash', 'custom'], SoftCostEngine::paymentModes('marketing_expenses', 'one_time'));
        $this->assertSame(['monthly', 'quarterly_advance', 'annual_advance', 'custom'], SoftCostEngine::paymentModes('general_expense', 'monthly'));
    }

    public function test_a_payment_mode_that_does_not_fit_falls_back_to_the_first_choice(): void
    {
        $this->assertSame('cash', SoftCostEngine::paymentMode('cost_of_service', 'lump_sum', 'quarterly_advance'));
        $this->assertSame('monthly', SoftCostEngine::paymentMode('sales_expenses', 'pct_sales', 'cash'));
        $this->assertSame('cash', SoftCostEngine::paymentMode('sales_expenses', 'one_time', 'annual_advance'));
        $this->assertSame('custom', SoftCostEngine::paymentMode('sales_expenses', 'monthly', 'custom'));
    }

    public function test_only_soft_cost_and_other_opex_join_the_cost_of_service(): void
    {
        $this->assertTrue(SoftCostEngine::isService('cost_of_service'));
        $this->assertTrue(SoftCostEngine::isService('other_opex'));
        $this->assertFalse(SoftCostEngine::isService('marketing_expenses'));
        $this->assertFalse(SoftCostEngine::isService('sales_expenses'));
        $this->assertFalse(SoftCostEngine::isService('general_expense'));
        $this->assertTrue(SoftCostEngine::isSoft('cost_of_service'));
        $this->assertFalse(SoftCostEngine::isSoft('other_opex'));
    }

    public function test_an_amount_type_of_the_other_family_falls_back_to_the_first_of_its_own(): void
    {
        $r = SoftCostEngine::schedule($this->plan(['amount_type' => 'monthly', 'amount' => 600, 'duration_months' => 6]), []);   // soft cost has no "monthly"

        $this->assertSame(600.0, $r['total']);
        $this->assertSame(100.0, $r['expense'][0]);
    }

    public function test_the_rows_total_and_a_zero_amount_make_nothing_and_never_fail(): void
    {
        $this->assertSame(100.0, SoftCostEngine::rowsTotal([['percent' => 30], ['percent' => 70]]));
        $r = SoftCostEngine::schedule($this->plan(['amount' => 0]), []);
        $this->assertSame(0.0, $r['total']);
        $this->assertSame(0.0, $r['cash_total']);
        $r = SoftCostEngine::schedule($this->plan(['amount_type' => 'pct_sales', 'amount' => 5]), []);
        $this->assertSame(0.0, $r['total']);
    }
}
