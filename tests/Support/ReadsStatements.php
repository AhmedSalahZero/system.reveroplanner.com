<?php

namespace Tests\Support;

// Reads the numbers a page shows: the props the server sends to the screen.
trait ReadsStatements
{
    /** One prop of a study page, for example page('projects.cash-flow.edit', $id, 'cashFlow'). */
    protected function page(string $route, int $id, string $prop, array $query = []): array
    {
        $response = $this->get(route($route, ['project' => $id] + $query))->assertOk();

        return json_decode(json_encode($response->viewData('page')['props'][$prop]), true);
    }

    protected function cashFlow(int $id): array
    {
        return $this->page('projects.cash-flow.edit', $id, 'cashFlow');
    }

    protected function results(int $id): array
    {
        return $this->page('projects.results-statement.edit', $id, 'statement');
    }

    protected function income(int $id, string $interest = 'capitalise'): array
    {
        return $this->page('projects.income-statement.edit', $id, 'statement', ['interest' => $interest]);
    }

    protected function balanceSheet(int $id, string $interest = 'capitalise'): array
    {
        return $this->page('projects.balance-sheet.edit', $id, 'statement', ['interest' => $interest]);
    }

    protected function valuation(int $id): array
    {
        return $this->page('projects.valuation.edit', $id, 'valuation');
    }

    /** @return list<float> one row of a statement, month by month */
    protected function row(array $statement, string $key): array
    {
        foreach ($statement['rows'] as $r) {
            if ($r['key'] === $key) {
                return array_map('floatval', $r['values']);
            }
        }
        $this->fail("the statement has no row $key");
    }

    /** Every month of a row against the expected list; months the statement adds after the list must be 0. */
    protected function assertMonths(array $expected, array $actual, string $what, float $delta = 0.02): void
    {
        $this->assertGreaterThanOrEqual(count($expected), count($actual), "$what: months missing");
        foreach ($actual as $m => $v) {
            $this->assertEqualsWithDelta($expected[$m] ?? 0.0, $v, $delta, "$what, month $m");
        }
    }

    /** The two sides of the balance sheet, added up here and not read from the page's own check. */
    protected function assertBalances(array $sheet, float $delta = 0.05): void
    {
        $side = function (array $keys) use ($sheet) {
            $rows = array_map(fn ($k) => $this->row($sheet, $k), $keys);

            return array_map(fn ($m) => array_sum(array_column($rows, $m)), array_keys($rows[0]));
        };
        $assets = $side(['cash', 'receivables', 'inventory', 'investment_property', 'prepaid_costs']);
        $claims = $side(['customer_advances', 'unearned_rent', 'deposits_held', 'unpaid_costs', 'tax_payable',
            'dev_loan', 'land_loan', 'paid_in', 'kept_profit']);
        foreach ($assets as $m => $v) {
            $this->assertEqualsWithDelta($v, $claims[$m], $delta, "balance sheet, month $m");
        }
    }
}
