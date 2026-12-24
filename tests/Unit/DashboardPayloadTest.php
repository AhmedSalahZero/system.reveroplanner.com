<?php

namespace Tests\Unit;

use App\Http\Controllers\ProjectDashboardController as D;
use PHPUnit\Framework\TestCase;

// ═══════════════════════════════════════════════════════════════
//  DashboardPayloadTest — what the Dashboard draws: the numbers, the series over time, the health checks.
//
//  A 14-month study from 11/2026 (2026 holds 2 months, 2027 holds 12), simple numbers:
//    sales 100 a month, cash collected 100 a month, cost 40 a month, profit 60 a month, closing cash grows by 60.
// ═══════════════════════════════════════════════════════════════
class DashboardPayloadTest extends TestCase
{
    private function words(): array
    {
        return require __DIR__ . '/../../lang/en/reports.php';
    }

    private function s(float $v, int $n = 14): array
    {
        return array_fill(0, $n, $v);
    }

    private function row(string $key, string $section, array $values, string $how = 'sum', string $kind = 'line'): array
    {
        return ['key' => $key, 'section' => $section, 'kind' => $kind, 'how' => $how, 'values' => $values];
    }

    private function cum(array $v): array
    {
        $o = [];
        $t = 0;
        foreach ($v as $x) {
            $o[] = $t += $x;
        }

        return $o;
    }

    private function data(array $over = []): array
    {
        $cash = $this->cum($this->s(60));

        return array_replace_recursive([
            'meta' => ['name' => 'Palm', 'currency' => 'EGP', 'start' => '2026-11', 'months' => 14],
            'interest' => 'capitalise',
            'funding' => ['need' => 1000.0, 'equity' => 400.0, 'cushion' => 50.0, 'loan' => 600.0, 'equity_share' => 40.0, 'loan_share' => 60.0, 'interest_total' => 90.0,
                'need_before_loan' => 900.0, 'equity_total' => 450.0, 'min_cash' => 0.0, 'peak_month' => 2, 'settings' => ['loan_percent' => 60, 'loan_annual_rate' => 12, 'loan_term_months' => 36]],
            'cash_flow' => [
                'rows' => [
                    $this->row('collections', 'in', $this->s(100)), $this->row('rent', 'in', $this->s(0)), $this->row('cash_in', 'in', $this->s(100), 'sum', 'subtotal'),
                    $this->row('land', 'out', $this->s(-40)), $this->row('project_cash_flow', 'project', $this->s(60), 'sum', 'total'),
                    $this->row('equity_in', 'financing', array_merge([400.0], $this->s(0, 13))), $this->row('loan_draw', 'financing', array_merge([0.0, 300.0, 300.0], $this->s(0, 11))),
                    $this->row('net_cash_flow', 'net', $this->s(60)), $this->row('closing_cash', 'net', $cash, 'end', 'balance'), $this->row('debt', 'net', $this->s(600), 'end', 'balance'),
                ],
                'kpis' => ['cash_in' => 1400.0, 'peak_need' => 1000.0, 'peak_month' => 2, 'project_irr' => 0.3, 'closing_cash' => 840.0, 'debt_at_end' => 0.0, 'min_cash' => 0.0, 'short_months' => []],
            ],
            'results' => [
                'rows' => [
                    $this->row('unit_sales', 'revenue', $this->s(100)), $this->row('revenue', 'revenue', $this->s(100), 'sum', 'total'), $this->row('land', 'cost', $this->s(-10)), $this->row('setup', 'cost', $this->s(-5)),
                    $this->row('construction', 'cost', $this->s(-20)), $this->row('soft_cost', 'cost', $this->s(-3)), $this->row('development_cost', 'cost', $this->s(-38), 'sum', 'subtotal'),
                    $this->row('expenses', 'expenses', $this->s(-1)), $this->row('commission', 'expenses', $this->s(-1)), $this->row('net_profit', 'finance', $this->s(60), 'sum', 'total'),
                ],
                'kpis' => ['revenue' => 1400.0, 'total_cost' => 600.0, 'net_profit' => 840.0, 'net_margin' => 0.6, 'profit_on_cost' => 1.4, 'gross_margin' => 0.65, 'finance_cost' => 90.0,
                    'peak_debt' => 600.0, 'loan_to_cost' => 0.5, 'return_on_equity' => 1.9],
            ],
            'income' => ['rows' => [$this->row('revenue', 'revenue', $this->s(100), 'sum', 'total')], 'kpis' => ['tax' => 20.0]],
            'balance' => ['rows' => [$this->row('cash', 'assets', $this->s(1000), 'end'), $this->row('total_assets', 'assets', $this->s(1000), 'end', 'total')],
                'kpis' => ['total_assets' => 1000.0, 'equity' => 500.0, 'equity_ratio' => 0.5], 'gap_by_month' => $this->s(0)],
            'valuation' => [
                'rows' => [$this->row('fcfe', 'result', $this->s(50), 'sum', 'total'), $this->row('cumulative_pv', 'result', $this->cum($this->s(40)), 'end', 'balance')],
                'inputs' => ['cost_of_equity' => 20.0, 'cap_rate' => 9.0],
                'kpis' => ['npv' => 300.0, 'equity_irr' => 0.25, 'discounted_payback' => 5, 'equity_put_in' => 400.0, 'equity_taken_out' => 900.0, 'multiple' => 2.25, 'has_rent' => false,
                    'terminal_value' => 0.0, 'late_collections' => 0.0],
            ],
        ], $over);
    }

    private function check(array $payload, string $key): array
    {
        foreach ($payload['checks'] as $c) {
            if ($c['key'] === $key) {
                return $c;
            }
        }

        return [];
    }

    private function keys(array $payload, ?string $level = null): array
    {
        return array_values(array_column(array_filter($payload['checks'], fn ($c) => $level === null || $c['level'] === $level), 'key'));
    }

    public function test_the_numbers_come_from_the_statements(): void
    {
        $p = D::payload($this->data(), 'annual', $this->words());
        $k = $p['kpis'];
        $this->assertEquals(1400.0, $k['revenue']);
        $this->assertEquals(840.0, $k['net_profit']);
        $this->assertEquals(0.6, $k['net_margin']);
        $this->assertEquals(300.0, $k['npv']);
        $this->assertEquals(0.25, $k['equity_irr']);
        $this->assertEquals(0.3, $k['project_irr']);
        $this->assertEquals(2.25, $k['multiple']);
        $this->assertEquals(1000.0, $k['peak_need']);
        $this->assertEquals(2, $k['peak_month']);
        $this->assertEquals(1400.0, $k['collected']);
        $this->assertEquals(20.0, $k['tax']);
        $this->assertEquals(['need' => 1000.0, 'equity' => 400.0, 'cushion' => 50.0, 'loan' => 600.0, 'equity_share' => 40.0, 'loan_share' => 60.0, 'interest_total' => 90.0], $k['funding']);
    }

    public function test_the_charts_follow_the_chosen_period(): void
    {
        $annual = D::payload($this->data(), 'annual', $this->words());
        $this->assertCount(2, $annual['periods']);                                         // 2026 and 2027
        $this->assertEquals([200.0, 1200.0], $annual['charts']['sales']['bars']['collections']);   // 2 months, then 12
        $this->assertEquals([200.0, 1200.0], $annual['charts']['sales']['lines']['sales']);

        $monthly = D::payload($this->data(), 'monthly', $this->words());
        $this->assertCount(14, $monthly['periods']);
        $this->assertSame(array_fill(0, 14, 100.0), $monthly['charts']['sales']['bars']['collections']);

        $quarterly = D::payload($this->data(), 'quarterly', $this->words());
        $this->assertGreaterThan(2, count($quarterly['periods']));
        $this->assertLessThan(14, count($quarterly['periods']));
        $this->assertEquals(1400.0, array_sum($quarterly['charts']['sales']['bars']['collections']));     // nothing is lost by grouping
    }

    public function test_balances_take_the_end_of_the_period_and_flows_add_up(): void
    {
        $p = D::payload($this->data(), 'annual', $this->words());
        $this->assertEquals([120.0, 840.0], $p['charts']['cash']['lines']['closing_cash']);   // the last month of each year
        $this->assertEquals([600.0, 600.0], $p['charts']['cash']['lines']['debt']);
        $this->assertEquals([120.0, 720.0], $p['charts']['cash']['bars']['net_cash_flow']);
        $this->assertEquals([120.0, 840.0], $p['charts']['profit']['lines']['cumulative_profit']);   // 120, then 120 + 720
    }

    public function test_the_cost_chart_shows_costs_as_positive_bars(): void
    {
        $c = D::payload($this->data(), 'annual', $this->words())['charts']['cost']['bars'];
        $this->assertEquals([20.0, 120.0], $c['land']);
        $this->assertEquals([40.0, 240.0], $c['construction']);
        $this->assertEquals([4.0, 24.0], $c['expenses']);                                    // expenses and commission together
        $this->assertEquals([10.0, 60.0], $c['setup']);
    }

    public function test_the_funding_chart_adds_the_loans_drawn(): void
    {
        $f = D::payload($this->data(), 'annual', $this->words())['charts']['funding']['bars'];
        $this->assertEquals([400.0, 0.0], $f['equity']);
        $this->assertEquals([300.0, 300.0], $f['loan']);                                  // drawn in Dec 2026 and Jan 2027
    }

    public function test_a_row_that_is_all_zero_is_drawn_as_zeros(): void
    {
        $none = $this->data();
        $none['cash_flow']['rows'] = array_values(array_filter($none['cash_flow']['rows'], fn ($r) => $r['key'] !== 'debt'));
        $this->assertEquals([0.0, 0.0], D::payload($none, 'annual', $this->words())['charts']['cash']['lines']['debt']);
    }

    public function test_a_healthy_study_has_no_warning(): void
    {
        $p = D::payload($this->data(), 'annual', $this->words());
        $this->assertSame('good', $p['verdict']);
        $this->assertEqualsCanonicalizing(['cash_ok', 'profit_ok', 'npv_ok', 'debt_cleared', 'balance_ok'], $this->keys($p, 'good'));
        $this->assertSame([], $this->keys($p, 'bad'));
        $this->assertSame([], $this->keys($p, 'warn'));
    }

    public function test_cash_shortage_makes_the_study_at_risk(): void
    {
        $d = $this->data();
        $d['cash_flow']['kpis']['short_months'] = [3, 4, 5];
        $p = D::payload($d, 'annual', $this->words());
        $this->assertSame('bad', $p['verdict']);
        $this->assertContains('cash_short', $this->keys($p, 'bad'));
        $this->assertSame(3, $this->check($p, 'cash_short')['vars']['n']);
    }

    public function test_a_loss_or_a_negative_value_is_at_risk(): void
    {
        $d = $this->data();
        $d['results']['kpis']['net_profit'] = -50.0;
        $d['valuation']['kpis']['npv'] = -10.0;
        $p = D::payload($d, 'annual', $this->words());
        $this->assertSame('bad', $p['verdict']);
        $this->assertEqualsCanonicalizing(['profit_loss', 'npv_negative'], $this->keys($p, 'bad'));
    }

    public function test_a_thin_margin_or_loans_left_need_attention(): void
    {
        $d = $this->data();
        $d['results']['kpis']['net_margin'] = 0.06;
        $d['cash_flow']['kpis']['debt_at_end'] = 250.0;
        $p = D::payload($d, 'annual', $this->words());
        $this->assertSame('warn', $p['verdict']);
        $this->assertEqualsCanonicalizing(['margin_thin', 'debt_left'], $this->keys($p, 'warn'));
    }

    public function test_late_collections_and_default_funding_are_only_information(): void
    {
        $d = $this->data();
        $d['valuation']['kpis']['late_collections'] = 5000.0;
        $p = D::payload($d, 'annual', $this->words(), false);
        $this->assertSame('good', $p['verdict']);
        $this->assertEqualsCanonicalizing(['late_collections', 'funding_default'], $this->keys($p, 'info'));
    }

    public function test_a_balance_sheet_that_does_not_balance_is_reported(): void
    {
        $d = $this->data();
        $gaps = $this->s(0);
        $gaps[3] = 5.0;
        $gaps[4] = -2.0;
        $gaps[5] = 0.4;                                                                      // under 1 is rounding, not an error
        $d['balance']['gap_by_month'] = $gaps;
        $p = D::payload($d, 'annual', $this->words());
        $this->assertContains('balance_off', $this->keys($p, 'bad'));
        $this->assertSame(2, $this->check($p, 'balance_off')['vars']['n']);
    }

    public function test_a_study_without_balance_sheet_has_no_balance_check(): void
    {
        $d = $this->data();
        unset($d['balance']);
        $this->assertFalse(in_array('balance_ok', $this->keys(D::payload($d, 'annual', $this->words())), true));
        $this->assertFalse(in_array('balance_off', $this->keys(D::payload($d, 'annual', $this->words())), true));
    }

    public function test_the_sparks_are_there_for_the_cards(): void
    {
        $s = D::payload($this->data(), 'annual', $this->words())['sparks'];
        foreach (['revenue', 'cost', 'profit', 'cash', 'debt', 'owners', 'collections'] as $key) {
            $this->assertCount(2, $s[$key], $key);
        }
        $this->assertEquals([120.0, 840.0], $s['profit']);                                  // profit builds up
        $this->assertEquals([200.0, 1200.0], $s['collections']);
    }
}
