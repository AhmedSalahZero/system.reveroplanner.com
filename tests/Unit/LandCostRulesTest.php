<?php

namespace Tests\Unit;

use App\Services\LandCostService;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  LandCostRulesTest — the two pure rules of Land Cost (no database):
//    1. a phase can never give away more than 100% of its sales;
//    2. a unit type is recognised by the same signature a Price Card uses.
// ══════════════════════════════════════════════════════════════════
class LandCostRulesTest extends TestCase
{
    public function test_no_rows_is_fine(): void
    {
        $this->assertNull(LandCostService::salesShareProblem([]));
    }

    public function test_one_phase_with_a_share_is_fine(): void
    {
        $this->assertNull(LandCostService::salesShareProblem([['phase_id' => 1, 'percent' => 30]]));
    }

    public function test_the_all_phases_rows_alone_may_reach_exactly_100(): void
    {
        $this->assertNull(LandCostService::salesShareProblem([['phase_id' => null, 'percent' => 60], ['phase_id' => null, 'percent' => 40]]));
    }

    public function test_the_all_phases_rows_cannot_pass_100(): void
    {
        $this->assertSame('land_cost_shares_over_all', LandCostService::salesShareProblem([['phase_id' => null, 'percent' => 60], ['phase_id' => null, 'percent' => 40.01]]));
    }

    public function test_a_phase_plus_the_all_phases_share_may_reach_exactly_100(): void
    {
        // 10% of all sales + 90% of phase 2's own = 100% for phase 2; phase 1 only gives 10%.
        $rows = [['phase_id' => null, 'percent' => 10], ['phase_id' => 2, 'percent' => 90]];
        $this->assertNull(LandCostService::salesShareProblem($rows));
    }

    public function test_a_phase_plus_the_all_phases_share_cannot_pass_100(): void
    {
        $rows = [['phase_id' => null, 'percent' => 60], ['phase_id' => 2, 'percent' => 50]];
        $this->assertSame('land_cost_shares_over_phase', LandCostService::salesShareProblem($rows));
    }

    public function test_two_rows_of_the_same_phase_are_added_together(): void
    {
        $rows = [['phase_id' => 3, 'percent' => 70], ['phase_id' => 3, 'percent' => 40]];
        $this->assertSame('land_cost_shares_over_phase', LandCostService::salesShareProblem($rows));
    }

    public function test_other_phases_do_not_count_against_each_other(): void
    {
        $rows = [['phase_id' => 1, 'percent' => 90], ['phase_id' => 2, 'percent' => 90]];
        $this->assertNull(LandCostService::salesShareProblem($rows));
    }

    public function test_percentages_typed_as_text_are_counted(): void
    {
        $this->assertSame('land_cost_shares_over_all', LandCostService::salesShareProblem([['phase_id' => '', 'percent' => '101']]));
    }

    public function test_the_signature_is_the_same_as_a_price_card_key(): void
    {
        // Price Card key: unit name | floor type (or null) | type | area (float, no trailing zeros)
        $this->assertSame('Flat 120|null|residential|120', LandCostService::signatureKey('Flat 120', null, 'residential', 120.00));
        $this->assertSame('Villa|4|residential|175.5', LandCostService::signatureKey('Villa', 4, 'residential', '175.50'));
    }
}
