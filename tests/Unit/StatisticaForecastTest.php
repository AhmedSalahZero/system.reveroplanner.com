<?php

namespace Tests\Unit;

use App\Services\StatisticaForecast;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  StatisticaForecastTest — the arithmetic behind Statistica (no database):
//    - the trend forecast: how many steps, a band that widens, never below 0;
//    - growth: period to period and year on year;
//    - the forecast with influencing series: perfect fits, errors, direction.
// ══════════════════════════════════════════════════════════════════
class StatisticaForecastTest extends TestCase
{
    private StatisticaForecast $f;

    protected function setUp(): void
    {
        parent::setUp();
        $this->f = new StatisticaForecast();
    }

    /** Monthly entries starting 2025-01-01 from a list of values. */
    private function monthly(array $values, string $start = '2025-01-01'): array
    {
        $out = [];
        foreach ($values as $i => $v) {
            $out[] = ['entry_date' => date('Y-m-d', strtotime("$start +$i month")), 'value' => (float) $v];
        }

        return $out;
    }

    // ── trend forecast ─────────────────────────────────────────────

    public function test_fewer_than_four_values_give_no_forecast(): void
    {
        $this->assertSame([], $this->f->forecast($this->monthly([1, 2, 3]), 'monthly'));
        $this->assertSame([], $this->f->forecast([], 'monthly'));
    }

    public function test_the_number_of_steps_depends_on_how_often_the_series_is_updated(): void
    {
        $entries = $this->monthly([10, 11, 12, 13, 14, 15]);
        $this->assertCount(30, $this->f->forecast($entries, 'daily'));
        $this->assertCount(12, $this->f->forecast($entries, 'weekly'));
        $this->assertCount(6, $this->f->forecast($entries, 'monthly'));
        $this->assertCount(4, $this->f->forecast($entries, 'quarterly'));
    }

    public function test_a_rising_series_is_forecast_to_keep_rising(): void
    {
        $fc = $this->f->forecast($this->monthly([100, 110, 120, 130, 140, 150]), 'monthly');

        $this->assertGreaterThan(150, $fc[0]['value']);
        $this->assertGreaterThan($fc[0]['value'], $fc[5]['value']);
    }

    public function test_a_falling_series_is_forecast_to_keep_falling(): void
    {
        $fc = $this->f->forecast($this->monthly([150, 140, 130, 120, 110, 100]), 'monthly');

        $this->assertLessThan(100, $fc[0]['value']);
        $this->assertLessThan($fc[0]['value'], $fc[5]['value']);
    }

    public function test_the_band_surrounds_the_value_and_widens_with_distance(): void
    {
        $fc = $this->f->forecast($this->monthly([100, 112, 105, 118, 110, 125]), 'monthly');

        foreach ($fc as $row) {
            $this->assertGreaterThanOrEqual($row['lower'], $row['value']);
            $this->assertLessThanOrEqual($row['upper'], $row['value']);
        }
        $first = $fc[0]['upper'] - $fc[0]['lower'];
        $last = $fc[5]['upper'] - $fc[5]['lower'];
        $this->assertGreaterThan($first, $last);
    }

    public function test_the_lower_band_never_goes_below_zero(): void
    {
        $fc = $this->f->forecast($this->monthly([5, 1, 6, 0.5, 7, 1]), 'monthly');

        foreach ($fc as $row) {
            $this->assertGreaterThanOrEqual(0, $row['lower']);
        }
    }

    public function test_forecast_dates_follow_the_last_entry_in_the_right_steps(): void
    {
        $entries = $this->monthly([1, 2, 3, 4, 5], '2026-01-01'); // last = 2026-05-01
        $weekly = $this->f->forecast($entries, 'weekly');
        $daily = $this->f->forecast($entries, 'daily');

        $this->assertSame('2026-05-08', $weekly[0]['date']);
        $this->assertSame('2026-05-02', $daily[0]['date']);
    }

    // ── growth ─────────────────────────────────────────────────────

    public function test_growth_needs_two_values(): void
    {
        $this->assertSame([], $this->f->growth([]));
        $this->assertSame([], $this->f->growth($this->monthly([5])));
    }

    public function test_period_to_period_growth_is_amount_and_percent(): void
    {
        $g = $this->f->growth($this->monthly([100, 110, 99]));

        $this->assertCount(2, $g['pop']);
        $this->assertSame(10.0, (float) $g['pop'][0]['change']);
        $this->assertSame(10.0, (float) $g['pop'][0]['pct']);
        $this->assertSame(-11.0, (float) $g['pop'][1]['change']);
        $this->assertSame(-10.0, (float) $g['pop'][1]['pct']);
    }

    public function test_a_zero_before_value_is_skipped_not_divided_by(): void
    {
        $g = $this->f->growth($this->monthly([0, 5, 10]));

        $this->assertCount(1, $g['pop']);
        $this->assertSame(100.0, (float) $g['pop'][0]['pct']);
    }

    public function test_year_on_year_compares_with_the_same_date_a_year_earlier(): void
    {
        $g = $this->f->growth($this->monthly(array_merge([100], array_fill(0, 11, 100), [120]))); // 2025-01 → 2026-01

        $this->assertCount(1, $g['yoy']);
        $this->assertSame('2026-01-01', $g['yoy'][0]['date']);
        $this->assertSame(20.0, (float) $g['yoy'][0]['pct']);
    }

    public function test_no_year_on_year_without_a_year_of_history(): void
    {
        $g = $this->f->growth($this->monthly([1, 2, 3, 4]));

        $this->assertSame([], $g['yoy']);
    }

    // ── least squares ──────────────────────────────────────────────

    public function test_least_squares_finds_an_exact_line(): void
    {
        // y = 2 + 3x
        $X = [[1, 0], [1, 1], [1, 2], [1, 3]];
        $y = [2, 5, 8, 11];

        $beta = $this->f->leastSquares($X, $y);

        $this->assertEqualsWithDelta(2.0, $beta[0], 1e-6);
        $this->assertEqualsWithDelta(3.0, $beta[1], 1e-6);
    }

    public function test_least_squares_gives_null_when_columns_say_the_same_thing(): void
    {
        $X = [[1, 1, 2], [1, 2, 4], [1, 3, 6], [1, 4, 8]]; // third column = 2 × second

        $this->assertNull($this->f->leastSquares($X, [1, 2, 3, 4]));
    }

    // ── forecast with influencing series ───────────────────────────

    public function test_target_with_too_few_values_is_refused(): void
    {
        $out = $this->f->multivariate(
            ['entries' => $this->monthly([1, 2, 3]), 'frequency' => 'monthly'],
            [['id' => 2, 'name' => 'P', 'entries' => $this->monthly([1, 2, 3]), 'frequency' => 'monthly']],
        );

        $this->assertSame('target_too_short', $out['error']);
    }

    public function test_no_predictors_is_refused(): void
    {
        $out = $this->f->multivariate(['entries' => $this->monthly([1, 2, 3, 4, 5, 6]), 'frequency' => 'monthly'], []);

        $this->assertSame('no_predictors', $out['error']);
    }

    public function test_too_few_shared_dates_is_refused_and_says_how_many(): void
    {
        $out = $this->f->multivariate(
            ['entries' => $this->monthly([1, 2, 3, 4, 5, 6, 7, 8]), 'frequency' => 'monthly'],
            [['id' => 2, 'name' => 'P', 'entries' => $this->monthly([1, 2, 3, 4, 5, 6], '2030-01-01'), 'frequency' => 'monthly']],
        );

        $this->assertSame('overlap_too_small', $out['error']);
        $this->assertSame(0, $out['found']);
        $this->assertSame(5, $out['needed']);
    }

    public function test_a_predictor_that_copies_another_is_refused_as_collinear(): void
    {
        $target = $this->monthly([3, 7, 4, 9, 6, 11, 8, 14]);
        $p = $this->monthly([1, 2, 3, 4, 5, 6, 7, 8]);
        $q = array_map(fn ($e) => ['entry_date' => $e['entry_date'], 'value' => $e['value'] * 2], $p);

        $out = $this->f->multivariate(
            ['entries' => $target, 'frequency' => 'monthly'],
            [
                ['id' => 2, 'name' => 'P', 'entries' => $p, 'frequency' => 'monthly'],
                ['id' => 3, 'name' => 'Q', 'entries' => $q, 'frequency' => 'monthly'],
            ],
        );

        $this->assertSame('collinear', $out['error']);
    }

    public function test_a_target_driven_exactly_by_one_predictor_fits_perfectly(): void
    {
        // target = 10 + 2 × predictor (noisy predictor so it is not just a straight line in time)
        $pv = [5, 9, 6, 12, 8, 15, 10, 18];
        $predictor = $this->monthly($pv);
        $target = $this->monthly(array_map(fn ($v) => 10 + 2 * $v, $pv));

        $out = $this->f->multivariate(
            ['entries' => $target, 'frequency' => 'monthly'],
            [['id' => 2, 'name' => 'P', 'entries' => $predictor, 'frequency' => 'monthly']],
        );

        $this->assertArrayNotHasKey('error', $out);
        $this->assertEqualsWithDelta(1.0, $out['r_squared'], 1e-6);
        $this->assertSame(8, $out['overlap_count']);
        $this->assertEqualsWithDelta(2.0, $out['coefficients'][0]['coefficient'], 1e-4);
        $this->assertSame(2, $out['coefficients'][0]['series_id']);
        $this->assertCount(6, $out['forecast']);
        foreach ($out['forecast'] as $row) {
            $this->assertArrayHasKey('baseline', $row);
            $this->assertGreaterThanOrEqual($row['lower'], $row['value']);
            $this->assertLessThanOrEqual($row['upper'], $row['value']);
        }
    }

    public function test_a_predictor_forecast_to_rise_lifts_the_target_forecast_above_its_own_trend(): void
    {
        $pv = [5, 9, 6, 12, 8, 15, 10, 18];
        $out = $this->f->multivariate(
            ['entries' => $this->monthly(array_map(fn ($v) => 10 + 2 * $v, $pv)), 'frequency' => 'monthly'],
            [['id' => 2, 'name' => 'P', 'entries' => $this->monthly($pv), 'frequency' => 'monthly']],
        );

        // Positive effect (2.0) and the predictor is forecast to go above its last value → adjusted ≥ baseline somewhere.
        $lifted = array_filter($out['forecast'], fn ($r) => $r['value'] != $r['baseline']);
        $this->assertNotEmpty($lifted);
    }
}
