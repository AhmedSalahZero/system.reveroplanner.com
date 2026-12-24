<?php

// ══════════════════════════════════════════════════════════════════
//  RentPlanEngine
//
//  Turns "which units are rented, at what rent, from when, how fast" into
//  month-by-month figures. It knows nothing about the database: plain arrays
//  in, plain arrays out, so every number can be checked by hand.
//
//  Months are NUMBERS counted from the study start (0 = first month). Rent is
//  counted for `rent_months` from the month it starts, whatever else happens in
//  the study. (Without `rent_months`, the study length is the end.)
//
//  How it works
//    • The units are leased gradually: the share of each month comes from the same
//      spread curves as the Sales Plan (S-curve, even, front, back).
//    • A unit leased in month L pays the typed monthly rent; the rent rises by the
//      yearly increase % on every anniversary of its lease.
//    • The lease lasts "lease term" months and is then renewed on the same terms.
//    • Rent is paid IN ADVANCE: monthly = each month's rent in that month;
//      quarterly = three months' rent at the start of every quarter of the lease.
//    • The insurance (security deposit) is N months of the rent at the start of
//      each lease term. It comes in when the term starts and goes back when the term
//      ends (a renewed lease takes a new deposit), so it is cash, never income.
//
//    rent_due[m]        the rent earned in month m (what the tenants owe for that month)
//    rent_cash[m]       the rent actually received in month m (differs when paid quarterly)
//    deposit_in[m]      insurance received       deposit_out[m]  insurance paid back
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

class RentPlanEngine
{
    /** the latest start after the construction (600 months) with the longest rent (600 months); a start counted from the end of a long construction can pass it */
    public const MAX_MONTHS = 1200;

    /**
     * @param  array{
     *   start_month: string, duration_months: int, rent_months?: int, rent_start: int, period: int, spread: string,
     *   lease_months: int, increase_percent: float, collection: string, insurance_months: float,
     *   lines: array<int, array{label?: string, units: float, rent: float}>
     * }  $in   each line: how many units and the MONTHLY rent of ONE unit at the start of its lease
     */
    public static function compute(array $in): array
    {
        $start = max(0, (int) $in['rent_start']);
        $own = isset($in['rent_months']);      // the rent has its own end
        $horizon = max(1, min($own ? $start + (int) $in['rent_months'] : (int) $in['duration_months'], self::MAX_MONTHS));
        $period = max(1, min((int) $in['period'], 240));
        $term = max(1, (int) $in['lease_months']);
        $grow = 1 + max(0.0, (float) $in['increase_percent']) / 100;
        $quarterly = ($in['collection'] ?? 'monthly') === 'quarterly';
        $insurance = max(0.0, (float) ($in['insurance_months'] ?? 0));
        $weights = SalesPlanEngine::weights((string) $in['spread'], $period);

        $due = array_fill(0, $horizon, 0.0);
        $cash = $due;
        $depIn = $due;
        $depOut = $due;
        $units = 0.0;
        $todayMonthly = 0.0;

        foreach ($in['lines'] ?? [] as $line) {
            $u = max(0.0, (float) $line['units']);
            $rent = max(0.0, (float) $line['rent']);
            $units += $u;
            $todayMonthly += $u * $rent;
            if ($u * $rent <= 0) {
                continue;
            }

            for ($i = 0; $i < $period; $i++) {
                $leased = $start + $i;                       // the month this share of the units is leased
                if ($leased >= $horizon) {
                    break;
                }
                $first = $u * $weights[$i] * $rent;          // the monthly rent of this share on its first day
                if ($first <= 0) {
                    continue;
                }
                $rentAt = fn (int $m): float => $first * $grow ** intdiv($m - $leased, 12);

                for ($m = $leased; $m < $horizon; $m++) {
                    $due[$m] += $rentAt($m);
                }
                if ($quarterly) {
                    for ($m = $leased; $m < $horizon; $m += 3) {
                        // nothing is paid for months after the rent has ended
                        for ($k = 0; $k < 3 && (! $own || $m + $k < $horizon); $k++) {
                            $cash[$m] += $rentAt($m + $k);
                        }
                    }
                } else {
                    for ($m = $leased; $m < $horizon; $m++) {
                        $cash[$m] += $rentAt($m);
                    }
                }
                if ($insurance > 0) {
                    for ($t = $leased; $t < $horizon; $t += $term) {
                        $deposit = $insurance * $rentAt($t);
                        $depIn[$t] += $deposit;
                        if ($t + $term < $horizon) {
                            $depOut[$t + $term] += $deposit;
                        }
                    }
                }
            }
        }

        $startIndex = SalesPlanEngine::monthIndex($in['start_month']);
        $first = null;
        foreach ($due as $m => $v) {
            if ($v > 0.005) {
                $first = $m;
                break;
            }
        }

        return [
            'months'      => $horizon,
            'rent_due'    => array_map(fn ($v) => round($v, 2), $due),
            'rent_cash'   => array_map(fn ($v) => round($v, 2), $cash),
            'deposit_in'  => array_map(fn ($v) => round($v, 2), $depIn),
            'deposit_out' => array_map(fn ($v) => round($v, 2), $depOut),
            'yearly'      => self::yearly($startIndex, $due, $cash, $depIn, $depOut),
            'totals'      => [
                'units'             => round($units, 2),
                'monthly_today'     => round($todayMonthly, 2),
                'yearly_today'      => round($todayMonthly * 12, 2),
                'rent_due'          => round(array_sum($due), 2),
                'rent_cash'         => round(array_sum($cash), 2),
                'deposit_in'        => round(array_sum($depIn), 2),
                'deposit_out'       => round(array_sum($depOut), 2),
                'deposit_held'      => round(array_sum($depIn) - array_sum($depOut), 2),
                'last_month_rent'   => round($due[$horizon - 1], 2),
            ],
            'first_rent_month'  => $first,
            'fully_leased_month' => $start + $period - 1,
            'rent_start'        => $start,
            'starts_after_study' => $start >= (int) $in['duration_months'],
        ];
    }

    private static function yearly(int $startIndex, array $due, array $cash, array $in, array $out): array
    {
        $years = [];
        foreach ($due as $m => $v) {
            $y = intdiv($startIndex + $m, 12);
            $years[$y] ??= ['year' => $y, 'sales' => 0.0, 'collections' => 0.0, 'deposit_in' => 0.0, 'deposit_out' => 0.0];
            $years[$y]['sales'] += $v;
            $years[$y]['collections'] += $cash[$m];
            $years[$y]['deposit_in'] += $in[$m];
            $years[$y]['deposit_out'] += $out[$m];
        }
        ksort($years);

        // "sales" / "collections" are the names the shared bar chart reads: here rent earned and rent received.
        return array_values(array_map(fn ($r) => [
            'year' => $r['year'], 'sales' => round($r['sales'], 2), 'collections' => round($r['collections'], 2),
            'deposit_in' => round($r['deposit_in'], 2), 'deposit_out' => round($r['deposit_out'], 2),
        ], $years));
    }
}
