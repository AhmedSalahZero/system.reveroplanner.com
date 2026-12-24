<?php

namespace Tests\Feature\Invariants;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\MakesRandomStudy;
use Tests\Support\ReadsStatements;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  One change to a study whose effect is known without any formula:
//    every amount × 2            every result × 2, the yearly returns and the payback month stay
//    What if 0% and 0%           nothing changes
//    What if +10% and +5%        the same as typing the new prices and the new building cost
//    a copy of the study         the same statements, and the first study is not touched
//    more or less loan           the profit before interest stays
// ══════════════════════════════════════════════════════════════════
class KnownEffectTest extends TestCase
{
    use MakesRandomStudy, ReadsStatements, RefreshDatabase;

    /** Every row of every statement, "page row" => months. */
    private function everything(int $id): array
    {
        $all = [];
        $pages = ['cash flow' => $this->cashFlow($id), 'results' => $this->results($id), 'income' => $this->income($id),
            'income, interest as expense' => $this->income($id, 'expense'), 'balance' => $this->balanceSheet($id), 'valuation' => $this->valuation($id)];
        foreach ($pages as $page => $statement) {
            $all += $this->rowsOf($page, $statement);
        }

        return $all;
    }

    private function rowsOf(string $page, array $statement): array
    {
        $all = [];
        foreach ($statement['rows'] as $r) {
            $all["$page: {$r['key']}"] = array_map('floatval', $r['values']);
        }

        return $all;
    }

    private function assertSameRows(array $expected, array $actual, float $delta, float $times = 1): void
    {
        $this->assertNotEmpty($expected);
        $this->assertSame(array_keys($expected), array_keys($actual));
        foreach ($expected as $row => $months) {
            $this->assertCount(count($months), $actual[$row], $row);
            foreach ($months as $m => $v) {
                $this->assertEqualsWithDelta($v * ($row === 'valuation: factor' ? 1 : $times), $actual[$row][$m], $delta, "$row, month $m");
            }
        }
    }

    #[TestWith([2])]
    #[TestWith([5])]
    #[TestWith([11])]
    public function test_twice_the_amounts_is_twice_the_results(int $seed): void
    {
        $id = $this->randomStudy($seed)['id'];
        [$rows, $flow, $value] = [$this->everything($id), $this->cashFlow($id)['kpis'], $this->valuation($id)['kpis']];

        $id = $this->randomStudy($seed, 2, 2, 2)['id'];
        // the loan and its interest are worked out together until they settle within a few cents, twice
        $this->assertSameRows($rows, $this->everything($id), 2.0, 2);
        [$flow2, $value2] = [$this->cashFlow($id)['kpis'], $this->valuation($id)['kpis']];
        foreach (['project_irr', 'owners_irr', 'owners_multiple', 'project_payback'] as $k) {
            $flow[$k] === null ? $this->assertNull($flow2[$k], $k) : $this->assertEqualsWithDelta($flow[$k], $flow2[$k], 0.0002, $k);
        }
        $value['equity_irr'] === null ? $this->assertNull($value2['equity_irr']) : $this->assertEqualsWithDelta($value['equity_irr'], $value2['equity_irr'], 0.0002);
        $this->assertEqualsWithDelta(2 * $value['npv'], $value2['npv'], 2);
    }

    private function whatIf(int $id, float $price, float $cost): array
    {
        return $this->rowsOf('results', $this->postJson(route('projects.results-statement.what-if', $id), ['price_percent' => $price, 'cost_percent' => $cost])->assertOk()->json());
    }

    #[TestWith([2])]
    #[TestWith([5])]
    #[TestWith([14])]
    public function test_what_if(int $seed): void
    {
        $id = $this->randomStudy($seed)['id'];
        $today = $this->rowsOf('results', $this->results($id));
        $this->assertSameRows($today, $this->whatIf($id, 0, 0), 0.001);

        $changed = $this->whatIf($id, 10, 5);
        $this->assertNotEquals($today, $changed);
        $this->assertSameRows($today, $this->rowsOf('results', $this->results($id)), 0.001);        // nothing was saved

        $typed = $this->randomStudy($seed, 1.10, 1.05)['id'];
        $this->assertSameRows($this->rowsOf('results', $this->results($typed)), $changed, 1.0);
    }

    #[TestWith([2])]
    #[TestWith([5])]
    public function test_a_copy_gives_the_same_statements(int $seed): void
    {
        $id = $this->randomStudy($seed)['id'];
        $rows = $this->everything($id);

        $this->submit('post', 'projects.duplicate', [$id], []);
        $copy = (int) Project::query()->max('id');
        $this->assertNotSame($id, $copy);
        $this->assertSameRows($rows, $this->everything($copy), 0.001);

        // the copy stands alone: its new loan changes nothing in the first study
        $this->saveFunding($copy, ['loan_percent' => 35, 'loan_annual_rate' => 40]);
        $this->assertNotEquals($rows, $this->everything($copy));
        $this->assertSameRows($rows, $this->everything($id), 0.001);
    }

    public function test_the_loan_does_not_change_the_profit_before_interest(): void
    {
        $profit = $interest = [];
        foreach ([0, 40, 100] as $percent) {
            $rs = $this->results($this->randomStudy(5, 1, 1, 1, ['loan_percent' => $percent])['id']);
            $months = $this->row($rs, 'operating_profit');
            $profit[$percent] = array_sum($months);
            $interest[$percent] = -array_sum($this->row($rs, 'loan_interest'));
        }
        $this->assertEqualsWithDelta($profit[0], $profit[40], 0.5);
        $this->assertEqualsWithDelta($profit[0], $profit[100], 0.5);
        $this->assertSame(0.0, abs($interest[0]));
        $this->assertGreaterThan($interest[0], $interest[40]);
        $this->assertGreaterThan($interest[40], $interest[100]);
    }
}
