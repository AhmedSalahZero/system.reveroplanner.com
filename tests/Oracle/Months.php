<?php

namespace Tests\Oracle;

// ══════════════════════════════════════════════════════════════════
//  Months — the separate calculator of the golden studies.
//
//  It must never use a class of the application: an expected number that comes
//  from the code under test proves nothing. OracleIsIndependentTest guards that.
//
//  A list of months (0 = the first month of the study), money in is +, money out is −.
//  Each golden test puts its own events on it by hand, then asks for the results.
// ══════════════════════════════════════════════════════════════════
final class Months
{
    /** @var array<int, float> */
    private array $values = [];

    public static function make(): self
    {
        return new self();
    }

    /** One amount in one month. */
    public function at(int $month, float $amount): self
    {
        $this->values[$month] = ($this->values[$month] ?? 0.0) + $amount;

        return $this;
    }

    /** The same amount in every month from $from to $to, both included. */
    public function each(int $from, int $to, float $amount): self
    {
        for ($m = $from; $m <= $to; $m++) {
            $this->at($m, $amount);
        }

        return $this;
    }

    public function plus(self $other): self
    {
        $sum = clone $this;
        foreach ($other->values as $m => $v) {
            $sum->at($m, $v);
        }

        return $sum;
    }

    /** @return list<float> months 0 to $count − 1 */
    public function take(int $count): array
    {
        $out = [];
        for ($m = 0; $m < $count; $m++) {
            $out[] = $this->values[$m] ?? 0.0;
        }

        return $out;
    }

    public function total(): float
    {
        return array_sum($this->values);
    }

    public function last(): int
    {
        return $this->values === [] ? 0 : max(array_keys($this->values));
    }

    /** The running total at the end of a month. */
    public function balance(int $month): float
    {
        return array_sum($this->take($month + 1));
    }

    /** The deepest hole of the running total: what the owners must bring when there is no loan. */
    public function peakNeed(): float
    {
        return max(0.0, -min(array_map(fn ($m) => $this->balance($m), range(0, $this->last()))));
    }

    /** The first month the running total is at its lowest. */
    public function peakMonth(): int
    {
        $balances = array_map(fn ($m) => round($this->balance($m), 6), range(0, $this->last()));

        return (int) array_search(min($balances), $balances, true);
    }

    /** What the owners pay in when there is no loan: each month, only what the bank is short of. */
    public function paidInByOwners(): self
    {
        $paid = self::make();
        $bank = 0.0;
        for ($m = 0; $m <= $this->last(); $m++) {
            $bank += $this->values[$m] ?? 0.0;
            if ($bank < 0) {
                $paid->at($m, -$bank);
                $bank = 0.0;
            }
        }

        return $paid;
    }

    /** The owners' own flows: what they pay in as it is needed, and all that is left in the last month. */
    public function ownersFlows(int $lastMonth): self
    {
        $flows = self::make();
        $paid = $this->paidInByOwners();
        foreach ($paid->values as $m => $v) {
            $flows->at($m, -$v);
        }

        return $flows->at($lastMonth, $this->total() + $paid->total());
    }

    /** Worth today at a yearly rate (0.20 = 20%). Month 0 is today. */
    public function npv(float $yearly): float
    {
        $sum = 0.0;
        foreach ($this->values as $m => $v) {
            $sum += $v * (1 + $yearly) ** (-$m / 12);
        }

        return $sum;
    }

    /**
     * The yearly rate that makes the npv zero, looked for between two rates the test gives.
     * The test must know the npv changes sign once between them.
     */
    public function irr(float $low = 0.0, float $high = 20.0): float
    {
        $atLow = $this->npv($low);
        if ($atLow * $this->npv($high) > 0) {
            throw new \LogicException('no change of sign between the two rates');
        }
        for ($i = 0; $i < 200; $i++) {
            $mid = ($low + $high) / 2;
            if ($atLow * $this->npv($mid) > 0) {
                $low = $mid;
            } else {
                $high = $mid;
            }
        }

        return $low;
    }
}
