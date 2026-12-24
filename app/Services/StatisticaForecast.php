<?php

namespace App\Services;

use Carbon\Carbon;

// ══════════════════════════════════════════════════════════════════
//  StatisticaForecast — the arithmetic behind the Statistica pages.
//
//  Pure functions (no database): give them dated values, get numbers
//  back. That keeps every formula testable on its own.
//
//  Entries are arrays: ['entry_date' => 'Y-m-d', 'value' => float],
//  oldest first.
//
//  NOTE: forecasts here are for looking at a price's direction on the
//  Statistica pages only. The study itself is driven by the prices the
//  user types by hand (agreed): a forecast never feeds construction cost.
// ══════════════════════════════════════════════════════════════════
class StatisticaForecast
{
    public const MIN_POINTS = 4;
    public const MIN_OVERLAP = 5;

    /** The forecast per frequency: [steps, size of a step, its unit]. */
    private const HORIZON = [
        'daily' => [30, 1, 'day'],
        'weekly' => [12, 7, 'day'],
        'monthly' => [6, 1, 'month'],
        'quarterly' => [4, 3, 'month'],
    ];

    /**
     * Holt's double exponential smoothing (level + trend) with a
     * widening 95% band. Needs at least 4 points, else no forecast.
     */
    public function forecast(array $entries, string $frequency): array
    {
        $n = count($entries);
        if ($n < self::MIN_POINTS) {
            return [];
        }

        $values = array_column($entries, 'value');
        $dates = array_column($entries, 'entry_date');

        $alpha = 0.3;
        $beta = 0.1;
        $level = $values[0];
        $span = min(3, $n - 1);
        $trend = ($values[$span] - $values[0]) / $span;

        for ($i = 1; $i < $n; $i++) {
            $previous = $level;
            $level = $alpha * $values[$i] + (1 - $alpha) * ($previous + $trend);
            $trend = $beta * ($level - $previous) + (1 - $beta) * $trend;
        }

        [$steps, $size, $unit] = self::HORIZON[$frequency] ?? [12, 1, 'day'];

        $last = Carbon::parse(end($dates));
        $mean = array_sum($values) / $n;
        $variance = array_sum(array_map(fn ($v) => ($v - $mean) ** 2, $values)) / $n;
        $stdDev = sqrt($variance);

        $out = [];
        for ($h = 1; $h <= $steps; $h++) {
            $value = $level + $h * $trend;
            $band = $stdDev * 1.96 * sqrt($h / $n * 2 + 0.1);

            $out[] = [
                'date' => ($unit === 'month' ? $last->copy()->addMonthsNoOverflow($size * $h) : $last->copy()->addDays($size * $h))->format('Y-m-d'),
                'value' => round($value, 4),
                'upper' => round($value + $band, 4),
                'lower' => round(max(0, $value - $band), 4),
            ];
        }

        return $out;
    }

    /**
     * Change from one entry to the next (amount and %), and the change
     * against the same date one year earlier (%), where that date exists.
     */
    public function growth(array $entries): array
    {
        $n = count($entries);
        if ($n < 2) {
            return [];
        }

        $pop = [];
        for ($i = 1; $i < $n; $i++) {
            $previous = (float) $entries[$i - 1]['value'];
            $current = (float) $entries[$i]['value'];
            if ($previous == 0.0) {
                continue;
            }
            $pop[] = [
                'date' => $entries[$i]['entry_date'],
                'change' => round($current - $previous, 4),
                'pct' => round((($current - $previous) / abs($previous)) * 100, 2),
            ];
        }

        $byDate = array_column($entries, 'value', 'entry_date');
        $yoy = [];
        foreach ($entries as $entry) {
            $past = Carbon::parse($entry['entry_date'])->subYear()->format('Y-m-d');
            if (isset($byDate[$past]) && $byDate[$past] != 0) {
                $yoy[] = [
                    'date' => $entry['entry_date'],
                    'pct' => round((($entry['value'] - $byDate[$past]) / abs($byDate[$past])) * 100, 2),
                ];
            }
        }

        return ['pop' => $pop, 'yoy' => $yoy];
    }

    /**
     * Ordinary least squares: how the target moves with the predictors
     * on the dates they share, then the target's own forecast nudged by
     * where each predictor is forecast to go.
     *
     * $target     = ['entries' => [...], 'frequency' => 'monthly']
     * $predictors = [['id' =>, 'entries' => [...], 'frequency' => …], …]
     *
     * Returns ['error' => code] (the page translates the code) or
     * ['forecast' => [...], 'coefficients' => [...], 'r_squared' =>, 'overlap_count' =>,
     *  'predictors' => [... with their own forecast]].
     */
    public function multivariate(array $target, array $predictors): array
    {
        if (count($target['entries']) < self::MIN_POINTS) {
            return ['error' => 'target_too_short'];
        }
        if (! $predictors) {
            return ['error' => 'no_predictors'];
        }

        $targetMap = array_column($target['entries'], 'value', 'entry_date');

        $maps = [];
        foreach ($predictors as $p) {
            $maps[$p['id']] = array_column($p['entries'], 'value', 'entry_date');
        }

        $dates = array_keys($targetMap);
        foreach ($maps as $map) {
            $dates = array_intersect($dates, array_keys($map));
        }
        $dates = array_values($dates);
        sort($dates);

        if (count($dates) < self::MIN_OVERLAP) {
            return ['error' => 'overlap_too_small', 'found' => count($dates), 'needed' => self::MIN_OVERLAP];
        }

        // y = target on the shared dates; X = a column of 1s (intercept) + one column per predictor
        $y = [];
        $X = [];
        foreach ($dates as $date) {
            $y[] = $targetMap[$date];
            $row = [1.0];
            foreach ($predictors as $p) {
                $row[] = $maps[$p['id']][$date];
            }
            $X[] = $row;
        }

        $beta = $this->leastSquares($X, $y);
        if ($beta === null) {
            return ['error' => 'collinear'];
        }

        $nObs = count($y);
        $nCols = count($beta);
        $yMean = array_sum($y) / $nObs;
        $ssTot = 0.0;
        $ssRes = 0.0;
        for ($i = 0; $i < $nObs; $i++) {
            $fit = 0.0;
            for ($j = 0; $j < $nCols; $j++) {
                $fit += $beta[$j] * $X[$i][$j];
            }
            $ssRes += ($y[$i] - $fit) ** 2;
            $ssTot += ($y[$i] - $yMean) ** 2;
        }
        $rSquared = $ssTot > 0 ? round(1 - $ssRes / $ssTot, 4) : 0.0;
        $residualSe = sqrt($ssRes / max(1, $nObs - $nCols));

        $baseline = $this->forecast($target['entries'], $target['frequency']);

        foreach ($predictors as $k => $p) {
            $predictors[$k]['forecast'] = $this->forecast($p['entries'], $p['frequency']);
            $values = array_column($p['entries'], 'value');
            $predictors[$k]['last_actual'] = end($values);
        }

        // adjusted[h] = baseline[h] + Σ β_i × (predictor_i forecast[h] − predictor_i last actual)
        $adjusted = [];
        foreach ($baseline as $h => $row) {
            $delta = 0.0;
            foreach ($predictors as $k => $p) {
                $future = $p['forecast'][$h]['value'] ?? $p['last_actual'];
                $delta += $beta[$k + 1] * ($future - $p['last_actual']);
            }

            $value = $row['value'] + $delta;
            $halfBand = ($row['upper'] - $row['lower']) / 2;
            $se = sqrt($halfBand ** 2 + ($residualSe * sqrt(1 + ($h + 1) / $nObs)) ** 2);

            $adjusted[] = [
                'date' => $row['date'],
                'baseline' => round($row['value'], 4),
                'value' => round($value, 4),
                'upper' => round($value + $se, 4),
                'lower' => round(max(0, $value - $se), 4),
            ];
        }

        $coefficients = [];
        foreach ($predictors as $k => $p) {
            $coefficients[] = ['series_id' => $p['id'], 'series_name' => $p['name'] ?? '', 'coefficient' => round($beta[$k + 1], 6)];
        }

        return [
            'forecast' => $adjusted,
            'coefficients' => $coefficients,
            'r_squared' => $rSquared,
            'overlap_count' => count($dates),
            'predictors' => $predictors,
        ];
    }

    /** β = (XᵀX)⁻¹ Xᵀy, or null when the predictors say the same thing. */
    public function leastSquares(array $X, array $y): ?array
    {
        $nObs = count($y);
        $nCols = count($X[0]);

        $XtX = [];
        $Xty = array_fill(0, $nCols, 0.0);
        for ($j = 0; $j < $nCols; $j++) {
            $XtX[$j] = array_fill(0, $nCols, 0.0);
            for ($k = 0; $k < $nCols; $k++) {
                for ($i = 0; $i < $nObs; $i++) {
                    $XtX[$j][$k] += $X[$i][$j] * $X[$i][$k];
                }
            }
            for ($i = 0; $i < $nObs; $i++) {
                $Xty[$j] += $X[$i][$j] * $y[$i];
            }
        }

        $inverse = $this->invert($XtX);
        if ($inverse === null) {
            return null;
        }

        $beta = array_fill(0, $nCols, 0.0);
        for ($j = 0; $j < $nCols; $j++) {
            for ($k = 0; $k < $nCols; $k++) {
                $beta[$j] += $inverse[$j][$k] * $Xty[$k];
            }
        }

        return $beta;
    }

    /** Gauss-Jordan inverse; null when the matrix is singular. */
    public function invert(array $m): ?array
    {
        $n = count($m);
        $aug = [];
        for ($i = 0; $i < $n; $i++) {
            $aug[$i] = $m[$i];
            for ($j = 0; $j < $n; $j++) {
                $aug[$i][$n + $j] = $i === $j ? 1.0 : 0.0;
            }
        }

        for ($col = 0; $col < $n; $col++) {
            $pivot = $col;
            for ($row = $col + 1; $row < $n; $row++) {
                if (abs($aug[$row][$col]) > abs($aug[$pivot][$col])) {
                    $pivot = $row;
                }
            }
            [$aug[$col], $aug[$pivot]] = [$aug[$pivot], $aug[$col]];

            if (abs($aug[$col][$col]) < 1e-12) {
                return null;
            }

            $div = $aug[$col][$col];
            for ($j = 0; $j < 2 * $n; $j++) {
                $aug[$col][$j] /= $div;
            }
            for ($row = 0; $row < $n; $row++) {
                if ($row === $col) {
                    continue;
                }
                $factor = $aug[$row][$col];
                for ($j = 0; $j < 2 * $n; $j++) {
                    $aug[$row][$j] -= $factor * $aug[$col][$j];
                }
            }
        }

        $inverse = [];
        for ($i = 0; $i < $n; $i++) {
            $inverse[$i] = array_slice($aug[$i], $n);
        }

        return $inverse;
    }
}
