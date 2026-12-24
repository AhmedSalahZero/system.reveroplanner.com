<?php

// ══════════════════════════════════════════════════════════════════
//  QuickStudyBuilder
//
//  A quick study is a small, hidden full study. This class turns the few inputs of the Quick Study page into the
//  records the Full Study uses (land, properties, prices, sales plans, construction, soft cost, setup expenses,
//  funding, valuation), so the Funding, Project Cash Flow, Project Results and Valuation of a quick study come from
//  EXACTLY the same calculations as a full study. Nothing is calculated here except the amounts the page types in
//  other units (a % of the land price, a rate per built m², a share of the sales per year).
//
//  The starting figures are an Egypt template; the currency is the company's and can be changed.
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

use App\Models\Project;
use App\Support\LandLoanTerms;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Schema;

class QuickStudyBuilder
{
    /** page key => [project type, English name] */
    public const USES = [
        'res' => ['residential', 'Residential'],
        'com' => ['commercial', 'Commercial'],
        'adm' => ['administrative', 'Administrative'],
        'med' => ['medical', 'Medical'],
    ];

    /** What a line of "fees, soft costs and expenses" is: where it goes in the full study. */
    public const LINE_TYPES = ['setup', 'service', 'marketing', 'sales', 'general'];

    /** How a line is charged. */
    public const BASES = ['fixed', 'land_pct', 'per_built', 'per_unit', 'build_pct', 'sales_pct', 'monthly'];

    public const EVERY = [1, 3, 6];

    public const LAND_MODES = ['cash', 'installments', 'loan'];

    public const LOAN_INTERVALS = ['monthly', 'quarterly', 'semi_annual'];

    public const CURVES = ['s_curve', 'even', 'front', 'back'];

    public const CURRENCIES = ['EGP', 'USD', 'EUR', 'SAR', 'AED', 'QAR'];       // the ones a full study offers

    /** A known currency, else Egyptian pounds. */
    public static function currency(mixed $code): string
    {
        return in_array($code, self::CURRENCIES, true) ? $code : 'EGP';
    }

    // ── the Egypt template ──
    public static function defaults(): array
    {
        $cons = fn (float $rate) => [
            'built' => 0.0, 'eff' => 85.0, 'rate' => $rate, 'cont' => 5.0, 'infl' => 10.0, 'start' => 3, 'months' => 18, 'curve' => 's_curve',
            'pay' => [['p' => 30.0, 'days' => 0], ['p' => 40.0, 'days' => 30], ['p' => 30.0, 'days' => 60]], 'ret' => 0.0, 'ret_months' => 12,
        ];
        $use = fn (float $area, float $price, float $size) => [
            'cons' => $cons(14000.0),
            'area' => $area, 'unit_size' => $size, 'price' => $price, 'infl' => 10.0,
            'auto_sales' => true, 'sales' => [], 'plan_id' => null,
        ];
        $line = fn (string $name, string $type, string $basis, float $value, float $vat = 0, int $start = 0, int $months = 1) => [
            'name' => $name, 'type' => $type, 'basis' => $basis, 'value' => $value, 'vat' => $vat, 'start' => $start, 'months' => $months,
        ];

        return [
            'name' => '', 'start' => date('Y-m'), 'years' => 4, 'sales_start' => 6,
            'plot_area' => 1000.0, 'land_price' => 90000000.0,
            'land' => [
                'mode' => 'cash', 'down' => 100.0, 'n' => 0, 'every' => 3, 'grace' => 0,
                'loan' => ['rate' => 25.0, 'term' => 36, 'interval' => 'monthly', 'disb' => 0, 'type' => 'normal', 'grace' => 0, 'step_pct' => 0.0, 'step_interval' => 'annual', 'timing' => 'end'],
            ],
            'uses' => ['res' => $use(2000, 65000, 120), 'com' => $use(400, 110000, 60), 'adm' => $use(0, 85000, 80), 'med' => $use(0, 100000, 100)],
            'lines' => [
                $line('Land registration & notarisation', 'setup', 'land_pct', 2.5, 0, 0),
                $line('Land brokerage', 'setup', 'land_pct', 2.5, 14, 0),
                $line('Building permit & licences', 'setup', 'per_built', 60, 0, 3),
                $line('Utility connections', 'setup', 'per_unit', 30000, 0, 21),
                $line('Decennial insurance', 'setup', 'build_pct', 1, 0, 3),
                $line('Design & official permissions', 'service', 'fixed', 3000000, 0, 0, 3),
                $line('Engineering consultant & supervision', 'service', 'build_pct', 3, 0, 3, 18),
                $line('Marketing campaign', 'marketing', 'fixed', 1500000, 0, 3, 6),
                $line('Marketing (% of sales)', 'marketing', 'sales_pct', 3, 0, 0, 1),
                $line('Sales commission', 'sales', 'sales_pct', 2, 0, 0, 1),
                $line('General expenses', 'general', 'monthly', 120000, 0, 0, 48),
                $line('Legal & accounting', 'general', 'monthly', 20000, 0, 0, 48),
            ],
            'tax' => 22.5,
            'currency' => 'EGP',
            'funding' => ['loan_pct' => 50.0, 'rate' => 25.0, 'term' => 48, 'cushion' => 5.0],
            'valuation' => ['coe' => 25.0, 'cap_rate' => 9.0],
            'target' => ['basis' => 'margin', 'pct' => 20.0],
        ];
    }

    /** What was typed, made safe and complete: every missing or silly value falls back to the template. */
    public static function normalize(array $in): array
    {
        $d = self::defaults();
        $num = fn ($v, float $def, float $min = 0, float $max = 1e15) => is_numeric($v) ? max($min, min($max, (float) $v)) : $def;
        $int = fn ($v, int $def, int $min = 0, int $max = 1000) => is_numeric($v) ? max($min, min($max, (int) round((float) $v))) : $def;

        $out = [];
        $out['name'] = mb_substr(trim((string) ($in['name'] ?? '')), 0, 120);
        $out['start'] = is_string($in['start'] ?? null) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $in['start']) ? $in['start'] : $d['start'];
        $out['years'] = $int($in['years'] ?? null, $d['years'], 1, 10);
        $out['sales_start'] = $int($in['sales_start'] ?? null, $d['sales_start'], 0, $out['years'] * 12 - 1);
        $out['plot_area'] = $num($in['plot_area'] ?? null, $d['plot_area']);
        $out['land_price'] = $num($in['land_price'] ?? null, $d['land_price']);

        $l = (array) ($in['land'] ?? []);
        $every = (int) ($l['every'] ?? 3);
        $mode = $l['mode'] ?? null;
        if (! in_array($mode, self::LAND_MODES, true)) {                 // a study saved before the land had a mode
            $mode = ((float) ($l['down'] ?? 100) < 100 && (int) ($l['n'] ?? 0) > 0) ? 'installments' : 'cash';
        }
        $ln = (array) ($l['loan'] ?? []);
        $dl = $d['land']['loan'];
        $type = in_array($ln['type'] ?? '', LandLoanTerms::TYPES, true) ? $ln['type'] : 'normal';
        $out['land'] = [
            'mode' => $mode, 'down' => $num($l['down'] ?? null, 100, 0, 100), 'n' => $int($l['n'] ?? null, 0, 0, 120),
            'every' => in_array($every, self::EVERY, true) ? $every : 3, 'grace' => $int($l['grace'] ?? null, 0, 0, 120),
            'loan' => [
                'rate' => $num($ln['rate'] ?? null, $dl['rate'], 0, 100), 'term' => $int($ln['term'] ?? null, $dl['term'], 0, 360),
                'interval' => in_array($ln['interval'] ?? '', self::LOAN_INTERVALS, true) ? $ln['interval'] : 'monthly',
                'disb' => $int($ln['disb'] ?? null, 0, 0, 120), 'type' => $type,
                'grace' => $int($ln['grace'] ?? null, 0, 0, 360), 'step_pct' => $num($ln['step_pct'] ?? null, 0, 0, 100),
                'step_interval' => in_array($ln['step_interval'] ?? '', LandLoanTerms::STEP_INTERVALS, true) ? $ln['step_interval'] : 'annual',
                'timing' => in_array($ln['timing'] ?? '', LandLoanTerms::TIMINGS, true) ? $ln['timing'] : 'end',
            ],
        ];

        $sellYears = self::sellYears($out);
        $out['uses'] = [];
        foreach (array_keys(self::USES) as $k) {
            $u = (array) (($in['uses'] ?? [])[$k] ?? []);
            $du = $d['uses'][$k];
            $auto = ! array_key_exists('auto_sales', $u) || (bool) $u['auto_sales'];
            $sales = array_values(array_map(fn ($v) => is_numeric($v) ? max(0.0, min(100.0, (float) $v)) : 0.0, (array) ($u['sales'] ?? [])));
            if ($auto || count($sales) !== $sellYears) {
                $sales = self::evenSales($out['sales_start'], $out['years']);
                $auto = true;
            }
            $out['uses'][$k] = [
                'area' => $num($u['area'] ?? null, $du['area']), 'unit_size' => max(1.0, $num($u['unit_size'] ?? null, $du['unit_size'])),
                'price' => $num($u['price'] ?? null, $du['price']), 'infl' => $num($u['infl'] ?? null, $du['infl'], 0, 100),
                'auto_sales' => $auto, 'sales' => $sales,
                'plan_id' => is_numeric($u['plan_id'] ?? null) && (int) $u['plan_id'] > 0 ? (int) $u['plan_id'] : null,
                'cons' => self::normCons($u['cons'] ?? null, (array) ($in['cons'] ?? []), $du['cons']),
            ];
        }
        // a study saved before every use had its own construction: its one plan is shared by the built-up area
        if (isset($in['cons']) && (float) ($in['cons']['built'] ?? 0) > 0) {
            $tot = array_sum(array_map(fn ($k) => $out['uses'][$k]['area'], self::usedUses($out))) ?: 1;
            foreach (self::usedUses($out) as $k) {
                if (! isset(($in['uses'][$k] ?? [])['cons'])) {
                    $out['uses'][$k]['cons']['built'] = round((float) $in['cons']['built'] * $out['uses'][$k]['area'] / $tot, 2);
                }
            }
        }

        $lines = [];
        foreach (array_slice(array_values((array) ($in['lines'] ?? $d['lines'])), 0, 40) as $r) {
            $r = (array) $r;
            $type = in_array($r['type'] ?? '', self::LINE_TYPES, true) ? $r['type'] : 'service';
            $basis = in_array($r['basis'] ?? '', self::BASES, true) ? $r['basis'] : 'fixed';
            if ($type === 'setup' && in_array($basis, ['sales_pct', 'monthly'], true)) {
                $basis = 'fixed';                                        // government and setup expenses are one-time amounts
            }
            $lines[] = [
                'name' => mb_substr(trim((string) ($r['name'] ?? '')), 0, 120) ?: 'Line', 'type' => $type, 'basis' => $basis,
                'value' => $num($r['value'] ?? null, 0), 'vat' => $num($r['vat'] ?? null, 0, 0, 100),
                'start' => $int($r['start'] ?? null, 0, 0, 600), 'months' => max(1, $int($r['months'] ?? null, 1, 1, 600)),
            ];
            // a monthly expense cannot run past the end of the study
            $last = count($lines) - 1;
            if ($basis === 'monthly') {
                $lines[$last]['months'] = min($lines[$last]['months'], max(1, $out['years'] * 12 - $lines[$last]['start']));
            }
        }
        $out['lines'] = $lines;

        $out['tax'] = $num($in['tax'] ?? null, $d['tax'], 0, 100);
        $out['currency'] = self::currency($in['currency'] ?? null);
        $f = (array) ($in['funding'] ?? []);
        $out['funding'] = [
            'loan_pct' => $num($f['loan_pct'] ?? null, 50, 0, 100), 'rate' => $num($f['rate'] ?? null, 25, 0, 100),
            'term' => $int($f['term'] ?? null, 48, 0, 360), 'cushion' => $num($f['cushion'] ?? null, 5, 0, 100),
        ];
        $v = (array) ($in['valuation'] ?? []);
        $out['valuation'] = ['coe' => $num($v['coe'] ?? null, 25, 0, 100), 'cap_rate' => $num($v['cap_rate'] ?? null, 9, 0, 100)];
        $tg = (array) ($in['target'] ?? []);
        $out['target'] = ['basis' => ($tg['basis'] ?? '') === 'markup' ? 'markup' : 'margin', 'pct' => $num($tg['pct'] ?? null, 20, 0, 90)];

        return $out;
    }

    /** Years of selling: year 1 is the first 12 months of selling. */
    public static function sellYears(array $q): int
    {
        return max(1, (int) ceil(max(1, $q['years'] * 12 - $q['sales_start']) / 12));
    }

    /** Selling months of the study. */
    public static function sellMonths(array $q): int
    {
        return max(1, $q['years'] * 12 - $q['sales_start']);
    }

    /** 100% spread evenly over the selling months, shown per year of selling (the last year takes the rounding). */
    public static function evenSales(int $salesStart, int $years): array
    {
        $months = max(1, $years * 12 - $salesStart);
        $n = (int) ceil($months / 12);
        $out = [];
        $sum = 0.0;
        for ($y = 0; $y < $n; $y++) {
            $m = min(12, $months - $y * 12);
            $out[$y] = round($m / $months * 100, 1);
            $sum += $out[$y];
        }
        $out[$n - 1] = round($out[$n - 1] + 100 - $sum, 1);

        return $out;
    }

    // ── what is wrong with the inputs (the page shows these; Calculate still works) ──
    /**
     * One construction card (the same terms as the Full Study's construction plan). $legacy is the single plan of a study
     * saved before each use had its own: its months of delay become days.
     */
    private static function normCons($c, array $legacy, array $d): array
    {
        $num = fn ($v, float $def = 0.0, float $min = 0.0, float $max = 1e15) => is_numeric($v) ? max($min, min($max, (float) $v)) : $def;
        $int = fn ($v, int $def = 0, int $min = 0, int $max = 100000) => is_numeric($v) ? max($min, min($max, (int) $v)) : $def;
        $fromLegacy = ! is_array($c) && $legacy !== [];
        $c = is_array($c) ? $c : ($legacy ?: []);
        $rows = [];
        foreach (array_slice(array_values((array) ($c['pay'] ?? $d['pay'])), 0, 8) as $r) {
            $r = (array) $r;
            $days = array_key_exists('days', $r) ? $int($r['days'], 0, 0, 1500) : ($fromLegacy ? $int($r['lag'] ?? null, 0, 0, 24) * 30 : 0);
            $rows[] = ['p' => $num($r['p'] ?? null, 0, 0, 100), 'days' => $days];
        }

        return [
            'built' => $fromLegacy ? 0.0 : $num($c['built'] ?? null, 0), 'eff' => max(1.0, $num($c['eff'] ?? null, $d['eff'], 1, 100)),
            'rate' => $num($c['rate'] ?? null, $d['rate']), 'cont' => $num($c['cont'] ?? null, $d['cont'], 0, 100), 'infl' => $num($c['infl'] ?? null, $d['infl'], 0, 100),
            'start' => $int($c['start'] ?? null, $d['start'], 0, 120), 'months' => max(1, $int($c['months'] ?? null, $d['months'], 1, 120)),
            'curve' => in_array($c['curve'] ?? '', self::CURVES, true) ? $c['curve'] : 's_curve', 'pay' => $rows ?: $d['pay'],
            'ret' => $num($c['ret'] ?? null, 0, 0, 50), 'ret_months' => $int($c['ret_months'] ?? null, 12, 0, 120),
        ];
    }

    public static function issues(array $q): array
    {
        $out = [];
        $names = array_map(fn ($u) => $u[1], self::USES);
        $any = false;
        foreach (self::USES as $k => [, $name]) {
            $u = $q['uses'][$k];
            if ($u['area'] <= 0) {
                continue;
            }
            $any = true;
            $tot = array_sum($u['sales']);
            if (abs($tot - 100) > 0.05) {
                $out[] = ['key' => 'sales_total', 'use' => $k, 'name' => $name, 'value' => round($tot, 1)];
            }
            if (! $u['plan_id']) {
                $out[] = ['key' => 'no_plan', 'use' => $k, 'name' => $name];
            }
        }
        if (! $any) {
            $out[] = ['key' => 'no_area'];
        }
        foreach (self::usedUses($q) as $k) {
            $pt = array_sum(array_column($q['uses'][$k]['cons']['pay'], 'p'));
            if ($q['uses'][$k]['area'] > 0 && abs($pt - 100) > 0.05) {
                $out[] = ['key' => 'cons_pay', 'use' => $k, 'name' => self::USES[$k][1], 'value' => round($pt, 1)];
            }
        }
        if ($q['land']['mode'] === 'installments' && $q['land']['down'] < 100 && $q['land']['n'] <= 0) {
            $out[] = ['key' => 'land_n'];
        }
        if ($q['land']['mode'] === 'loan' && $q['land']['down'] < 100 && $q['land']['loan']['term'] <= 0) {
            $out[] = ['key' => 'land_loan_term'];
        }

        return $out;
    }

    // ── the numbers the page types in other units ──
    public static function usedUses(array $q): array
    {
        $ks = array_values(array_filter(array_keys(self::USES), fn ($k) => $q['uses'][$k]['area'] > 0));

        return $ks ?: ['res'];
    }

    public static function unitCount(array $q, string $k): int
    {
        return max(1, (int) round($q['uses'][$k]['area'] / max(1.0, $q['uses'][$k]['unit_size'])));
    }

    public static function saleableTotal(array $q): float
    {
        return array_sum(array_map(fn ($k) => $q['uses'][$k]['area'], self::usedUses($q)));
    }

    /** The built-up m² of one use: typed, or its saleable area ÷ its efficiency. */
    public static function builtAreaOf(array $q, string $k): float
    {
        $c = $q['uses'][$k]['cons'];

        return $c['built'] > 0 ? $c['built'] : $q['uses'][$k]['area'] / ($c['eff'] / 100);
    }

    public static function builtArea(array $q): float
    {
        return array_sum(array_map(fn ($k) => self::builtAreaOf($q, $k), self::usedUses($q)));
    }

    /** Construction cost of one use at today's prices: built-up m² x rate per m². */
    public static function constructionCostOf(array $q, string $k): float
    {
        return self::builtAreaOf($q, $k) * $q['uses'][$k]['cons']['rate'];
    }

    public static function constructionCost(array $q): float
    {
        return array_sum(array_map(fn ($k) => self::constructionCostOf($q, $k), self::usedUses($q)));
    }

    /** Construction cost as it will be paid: with each use's contingency and inflation. */
    public static function constructionTotal(array $q): float
    {
        return array_sum(array_map(function ($k) use ($q) {
            $c = $q['uses'][$k]['cons'];

            return ConstructionPlanEngine::schedule([
                'base' => self::constructionCostOf($q, $k), 'contingency' => $c['cont'], 'inflation' => $c['infl'],
                'start' => $c['start'], 'months' => $c['months'], 'curve' => $c['curve'],
            ])['totals']['total'];
        }, self::usedUses($q)));
    }

    public static function unitsTotal(array $q): int
    {
        return array_sum(array_map(fn ($k) => self::unitCount($q, $k), self::usedUses($q)));
    }

    /** The amount of a fixed-type line (one-time amounts), VAT included. */
    public static function lineAmount(array $q, array $l): float
    {
        $v = (float) $l['value'];
        $base = match ($l['basis']) {
            'land_pct'  => $q['land_price'] * $v / 100,
            'per_built' => self::builtArea($q) * $v,
            'per_unit'  => self::unitsTotal($q) * $v,
            default     => $v,
        };

        return round($base * (1 + $l['vat'] / 100), 2);
    }

    // ── build the hidden full study ──
    /** Writes the quick study's inputs into the project and rebuilds everything under it. */
    public static function build(Project $project, array $input, bool $strict = true): array
    {
        $q = self::normalize($input);
        if ($strict) {
            self::checkPlans($project, $q);
        }

        DB::transaction(function () use ($project, $q) {
            self::wipe($project);
            self::project($project, $q);
            self::land($project, $q);
            $plans = self::plans($project, $q);
            $buildings = self::properties($project, $q);
            self::salesPlans($project, $q, $plans);
            self::construction($project, $q, $buildings);
            self::lines($project, $q);
            self::funding($project, $q);
        });

        return $q;
    }

    /** Every use that is built must sell with one of the company's own installment plans. */
    private static function checkPlans(Project $project, array $q): void
    {
        $own = DB::table('installment_collection_plans')->where('company_id', $project->company_id)->whereNull('deleted_at')->pluck('id')->map(fn ($i) => (int) $i)->all();
        foreach (self::usedUses($q) as $k) {
            if (! in_array((int) $q['uses'][$k]['plan_id'], $own, true)) {
                throw ValidationException::withMessages(['inputs' => __('quick.choose_plan', ['use' => self::USES[$k][1]])]);
            }
        }
    }

    private static function wipe(Project $project): void
    {
        $id = $project->id;
        $floors = DB::table('project_building_floors')->whereIn('project_building_id', DB::table('project_buildings')->where('project_id', $id)->pluck('id'))->pluck('id');
        DB::table('project_building_units')->whereIn('project_building_floor_id', $floors)->delete();
        DB::table('project_building_floors')->whereIn('id', $floors)->delete();
        foreach (['project_buildings', 'price_cards', 'sales_plans', 'construction_plans', 'soft_cost_plans', 'project_setup_expenses', 'project_lands', 'project_funding', 'project_valuation'] as $t) {
            if (Schema::hasTable($t)) {
                DB::table($t)->where('project_id', $id)->delete();
            }
        }
        DB::table('installment_collection_plans')->where('company_id', $project->company_id)->where('name', 'like', 'QS' . $id . ' %')->delete();
    }

    private static function project(Project $project, array $q): void
    {
        $types = array_values(array_unique(array_map(fn ($k) => self::USES[$k][0], self::usedUses($q))));
        $project->forceFill([
            'name' => $q['name'] !== '' ? $q['name'] : $project->name, 'currency' => $q['currency'], 'project_types' => $types,
            'setup_type' => count($types) > 1 ? 'multi_building' : 'single_building',
            'start_month' => $q['start'] . '-01', 'duration_months' => $q['years'] * 12, 'corporate_tax_rate' => $q['tax'],
            'land_pay_cash' => true, 'land_pay_units' => false, 'land_pay_sales' => false,
        ])->save();
    }

    private static function land(Project $project, array $q): void
    {
        $l = $q['land'];
        $price = $q['land_price'];
        $row = [
            'project_id' => $project->id, 'land_area_sqm' => $q['plot_area'], 'total_land_cost' => $price, 'payment_mode' => 'cash',
            'land_purchase_month_offset' => 0, 'cash_month_offset' => 0,
        ];

        if ($l['mode'] === 'installments' && $l['down'] < 100 && $l['n'] > 0) {
            $rows = [['month_offset' => 0, 'amount' => round($price * $l['down'] / 100, 2)]];
            $each = $price * (100 - $l['down']) / 100 / $l['n'];
            $first = max($l['every'], $l['grace']);
            for ($i = 0; $i < $l['n']; $i++) {
                $rows[] = ['month_offset' => $first + $i * $l['every'], 'amount' => round($each, 2)];
            }
            $drift = round($price - array_sum(array_column($rows, 'amount')), 2);
            $rows[count($rows) - 1]['amount'] = round($rows[count($rows) - 1]['amount'] + $drift, 2);
            $row['payment_mode'] = 'customized';
            $row['customized_rows'] = json_encode($rows);
        } elseif ($l['mode'] === 'loan') {
            // the SAME loan as the Land Cost page: the seller is paid at once, the bank is repaid by the loan engine
            $ln = $l['loan'];
            $row = [
                'payment_mode' => 'loan', 'loan_down_payment_percent' => $l['down'], 'loan_amount' => round($price * (1 - $l['down'] / 100), 2),
                'loan_annual_rate' => $ln['rate'], 'loan_term_months' => $ln['term'], 'loan_installment_interval' => $ln['interval'],
                'loan_disbursement_month_offset' => $ln['disb'],
            ] + LandLoanTerms::clean([
                'loan_schedule_type' => $ln['type'], 'loan_grace_months' => $ln['grace'], 'loan_step_pct' => $ln['step_pct'],
                'loan_step_interval' => $ln['step_interval'], 'loan_payment_timing' => $ln['timing'],
            ]) + $row;
        }

        self::insert('project_lands', $row);
    }

    /** One collection plan per use (the company's plan list stays clean: they are named "QS<id> …" and removed with the study). */
    /** The plan each use sells with: one the company already has under Settings > Installment plans. */
    private static function plans(Project $project, array $q): array
    {
        $ids = [];
        foreach (self::usedUses($q) as $k) {
            $ids[$k] = $q['uses'][$k]['plan_id'];
        }

        return $ids;
    }

    /** @return array<string,int> the building of each use */
    private static function properties(Project $project, array $q): array
    {
        $ids = [];
        $totS = self::saleableTotal($q);
        foreach (self::usedUses($q) as $i => $k) {
            [$type, $name] = self::USES[$k];
            $u = $q['uses'][$k];
            $n = self::unitCount($q, $k);
            $plot = $totS > 0 ? round($q['plot_area'] * $u['area'] / $totS, 2) : $q['plot_area'];
            $ids[$k] = $b = self::insert('project_buildings', [
                'project_id' => $project->id, 'name' => $name, 'plot_area_sqm' => $plot, 'count' => 1,
                'permitted_construction_percent' => 100, 'selling_structure' => 'per_floor', 'sort_order' => $i,
            ]);
            $f = self::insert('project_building_floors', [
                'project_building_id' => $b, 'count' => 1, 'construction_percent' => 100, 'saleable_conversion_mode' => 'divide',
                'saleable_conversion_value' => 1, 'project_type' => $type, 'sort_order' => 0,
            ]);
            self::insert('project_building_units', [
                'project_building_floor_id' => $f, 'name' => $name . ' unit', 'count' => $n, 'saleable_area_sqm' => round($u['area'] / $n, 4), 'sort_order' => 0,
            ]);
            self::insert('price_cards', [
                'project_id' => $project->id, 'unit_name' => $name . ' unit', 'project_type' => $type, 'saleable_area_sqm' => round($u['area'] / $n, 4),
                'selling_structure' => 'per_floor', 'pricing_method' => 'direct', 'manual_price_per_sqm' => $u['price'],
            ]);
        }

        return $ids;
    }

    private static function salesPlans(Project $project, array $q, array $plans): void
    {
        $period = self::sellMonths($q);
        foreach (self::usedUses($q) as $i => $k) {
            $u = $q['uses'][$k];
            self::insert('sales_plans', [
                'project_id' => $project->id, 'compound_land_id' => null, 'name' => self::USES[$k][1], 'sort' => $i,
                'categories' => json_encode([self::USES[$k][0]]), 'building_ids' => null, 'pricing_mode' => 'unit', 'launch_mode' => 'date',
                'phase_start_month' => 0, 'sales_start_after' => $q['sales_start'], 'sales_period_months' => $period,
                'spread' => 'yearly', 'yearly_percents' => json_encode(array_map('floatval', $u['sales'])), 'sell_through_percent' => 100,
                'price_rise_percent' => $u['infl'], 'price_rise_every_months' => 12, 'installment_plan_id' => $plans[$k] ?? null,
                'agent_percent' => 0, 'agent_base' => 'sales', 'agent_pay' => 'monthly',
            ]);
        }
    }

    /** One construction plan for each use, on that use's building, paid to the contractor like the Full Study's plans. */
    private static function construction(Project $project, array $q, array $buildings): void
    {
        $activity = DB::table('construction_activities')->where('company_id', $project->company_id)->where('name', 'Construction')->value('id')
            ?? self::insert('construction_activities', ['company_id' => $project->company_id, 'name' => 'Construction']);

        foreach (self::usedUses($q) as $i => $k) {
            $c = $q['uses'][$k]['cons'];
            $pay = array_values($c['pay']);
            $first = $pay[0] ?? ['p' => 100, 'days' => 0];
            $balance = [];
            foreach (array_slice($pay, 1) as $r) {
                if ($r['p'] > 0) {
                    $balance[] = ['percent' => $r['p'], 'days' => $r['days']];
                }
            }
            self::insert('construction_plans', [
                'project_id' => $project->id, 'construction_activity_id' => $activity, 'activity_name' => 'Construction', 'sub_activity' => self::USES[$k][1],
                'sort' => $i, 'scope' => 'property', 'compound_land_id' => null, 'building_id' => $buildings[$k] ?? null,
                'cost_mode' => 'lump_sum', 'rate' => round(self::constructionCostOf($q, $k), 2), 'contingency_percent' => $c['cont'], 'inflation_percent' => $c['infl'],
                'start_month' => $c['start'], 'duration_months' => $c['months'], 'curve' => $c['curve'],
                'down_percent' => $first['p'], 'balance_rows' => json_encode($balance),
                'retention_percent' => $c['ret'], 'retention_release_months' => $c['ret_months'],
            ]);
        }
    }

    private static function lines(Project $project, array $q): void
    {
        $cat = ['service' => 'cost_of_service', 'marketing' => 'marketing_expenses', 'sales' => 'sales_expenses', 'general' => 'general_expense'];
        $sort = 0;
        foreach ($q['lines'] as $l) {
            $sort++;
            if ($l['type'] === 'setup') {
                $pct = $l['basis'] === 'build_pct';
                self::insert('project_setup_expenses', [
                    'project_id' => $project->id, 'name' => $l['name'], 'month_offset' => $l['start'], 'basis_percent' => $pct ? $l['value'] : null,
                    'amount' => $pct ? round(self::constructionTotal($q) * $l['value'] / 100 * (1 + $l['vat'] / 100), 2) : self::lineAmount($q, $l),
                    'payment_mode' => 'cash', 'cash_month_offset' => $l['start'], 'sort_order' => $sort,
                ]);
                continue;
            }
            self::insert('soft_cost_plans', [
                'project_id' => $project->id, 'category' => $cat[$l['type']], 'expense_item_id' => null, 'item_name' => $l['name'], 'sort' => $sort,
                'scope' => 'project', 'compound_land_id' => null, 'building_id' => null, 'allocation_base' => 'sales',
                'payment_mode' => 'cash', 'applies_to' => 'both',
            ] + self::lineCharge($q, $l));
        }
    }

    /**
     * How a line is charged in the full study. A soft cost is one total spread over its months; marketing, sales and general
     * expenses are charged month by month, so their total is divided by the months, and a % follows its whole base.
     *
     * @return array{amount_type: string, amount: float, start_month: int, duration_months: int}
     */
    private static function lineCharge(array $q, array $l): array
    {
        $vat = 1 + $l['vat'] / 100;
        $months = max(1, (int) $l['months']);
        $charge = fn (string $type, float $amount, int $start, int $months) => [
            'amount_type' => $type, 'amount' => round($amount, 4), 'start_month' => $start, 'duration_months' => $months,
        ];

        if (in_array($l['basis'], ['build_pct', 'sales_pct'], true)) {
            $type = $l['basis'] === 'build_pct' ? 'pct_construction' : 'pct_sales';

            return $l['type'] === 'service'
                ? $charge($type, $l['value'] * $vat, $l['start'], $months)
                : $charge($type, $l['value'] * $vat, 0, self::lastMonth($q));
        }
        if ($l['type'] === 'service') {
            return $charge('lump_sum', self::lineAmount($q, $l) * ($l['basis'] === 'monthly' ? $months : 1), $l['start'], $months);
        }

        return $charge('monthly', self::lineAmount($q, $l) / ($l['basis'] === 'monthly' ? 1 : $months), $l['start'], $months);
    }

    /** The number of months that covers every sale and all the construction, also what is built after the study. */
    private static function lastMonth(array $q): int
    {
        $ends = [$q['years'] * 12];      // the sales always end with the study
        foreach (self::usedUses($q) as $k) {
            $ends[] = $q['uses'][$k]['cons']['start'] + $q['uses'][$k]['cons']['months'];
        }

        return (int) max($ends);
    }

    /** Was the study calculated by an older version, so its saved lines are not the ones its inputs give today? */
    public static function isOutdated(Project $project): bool
    {
        $q = self::normalize((array) $project->quick_inputs);
        $saved = DB::table('soft_cost_plans')->where('project_id', $project->id)->get()->keyBy('sort');
        foreach ($q['lines'] as $i => $l) {
            $row = $saved->get($i + 1);
            if ($l['type'] === 'setup' || $row === null) {
                continue;
            }
            $now = self::lineCharge($q, $l);
            if ($row->amount_type !== $now['amount_type'] || abs((float) $row->amount - $now['amount']) > 0.001
                || (int) $row->start_month !== $now['start_month'] || (int) $row->duration_months !== $now['duration_months']) {
                return true;
            }
        }

        return false;
    }

    private static function funding(Project $project, array $q): void
    {
        $f = $q['funding'];
        self::insert('project_funding', [
            'project_id' => $project->id, 'equity_percent' => 100 - $f['loan_pct'], 'loan_percent' => $f['loan_pct'], 'cushion_percent' => $f['cushion'],
            'equity_month_offset' => 0, 'loan_annual_rate' => $f['rate'], 'loan_term_months' => $f['term'], 'loan_installment_interval' => 'monthly',
            'loan_disbursement_month_offset' => 0, 'loan_schedule_type' => 'normal', 'loan_grace_months' => 0, 'loan_step_interval' => 'annual', 'loan_payment_timing' => 'end',
        ]);
        self::insert('project_valuation', ['project_id' => $project->id, 'cost_of_equity' => $q['valuation']['coe'], 'cap_rate' => $q['valuation']['cap_rate']]);
    }

    /** Inserts a row. A required column that is not given is filled with a plain zero / empty value, so a column added to a table later cannot break a quick study. */
    private static function insert(string $table, array $values): int
    {
        $columns = collect(Schema::getColumns($table))->keyBy('name');
        $row = array_intersect_key($values, $columns->all());
        foreach ($columns as $name => $col) {
            if (array_key_exists($name, $row) || ($col['auto_increment'] ?? false)) {
                continue;
            }
            if (in_array($name, ['created_at', 'updated_at'], true)) {
                $row[$name] = now();
                continue;
            }
            if (($col['nullable'] ?? true) || ($col['default'] ?? null) !== null) {
                continue;
            }
            $type = strtolower((string) ($col['type_name'] ?? ''));
            $row[$name] = match (true) {
                str_contains($type, 'int'), str_contains($type, 'decimal'), str_contains($type, 'float'), str_contains($type, 'double'), str_contains($type, 'bool'), str_contains($type, 'tinyint') => 0,
                str_contains($type, 'json') => '[]',
                str_contains($type, 'date'), str_contains($type, 'time') => now(),
                default => '',
            };
        }

        return (int) DB::table($table)->insertGetId($row);
    }
}
