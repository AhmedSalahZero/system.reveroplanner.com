<?php

namespace Tests\Unit;

use App\Services\PriceCardEngine;
use App\Services\SCurveEngine;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  CalculationEnginesTest — price cards and the S-curve spread.
//  Every expected number below was worked out by hand (see comments).
//  No database needed.
// ══════════════════════════════════════════════════════════════════
class CalculationEnginesTest extends TestCase
{
    // ── Price card: cost-plus ──────────────────────────────────────

    public function test_cost_plus_adds_the_overheads_then_the_markup(): void
    {
        // 10,000 cost; marketing 2% = 200, sales 3% = 300, admin 1% = 100 → total cost 10,600.
        // Markup 10% of 10,600 = 1,060 → standard price 11,660.
        $r = PriceCardEngine::costPlus(10000, 2, 3, 1, 10);
        $this->assertSame(10600.0, $r['total_cost']);
        $this->assertSame(11660.0, $r['standard_price']);
        $this->assertSame('Standard Price/m²', end($r['steps'])['label']);
    }

    public function test_cost_plus_with_no_overheads_and_no_markup_is_the_cost(): void
    {
        $r = PriceCardEngine::costPlus(8500, 0, 0, 0, 0);
        $this->assertSame(8500.0, $r['standard_price']);
    }

    // ── Price card: margin on price ────────────────────────────────

    public function test_margin_on_price_divides_by_what_is_left_after_percentages(): void
    {
        // Overheads 2+3+1 = 6% and margin 10% are all % OF THE PRICE: 10,000 / (1 − 0.16) = 11,904.76.
        $r = PriceCardEngine::marginOnPrice(10000, 2, 3, 1, 10, false, null);
        $this->assertSame(11904.76, $r['standard_price']);
        $this->assertSame(10.0, (float) $r['adjusted_margin_percent']);
    }

    public function test_margin_on_price_can_gross_the_margin_up_for_corporate_tax(): void
    {
        // Margin 10% after 25% tax needs 10 / 0.75 = 13.3333% before tax.
        // Price = 10,000 / (1 − (6 + 13.3333)/100) = 12,396.69
        $r = PriceCardEngine::marginOnPrice(10000, 2, 3, 1, 10, true, 25);
        $this->assertEqualsWithDelta(13.3333, $r['adjusted_margin_percent'], 0.0001);
        $this->assertEqualsWithDelta(12396.69, $r['standard_price'], 0.01);
    }

    public function test_tax_adjustment_is_ignored_when_no_tax_rate_is_given(): void
    {
        $with = PriceCardEngine::marginOnPrice(10000, 2, 3, 1, 10, true, null);
        $without = PriceCardEngine::marginOnPrice(10000, 2, 3, 1, 10, false, null);
        $this->assertSame($without['standard_price'], $with['standard_price']);
    }

    public function test_impossible_percentages_give_a_zero_price_instead_of_a_crash(): void
    {
        // 60 + 40 = 100% of the price is taken before cost → no valid price.
        $this->assertSame(0.0, PriceCardEngine::marginOnPrice(10000, 30, 30, 20, 20, false, null)['standard_price']);
    }

    // ── S-curve ────────────────────────────────────────────────────

    public function test_weights_add_up_to_exactly_one(): void
    {
        foreach ([1, 2, 6, 12, 36, 60] as $n) {
            $this->assertEqualsWithDelta(1.0, array_sum(SCurveEngine::weights($n)), 1e-9, "$n periods");
        }
    }

    public function test_the_default_curve_is_symmetric_and_peaks_in_the_middle(): void
    {
        $w = SCurveEngine::weights(11);
        $this->assertEqualsWithDelta($w[0], $w[10], 1e-9);
        $this->assertEqualsWithDelta($w[2], $w[8], 1e-9);
        $this->assertGreaterThan($w[0], $w[5]);
        $this->assertSame(5, array_search(max($w), $w));
    }

    /**
     * The named presets must match their names: 'front_loaded' peaks in the FIRST half of the
     * period, 'back_loaded' in the SECOND half (they used to be swapped).
     */
    public function test_front_loaded_peaks_early_and_back_loaded_peaks_late(): void
    {
        [$fa, $fb] = SCurveEngine::resolveShape(['shape' => 'front_loaded']);
        [$ba, $bb] = SCurveEngine::resolveShape(['shape' => 'back_loaded']);
        $front = SCurveEngine::weights(12, $fa, $fb);
        $back = SCurveEngine::weights(12, $ba, $bb);
        $this->assertLessThan(5.5, array_search(max($front), $front));
        $this->assertGreaterThan(5.5, array_search(max($back), $back));
    }

    public function test_cumulative_percent_climbs_and_ends_at_exactly_100(): void
    {
        $c = SCurveEngine::cumulativePercent(24);
        $this->assertCount(24, $c);
        $this->assertSame(1.0, end($c));
        for ($i = 1; $i < 24; $i++) {
            $this->assertGreaterThanOrEqual($c[$i - 1], $c[$i]);
        }
    }

    public function test_distribute_spreads_the_amount_without_losing_a_cent(): void
    {
        foreach ([[1000000.0, 12], [999999.99, 7], [1.0, 3], [50000000.0, 60]] as [$amount, $n]) {
            $parts = SCurveEngine::distribute($amount, $n);
            $this->assertCount($n, $parts);
            $this->assertEqualsWithDelta($amount, array_sum($parts), 0.001, "$amount over $n");
        }
    }

    public function test_one_period_gets_everything(): void
    {
        $this->assertSame([5000.0], SCurveEngine::distribute(5000.0, 1));
    }

    public function test_shape_can_be_given_as_a_preset_name_or_as_alpha_beta(): void
    {
        $this->assertSame([2.0, 3.0], SCurveEngine::resolveShape(['shape' => 'front_loaded']));
        $this->assertSame([3.0, 2.0], SCurveEngine::resolveShape(['shape' => 'back_loaded']));
        $this->assertSame([2.0, 2.0], SCurveEngine::resolveShape([]));
        $this->assertSame([2.0, 2.0], SCurveEngine::resolveShape(['shape' => 'nonsense']));
        $this->assertSame([1.5, 4.0], SCurveEngine::resolveShape(['alpha' => 1.5, 'beta' => 4]));
    }
}
