<?php

namespace Tests\Unit;

use App\Services\ReportBuilder;
use PHPUnit\Framework\TestCase;
use ZipArchive;

// ══════════════════════════════════════════════════════════════════
//  ReportBuilderTest — the Excel report: periods, totals, the sheets, the workbook.
//
//  A 14-month study from 11/2026 (so 2026 holds 2 months, 2027 holds 12) with simple numbers:
//    cash in 100 every month, cash out 40 every month, balance 1,000 flat with one month out by 5.
// ══════════════════════════════════════════════════════════════════
class ReportBuilderTest extends TestCase
{
    private const START = '2026-11';

    private function words(string $lang = 'en'): array
    {
        return require __DIR__ . '/../../lang/' . $lang . '/reports.php';
    }

    private function series(float $v, int $n = 14): array
    {
        return array_fill(0, $n, $v);
    }

    private function row(string $key, string $section, string $kind, array $values, string $how = 'sum'): array
    {
        return ['key' => $key, 'section' => $section, 'kind' => $kind, 'how' => $how, 'values' => $values];
    }

    private function data(array $over = []): array
    {
        $in = $this->series(100);
        $out = $this->series(-40);
        $net = $this->series(60);
        $cash = [];
        $run = 0;
        foreach ($net as $v) {
            $run += $v;
            $cash[] = $run;
        }
        $gaps = $this->series(0);
        $gaps[6] = 5.0;                                   // 05/2027 is out by 5

        return array_replace([
            'meta' => ['name' => 'Palm & <Towers>', 'currency' => 'EGP', 'start' => self::START, 'months' => 14],
            'interest' => 'capitalise',
            'funding' => [
                'need' => 1000.0, 'need_before_loan' => 900.0, 'equity' => 400.0, 'cushion' => 0.0, 'equity_total' => 400.0, 'loan' => 600.0, 'equity_share' => 40.0, 'loan_share' => 60.0,
                'interest_total' => 100.0, 'min_cash' => 0.0, 'peak_month' => 2, 'settings' => ['loan_percent' => 60, 'loan_annual_rate' => 12, 'loan_term_months' => 36],
            ],
            'cash_flow' => ['rows' => [
                $this->row('collections', 'in', 'line', $in),
                $this->row('rent', 'in', 'line', $this->series(0)),
                $this->row('cash_in', 'in', 'subtotal', $in),
                $this->row('land', 'out', 'line', $out),
                $this->row('project_cash_flow', 'project', 'total', $net),
                $this->row('closing_cash', 'net', 'balance', $cash, 'end'),
            ]],
            'results' => ['rows' => [$this->row('unit_sales', 'revenue', 'line', $in), $this->row('revenue', 'revenue', 'total', $in)]],
            'income' => ['rows' => [$this->row('unit_sales', 'revenue', 'line', $in), $this->row('tax', 'tax', 'line', $this->series(-1))]],
            'balance' => [
                'rows' => [
                    $this->row('cash', 'assets', 'line', $this->series(1000), 'end'),
                    $this->row('total_assets', 'assets', 'total', $this->series(1000), 'end'),
                    $this->row('total_equity', 'equity', 'subtotal', $this->series(1000), 'end'),
                ],
                'gap_by_month' => $gaps, 'check_gap' => 5.0,
            ],
            'valuation' => [
                'rows' => [
                    $this->row('fcfe', 'result', 'total', $net),
                    $this->row('factor', 'result', 'balance', $this->series(1), 'end'),
                    $this->row('pv', 'result', 'total', $net),
                ],
                'inputs' => ['cost_of_equity' => 20.0, 'cap_rate' => 9.0],
                'kpis' => ['npv' => 1234.5, 'equity_irr' => 0.25, 'discounted_payback' => 3, 'equity_put_in' => 400.0, 'equity_taken_out' => 900.0, 'multiple' => 2.25, 'has_rent' => false],
            ],
        ], $over);
    }

    /** @return array<string, string|float> every filled cell of a sheet, "B3" => value */
    private function cells(string $bytes, int $sheet): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'rb');
        file_put_contents($tmp, $bytes);
        $zip = new ZipArchive();
        $zip->open($tmp);
        $xml = $zip->getFromName('xl/worksheets/sheet' . $sheet . '.xml');
        $zip->close();
        unlink($tmp);
        $out = [];
        $x = simplexml_load_string($xml);
        foreach ($x->sheetData->row as $row) {
            foreach ($row->c as $c) {
                if (isset($c->is)) {
                    $out[(string) $c['r']] = (string) $c->is->t;
                } elseif (isset($c->v)) {
                    $out[(string) $c['r']] = (float) $c->v;
                }
            }
        }

        return $out;
    }

    private function zipPart(string $bytes, string $name): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'rb');
        file_put_contents($tmp, $bytes);
        $zip = new ZipArchive();
        $zip->open($tmp);
        $s = (string) $zip->getFromName($name);
        $zip->close();
        unlink($tmp);

        return $s;
    }

    // ── periods ──
    public function test_a_month_belongs_to_its_calendar_year_and_quarter(): void
    {
        $this->assertSame('2026-11', ReportBuilder::ym(self::START, 0));
        $this->assertSame('2027-01', ReportBuilder::ym(self::START, 2));
        $this->assertSame('2027-12', ReportBuilder::ym(self::START, 13));
        $this->assertSame(['2027', '2027'], ReportBuilder::period(self::START, 5, 'annual'));
        $this->assertSame(['2026-Q4', 'Q4 2026'], ReportBuilder::period(self::START, 1, 'quarterly'));
        $this->assertSame(['2027-03', '03/2027'], ReportBuilder::period(self::START, 4, 'monthly'));
    }

    public function test_flows_add_up_and_balances_show_the_end_of_the_period(): void
    {
        $sum = ReportBuilder::group(self::START, $this->series(100), 'annual', 'sum');
        $this->assertSame(['2026', '2027'], $sum['labels']);
        $this->assertEquals([200.0, 1200.0], $sum['values']);

        $end = ReportBuilder::group(self::START, range(1, 14), 'annual', 'end');
        $this->assertEquals([2.0, 14.0], $end['values']);
        $start = ReportBuilder::group(self::START, range(1, 14), 'annual', 'start');
        $this->assertEquals([1.0, 3.0], $start['values']);
        $min = ReportBuilder::group(self::START, [5, 3, 9, 1, 8, 7, 6, 5, 4, 3, 2, 1, 0, 9], 'annual', 'min');
        $this->assertEquals([3.0, 0.0], $min['values']);

        $q = ReportBuilder::group(self::START, $this->series(100), 'quarterly', 'sum');
        $this->assertSame(['Q4 2026', 'Q1 2027', 'Q2 2027', 'Q3 2027', 'Q4 2027'], $q['labels']);
        $this->assertEquals([200.0, 300.0, 300.0, 300.0, 300.0], $q['values']);

        $this->assertCount(14, ReportBuilder::group(self::START, $this->series(1), 'monthly')['labels']);
    }

    public function test_the_total_column_follows_the_kind_of_line(): void
    {
        $this->assertEquals(10.0, ReportBuilder::total([1, 2, 3, 4], 'sum'));
        $this->assertEquals(4.0, ReportBuilder::total([1, 2, 3, 4], 'end'));
        $this->assertEquals(1.0, ReportBuilder::total([1, 2, 3, 4], 'start'));
        $this->assertEquals(0.0, ReportBuilder::total([], 'sum'));
    }

    // ── the sheets ──
    public function test_there_is_one_sheet_per_statement_named_in_the_language(): void
    {
        $en = ReportBuilder::sheets($this->data(), $this->words('en'), 'annual');
        $this->assertSame(['Funding', 'Project Cash Flow', 'Project Results', 'Income Statement', 'Balance Sheet', 'Valuation'], array_column($en, 'name'));

        $ar = ReportBuilder::sheets($this->data(), $this->words('ar'), 'annual');
        $this->assertSame(['التمويل', 'التدفق النقدي للمشروع', 'نتائج المشروع', 'قائمة الدخل', 'الميزانية العمومية', 'التقييم'], array_column($ar, 'name'));
    }

    public function test_the_cash_flow_sheet_has_sections_totals_and_leaves_out_empty_lines(): void
    {
        $s = ReportBuilder::sheets($this->data(), $this->words('en'), 'annual')[1];

        $this->assertSame(['2026', '2027'], $s['periods']);
        $this->assertTrue($s['show_total']);
        $labels = array_column($s['rows'], 'label');
        $this->assertSame(['Cash in', 'Instalments collected from customers', 'Cash in', 'Cash out', 'Land', 'The project', 'Project cash flow before financing', 'Cash', 'Cash in the bank at the end'], $labels);
        $this->assertTrue(! in_array('Rent received', $labels, true));          // all zero: left out

        $by = array_column($s['rows'], null, 'label');
        $this->assertEquals([200.0, 1200.0], $by['Instalments collected from customers']['values']);
        $this->assertEquals(1400.0, $by['Instalments collected from customers']['total']);
        $this->assertSame('total', $by['Cash in the bank at the end']['kind']);      // the closing cash is the headline
        $this->assertEquals([120.0, 840.0], $by['Cash in the bank at the end']['values']);     // the balance at the end of each year
        $this->assertEquals(840.0, $by['Cash in the bank at the end']['total']);               // and the last one as the Total
    }

    public function test_the_balance_sheet_has_no_total_and_a_check_for_every_period(): void
    {
        $s = ReportBuilder::sheets($this->data(), $this->words('en'), 'annual')[4];

        $this->assertFalse($s['show_total']);
        $check = end($s['rows']);
        $this->assertSame('check', $check['type']);
        $this->assertSame('Assets = liabilities + equity', $check['label']);
        $this->assertSame([true, false], $check['marks']);                       // 2027 holds the month that is out
        $this->assertEquals([0.0, 5.0], $check['gaps']);

        $m = end(ReportBuilder::sheets($this->data(), $this->words('en'), 'monthly')[4]['rows']);
        $bad = array_keys(array_filter($m['marks'], fn ($ok) => ! $ok));
        $this->assertSame([6], $bad);                                           // exactly 05/2027
        $this->assertCount(14, $m['marks']);

        $q = end(ReportBuilder::sheets($this->data(), $this->words('en'), 'quarterly')[4]['rows']);
        $this->assertSame([true, true, false, true, true], $q['marks']);        // Q2 2027
    }

    public function test_a_difference_under_one_is_not_an_error(): void
    {
        $d = $this->data();
        $d['balance']['gap_by_month'][3] = 0.4;
        $check = end(ReportBuilder::sheets($d, $this->words('en'), 'annual')[4]['rows']);
        $this->assertSame([true, false], $check['marks']);                       // still only the month out by 5
        $d['balance']['gap_by_month'][6] = 0.2;
        $check = end(ReportBuilder::sheets($d, $this->words('en'), 'annual')[4]['rows']);
        $this->assertSame([true, true], $check['marks']);
    }

    public function test_the_valuation_sheet_hides_the_discount_factor_and_shows_the_key_results(): void
    {
        $s = ReportBuilder::sheets($this->data(), $this->words('en'), 'annual')[5];

        $keys = array_column($s['rows'], 'label');
        $this->assertTrue(! in_array('factor', $keys, true));
        $this->assertSame(['Value to the owners', 'Free cash flow to equity (FCFE)', 'Worth today'], $keys);
        $k = array_column($s['kpis'], 1, 0);
        $this->assertEquals(0.2, $k['Cost of equity (% a year)']);
        $this->assertEquals(1234.5, $k['Value to the owners today (NPV)']);
        $this->assertEquals(0.25, $k['Return to the owners (IRR)']);
        $this->assertSame('02/2027', $k['Discounted payback']);                  // month 3 of a study that starts in 11/2026
        $this->assertEquals(2.25, $k['Cash taken out for each 1 put in']);
        $this->assertTrue(! array_key_exists('Value of the units for rent at the end', $k));      // no units for rent

        $d = $this->data();
        $d['valuation']['kpis'] += ['net_rent_last_year' => 90.0, 'terminal_value' => 1000.0];
        $d['valuation']['kpis']['has_rent'] = true;
        $k = array_column(ReportBuilder::sheets($d, $this->words('en'), 'annual')[5]['kpis'], 1, 0);
        $this->assertEquals(1000.0, $k['Value of the units for rent at the end']);
        $this->assertEquals(90.0, $k['Net rent of the last 12 months']);

        $d['valuation']['kpis']['discounted_payback'] = null;
        $k = array_column(ReportBuilder::sheets($d, $this->words('en'), 'annual')[5]['kpis'], 1, 0);
        $this->assertSame('Not within the study', $k['Discounted payback']);
    }

    public function test_owners_who_paid_nothing_in_have_nothing_to_get_back(): void
    {
        $payback = function (array $kpis, string $lang = 'en', string $label = 'Discounted payback') {
            $d = $this->data();
            $d['valuation']['kpis'] = ['discounted_payback' => null] + $kpis + $d['valuation']['kpis'];

            return array_column(ReportBuilder::sheets($d, $this->words($lang), 'annual')[5]['kpis'], 1, 0)[$label];
        };

        $this->assertSame('Nothing to get back', $payback(['equity_put_in' => 0.0, 'npv' => 500.0]));
        $this->assertSame('لا يوجد مبلغ لاسترداده', $payback(['equity_put_in' => 0.0, 'npv' => 500.0], 'ar', 'فترة الاسترداد المخصومة'));
        $this->assertSame('Not within the study', $payback(['equity_put_in' => 0.0, 'npv' => -500.0]));
        $this->assertSame('Not within the study', $payback(['equity_put_in' => 400.0, 'npv' => 500.0]));
    }

    public function test_the_funding_sheet_lists_the_figures_of_the_study(): void
    {
        $s = ReportBuilder::sheets($this->data(), $this->words('en'), 'annual')[0];

        $this->assertSame([], $s['periods']);
        $k = array_column($s['kpis'], 1, 0);
        $this->assertEquals(1000.0, $k['Peak funding need']);
        $this->assertEquals(400.0, $k['Equity (calculated)']);
        $this->assertEquals(0.4, $k['Equity share of the need (%)']);
        $this->assertEquals(0.12, $k['Loan interest rate (% a year)']);
        $this->assertSame('36', $k['Loan term (months)']);
        $this->assertSame('01/2027', $k['Month of the highest need']);          // month 2 from 11/2026
    }

    public function test_the_interest_choice_is_written_on_the_statements_it_changes(): void
    {
        $en = ReportBuilder::sheets($this->data(), $this->words('en'), 'annual');
        $this->assertTrue(str_contains($en[3]['notes'][0], 'Added to the cost of the units'));
        $ex = ReportBuilder::sheets($this->data(['interest' => 'expense']), $this->words('en'), 'annual');
        $this->assertTrue(str_contains($ex[3]['notes'][0], 'Charged as finance cost'));
        $this->assertTrue(str_contains($ex[4]['notes'][0], 'Charged as finance cost'));
    }

    // ── the workbook ──
    public function test_the_workbook_is_a_valid_xlsx_with_all_six_sheets(): void
    {
        $bytes = ReportBuilder::workbook(ReportBuilder::sheets($this->data(), $this->words('en'), 'annual'), false);

        $this->assertSame('PK', substr($bytes, 0, 2));
        $wb = $this->zipPart($bytes, 'xl/workbook.xml');
        foreach (['Funding', 'Project Cash Flow', 'Project Results', 'Income Statement', 'Balance Sheet', 'Valuation'] as $name) {
            $this->assertTrue(str_contains($wb, 'name="' . $name . '"'), $name);
        }
        $this->assertTrue(! str_contains($this->zipPart($bytes, 'xl/worksheets/sheet2.xml'), 'rightToLeft'));
    }

    public function test_numbers_are_numbers_and_text_is_safe(): void
    {
        $bytes = ReportBuilder::workbook(ReportBuilder::sheets($this->data(), $this->words('en'), 'annual'), false);
        $c = $this->cells($bytes, 2);                                           // Project Cash Flow

        $this->assertSame('Project Cash Flow — Palm & <Towers>', $c['A1']);     // escaped in the file, plain when read back
        $this->assertSame('2026', $c['B4'] ?? $c['B3']);
        $found = array_keys($c, 'Instalments collected from customers', true);
        $this->assertCount(1, $found);
        $row = (int) substr($found[0], 1);
        $this->assertEquals(200.0, $c['B' . $row]);
        $this->assertEquals(1200.0, $c['C' . $row]);
        $this->assertEquals(1400.0, $c['D' . $row]);                            // the Total column
    }

    public function test_the_balance_sheet_shows_ticks_and_crosses(): void
    {
        $bytes = ReportBuilder::workbook(ReportBuilder::sheets($this->data(), $this->words('en'), 'annual'), false);
        $c = $this->cells($bytes, 5);

        $found = array_keys($c, 'Assets = liabilities + equity', true);
        $this->assertCount(1, $found);
        $row = (int) substr($found[0], 1);
        $this->assertSame('✓', $c['B' . $row]);
        $this->assertSame('✗', $c['C' . $row]);
        $this->assertTrue(! isset($c['D' . $row]));                             // no Total column on a balance sheet
    }

    public function test_the_arabic_workbook_is_right_to_left_with_arabic_words(): void
    {
        $bytes = ReportBuilder::workbook(ReportBuilder::sheets($this->data(), $this->words('ar'), 'annual'), true);

        for ($i = 1; $i <= 6; $i++) {
            $this->assertTrue(str_contains($this->zipPart($bytes, 'xl/worksheets/sheet' . $i . '.xml'), 'rightToLeft="1"'), 'sheet ' . $i);
        }
        $c = $this->cells($bytes, 4);                                           // Income Statement
        $this->assertTrue(in_array('الإيراد عند التسليم وتكلفة المبيعات والضريبة', $c, true) || in_array('مبيعات الوحدات (عند التسليم)', $c, true));
    }

    public function test_every_row_label_exists_in_both_languages(): void
    {
        $en = $this->words('en');
        $ar = $this->words('ar');
        foreach (['cash_flow', 'results', 'income', 'balance', 'valuation'] as $k) {
            $this->assertSame(array_keys($en[$k]['labels']), array_keys($ar[$k]['labels']), $k);
            $this->assertSame(array_keys($en[$k]['sections']), array_keys($ar[$k]['sections']), $k);
        }
        foreach (['sheet', 'general', 'funding', 'kpi', 'notes'] as $k) {
            $this->assertSame(array_keys($en[$k]), array_keys($ar[$k]), $k);
        }
    }

    public function test_sheet_names_stay_within_what_excel_allows(): void
    {
        $x = new \App\Support\XlsxWriter();
        $a = $x->sheet('A/long: [name]? with * odd \\ marks and far more than thirty-one characters');
        $b = $x->sheet('A/long: [name]? with * odd \\ marks and far more than thirty-one characters');

        $this->assertTrue(mb_strlen($a->name) <= 31);
        $this->assertTrue(! preg_match('/[\[\]\:\*\?\/\\\\]/', $a->name));
        $this->assertTrue($a->name !== $b->name);                               // two sheets never share a name
    }
}
