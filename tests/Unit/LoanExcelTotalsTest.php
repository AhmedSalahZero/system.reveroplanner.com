<?php

namespace Tests\Unit;

use App\Http\Controllers\LoanEngineController;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

// The Excel file of a loan paid every three or six months has two interest columns: the interest of every month (G) and the
// interest paid with an installment (H). The total interest is the sum of G, so it is written under G.
class LoanExcelTotalsTest extends TestCase
{
    public function test_the_total_interest_is_under_the_column_it_adds_up(): void
    {
        foreach (['quarterly', 'semi_annual', 'monthly'] as $interval) {
            $request = Request::create('/loan-engine/export', 'POST', [
                'principal' => 10000000, 'annual_rate' => 25, 'term_months' => 120, 'grace_months' => 12, 'disbursement_date' => '2026-01-01',
                'schedule_type' => 'grace_cap', 'payment_timing' => 'end', 'installment_interval' => $interval,
                'step_pct' => 0, 'step_interval' => 'annual', 'day_count_basis' => 'Actual/360', 'corridor_changes' => [],
            ]);
            ob_start();
            app(LoanEngineController::class)->export($request)->sendContent();
            $file = tempnam(sys_get_temp_dir(), 'loan');
            file_put_contents($file, ob_get_clean());
            $rows = IOFactory::load($file)->getActiveSheet()->toArray(null, true, false, true);
            unlink($file);

            $head = (int) array_search('#', array_column($rows, 'A', null)) + 1;
            $total = (int) array_search('TOTALS', array_column($rows, 'A')) + 1;
            $sum = array_sum(array_map(fn ($r) => is_numeric($r['G']) ? (float) $r['G'] : 0.0, array_slice($rows, $head, $total - $head - 1)));

            $this->assertGreaterThan(10000000, $sum, $interval);
            $this->assertEqualsWithDelta($sum, (float) $rows[$total]['G'], 5, $interval);
            if ($interval !== 'monthly') {
                $this->assertNull($rows[$total]['H'], $interval);
            }
        }
    }
}
