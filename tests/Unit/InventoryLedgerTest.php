<?php

namespace Tests\Unit;

use App\Services\InventoryLedger;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  InventoryLedgerTest — inventory (التكوين السلعي), cost of sales and investment property.
//
//    The phase spends 100 in each of months 0, 1 and 2 (300 in all). 80% of the area is for sale, 20% for rent.
//    Half of the units for sale are delivered in month 3, all in month 4. The rented units open in month 4.
//
//    cost so far          100  200  300  300  300  300
//    sold part (80%)       80  160  240  240  240  240
//    delivered share        0    0    0  .5   1    1
//    cost of sales so far   0    0    0  120  240  240   → in the month: 0 0 0 120 120 0
//    inventory, sold part  80  160  240  120    0    0
//    rented part (20%)     20   40   60   60   60   60   → inventory until month 4, then investment property
// ══════════════════════════════════════════════════════════════════
class InventoryLedgerTest extends TestCase
{
    private function input(array $over = []): array
    {
        return array_merge([
            'months' => 6,
            'cost_in' => [100, 100, 100, 0, 0, 0],
            'sold_share' => 0.8,
            'delivered_share' => [0, 0, 0, 0.5, 1, 1],
            'rent_transfer_month' => 4,
        ], $over);
    }

    public function test_cost_builds_up_in_inventory_and_leaves_as_cost_of_sales_at_delivery(): void
    {
        $r = InventoryLedger::compute($this->input());

        $this->assertSame([80.0, 160.0, 240.0, 120.0, 0.0, 0.0], $r['inventory_sold']);
        $this->assertSame([0.0, 0.0, 0.0, 120.0, 120.0, 0.0], $r['cost_of_sales']);
        $this->assertEqualsWithDelta(240, $r['totals']['cost_of_sales'], 0.001);
        $this->assertSame([100.0, 200.0, 300.0, 300.0, 300.0, 300.0], $r['cost_so_far']);
    }

    public function test_rented_units_stay_in_inventory_until_the_rent_starts(): void
    {
        $r = InventoryLedger::compute($this->input());

        $this->assertSame([20.0, 40.0, 60.0, 60.0, 0.0, 0.0], $r['inventory_rent']);
        $this->assertSame([0.0, 0.0, 0.0, 0.0, 60.0, 60.0], $r['investment_property']);
        $this->assertEqualsWithDelta(60, $r['totals']['investment_property_end'], 0.001);
        $this->assertEqualsWithDelta(0, $r['totals']['inventory_end'], 0.001);
    }

    public function test_every_month_the_cost_so_far_is_all_accounted_for(): void
    {
        $r = InventoryLedger::compute($this->input(['interest_in' => [10, 0, 5, 0, 0, 0]]));

        $cos = 0.0;
        for ($m = 0; $m < 6; $m++) {
            $cos += $r['cost_of_sales'][$m];
            $this->assertEqualsWithDelta($r['cost_so_far'][$m], $r['inventory'][$m] + $r['investment_property'][$m] + $cos, 0.02, "month $m");
        }
        $this->assertEqualsWithDelta(315, $r['totals']['cost'], 0.001);
    }

    public function test_capitalised_interest_is_part_of_the_cost_that_leaves_with_the_units(): void
    {
        $r = InventoryLedger::compute($this->input(['interest_in' => [20, 0, 0, 0, 0, 0], 'sold_share' => 1.0, 'rent_transfer_month' => null]));

        // 300 + 20 of interest, all for sale, all delivered by month 4
        $this->assertEqualsWithDelta(320, $r['totals']['cost'], 0.001);
        $this->assertEqualsWithDelta(320, $r['totals']['cost_of_sales'], 0.001);
        $this->assertEqualsWithDelta(20, $r['capitalised_interest_so_far'][5], 0.001);
        $this->assertEqualsWithDelta(0, $r['totals']['inventory_end'], 0.001);
    }

    public function test_units_not_sold_stay_in_inventory(): void
    {
        // only 90% of the units for sale are ever delivered
        $r = InventoryLedger::compute($this->input(['sold_share' => 1.0, 'delivered_share' => [0, 0, 0, 0.45, 0.9, 0.9], 'rent_transfer_month' => null]));

        $this->assertEqualsWithDelta(270, $r['totals']['cost_of_sales'], 0.001);
        $this->assertEqualsWithDelta(30, $r['totals']['inventory_end'], 0.001);
    }

    public function test_a_cost_after_a_delivery_is_released_with_the_delivered_share(): void
    {
        // everything delivered in month 1, but 100 more is spent in month 2
        $r = InventoryLedger::compute($this->input(['sold_share' => 1.0, 'delivered_share' => [0, 1, 1, 1, 1, 1], 'rent_transfer_month' => null]));

        $this->assertEqualsWithDelta(200, $r['cost_of_sales'][1], 0.001);
        $this->assertEqualsWithDelta(100, $r['cost_of_sales'][2], 0.001);
        $this->assertEqualsWithDelta(0, $r['inventory'][2], 0.001);
    }

    public function test_without_a_rent_start_the_rented_part_stays_in_inventory(): void
    {
        $r = InventoryLedger::compute($this->input(['rent_transfer_month' => null]));

        $this->assertEqualsWithDelta(0, $r['totals']['investment_property_end'], 0.001);
        $this->assertEqualsWithDelta(60, $r['totals']['inventory_end'], 0.001);
    }

    public function test_the_sold_share_comes_from_the_areas(): void
    {
        $this->assertEqualsWithDelta(0.8, InventoryLedger::soldShare(8000, 2000), 1e-9);
        $this->assertEqualsWithDelta(1.0, InventoryLedger::soldShare(0, 0), 1e-9);
        $this->assertEqualsWithDelta(0.0, InventoryLedger::soldShare(0, 500), 1e-9);
    }

    public function test_an_empty_phase_gives_zeros(): void
    {
        $r = InventoryLedger::compute(['months' => 3, 'cost_in' => [], 'sold_share' => 1, 'delivered_share' => []]);

        $this->assertSame([0.0, 0.0, 0.0], $r['inventory']);
        $this->assertEqualsWithDelta(0, $r['totals']['cost_of_sales'], 0.001);
    }
}
