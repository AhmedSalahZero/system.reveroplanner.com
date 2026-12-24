<?php

// ══════════════════════════════════════════════════════════════════
//  One request that may use up all the memory or never end, sent from a program of its own so that the test run
//  survives it. Started by InputLimitsTest and UploadsTest, never by hand: it uses their database, inside a
//  transaction that is undone. Prints one JSON line; no line means the request killed the program.
// ══════════════════════════════════════════════════════════════════

require __DIR__ . '/../../vendor/autoload.php';

$case = new class('hostile') extends Tests\TestCase {
    use Illuminate\Foundation\Testing\DatabaseTransactions, Tests\Support\BuildsGoldenStudy;

    public function go(string $what): array
    {
        $this->setUp();
        $this->goldenAccount();
        $study = $this->saveStudy(['name' => 'Hostile', 'start_month' => '2026-01']);
        $this->saveLand($study, 2000, 5000000);
        [$name, $value] = explode('=', $what, 2) + [1 => ''];
        memory_reset_peak_usage();
        [$from, $began] = [memory_get_usage(), microtime(true)];
        $status = match ($name) {
            'land loan months' => $this->landLoan($study, (int) $value),
            'construction months' => $this->works($study, ['duration_months' => (int) $value]),
            'construction start' => $this->works($study, ['start_month' => (int) $value]),
            'construction payment days' => $this->works($study, ['down_percent' => 20, 'balance_rows' => [['percent' => 80, 'days' => (int) $value]]]),
            'soft cost months' => $this->postJson(route('projects.soft-costs.preview', $study), ['plans' => [['category' => 'general_expense', 'scope' => 'project', 'amount_type' => 'monthly', 'amount' => 100, 'start_month' => 0, 'duration_months' => (int) $value]]])->getStatusCode(),
            'construction guarantee months' => $this->works($study, ['retention_percent' => 5, 'retention_release_months' => (int) $value]),
            'soft cost payment days' => $this->postJson(route('projects.soft-costs.preview', $study), ['plans' => [['category' => 'cost_of_service', 'scope' => 'project', 'amount_type' => 'lump_sum', 'amount' => 100, 'start_month' => 0, 'duration_months' => 3,
                'payment_mode' => 'custom', 'payment_rows' => [['percent' => 100, 'days' => (int) $value]]]]])->getStatusCode(),
            'schedule preview months' => $this->postJson(route('payment-terms.preview'), ['mode' => 'loan', 'anchor_month' => '2026-01', 'total_amount' => 1000000, 'loan_annual_rate' => 20, 'loan_term_months' => (int) $value, 'loan_installment_interval' => 'monthly', 'loan_disbursement_month_offset' => 0])->getStatusCode(),
            'import' => $this->import($value),
        };

        return ['status' => $status, 'seconds' => round(microtime(true) - $began, 1), 'mb' => (int) ((memory_get_peak_usage() - $from) / 1048576)];
    }

    private function landLoan(int $study, int $months): int
    {
        $this->from('/')->put(route('projects.land-cost.update', $study), ['pay_cash' => true, 'pay_units' => false, 'pay_sales' => false, 'lands' => [[
            'key' => 'project', 'total_land_cost' => 5000000, 'land_purchase_month_offset' => 0, 'payment_mode' => 'loan', 'loan_down_payment_percent' => 10,
            'loan_annual_rate' => 20, 'loan_term_months' => $months, 'loan_installment_interval' => 'monthly', 'loan_disbursement_month_offset' => 0]]]);
        if (session('errors')) {
            return 422;
        }

        return $this->get(route('projects.results-statement.edit', $study))->getStatusCode();
    }

    private function works(int $study, array $plan): int
    {
        return $this->postJson(route('projects.construction.preview', $study), ['plans' => [$plan + ['scope' => 'project', 'allocation_base' => 'equal', 'cost_mode' => 'lump_sum',
            'rate' => 1000000, 'start_month' => 0, 'duration_months' => 10, 'curve' => 'even']]])->getStatusCode();
    }

    private function import(string $file): int
    {
        $this->submit('post', 'statistica.store', [], ['name' => 'Steel', 'category' => 'commodities', 'unit' => 'EGP/ton', 'frequency' => 'monthly']);
        $status = $this->post(route('statistica.import', Illuminate\Support\Facades\DB::table('statistica_series')->max('id')),
            ['file' => Illuminate\Http\UploadedFile::fake()->createWithContent(basename($file), file_get_contents($file))])->getStatusCode();

        return session('errors') ? 422 : $status;
    }
};

echo "\n", json_encode($case->go($argv[1])), "\n";
exit(0);       // the connection closes here and everything above is undone
