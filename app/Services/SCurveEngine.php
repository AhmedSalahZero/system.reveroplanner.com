<?php

namespace App\Services;

// ══════════════════════════════════════════════════════════════════
//  SCurveEngine
//
//  Models the shape of construction/execution progress over time —
//  the fact that a construction project doesn't spend money flat
//  (equal amount every month): it mobilizes slowly, ramps up through
//  a fast middle stretch, then tapers off toward completion
//  (finishing trades, snagging, handover). Plotted cumulatively, that
//  produces the characteristic "S" shape construction planners refer
//  to as the S-curve.
//
//  THE MATH — Beta distribution shape (the standard method):
//  Construction cost/cash-flow forecasting literature (DHSS-style
//  "Beta curve" methods, referenced throughout Earned Value
//  Management and quantity-surveying practice) models the monthly
//  spend as a Beta(α, β) probability density, discretized across the
//  project's periods and normalized so the weights sum to 1. The
//  RUNNING SUM of those weights is the S-curve itself — bounded
//  between 0% and 100%, smooth, and naturally shaped like an S
//  whenever α and β are both greater than 1.
//
//    weight(t) ∝ t^(α−1) × (1−t)^(β−1),   t = the period's position
//                                          in the project, 0 to 1
//
//  Two shape parameters, both defaulting to 2:
//    α (alpha) — pulls the peak EARLIER when raised relative to β
//                (front-loaded curve — mobilization-heavy projects)
//    β (beta)  — pulls the peak LATER when raised relative to α
//                (back-loaded curve — finishing/MEP-heavy projects)
//    α = β     — symmetric curve, peak dead in the middle. α = β = 2
//                (the default) is the textbook S-curve: it reduces to
//                the cubic "smoothstep" curve (3t² − 2t³) also used
//                in engineering and animation for exactly this
//                slow-fast-slow shape, so the default here is not an
//                arbitrary choice — it's the same curve by another
//                name, land on it two different ways.
//
//  Purely numeric — no calendar/Carbon dependency, same portability
//  reasoning as PaymentTermsEngine. Callers map periods to real
//  calendar months themselves.
// ══════════════════════════════════════════════════════════════════

class SCurveEngine
{
    private const DEFAULT_ALPHA = 2.0;
    private const DEFAULT_BETA  = 2.0;

    /**
     * Named shape presets — a friendlier alternative to asking a user
     * to type in raw alpha/beta values directly.
     */
    public const PRESETS = [
        'symmetric'    => ['alpha' => 2.0, 'beta' => 2.0], // classic S — peak at the midpoint
        'front_loaded' => ['alpha' => 2.0, 'beta' => 3.0], // peaks in the first half — mobilization-heavy
        'back_loaded'  => ['alpha' => 3.0, 'beta' => 2.0], // peaks in the second half — finishing-heavy
    ];

    /**
     * Per-period weights (0..1), summing to exactly 1.0 — "what
     * fraction of the total is executed/spent in period i".
     */
    public static function weights(int $periods, float $alpha = self::DEFAULT_ALPHA, float $beta = self::DEFAULT_BETA): array
    {
        $periods = max(1, $periods);
        $alpha   = max(0.1, $alpha);
        $beta    = max(0.1, $beta);

        $raw = [];
        for ($i = 1; $i <= $periods; $i++) {
            // Midpoint sampling — t always strictly inside (0,1), so
            // shape parameters below 1 (which would blow up at the
            // exact endpoints) still behave.
            $t     = ($i - 0.5) / $periods;
            $raw[] = pow($t, $alpha - 1) * pow(1 - $t, $beta - 1);
        }

        $sum = array_sum($raw);
        if ($sum <= 0) {
            return array_fill(0, $periods, 1 / $periods);
        }

        return array_map(fn ($v) => $v / $sum, $raw);
    }

    /**
     * Cumulative % complete (0..1) at the END of each period — this
     * IS the S-curve. Index $i tells you "what fraction of the whole
     * job is certified/executed by the end of period i".
     */
    public static function cumulativePercent(int $periods, float $alpha = self::DEFAULT_ALPHA, float $beta = self::DEFAULT_BETA): array
    {
        $weights = self::weights($periods, $alpha, $beta);

        $out     = [];
        $running = 0.0;
        foreach ($weights as $w) {
            $running += $w;
            $out[]    = round($running, 6);
        }

        // Floating-point summation can land at 0.999999-something on
        // the last period instead of exactly 1.0 — force it, so a
        // final execution certificate never understates by a
        // fraction of a currency unit.
        if (!empty($out)) {
            $out[count($out) - 1] = 1.0;
        }

        return $out;
    }

    /**
     * Distribute a lump-sum amount across $periods following the
     * S-curve shape. Rounding remainder is pushed onto the final
     * period so the schedule always sums to exactly $amount.
     */
    public static function distribute(float $amount, int $periods, float $alpha = self::DEFAULT_ALPHA, float $beta = self::DEFAULT_BETA): array
    {
        $weights = self::weights($periods, $alpha, $beta);
        $out     = array_map(fn ($w) => round($amount * $w, 2), $weights);

        $diff = round($amount - array_sum($out), 2);
        if (!empty($out)) {
            $out[count($out) - 1] += $diff;
        }

        return $out;
    }

    /**
     * Resolve a named preset (or raw alpha/beta already in $terms) to
     * an [alpha, beta] pair — a convenience for callers taking a
     * simple 'shape' => 'symmetric'|'front_loaded'|'back_loaded'
     * input instead of raw shape parameters.
     */
    public static function resolveShape(array $terms): array
    {
        if (isset($terms['alpha'], $terms['beta'])) {
            return [(float) $terms['alpha'], (float) $terms['beta']];
        }

        $preset = self::PRESETS[$terms['shape'] ?? 'symmetric'] ?? self::PRESETS['symmetric'];
        return [$preset['alpha'], $preset['beta']];
    }
}
