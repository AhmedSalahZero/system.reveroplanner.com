<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsFullCompany;
use Tests\Support\ReportsKnownIssues;
use Tests\Support\SendsHostileRequests;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  Every field of every form gets a value nobody should type: far too big, negative, words, a list, nothing.
//  A refusal with a message is right; so is saving it. A crash (500), or a request that eats the server, is not.
// ══════════════════════════════════════════════════════════════════
class InputLimitsTest extends TestCase
{
    use BuildsFullCompany, RefreshDatabase, ReportsKnownIssues, SendsHostileRequests;

    private function leaves(array $data, array $path = []): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            $at = [...$path, $key];
            $out = is_array($value) && $value !== [] ? [...$out, ...$this->leaves($value, $at)] : [...$out, $at];
        }

        return $out;
    }

    /** Every different form once, with the calculators next to the saved pages. */
    private function forms(): array
    {
        $company = $this->fullCompany('AAA');
        $this->actingAs($company['admin']);
        config(['app.debug' => false]);     // the debug page of a crash takes two seconds to draw
        $forms = [];
        foreach ($company['sent'] as $form) {
            $forms[$form['route'] . '|' . ($form['params'][0] ?? '')] = $form;
        }
        $study = $company['params']['buildings']['project'];
        foreach (['construction', 'soft-costs', 'sales-plan', 'rent-plan', 'funding', 'valuation'] as $page) {
            $forms[] = ['method' => 'postJson', 'route' => "projects.$page.preview", 'params' => [$study], 'data' => $forms["projects.$page.update|$study"]['data']];
        }
        $loan = ['mode' => 'loan', 'anchor_month' => '2026-01', 'total_amount' => 1000000, 'loan_down_payment_percent' => 10, 'loan_annual_rate' => 20,
            'loan_term_months' => 24, 'loan_installment_interval' => 'monthly', 'loan_disbursement_month_offset' => 0];
        $forms[] = ['method' => 'postJson', 'route' => 'payment-terms.preview', 'params' => [], 'data' => $loan];
        $forms[] = ['method' => 'postJson', 'route' => 'expense-planner.calculate', 'params' => [], 'data' => ['months' => 12, 'monthly_revenue' => [100, 100],
            'collection_terms' => ['mode' => 'custom', 'advance_pct' => 10, 'tranches' => [['pct' => 90, 'days' => 30]]],
            'rows' => [['label' => 'Rent', 'category' => 'general', 'expense_type' => 'monthly', 'payment_mode' => 'cash', 'amount' => 10, 'headcount' => 1, 'quantity' => 1, 'annual_increase_pct' => 5]]]];

        return $forms;
    }

    /** @return array{0: int, 1: list<string>} how many were sent, and the fields that crashed */
    private function crashes(mixed $value): array
    {
        [$sent, $crashed, $seen] = [0, [], []];
        foreach ($this->forms() as $form) {
            foreach ($this->leaves($form['data']) as $path) {
                // the lines of a list, and the four uses of a Quick Study, are the same fields again
                $field = $form['route'] . ' ' . preg_replace(['/\.\d+/', '/\.uses\.(res|com|adm|med)\./'], ['.*', '.uses.*.'], implode('.', $path));
                if (isset($seen[$field])) {
                    continue;
                }
                $seen[$field] = true;
                $data = $form['data'];
                $spot = &$data;
                foreach ($path as $key) {
                    $spot = &$spot[$key];
                }
                $spot = $value;
                unset($spot);
                DB::beginTransaction();
                $status = $this->{$form['method']}(route($form['route'], $form['params']), $data)->getStatusCode();
                DB::rollBack();
                session()->forget('errors');
                $sent++;
                if ($status >= 500) {
                    $crashed[] = $field;
                }
            }
        }
        $this->assertGreaterThan(300, $sent);

        return [$sent, $crashed];
    }

    public static function harmless(): array
    {
        return ['a negative number' => [-5], 'words' => ['abc'], 'nothing' => [null]];
    }

    #[DataProvider('harmless')]
    public function test_no_field_crashes_on(mixed $value): void
    {
        $this->assertSame([], $this->crashes($value)[1]);
    }

    public function test_no_field_crashes_on_a_number_that_is_too_big(): void
    {
        [, $crashed] = $this->crashes(999999999999);
        $this->knownIssue('N24', 0, 28, count($crashed), 'too big for the database, and the page crashes instead of saying so: ' . implode(', ', $crashed));
    }

    public function test_no_field_crashes_on_a_list_where_a_text_is_expected(): void
    {
        [, $crashed] = $this->crashes(['a' => ['b']]);
        $this->knownIssue('N25', 0, 7, count($crashed), 'a list instead of a text crashes: ' . implode(', ', $crashed));
    }

    /** The same requests with ordinary numbers are fast, so it is the number that stops the server. */
    public function test_ordinary_lengths_of_time_are_calculated(): void
    {
        foreach (['land loan months=120', 'construction months=600', 'construction start=24', 'construction payment days=720', 'land loan months=600', 'soft cost payment days=720', 'schedule preview months=600', 'soft cost months=600', 'schedule preview months=360'] as $what) {
            $done = $this->hostile($what);
            $this->assertSame(200, $done['status'] ?? null, $what);
            $this->assertLessThan(5, $done['seconds'], $what);
        }
    }

    public static function hugeTimes(): array
    {
        return array_map(fn ($what) => [$what], [
            'the land loan, saved' => 'land loan months=100000',
            'the schedule under the land loan' => 'schedule preview months=100000',
            'the length of a construction plan' => 'construction months=1000000000',
            'the start of a construction plan' => 'construction start=1000000000',
            'the payment days of a contractor' => 'construction payment days=1000000000',
            'one month more than 50 years, land' => 'land loan months=601',
            'one month more than 50 years, schedule' => 'schedule preview months=601',
            'the end of the contractor guarantee' => 'construction guarantee months=1000000000',
            'the payment days of a soft cost' => 'soft cost payment days=1000000000',
            'the length of a soft cost' => 'soft cost months=1000000000',
        ]);
    }

    #[DataProvider('hugeTimes')]
    public function test_a_huge_length_of_time_is_refused_not_calculated(string $what): void
    {
        $this->assertSame(422, $this->hostile($what)['status'] ?? null, $what);
    }
}
