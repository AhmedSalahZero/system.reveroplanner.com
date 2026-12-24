<?php

namespace Tests\Unit;

use App\Support\PropertyMeasures;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  PropertyMeasuresTest — built-up and saleable area per activity (no database).
//  Worked example (Lotus Towers): plot 4,000 m² x 35% = 1,400 m² footprint, 4 identical buildings.
//   One floor card repeated 6 times at 100% -> BUA = 1,400 x 6 x 4 = 33,600 m².
//   Units are counted PER FLOOR: 4 flats of 140 m² + 3 flats of 200 m² = 1,160 m² a floor
//   -> saleable = 1,160 x 6 floors x 4 buildings = 27,840 m².
// ══════════════════════════════════════════════════════════════════
class PropertyMeasuresTest extends TestCase
{
    private function tower(int $floors = 6, int $copies = 4): object
    {
        $units = collect([
            (object) ['count' => 4, 'saleable_area_sqm' => 140],
            (object) ['count' => 3, 'saleable_area_sqm' => 200],
        ]);
        $floor = (object) ['project_type' => 'residential', 'construction_percent' => 100, 'count' => $floors, 'units' => $units];

        return (object) [
            'plot_area_sqm' => 4000, 'permitted_construction_percent' => 35, 'count' => $copies,
            'selling_structure' => 'per_floor', 'wholeUnit' => null, 'floors' => collect([$floor]),
        ];
    }

    public function test_saleable_area_counts_every_repeat_of_a_floor_and_every_building(): void
    {
        $by = PropertyMeasures::byCategory(collect([$this->tower()]));
        $this->assertEqualsWithDelta(33600, $by['residential']['bua'], 0.01);
        $this->assertEqualsWithDelta(27840, $by['residential']['sellable'], 0.01);
    }

    public function test_one_floor_one_building_is_unchanged(): void
    {
        $by = PropertyMeasures::byCategory(collect([$this->tower(1, 1)]));
        $this->assertEqualsWithDelta(1400, $by['residential']['bua'], 0.01);
        $this->assertEqualsWithDelta(1160, $by['residential']['sellable'], 0.01);
    }

    public function test_a_villa_sold_as_one_unit_counts_once_per_building(): void
    {
        $villa = (object) [
            'plot_area_sqm' => 600, 'permitted_construction_percent' => 35, 'count' => 16,
            'selling_structure' => 'whole_building', 'wholeUnit' => (object) ['project_type' => 'residential', 'saleable_area_sqm' => 330],
            'floors' => collect([(object) ['project_type' => 'residential', 'construction_percent' => 100, 'count' => 2, 'units' => collect()]]),
        ];
        $by = PropertyMeasures::byCategory(collect([$villa]));
        $this->assertEqualsWithDelta(330 * 16, $by['residential']['sellable'], 0.01);
        $this->assertEqualsWithDelta(210 * 2 * 16, $by['residential']['bua'], 0.01);
    }

    // ── uses: every unit has its own, a floor may offer several ──

    private function mixedTower(): object
    {
        // footprint 1,000 m²; one floor row of 2 floors -> 2,000 m² BUA.
        // Shops 600 m² + flats 1,400 m² of saleable area (per floor x 2 floors, one building)
        $floor = (object) [
            'project_type' => 'residential', 'categories' => ['residential', 'commercial'],
            'construction_percent' => 100, 'count' => 2,
            'units' => collect([
                (object) ['project_type' => 'commercial', 'count' => 3, 'saleable_area_sqm' => 100],
                (object) ['project_type' => 'residential', 'count' => 7, 'saleable_area_sqm' => 100],
            ]),
        ];

        return (object) [
            'plot_area_sqm' => 2000, 'permitted_construction_percent' => 50, 'count' => 1,
            'selling_structure' => 'per_floor', 'wholeUnit' => null, 'floors' => collect([$floor]),
        ];
    }

    public function test_a_unit_counts_for_its_own_use_not_its_floors(): void
    {
        $by = PropertyMeasures::byCategory(collect([$this->mixedTower()]));
        $this->assertEqualsWithDelta(600, $by['commercial']['sellable'], 0.01);
        $this->assertEqualsWithDelta(1400, $by['residential']['sellable'], 0.01);
    }

    public function test_the_building_area_of_a_mixed_floor_is_shared_by_saleable_area(): void
    {
        $by = PropertyMeasures::byCategory(collect([$this->mixedTower()]));
        $this->assertEqualsWithDelta(600, $by['commercial']['bua'], 0.01);   // 30% of 2,000
        $this->assertEqualsWithDelta(1400, $by['residential']['bua'], 0.01); // 70% of 2,000
        $this->assertEqualsWithDelta(2000, $by['commercial']['bua'] + $by['residential']['bua'], 0.01);
    }

    public function test_a_floor_with_no_unit_yet_goes_to_its_first_use(): void
    {
        $b = $this->mixedTower();
        $b->floors[0]->units = collect();
        $by = PropertyMeasures::byCategory(collect([$b]));
        $this->assertEqualsWithDelta(2000, $by['residential']['bua'], 0.01);
        $this->assertSame(0.0, $by['residential']['sellable']);
        $this->assertArrayNotHasKey('commercial', $by);
    }

    public function test_an_older_unit_without_a_use_takes_the_use_of_its_floor(): void
    {
        $by = PropertyMeasures::byCategory(collect([$this->tower(1, 1)]));
        $this->assertArrayNotHasKey('commercial', $by);
        $this->assertEqualsWithDelta(1160, $by['residential']['sellable'], 0.01);
    }

    public function test_the_main_use_is_the_one_with_most_saleable_area(): void
    {
        $this->assertSame('residential', PropertyMeasures::mainCategory($this->mixedTower()));
    }

    public function test_slices_keep_the_floor_so_a_basement_can_be_told_apart(): void
    {
        $slices = PropertyMeasures::slices(collect([$this->mixedTower()]));
        $this->assertCount(2, $slices);
        $this->assertSame('commercial', $slices[0]['category']);
        $this->assertSame($slices[0]['floor'], $slices[1]['floor']);
    }
}
