<?php

namespace Tests\Oracle;

// ══════════════════════════════════════════════════════════════════
//  Funding — the separate calculator of who pays what (uses nothing of the application).
//
//    need       the deepest hole of the project's cash, before any loan
//    loan       a % of that need, fixed first
//    cushion    a % of that need, kept in the bank, paid in by the owners
//    owners     pay each shortfall first; the bank pays the rest once their money is used up.
//               Their amount is the smallest that never leaves the bank account under the cushion.
//               The bank may start later than that ($bankFrom); the owners pay everything until then.
//    each draw is repaid as its own loan, from the month after it.
// ══════════════════════════════════════════════════════════════════
final class Funding
{
    public float $loan;

    public float $cushion;

    public float $equity;

    /** @var array{paid_in: list<float>, draw: list<float>, principal: list<float>, interest: list<float>, bank: list<float>, debt: list<float>, short: float} */
    public array $months;

    /** @param list<float> $cash  the project's cash before any funding */
    public function __construct(array $cash, float $loanShare, float $yearly, int $term, string $start, float $cushionShare = 0.0, private int $bankFrom = 0, array $loanTerms = [])
    {
        [$run, $need] = [0.0, 0.0];
        foreach ($cash as $v) {
            $run += $v;
            $need = max($need, -$run);
        }
        $this->loan = round($need * $loanShare, 2);
        $this->cushion = $need * $cushionShare;

        $drawnIn = [];
        $loanFrom = function (int $m) use (&$drawnIn, $yearly, $term, $start, $cash, $loanTerms): array {
            return $drawnIn[$m] ??= (function () use ($m, $yearly, $term, $start, $cash, $loanTerms) {
                $loan = new Loan(1e9, $yearly, $term, $start, $m, $loanTerms);

                return [$loan->principal->take(count($cash)), $loan->interestPaid->take(count($cash))];
            })();
        };

        [$low, $high] = [0.0, $need * 3];
        for ($k = 0; $k < 60; $k++) {
            $mid = ($low + $high) / 2;
            $this->run($cash, $mid, $loanFrom)['short'] > 0.005 ? $low = $mid : $high = $mid;
        }
        $this->equity = $high;
        $this->months = $this->run($cash, $high, $loanFrom);
    }

    private function run(array $cash, float $equity, callable $loanFrom): array
    {
        $n = count($cash);
        $zero = array_fill(0, $n, 0.0);
        $out = ['paid_in' => $zero, 'draw' => $zero, 'principal' => $zero, 'interest' => $zero, 'bank' => $zero, 'debt' => $zero, 'short' => 0.0];
        $owners = $equity + $this->cushion;
        $bank = $this->loan;
        $account = $debt = 0.0;

        foreach ($cash as $m => $v) {
            $account += $v - $out['principal'][$m] - $out['interest'][$m];
            $debt -= $out['principal'][$m];
            $short = max(0.0, $this->cushion - $account);

            $pay = min($short, $owners);
            $out['paid_in'][$m] = $pay;
            $owners -= $pay;
            $short -= $pay;

            $draw = $m < $this->bankFrom ? 0.0 : min($short, $bank);
            if ($draw > 0) {
                [$principal, $interest] = $loanFrom($m);
                for ($t = $m; $t < $n; $t++) {
                    $out['principal'][$t] += $principal[$t] * $draw / 1e9;
                    $out['interest'][$t] += $interest[$t] * $draw / 1e9;
                }
                $out['draw'][$m] = $draw;
                $bank -= $draw;
                $short -= $draw;
                $debt += $draw;
            }
            $account += $pay + $draw;
            $out['bank'][$m] = $account;
            $out['debt'][$m] = $debt;
            $out['short'] = max($out['short'], $short);
        }

        return $out;
    }
}
