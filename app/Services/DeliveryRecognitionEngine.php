<?php

// ═══════════════════════════════════════════════════════════
//  DeliveryRecognitionEngine
//
//  The accounting of units SOLD to buyers, for a real estate developer.
//  Pure arithmetic on plain arrays (no database), month by month:
//
//    - A sale books a contract value in the month of the sale.
//    - Buyers pay by the unit's payment plan (percent of price, month counted from the sale).
//    - Revenue is recognised when the unit is DELIVERED, at the full contract value:
//        delivery month = sale month + the plan's delivery start month
//        a plan without a delivery payment delivers when the phase's construction ends
//        a unit can never be delivered before it is built (nor before it is sold)
//    - Money collected before delivery is a liability: customer advances.
//    - After delivery, what the buyer still owes is a receivable.
//    - The plan's maintenance payments are a deposit held for the buyer: a liability, never revenue.
//
//  Input   months            length of the study in months
//          construction_end  month the phase's construction reaches 100% (null = not known yet)
//          cohorts           [{sale_month, value, delivery_offset (null = none), events: [{pct, month, type?}]}]
//
//  Output  monthly lists of the same length as `months`:
//          sales_booked, collections, deposit_cash, revenue, advances, receivables, deposits  (closing balances)
// ═══════════════════════════════════════════════════════════

namespace App\Services;

class DeliveryRecognitionEngine
{
    public const MAX_MONTHS = 600;

    public static function compute(array $in): array
    {
        $months = max(1, min(self::MAX_MONTHS, (int) ($in['months'] ?? 1)));
        $end = isset($in['construction_end']) && $in['construction_end'] !== null ? max(0, (int) $in['construction_end']) : null;

        $z = fn () => array_fill(0, $months, 0.0);
        $booked = $z();
        $bookedNet = $z();     // the same, without the maintenance deposit (what is really sold)
        $collections = $z();
        $depositCash = $z();
        $revenue = $z();
        $advances = $z();
        $receivables = $z();
        $deposits = $z();
        $deliveries = [];
        $warnings = [];
        $revenueAfter = 0.0;
        $cashAfter = 0.0;

        foreach (($in['cohorts'] ?? []) as $i => $c) {
            $value = (float) ($c['value'] ?? 0);
            if ($value == 0.0) {
                continue;
            }
            $sale = max(0, (int) ($c['sale_month'] ?? 0));
            $offset = array_key_exists('delivery_offset', $c) && $c['delivery_offset'] !== null ? max(0, (int) $c['delivery_offset']) : null;
            $events = array_values(array_filter($c['events'] ?? [], fn ($e) => (float) ($e['pct'] ?? 0) > 0));
            if ($events === []) {
                $events = [['pct' => 100.0, 'month' => 0, 'type' => 'installment']];
            }

            // Money that is a deposit never becomes revenue.
            $maintenancePct = 0.0;
            foreach ($events as $e) {
                if (($e['type'] ?? '') === 'maintenance') {
                    $maintenancePct += (float) $e['pct'];
                }
            }
            $revenueValue = $value * max(0.0, 100.0 - $maintenancePct) / 100;

            [$delivery, $note] = self::deliveryMonth($sale, $offset, $end);
            if ($note !== null) {
                $warnings[$note] = ($warnings[$note] ?? 0) + 1;
            }
            $deliveries[] = ['cohort' => $i, 'sale_month' => $sale, 'delivery_month' => $delivery, 'value' => round($value, 2), 'value_today' => (float) ($c['value_today'] ?? 0)];

            if ($sale < $months) {
                $booked[$sale] += $value;
                $bookedNet[$sale] += $revenueValue;
            }

            // The cash the buyer pays, month by month.
            $paid = [];       // month => part of the price (not a deposit)
            foreach ($events as $e) {
                $m = $sale + max(0, (int) ($e['month'] ?? 0));
                $part = $value * (float) $e['pct'] / 100;
                if (($e['type'] ?? '') === 'maintenance') {
                    if ($m < $months) {
                        $depositCash[$m] += $part;
                    } else {
                        $cashAfter += $part;
                    }
                    continue;
                }
                $paid[$m] = ($paid[$m] ?? 0.0) + $part;
                if ($m < $months) {
                    $collections[$m] += $part;
                } else {
                    $cashAfter += $part;
                }
            }

            if ($delivery < $months) {
                $revenue[$delivery] += $revenueValue;
            } else {
                $revenueAfter += $revenueValue;
            }

            // Closing balances.
            $cum = 0.0;
            for ($m = 0; $m < $months; $m++) {
                $cum += $paid[$m] ?? 0.0;
                if ($m < $sale) {
                    continue;
                }
                if ($m < $delivery) {
                    $advances[$m] += $cum;
                } else {
                    $owed = $revenueValue - $cum;
                    if ($owed >= 0) {
                        $receivables[$m] += $owed;
                    } else {
                        $advances[$m] += -$owed;
                    }
                }
            }
            foreach ($events as $e) {
                if (($e['type'] ?? '') !== 'maintenance') {
                    continue;
                }
                $em = $sale + max(0, (int) ($e['month'] ?? 0));
                $part = $value * (float) $e['pct'] / 100;
                for ($m = $em; $m < $months; $m++) {
                    $deposits[$m] += $part;
                }
            }
        }

        $r = fn (array $a) => array_map(fn ($v) => round($v, 2), $a);

        return [
            'months' => $months,
            'sales_booked' => $r($booked),
            'sales_net' => $r($bookedNet),
            'collections' => $r($collections),
            'deposit_cash' => $r($depositCash),
            'revenue' => $r($revenue),
            'advances' => $r($advances),
            'receivables' => $r($receivables),
            'deposits' => $r($deposits),
            'deliveries' => $deliveries,
            'totals' => [
                'sales_booked' => round(array_sum($booked), 2),
                'collections' => round(array_sum($collections), 2),
                'revenue' => round(array_sum($revenue), 2),
                'revenue_after_study' => round($revenueAfter, 2),
                'cash_after_study' => round($cashAfter, 2),
            ],
            'warnings' => $warnings,
        ];
    }

    /**
     * The month a unit is delivered.
     *
     * @return array{0: int, 1: ?string} month, and a warning code when the typed month had to move
     */
    public static function deliveryMonth(int $saleMonth, ?int $offset, ?int $constructionEnd): array
    {
        $typed = $offset === null ? null : $saleMonth + $offset;

        if ($constructionEnd === null) {
            return [$typed ?? $saleMonth, 'no_construction_end'];
        }

        $d = max($saleMonth, $constructionEnd, $typed ?? $constructionEnd);
        $moved = $typed !== null && $typed < $constructionEnd;

        return [$d, $moved ? 'delivery_moved_to_construction_end' : null];
    }
}
