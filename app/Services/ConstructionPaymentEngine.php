<?php

namespace App\Services;

// ══════════════════════════════════════════════════════════════════
//  ConstructionPaymentEngine
//
//  For contracts where payment isn't simply "% of a fixed total" —
//  construction contracts and fixed-asset purchases where part of
//  the payment is tied to CERTIFIED PROGRESS (a مستخلص إنجاز / work
//  completion certificate), not just elapsed time. Ported from the
//  same bug found and fixed in investawatch's calcFixedAssets.js:
//  its Custom Payment tranches had a "From Total Amount" vs "From
//  Execution Amount" choice, but the calculation used the same math
//  for both — the basis was captured and stored but never actually
//  changed the result. This engine is the corrected version, built
//  standalone here since it's genuinely reusable across any app that
//  models progress-based contract payments (construction, fixed
//  assets, or any large procurement with milestone billing).
//
//  THE TWO BASES:
//    'total'     — rate% of the fixed contract amount, unaffected by
//                  progress. A flat advance, retention release, or
//                  time-triggered percentage.
//    'execution' — rate% of the work CERTIFIED since the previous
//                  execution-basis tranche — i.e. what that specific
//                  مستخلص invoice represents. This requires a model
//                  of how fast work actually gets done over time,
//                  which is exactly what SCurveEngine provides:
//                  construction typically ramps up slowly, peaks
//                  mid-project, and tapers at the end, rather than
//                  progressing in a straight line.
//
//  Composes SCurveEngine rather than reimplementing progress math —
//  same "one engine, composed by others" pattern already used by
//  ExpenseScheduleEngine (which composes PaymentTermsEngine for its
//  Collection basis).
// ══════════════════════════════════════════════════════════════════

class ConstructionPaymentEngine
{
    /**
     * @param float $totalAmount   The fixed contract/asset total.
     * @param array $tranches      [{ rate: float (%), month: int (0-indexed
     *                             trigger month), basis: 'total'|'execution' }]
     * @param int   $periods       Construction/PUP duration in months —
     *                             the span the S-curve is modeled over.
     * @param array $curveTerms    SCurveEngine::resolveShape() input —
     *                             either ['shape' => 'symmetric'|'front_loaded'
     *                             |'back_loaded'] or raw ['alpha'=>.., 'beta'=>..].
     *                             Defaults to symmetric if omitted.
     *
     * @return array {
     *   monthly_payment: float[],            // 0-indexed, length $periods
     *   cumulative_execution_pct: float[],   // the S-curve itself, 0..1
     *   breakdown: array[]                   // per-tranche detail, chronological
     * }
     */
    public static function schedule(float $totalAmount, array $tranches, int $periods, array $curveTerms = []): array
    {
        $periods = max(1, $periods);

        [$alpha, $beta] = SCurveEngine::resolveShape($curveTerms);
        $cumulativePct  = SCurveEngine::cumulativePercent($periods, $alpha, $beta);

        // Chronological order matters: an 'execution' tranche's value
        // depends on how much was already certified by the PREVIOUS
        // execution-basis tranche, so they must be processed in the
        // order they actually happen, regardless of the order they
        // were entered.
        $ordered = $tranches;
        usort($ordered, fn ($a, $b) => ($a['month'] ?? 0) <=> ($b['month'] ?? 0));

        $monthlyPayment = array_fill(0, $periods, 0.0);
        $breakdown      = [];
        $lastExecPct    = 0.0;

        foreach ($ordered as $tranche) {
            $rate  = (float) ($tranche['rate'] ?? 0) / 100;
            $month = max(0, min($periods - 1, (int) ($tranche['month'] ?? 0)));
            $basis = $tranche['basis'] ?? 'total';

            if ($basis === 'execution') {
                $execPctNow = $cumulativePct[$month] ?? 1.0;
                $certified  = max(0.0, $execPctNow - $lastExecPct) * $totalAmount;
                $amount     = $certified * $rate;
                $lastExecPct = $execPctNow;
            } else {
                $amount = $totalAmount * $rate;
            }

            $amount = round($amount, 2);
            $monthlyPayment[$month] += $amount;

            $breakdown[] = [
                'month'  => $month,
                'basis'  => $basis,
                'rate'   => $tranche['rate'] ?? 0,
                'amount' => $amount,
            ];
        }

        return [
            'monthly_payment'          => array_map(fn ($v) => round($v, 2), $monthlyPayment),
            'cumulative_execution_pct' => $cumulativePct,
            'breakdown'                => $breakdown,
        ];
    }
}
