<?php

namespace Tests\Feature\Invariants;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ChecksStudyRules;
use Tests\Support\MakesRandomStudy;
use Tests\Support\ReadsStatements;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  Rules that hold in EVERY study, checked on random ones. Both sides are added up here;
//  the "check gap" the pages show is never trusted.
//
//    balance sheet   what the project has = what it owes + the owners' part, every month
//    cash            closing = opening + the month; the last balance = everything in − everything out
//    contracts       the sales are units × area × price with the price rises; the customers pay all of it
//    costs           land, permits, building, design and general expenses are the amounts typed, and all are paid
//    loans           what is repaid = what was lent + the interest added to it
//    profit          the same in both statements, after the units not delivered and the cost still held
//    value           at a 0% cost of equity the value today is the plain sum of the owners' cash
//
//  A new seed is one more line in seeds(). The same seed always gives the same study.
// ══════════════════════════════════════════════════════════════════
class RandomStudiesTest extends TestCase
{
    use ChecksStudyRules, MakesRandomStudy, ReadsStatements, RefreshDatabase;

    public static function seeds(): iterable
    {
        foreach (range(1, 24) as $seed) {
            yield "seed $seed" => [$seed];
        }
    }

    #[DataProvider('seeds')]
    public function test_the_rules_hold(int $seed): void
    {
        $s = $this->randomStudy($seed);
        $id = $s['id'];
        $says = $s['says'];
        $cf = $this->cashFlow($id);
        $rs = $this->results($id);
        $cash = fn (string $key) => array_sum($this->row($cf, $key));
        $earned = fn (string $key) => array_sum($this->row($rs, $key));
        $near = fn (float $a, float $b, string $what, float $delta = 1.0) => $this->assertEqualsWithDelta($a, $b, $delta, "$says: $what");

        // ── contracts and costs: what was typed ──
        $near($s['sales'], $earned('unit_sales'), 'the contracts');
        $near($s['sales'], $cash('collections'), 'the customers pay the whole contract');
        $near($s['rent'], $earned('rent'), 'the rent');
        foreach (['land' => 'land', 'setup' => 'setup', 'construction' => 'construction', 'soft' => 'soft_cost', 'general' => 'expenses'] as $typed => $row) {
            $near(-$s[$typed], $earned($row), "the cost of $row");
            $near(-$s[$typed], $cash($row), "the cost of $row is paid");
        }

        // ── cash, loans, balance sheet and the two profits ──
        $this->assertStudyHolds($id, $says);
        $near(0, array_sum(array_slice($this->row($cf, 'debt'), -1)), 'the loans are repaid at the end');

        // ── the value of the owners' cash ──
        $v = $this->valuation($id);
        $fcfe = $this->row($v, 'fcfe');
        $rate = (float) $v['inputs']['cost_of_equity'] / 100;
        $npv = 0.0;
        foreach ($fcfe as $m => $x) {
            $npv += $x / (1 + $rate) ** ($m / 12);
        }
        $near($npv, $v['kpis']['npv'], 'the value today');
        $this->saveValuation($id, 0, 9);
        $v = $this->valuation($id);
        $near(array_sum($this->row($v, 'fcfe')), $v['kpis']['npv'], 'the value at a 0% cost of equity');
    }
}
