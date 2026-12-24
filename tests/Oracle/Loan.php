<?php

namespace Tests\Oracle;

// ══════════════════════════════════════════════════════════════════
//  Loan — the separate loan calculator (uses nothing of the application).
//
//  The bank's rules, as the Loan Calculator page describes them:
//    interest   balance × yearly rate × real days ÷ 360
//    end        the period is paid in the month after it; its interest is on the balance it opened with
//    begin      the period is paid in its first month; its interest is taken in advance, on the balance after the payment
//    grace      no principal is repaid; the interest is paid (no cap) or added to the balance (cap), then the rest is shared
//    step       the installment grows or shrinks by a % every step interval
//    variable   the same principal every period, plus the interest
//    new rate   the installments are set again on the balance left
//
//  The installment is found by trying: too small leaves a debt at the end, too big pays more than is owed.
//  (The application solves it with a present value formula.)
//
//  Months are counted from the first month of the study.
// ══════════════════════════════════════════════════════════════════
final class Loan
{
    public Months $principal;

    public Months $interestPaid;

    public Months $interestEarned;

    /** Interest added to the balance during the grace period. */
    public float $capitalised = 0.0;

    /**
     * @param  array{type?: string, timing?: string, every?: int, grace?: int, step?: float, step_every?: int, rates?: array<int, float>}  $terms
     *         every / step_every in months; step 0.10 = 10%; rates: month => the yearly rate from that month on
     */
    public function __construct(float $amount, float $yearly, int $term, string $studyStart, int $drawn = 0, array $terms = [])
    {
        $type = $terms['type'] ?? 'normal';
        $begin = ($terms['timing'] ?? 'end') === 'begin' && $type !== 'variable';
        $every = $terms['every'] ?? 1;
        $periods = (int) ceil($term / $every);
        $grace = str_contains($type, 'grace') ? intdiv($terms['grace'] ?? 0, $every) : 0;
        $adds = str_contains($type, 'grace') && ! str_contains($type, 'no_cap');
        $step = str_starts_with($type, 'step_up') ? ($terms['step'] ?? 0) : (str_starts_with($type, 'step_down') ? -($terms['step'] ?? 0) : 0);
        $stepPeriods = max(1, (int) round(($terms['step_every'] ?? 12) / $every));

        $this->principal = Months::make();
        $this->interestPaid = Months::make();
        $this->interestEarned = Months::make();

        $rateOf = function (int $p) use ($yearly, $terms, $drawn, $every): float {
            $rate = $yearly;
            foreach ($terms['rates'] ?? [] as $from => $new) {
                $rate = $drawn + $p * $every >= $from ? $new : $rate;
            }

            return $rate;
        };
        $daysOf = fn (int $month): int => (int) (new \DateTimeImmutable("$studyStart-01"))->modify("+$month months")->format('t');
        $days = fn (int $p): int => array_sum(array_map(fn ($k) => $daysOf($drawn + $p * $every + $k), range(0, $every - 1)));

        $size = fn (float $first, int $p): float => round($first * (1 + $step) ** intdiv($p - $grace, $stepPeriods), 2);

        // what is still owed after all the periods, for a first installment that is guessed
        $leftWith = function (float $first, float $balance, int $from, float $rate) use ($periods, $days, $begin, $step, $grace, $stepPeriods): float {
            for ($p = $from; $p < $periods; $p++) {
                $pay = $first * (1 + $step) ** intdiv($p - $grace, $stepPeriods);
                $i = $rate * $days($p) / 360;
                $balance = $begin ? ($balance - $pay) * (1 + $i) : $balance * (1 + $i) - $pay;
            }

            return $balance;
        };
        $find = function (float $balance, int $from, float $rate) use ($leftWith): float {
            [$low, $high] = [0.0, $balance * 4];
            for ($k = 0; $k < 200; $k++) {
                $mid = ($low + $high) / 2;
                $leftWith($mid, $balance, $from, $rate) > 0 ? $low = $mid : $high = $mid;
            }

            return ($low + $high) / 2;
        };

        $balance = $amount;
        $setAt = null;      // the rate the installments were set with
        $first = 0.0;
        for ($p = 0; $p < $periods; $p++) {
            $rate = $rateOf($p);
            $i = $rate * $days($p) / 360;
            $opens = $drawn + $p * $every;
            $payMonth = $begin ? $opens : $opens + $every;
            $last = $p === $periods - 1;

            if ($p < $grace) {
                $interest = round($balance * $i, 2);
                $this->earn($interest, $balance, $rate, $opens, $every, $begin, $daysOf);
                if ($adds) {
                    $balance = round($balance + $interest, 2);
                    $this->capitalised += $interest;
                } else {
                    $this->interestPaid->at($payMonth, $interest);
                }

                continue;
            }
            if ($type === 'variable') {
                $repaid = $last ? $balance : round($amount / $periods, 2);
                $interest = round($balance * $i, 2);
            } else {
                if ($setAt !== $rate) {
                    $first = $find($balance, $p, $rate);
                    $setAt = $rate;
                }
                $pay = $size($first, $p);
                if ($begin) {
                    $interest = $last ? 0.0 : round(($balance - $pay) * $i, 2);
                } else {
                    $interest = round($balance * $i, 2);
                }
                $repaid = $last ? $balance : round($pay - $interest, 2);
            }
            if (! ($begin && $last)) {
                $this->earn($interest, $balance, $rate, $opens, $every, $begin, $daysOf);
            }
            $this->interestPaid->at($payMonth, $interest);
            $this->principal->at($payMonth, $repaid);
            $balance = round($balance - $repaid, 2);
        }
    }

    /** The interest of a period, in the months it is shown as earned; the last month takes the rounding. */
    private function earn(float $interest, float $balance, float $rate, int $opens, int $every, bool $begin, callable $daysOf): void
    {
        $left = $interest;
        for ($k = 0; $k < $every; $k++) {
            $part = match (true) {
                $k === $every - 1 => round($left, 2),
                $begin => round($interest / $every, 2),
                default => round($balance * $rate * $daysOf($opens + $k) / 360, 2),
            };
            $this->interestEarned->at($opens + $k + ($begin ? 0 : 1), $part);
            $left -= $part;
        }
    }
}
