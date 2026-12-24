<?php

namespace Tests\Unit;

use App\Support\PermitCheck;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  PermitCheckTest — the Land Use permit against the building area, use by use (no database).
//  Worked example: a phase of 60,000 m². Residential has 50% of the land, may build on 35% of it,
//  up to 5 floors -> 60,000 x 50% x 35% x 5 = 52,500 m² of building area.
// ══════════════════════════════════════════════════════════════════
class PermitCheckTest extends TestCase
{
    private function residential(array $over = []): array
    {
        return $over + ['category' => 'residential', 'land_share_percent' => 50, 'construction_percent' => 35, 'max_floors' => 5, 'count_basements' => false, 'count_roofs' => false];
    }

    public function test_the_permit_is_land_x_share_x_construction_x_floors(): void
    {
        $this->assertEqualsWithDelta(52500, PermitCheck::permitBua(60000, $this->residential()), 0.01);
    }

    public function test_a_permit_that_is_not_fully_entered_gives_nothing(): void
    {
        $this->assertNull(PermitCheck::permitBua(60000, $this->residential(['max_floors' => null])));
        $this->assertNull(PermitCheck::permitBua(60000, $this->residential(['construction_percent' => null])));
        $this->assertNull(PermitCheck::permitBua(60000, $this->residential(['land_share_percent' => 0])));
        $this->assertNull(PermitCheck::permitBua(null, $this->residential()));
        $this->assertNull(PermitCheck::permitBua(0, $this->residential()));
    }

    public function test_used_is_the_sum_of_the_slices_of_that_use(): void
    {
        $slices = [
            ['category' => 'residential', 'bua' => 30000, 'floor_name' => 'Repeating Floor'],
            ['category' => 'residential', 'bua' => 10000, 'floor_name' => 'Ground Floor'],
            ['category' => 'commercial', 'bua' => 99999, 'floor_name' => 'Ground Floor'],
        ];
        $r = PermitCheck::evaluate(60000, [$this->residential()], $slices);
        $this->assertEqualsWithDelta(40000, $r['residential']['used'], 0.01);
        $this->assertEqualsWithDelta(12500, $r['residential']['left'], 0.01);
        $this->assertFalse($r['residential']['over']);
        // a use with properties but no Land Use row is shown with its used area, no permit, never over
        $this->assertNull($r['commercial']['permit']);
        $this->assertNull($r['commercial']['left']);
        $this->assertFalse($r['commercial']['over']);
        $this->assertEqualsWithDelta(99999, $r['commercial']['used'], 0.01);
    }

    public function test_over_the_permit_is_over(): void
    {
        $r = PermitCheck::evaluate(60000, [$this->residential()], [['category' => 'residential', 'bua' => 52600, 'floor_name' => null]]);
        $this->assertTrue($r['residential']['over']);
        $this->assertEqualsWithDelta(-100, $r['residential']['left'], 0.01);
    }

    public function test_exactly_the_permit_is_not_over(): void
    {
        $r = PermitCheck::evaluate(60000, [$this->residential()], [['category' => 'residential', 'bua' => 52500, 'floor_name' => null]]);
        $this->assertFalse($r['residential']['over']);
    }

    public function test_basements_and_roofs_are_left_out_unless_the_permit_counts_them(): void
    {
        $slices = [
            ['category' => 'residential', 'bua' => 50000, 'floor_name' => 'Repeating Floor'],
            ['category' => 'residential', 'bua' => 4000, 'floor_name' => 'Basement'],
            ['category' => 'residential', 'bua' => 1000, 'floor_name' => 'Roof Floor'],
        ];
        $r = PermitCheck::evaluate(60000, [$this->residential()], $slices);
        $this->assertEqualsWithDelta(50000, $r['residential']['used'], 0.01);

        $r = PermitCheck::evaluate(60000, [$this->residential(['count_basements' => true])], $slices);
        $this->assertEqualsWithDelta(54000, $r['residential']['used'], 0.01);
        $this->assertTrue($r['residential']['over']);

        $r = PermitCheck::evaluate(60000, [$this->residential(['count_basements' => true, 'count_roofs' => true])], $slices);
        $this->assertEqualsWithDelta(55000, $r['residential']['used'], 0.01);
    }

    public function test_a_use_without_a_permit_is_never_over(): void
    {
        $r = PermitCheck::evaluate(60000, [$this->residential(['max_floors' => null])], [['category' => 'residential', 'bua' => 9999999, 'floor_name' => null]]);
        $this->assertNull($r['residential']['permit']);
        $this->assertNull($r['residential']['left']);
        $this->assertFalse($r['residential']['over']);
    }

    public function test_the_service_line_is_not_checked(): void
    {
        $r = PermitCheck::evaluate(60000, [['category' => 'service', 'land_share_percent' => 10]], []);
        $this->assertSame([], $r);
    }

    public function test_the_floor_kind_is_told_by_its_name(): void
    {
        $this->assertTrue(PermitCheck::isBasement('Basement 2'));
        $this->assertTrue(PermitCheck::isBasement('basement'));
        $this->assertFalse(PermitCheck::isBasement('Ground Floor'));
        $this->assertTrue(PermitCheck::isRoof('Roof Floor'));
        $this->assertFalse(PermitCheck::isRoof(null));
    }
}
