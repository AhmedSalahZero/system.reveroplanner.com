<?php

// ══════════════════════════════════════════════════════════════════
//  ReportBuilder
//
//  The Excel report of a study: one sheet per statement, built from the same numbers as the screens.
//
//    Funding · Project Cash Flow · Project Results · Income Statement · Balance Sheet · Valuation
//
//  Every table can be Monthly, Quarterly or Annually (calendar years), in English or Arabic (a right-to-left
//  workbook). Pure arithmetic on arrays — no database: `sheets()` turns the statements into sheet descriptions,
//  `workbook()` writes them as an .xlsx file.
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

use App\Support\XlsxWriter;

class ReportBuilder
{
    public const VIEWS = ['monthly', 'quarterly', 'annual'];

    /** how each line of the Project Cash Flow is drawn (the closing cash is the headline) */
    private const CASH_FLOW_KIND = ['closing_cash' => 'total', 'opening_cash' => 'balance', 'project_cumulative' => 'balance', 'debt' => 'balance'];

    // ── periods ─────────────────────────────────────────────────

    /** "Y-m" of month $m of a study that starts in $start ("Y-m"). */
    public static function ym(string $start, int $m): string
    {
        $y = (int) substr($start, 0, 4);
        $mo = (int) substr($start, 5, 2) - 1 + $m;
        $y += intdiv($mo, 12);
        $mo = $mo % 12;
        if ($mo < 0) {
            $mo += 12;
            $y--;
        }

        return sprintf('%04d-%02d', $y, $mo + 1);
    }

    /** @return array{0: string, 1: string} [key, label] of the period a month belongs to */
    public static function period(string $start, int $m, string $view): array
    {
        $ym = self::ym($start, $m);
        [$y, $mo] = explode('-', $ym);
        if ($view === 'annual') {
            return [$y, $y];
        }
        if ($view === 'quarterly') {
            $q = intdiv((int) $mo - 1, 3) + 1;

            return [$y . '-Q' . $q, 'Q' . $q . ' ' . $y];
        }

        return [$ym, $mo . '/' . $y];
    }

    /**
     * A monthly series grouped by period. how: sum (flows) · end (balances) · start · min.
     *
     * @return array{labels: string[], values: float[]}
     */
    public static function group(string $start, array $series, string $view, string $how = 'sum'): array
    {
        $labels = [];
        $values = [];
        $at = [];
        foreach (array_values($series) as $m => $v) {
            [$key, $label] = self::period($start, $m, $view);
            $x = (float) $v;
            if (! isset($at[$key])) {
                $at[$key] = count($labels);
                $labels[] = $label;
                $values[] = $x;
            } elseif ($how === 'sum') {
                $values[$at[$key]] += $x;
            } elseif ($how === 'end') {
                $values[$at[$key]] = $x;
            } elseif ($how === 'min') {
                $values[$at[$key]] = min($values[$at[$key]], $x);
            }                                                      // start: the first month stays
        }

        return ['labels' => $labels, 'values' => $values];
    }

    /** The Total column: the sum of a flow, the last value of a balance, the first of an opening balance. */
    public static function total(array $values, string $how = 'sum'): float
    {
        $v = array_map('floatval', array_values($values));
        if ($v === []) {
            return 0.0;
        }

        return match ($how) {
            'end' => $v[count($v) - 1],
            'start' => $v[0],
            default => array_sum($v),
        };
    }

    // ── the sheets ──────────────────────────────────────────────

    /**
     * @param  array  $data   meta (name, currency, start, months, outdated?), funding, cash_flow, results, income, balance, valuation, interest
     * @param  array  $words  the language file `reports` of the chosen language
     * @return array<int, array>  sheet descriptions
     */
    public static function sheets(array $data, array $words, string $view): array
    {
        $view = in_array($view, self::VIEWS, true) ? $view : 'annual';
        $meta = $data['meta'];
        $g = $words['general'];
        $viewWord = $g[$view];
        $sub = implode('  ·  ', [$meta['currency'], $g['view'] . ': ' . $viewWord, $g['calendar_years']]);
        $capitalised = ($data['interest'] ?? 'capitalise') !== 'expense';
        $interestNote = $g['interest'] . ': ' . ($capitalised ? $g['interest_capitalise'] : $g['interest_expense']);

        // money dated after the study duration is calculated too: say how far the sheets run
        $calculated = (int) ($data['funding']['months'] ?? 0);
        if ($calculated > (int) $meta['months']) {
            $sub .= '  ·  ' . $g['extra_months'] . ': ' . $calculated . ' / ' . $meta['months'];
        }

        $make = fn (string $key, array $extra) => $extra + [
            'key' => $key, 'name' => $words['sheet'][$key], 'title' => $words['sheet'][$key] . ' — ' . $meta['name'],
            'subtitle' => $sub, 'alert' => empty($meta['outdated']) ? null : $words['notes']['outdated'], 'kpis' => [], 'periods' => [], 'show_total' => true, 'total_label' => $g['total'], 'rows' => [], 'notes' => [],
        ];

        $sheets = [];
        $sheets[] = self::fundingSheet($make('funding', ['subtitle' => $meta['currency'] . '  ·  ' . $g['study_start'] . ': ' . self::monthText($meta['start']) . '  ·  ' . $g['study_months'] . ': ' . $meta['months'] . ($calculated > (int) $meta['months'] ? '  ·  ' . $g['extra_months'] . ': ' . $calculated : '')]), $data['funding'], $words['funding'], $meta['start']);

        $sheets[] = self::table($make('cash_flow', []), $data['cash_flow'], $words['cash_flow'], $meta['start'], $view, ['kind' => self::CASH_FLOW_KIND]);
        $sheets[] = self::table($make('results', []), $data['results'], $words['results'], $meta['start'], $view);
        if (isset($data['income'])) {
            $sheets[] = self::table($make('income', ['notes' => [$interestNote]]), $data['income'], $words['income'], $meta['start'], $view);
        }

        if (isset($data['balance'])) {
            $balanceNotes = array_values(array_filter([$interestNote, $words['notes']['balance'] ?? '']));
            $balance = self::table($make('balance', ['show_total' => false, 'subtitle' => $sub . '  ·  ' . $g['balances'], 'notes' => $balanceNotes]), $data['balance'], $words['balance'], $meta['start'], $view);
            $balance['rows'][] = self::checkRow($data['balance'], $meta['start'], $view, $g);
            $sheets[] = $balance;
        }

        $valNotes = array_values(array_filter([$words['notes']['valuation'] ?? '']));
        $val = self::table($make('valuation', ['notes' => $valNotes]), $data['valuation'], $words['valuation'], $meta['start'], $view, ['skip' => ['factor']]);
        $val['kpis'] = self::valuationKpis($data['valuation'], $words['kpi'], $meta['start']);
        $sheets[] = $val;

        return $sheets;
    }

    private static function monthText(string $ym): string
    {
        return substr($ym, 5, 2) . '/' . substr($ym, 0, 4);
    }

    private static function fundingSheet(array $sheet, array $f, array $w, string $start): array
    {
        $s = $f['settings'] ?? [];
        $peak = $f['peak_month'] ?? null;
        $sheet['kpis'] = [
            [$w['need'], (float) ($f['need'] ?? 0), 'money'],
            [$w['need_before_loan'], (float) ($f['need_before_loan'] ?? 0), 'money'],
            [$w['equity'], (float) ($f['equity'] ?? 0), 'money'],
            [$w['cushion'], (float) ($f['cushion'] ?? 0), 'money'],
            [$w['equity_total'], (float) ($f['equity_total'] ?? 0), 'money'],
            [$w['loan'], (float) ($f['loan'] ?? 0), 'money'],
            [$w['equity_share'], (float) ($f['equity_share'] ?? 0) / 100, 'pct'],
            [$w['loan_share'], (float) ($f['loan_share'] ?? 0) / 100, 'pct'],
            [$w['loan_percent'], (float) ($s['loan_percent'] ?? 0) / 100, 'pct'],
            [$w['loan_rate'], (float) ($s['loan_annual_rate'] ?? 0) / 100, 'pct'],
            [$w['loan_term'], (string) ($s['loan_term_months'] ?? 0), 'text'],
            [$w['interest_total'], (float) ($f['interest_total'] ?? 0), 'money'],
            [$w['min_cash'], (float) ($f['min_cash'] ?? 0), 'money'],
            [$w['peak_month'], $peak === null ? '—' : self::monthText(self::ym($start, (int) $peak)), 'text'],
        ];

        return $sheet;
    }

    /** A statement's rows as a table: sections, lines, subtotals; empty lines are left out. */
    private static function table(array $sheet, array $statement, array $labels, string $start, string $view, array $opts = []): array
    {
        $kinds = $opts['kind'] ?? [];
        $skip = $opts['skip'] ?? [];
        $section = null;
        $first = true;
        foreach ($statement['rows'] ?? [] as $r) {
            if (in_array($r['key'], $skip, true)) {
                continue;
            }
            $how = $r['how'] ?? 'sum';
            $grouped = self::group($start, $r['values'], $view, $how);
            if ($first) {
                $sheet['periods'] = $grouped['labels'];
                $first = false;
            }
            if (($r['kind'] ?? 'line') === 'line' && ! array_filter($grouped['values'], fn ($x) => abs($x) >= 0.005)) {
                continue;
            }
            if ($r['section'] !== $section) {
                $section = $r['section'];
                $sheet['rows'][] = ['type' => 'section', 'key' => (string) $section, 'label' => $labels['sections'][$section] ?? $section];
            }
            $sheet['rows'][] = [
                'type' => 'row', 'key' => $r['key'], 'kind' => $kinds[$r['key']] ?? ($r['kind'] ?? 'line'), 'label' => $labels['labels'][$r['key']] ?? $r['key'],
                'values' => array_map(fn ($x) => round($x, 2), $grouped['values']), 'total' => round(self::total($r['values'], $how), 2),
            ];
        }

        return $sheet;
    }

    /** A tick under every period of the Balance Sheet that balances, a cross under one that does not. */
    private static function checkRow(array $balance, string $start, string $view, array $g): array
    {
        $gaps = array_values($balance['gap_by_month'] ?? []);
        $bad = self::group($start, array_map(fn ($x) => abs($x) >= 1 ? 1 : 0, $gaps), $view, 'sum')['values'];
        $worst = self::group($start, array_map(fn ($x) => -abs($x), $gaps), $view, 'min')['values'];

        return ['type' => 'check', 'label' => $g['balance_check'], 'marks' => array_map(fn ($n) => $n < 1, $bad), 'gaps' => array_map(fn ($x) => round(-$x, 2), $worst)];
    }

    private static function valuationKpis(array $v, array $w, string $start): array
    {
        $k = $v['kpis'] ?? [];
        $in = $v['inputs'] ?? [];
        $pb = $k['discounted_payback'] ?? null;
        // the owners paid nothing in and their total never went below zero: there is nothing to date
        $none = abs((float) ($k['equity_put_in'] ?? 0)) < 0.5 && (float) ($k['npv'] ?? 0) >= 0;
        $out = [
            [$w['cost_of_equity'], (float) ($in['cost_of_equity'] ?? 0) / 100, 'pct'],
            [$w['cap_rate'], (float) ($in['cap_rate'] ?? 0) / 100, 'pct'],
            [$w['npv'], (float) ($k['npv'] ?? 0), 'money'],
            [$w['equity_irr'], $k['equity_irr'] ?? null, 'pct'],
            [$w['discounted_payback'], $pb === null ? $w[$none ? 'nothing_back' : 'not_within'] : self::monthText(self::ym($start, (int) $pb)), 'text'],
            [$w['equity_put_in'], (float) ($k['equity_put_in'] ?? 0), 'money'],
            [$w['equity_taken_out'], (float) ($k['equity_taken_out'] ?? 0), 'money'],
            [$w['multiple'], $k['multiple'] ?? null, 'times'],
        ];
        if (! empty($k['has_rent'])) {
            $out[] = [$w['net_rent'], (float) ($k['net_rent_last_year'] ?? 0), 'money'];
            $out[] = [$w['terminal_value'], (float) ($k['terminal_value'] ?? 0), 'money'];
        }

        return $out;
    }

    // ── the workbook ────────────────────────────────────────────

    /** @param array<int, array> $sheets */
    public static function workbook(array $sheets, bool $rtl): string
    {
        $x = new XlsxWriter();
        $kind = ['line' => ['label', 'num'], 'subtotal' => ['label_sub', 'num_sub'], 'total' => ['label_tot', 'num_tot'], 'balance' => ['label_bal', 'num_bal']];

        foreach ($sheets as $sh) {
            $ws = $x->sheet($sh['name'], $rtl);
            $cols = max(2, 1 + count($sh['periods']) + ($sh['show_total'] && $sh['periods'] ? 1 : 0));
            $r = 1;
            $ws->set($r, 1, $sh['title'], 'title')->merge($r, 1, $r, max(2, min($cols, 8)))->height($r, 28);
            $ws->set(++$r, 1, $sh['subtitle'], 'subtitle')->merge($r, 1, $r, max(2, min($cols, 8)));
            if (! empty($sh['alert'])) {
                $ws->set(++$r, 1, $sh['alert'], 'alert')->merge($r, 1, $r, max(2, min($cols, 8)))->height($r, 30);
            }
            $r += 2;

            foreach ($sh['kpis'] as [$label, $value, $fmt]) {
                $ws->set($r, 1, $label, 'kpi_label');
                $style = ['money' => 'kpi_money', 'pct' => 'kpi_pct', 'times' => 'kpi_times', 'text' => 'kpi_text'][$fmt] ?? 'kpi_text';
                $ws->set($r, 2, is_numeric($value) && $fmt !== 'text' ? (float) $value : ($value === null ? '—' : (string) $value), is_numeric($value) && $fmt !== 'text' ? $style : 'kpi_text');
                $r++;
            }
            if ($sh['kpis']) {
                $r++;
            }

            $headRow = null;
            if ($sh['periods']) {
                $headRow = $r;
                $ws->set($r, 1, $sh['name'], 'header_l');
                foreach ($sh['periods'] as $i => $p) {
                    $ws->set($r, 2 + $i, $p, 'header');
                }
                if ($sh['show_total']) {
                    $ws->set($r, 2 + count($sh['periods']), $sh['total_label'], 'header');
                }
                $ws->height($r, 22);
                $r++;

                foreach ($sh['rows'] as $row) {
                    if ($row['type'] === 'section') {
                        $ws->set($r, 1, $row['label'], 'section');
                        for ($c = 2; $c <= $cols; $c++) {
                            $ws->set($r, $c, null, 'section');
                        }
                    } elseif ($row['type'] === 'check') {
                        $ws->set($r, 1, $row['label'], 'label_bal');
                        foreach ($row['marks'] as $i => $ok) {
                            $ws->set($r, 2 + $i, $ok ? '✓' : '✗', $ok ? 'ok' : 'bad');
                        }
                    } else {
                        [$ls, $ns] = $kind[$row['kind']] ?? $kind['line'];
                        $ws->set($r, 1, $row['label'], $ls);
                        foreach ($row['values'] as $i => $v) {
                            $ws->set($r, 2 + $i, $v, $ns);
                        }
                        if ($sh['show_total']) {
                            $ws->set($r, 2 + count($sh['periods']), $row['total'], $ns);
                        }
                    }
                    $r++;
                }
            }

            foreach ($sh['notes'] as $note) {
                $r++;
                $ws->set($r, 1, $note, 'note')->merge($r, 1, $r, max(2, min($cols, 8)))->height($r, 30);
            }

            $widths = [1 => 46];
            for ($c = 2; $c <= max($cols, 2); $c++) {
                $widths[$c] = $sh['periods'] ? 14 : 22;
            }
            $ws->widths($widths);
            if ($headRow !== null) {
                $ws->freeze($headRow + 1, 2);
            }
        }

        return $x->toString();
    }
}
