<?php

// ══════════════════════════════════════════════════════════════════
//  SalesPlanEngine
//
//  Turns "what is for sale, at what price, when" into month-by-month
//  figures. It knows nothing about the database: it takes plain arrays
//  and returns plain arrays, so every number can be checked by hand.
//
//  Months are NUMBERS counted from the study start (0 = first month).
//
//    sales[m]        the value of the units sold in month m (price of that month)
//    collections[m]  the cash received in month m, from every sale before it
//    agent_paid[m]   the agent commission paid in month m
//
//  How one month of sales is worked out:
//    value to sell today × sell-through % × weight of the month × price factor
//  where the weights of all months add up to 1 and the price factor is
//    (1 + rise%) ^ whole number of "every N months" steps since the STUDY start.
//
//  Cash comes in through the payment plan: each sale pays its plan's
//  percentages at its own month offsets (counted from the month of the sale).
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

class SalesPlanEngine
{
    public const MAX_MONTHS = 720;

    /**
     * The share of the sales that falls in each month of the selling period (adds up to 1).
     *
     * @param  array<int, float|int|string>  $yearly  % of the sales for year 1, 2, 3 … (only for 'yearly')
     * @return float[]
     */
    public static function weights(string $spread, int $period, array $yearly = []): array
    {
        if ($period <= 0) {
            return [];
        }

        $raw = [];
        if ($spread === 'yearly') {
            $total = array_sum(array_map('floatval', $yearly));
            if ($total > 0) {
                $years = (int) ceil($period / 12);
                for ($i = 0; $i < $period; $i++) {
                    $y = intdiv($i, 12);
                    $monthsInYear = min(12, $period - $y * 12);
                    $raw[] = ($y < $years ? (float) ($yearly[$y] ?? 0) : 0.0) / $monthsInYear;
                }
            }
        } else {
            for ($i = 0; $i < $period; $i++) {
                $x = ($i + 0.5) / $period;
                $raw[] = match ($spread) {
                    's_curve' => sin(M_PI * $x) ** 1.2 + 0.08,
                    'front'   => 1.8 - 1.6 * $x,
                    'back'    => 0.2 + 1.6 * $x,
                    default   => 1.0,
                };
            }
        }

        $sum = array_sum($raw);
        if ($sum <= 0) {
            return array_fill(0, $period, 1 / $period);
        }

        return array_map(fn ($w) => $w / $sum, $raw);
    }

    /** How much the typed (today's) prices have grown by month $month. */
    public static function priceFactor(int $month, float $risePercent, int $everyMonths): float
    {
        if ($risePercent == 0.0 || $everyMonths <= 0) {
            return 1.0;
        }

        return (1 + $risePercent / 100) ** intdiv(max(0, $month), $everyMonths);
    }

    /**
     * @param  array{
     *   start_month: string, duration_months: int, sales_start: int, period: int, spread: string, yearly?: array,
     *   sell_through: float, rise_percent: float, rise_every: int,
     *   agent_percent: float, agent_base: string, agent_pay: string,
     *   with_cohorts?: bool (also return every month's sale with its payment events),
     *   lines: array<int, array{label: string, value: float, delivery_offset?: ?int, events: array<int, array{pct: float, month: int, type?: string}>}>
     * }  $in   start_month is 'YYYY-MM'; each line's value is the worth of what is for sale at TODAY's prices
     */
    public static function compute(array $in): array
    {
        $startIndex = self::monthIndex($in['start_month']);
        $salesStart = max(0, (int) $in['sales_start']);
        $period = max(0, min((int) $in['period'], self::MAX_MONTHS));
        $sellThrough = max(0.0, min(100.0, (float) $in['sell_through'])) / 100;
        $weights = self::weights((string) $in['spread'], $period, (array) ($in['yearly'] ?? []));
        $lines = $in['lines'] ?? [];

        // Normalise each line's payment events.
        foreach ($lines as $k => $line) {
            $events = array_values(array_filter($line['events'] ?? [], fn ($e) => (float) $e['pct'] > 0));
            if ($events === []) {
                $events = [['pct' => 100.0, 'month' => 0]];
            }
            $lines[$k]['events'] = $events;
        }

        $maxOffset = 0;
        foreach ($lines as $line) {
            foreach ($line['events'] as $e) {
                $maxOffset = max($maxOffset, (int) $e['month']);
            }
        }

        $horizon = min(self::MAX_MONTHS, $salesStart + $period + $maxOffset + 1);
        $sales = array_fill(0, max(1, $horizon), 0.0);
        $collections = $sales;
        $byLine = [];
        $todayTotal = 0.0;
        $withCohorts = ! empty($in['with_cohorts']);
        $cohorts = [];

        foreach ($lines as $k => $line) {
            $todayValue = (float) $line['value'] * $sellThrough;
            $todayTotal += $todayValue;
            $booked = 0.0;
            $collected = 0.0;

            for ($i = 0; $i < $period; $i++) {
                $m = $salesStart + $i;
                $v = $todayValue * $weights[$i] * self::priceFactor($m, (float) $in['rise_percent'], (int) $in['rise_every']);
                if ($v == 0.0) {
                    continue;
                }
                $booked += $v;
                if ($m < count($sales)) {
                    $sales[$m] += $v;
                }
                if ($withCohorts) {
                    // what was sold in month $m, with its payment events: the accounting (delivery, advances) is worked out from these
                    $cohorts[] = [
                        'line' => $k, 'sale_month' => $m, 'value' => $v,
                        // value_today: the same sale without the price rise; line_potential: the worth of all the units of the line
                        'value_today' => $todayValue * $weights[$i], 'line_potential' => (float) $line['value'],
                        'delivery_offset' => $line['delivery_offset'] ?? null, 'events' => $line['events'],
                    ];
                }
                foreach ($line['events'] as $e) {
                    $cm = $m + (int) $e['month'];
                    $part = $v * (float) $e['pct'] / 100;
                    $collected += $part;
                    if ($cm < count($collections)) {
                        $collections[$cm] += $part;
                    }
                }
            }

            $byLine[$k] = ['label' => $line['label'] ?? '', 'today' => $todayValue, 'booked' => $booked, 'collected' => $collected];
        }

        // Agent commission.
        $agentPct = max(0.0, (float) $in['agent_percent']) / 100;
        $base = ($in['agent_base'] ?? 'sales') === 'cash' ? $collections : $sales;
        $accrued = array_map(fn ($v) => $v * $agentPct, $base);
        $paid = array_fill(0, count($accrued), 0.0);
        $quarterly = ($in['agent_pay'] ?? 'monthly') === 'quarterly';
        $startMonthNumber = $startIndex % 12;   // 0 = January

        if (! $quarterly) {
            $paid = $accrued;
        } else {
            $pending = 0.0;
            $n = count($accrued);
            for ($m = 0; $m < $n || $pending > 0.000001; $m++) {
                if ($m >= self::MAX_MONTHS + 3) {
                    break;
                }
                $pending += $accrued[$m] ?? 0.0;
                $isQuarterEnd = (($startMonthNumber + $m) % 3) === 2;
                if ($isQuarterEnd && $pending > 0) {
                    $paid[$m] = ($paid[$m] ?? 0.0) + $pending;
                    $pending = 0.0;
                }
            }
        }

        $months = count($paid);
        $sales = array_pad($sales, $months, 0.0);
        $collections = array_pad($collections, $months, 0.0);
        $accrued = array_pad($accrued, $months, 0.0);

        $duration = (int) $in['duration_months'];
        $collectedAll = array_sum($collections);
        $collectedInStudy = $duration > 0 ? array_sum(array_slice($collections, 0, $duration)) : $collectedAll;

        $lastSale = $period > 0 ? $salesStart + $period - 1 : $salesStart;

        return [
            'months'      => $months,
            'sales'       => array_map(fn ($v) => round($v, 2), $sales),
            'collections' => array_map(fn ($v) => round($v, 2), $collections),
            'agent_paid'  => array_map(fn ($v) => round($v, 2), $paid),
            'by_line'     => array_map(fn ($l) => array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $l), $byLine),
            'yearly'      => self::yearly($startIndex, $sales, $collections, $paid),
            'totals'      => [
                'sales_today'        => round($todayTotal, 2),
                'sales_booked'       => round(array_sum($sales), 2),
                'collected'          => round($collectedAll, 2),
                'collected_in_study' => round($collectedInStudy, 2),
                'collected_after'    => round($collectedAll - $collectedInStudy, 2),
                'agent'              => round(array_sum($paid), 2),
                'price_factor_at_start' => round(self::priceFactor($salesStart, (float) $in['rise_percent'], (int) $in['rise_every']), 6),
            ],
            'sales_start' => $salesStart,
            'sales_end'   => $lastSale,
            'last_cash_month' => self::lastNonZero($collections),
        ] + ($withCohorts ? [
            'cohorts' => $cohorts,
            // the worth of all the units of the plan at today's prices, sold or not: the cost of the units delivered is shared by it
            'potential_today' => array_sum(array_map(fn ($line) => (float) $line['value'], $lines)),
        ] : []);
    }

    /**
     * Payment-plan events (from InstallmentCollectionPlanScheduler) → plain {pct, month} pairs,
     * oldest first. Months are counted from the month of the sale.
     *
     * @return array<int, array{pct: float, month: int}>
     */
    public static function normaliseEvents(array $events): array
    {
        $out = [];
        foreach ($events as $e) {
            if ((float) ($e['pct'] ?? 0) > 0) {
                $out[] = ['pct' => (float) $e['pct'], 'month' => max(0, (int) ($e['month'] ?? 0))];
            }
        }
        usort($out, fn ($a, $b) => $a['month'] <=> $b['month']);

        return $out;
    }

    /**
     * Like normaliseEvents() but each event keeps its kind (signing, installment, delivery, maintenance …),
     * which the accounting needs (a maintenance payment is a deposit, not revenue).
     *
     * @return array<int, array{pct: float, month: int, type: string}>
     */
    public static function normaliseTypedEvents(array $events): array
    {
        $out = [];
        foreach ($events as $e) {
            if ((float) ($e['pct'] ?? 0) > 0) {
                $out[] = ['pct' => (float) $e['pct'], 'month' => max(0, (int) ($e['month'] ?? 0)), 'type' => (string) ($e['type'] ?? 'installment')];
            }
        }
        usort($out, fn ($a, $b) => $a['month'] <=> $b['month']);

        return $out;
    }

    /** 'YYYY-MM' → whole months since year 0 (so month arithmetic never needs a date library). */
    public static function monthIndex(string $yyyyMm): int
    {
        [$y, $m] = array_map('intval', explode('-', substr($yyyyMm, 0, 7)) + [1 => 1]);

        return $y * 12 + ($m - 1);
    }

    /** The calendar year and month number of month $m of a study that starts at $yyyyMm. */
    public static function calendar(string $yyyyMm, int $m): array
    {
        $total = self::monthIndex($yyyyMm) + $m;

        return ['year' => intdiv($total, 12), 'month' => $total % 12 + 1];
    }

    private static function yearly(int $startIndex, array $sales, array $collections, array $paid): array
    {
        $years = [];
        foreach ($sales as $m => $v) {
            $y = intdiv($startIndex + $m, 12);
            $years[$y] ??= ['year' => $y, 'sales' => 0.0, 'collections' => 0.0, 'agent_paid' => 0.0];
            $years[$y]['sales'] += $v;
            $years[$y]['collections'] += $collections[$m] ?? 0.0;
            $years[$y]['agent_paid'] += $paid[$m] ?? 0.0;
        }
        ksort($years);

        return array_values(array_map(fn ($r) => [
            'year' => $r['year'], 'sales' => round($r['sales'], 2), 'collections' => round($r['collections'], 2), 'agent_paid' => round($r['agent_paid'], 2),
        ], $years));
    }

    private static function lastNonZero(array $a): ?int
    {
        for ($i = count($a) - 1; $i >= 0; $i--) {
            if ($a[$i] > 0.005) {
                return $i;
            }
        }

        return null;
    }
}
