<?php

// ══════════════════════════════════════════════════════════════════
//  InstallmentCollectionPlanScheduler
//
//  Adapter between a saved, reusable InstallmentCollectionPlan
//  (percentages of price + month offsets relative to a sale date —
//  see the migration) and InstallmentScheduleGenerator (ported as-is
//  from vero-property, untouched, which expects fixed currency
//  amounts plus absolute "MM/YYYY" calendar dates). Deliberately does
//  NOT modify the ported engine — this class only translates around
//  it, the same "one engine, composed by others" pattern already
//  used by ExpenseScheduleEngine and ConstructionPaymentEngine.
//
//    expandToWeightedPeriods() — flattens a plan into individual
//      {type, pct, month} payment events. No price, no calendar date
//      needed — this is the shape InstallmentPricingEngine PV-solves
//      against directly.
//    toEngineInput()  — converts a plan + a concrete price + an
//      anchor date into the amount/date shape
//      InstallmentScheduleGenerator::generateRows() expects, so the
//      real, already-proven engine produces the actual labeled,
//      dated schedule for display.
//    monthsFromAnchor() — converts an engine-produced due_date back
//      into "months since the anchor", since a saved plan has no
//      real calendar date of its own until it's attached to an
//      actual sale — the anchor (default Jan 2000) is a scratch
//      reference point only, never shown to the user as a real date.
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

use App\Models\InstallmentCollectionPlan;
use Carbon\Carbon;

class InstallmentCollectionPlanScheduler
{
    public static function expandToWeightedPeriods(InstallmentCollectionPlan|array $plan): array
    {
        $plan   = $plan instanceof InstallmentCollectionPlan ? $plan->toArray() : $plan;
        $events = [];

        if ((float) ($plan['signing_pct'] ?? 0) > 0) {
            $events[] = ['type' => 'signing', 'pct' => (float) $plan['signing_pct'], 'month' => (int) ($plan['signing_month'] ?? 0)];
        }

        if ((float) ($plan['reservation_pct'] ?? 0) > 0) {
            $events[] = ['type' => 'reservation', 'pct' => (float) $plan['reservation_pct'], 'month' => (int) ($plan['reservation_month'] ?? 0)];
        }

        foreach ($plan['installment_rows'] ?? [] as $row) {
            $pct   = (float) ($row['pct'] ?? 0);
            $count = (int) ($row['count'] ?? 0);
            if ($pct <= 0 || $count <= 0) {
                continue;
            }

            $step  = self::intervalMonths($row['interval'] ?? 'monthly');
            $start = (int) ($row['start_month'] ?? 0);
            for ($i = 0; $i < $count; $i++) {
                $events[] = ['type' => 'installment', 'pct' => $pct, 'month' => $start + ($i * $step)];
            }
        }

        if (!empty($plan['has_annual']) && (float) ($plan['annual_pct'] ?? 0) > 0 && (int) ($plan['annual_count'] ?? 0) > 0) {
            $start = (int) ($plan['annual_start_month'] ?? 0);
            for ($i = 0; $i < (int) $plan['annual_count']; $i++) {
                $events[] = ['type' => 'annual', 'pct' => (float) $plan['annual_pct'], 'month' => $start + ($i * 12)];
            }
        }

        if (!empty($plan['has_delivery']) && (float) ($plan['delivery_pct'] ?? 0) > 0 && (int) ($plan['delivery_count'] ?? 0) > 0) {
            $step  = self::intervalMonths($plan['delivery_interval'] ?? 'monthly');
            $start = (int) ($plan['delivery_start_month'] ?? 0);
            for ($i = 0; $i < (int) $plan['delivery_count']; $i++) {
                $events[] = ['type' => 'delivery', 'pct' => (float) $plan['delivery_pct'], 'month' => $start + ($i * $step)];
            }
        }

        if (!empty($plan['has_maintenance']) && (float) ($plan['maintenance_pct'] ?? 0) > 0 && (int) ($plan['maintenance_count'] ?? 0) > 0) {
            $step  = self::intervalMonths($plan['maintenance_interval'] ?? 'monthly');
            $start = (int) ($plan['maintenance_start_month'] ?? 0);
            for ($i = 0; $i < (int) $plan['maintenance_count']; $i++) {
                $events[] = ['type' => 'maintenance', 'pct' => (float) $plan['maintenance_pct'], 'month' => $start + ($i * $step)];
            }
        }

        return $events;
    }

    /** The share of the price the plan collects, all its payments added up. */
    public static function totalPercent(array $plan): float
    {
        return array_sum(array_column(self::expandToWeightedPeriods($plan), 'pct'));
    }

    public static function toEngineInput(InstallmentCollectionPlan|array $plan, float $price, ?Carbon $anchor = null): array
    {
        $plan   = $plan instanceof InstallmentCollectionPlan ? $plan->toArray() : $plan;
        $anchor = $anchor ?? Carbon::create(2000, 1, 1);
        $at     = fn (int $months) => $anchor->copy()->addMonths($months)->format('m/Y');
        $amt    = fn (float $pct) => round($price * $pct / 100, 2);

        $input = [
            'signing_amount'     => (float) ($plan['signing_pct'] ?? 0) > 0 ? $amt((float) $plan['signing_pct']) : null,
            'signing_date'       => (float) ($plan['signing_pct'] ?? 0) > 0 ? $at((int) ($plan['signing_month'] ?? 0)) : null,
            'reservation_amount' => (float) ($plan['reservation_pct'] ?? 0) > 0 ? $amt((float) $plan['reservation_pct']) : null,
            'reservation_date'   => (float) ($plan['reservation_pct'] ?? 0) > 0 ? $at((int) ($plan['reservation_month'] ?? 0)) : null,
            'installment_rows'   => [],

            'has_annual'        => !empty($plan['has_annual']),
            'annual_amount'     => $amt((float) ($plan['annual_pct'] ?? 0)),
            'annual_start_date' => $at((int) ($plan['annual_start_month'] ?? 0)),
            'annual_count'      => (int) ($plan['annual_count'] ?? 0),

            'has_delivery'        => !empty($plan['has_delivery']),
            'delivery_amount'     => $amt((float) ($plan['delivery_pct'] ?? 0)),
            'delivery_start_date' => $at((int) ($plan['delivery_start_month'] ?? 0)),
            'delivery_count'      => (int) ($plan['delivery_count'] ?? 0),
            'delivery_interval'   => $plan['delivery_interval'] ?? 'monthly',

            'has_maintenance'        => !empty($plan['has_maintenance']),
            'maintenance_amount'     => $amt((float) ($plan['maintenance_pct'] ?? 0)),
            'maintenance_start_date' => $at((int) ($plan['maintenance_start_month'] ?? 0)),
            'maintenance_count'      => (int) ($plan['maintenance_count'] ?? 0),
            'maintenance_interval'   => $plan['maintenance_interval'] ?? 'monthly',
        ];

        foreach ($plan['installment_rows'] ?? [] as $row) {
            $input['installment_rows'][] = [
                'amount'     => $amt((float) ($row['pct'] ?? 0)),
                'count'      => (int) ($row['count'] ?? 0),
                'start_date' => $at((int) ($row['start_month'] ?? 0)),
                'interval'   => $row['interval'] ?? 'monthly',
            ];
        }

        return $input;
    }

    public static function monthsFromAnchor(string $dueDateYmd, ?Carbon $anchor = null): int
    {
        $anchor = $anchor ?? Carbon::create(2000, 1, 1);

        return (int) $anchor->diffInMonths(Carbon::parse($dueDateYmd), false);
    }

    private static function intervalMonths(string $interval): int
    {
        return match ($interval) {
            'quarterly'     => 3,
            'semi_annually' => 6,
            default         => 1,
        };
    }
}
