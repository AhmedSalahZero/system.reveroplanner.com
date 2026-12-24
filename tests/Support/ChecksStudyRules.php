<?php

namespace Tests\Support;

// The rules between the statements of one study. Used with ReadsStatements.
trait ChecksStudyRules
{
    /** @param bool $delivered everything sold is also delivered, so the two profits differ only by the cost still held */
    protected function assertStudyHolds(int $id, string $says, bool $delivered = true): void
    {
        $near = fn (float $a, float $b, string $what, float $delta = 1.0) => $this->assertEqualsWithDelta($a, $b, $delta, "$says: $what");
        $cf = $this->cashFlow($id);
        $rs = $this->results($id);

        // the cash moves from month to month
        [$opening, $closing] = [$this->row($cf, 'opening_cash'), $this->row($cf, 'closing_cash')];
        $rows = array_map(fn ($k) => $this->row($cf, $k), ['collections', 'rent', 'deposits', 'land', 'land_share', 'setup', 'construction', 'soft_cost', 'expenses',
            'commission', 'tax', 'land_loan_draw', 'land_loan_principal', 'land_loan_interest', 'equity_in', 'loan_draw', 'loan_principal', 'loan_interest']);
        $before = 0.0;
        foreach ($closing as $m => $v) {
            $near($before, $opening[$m], "opening cash of month $m", 0.6);
            $near($before + array_sum(array_column($rows, $m)), $v, "closing cash of month $m", 0.6);
            $before = $v;
        }

        // the money comes from somewhere, and the owners and the bank cover the need
        $near(array_sum(array_column($rs['sources'], 'amount')), array_sum(array_column($rs['uses'], 'amount')), 'sources and uses');
        $this->assertGreaterThanOrEqual(-1, min($closing), "$says: the balance goes below zero");
        $this->assertGreaterThanOrEqual(-0.05, min($this->row($cf, 'debt')), "$says: more is repaid than was lent");

        foreach (['capitalise', 'expense'] as $interest) {
            $sheet = $this->balanceSheet($id, $interest);
            $this->assertBalances($sheet, 1.0);
            $income = $this->income($id, $interest);
            $kept = $this->row($sheet, 'kept_profit');
            $near(array_sum($this->row($income, 'net_profit')), end($kept), "$interest: the profit kept is the profit earned");
            if ($delivered) {
                $held = $this->row($sheet, 'inventory');
                $property = $this->row($sheet, 'investment_property');
                $near(array_sum($this->row($rs, 'profit_before_tax')) + end($held) + end($property), array_sum($this->row($income, 'profit_before_tax')), "$interest: the two profits");
            }
        }
    }
}
