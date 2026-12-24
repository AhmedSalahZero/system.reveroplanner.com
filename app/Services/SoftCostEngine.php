<?php

namespace App\Services;

// ══════════════════════════════════════════════════════════════════
//  SoftCostEngine — ONE soft cost / expense plan, month by month (no database).
//
//  Two families, told apart by the category of the expense item:
//
//    SOFT COST  (category cost_of_service)   a TOTAL amount, spread evenly over its months
//        lump_sum          the amount typed
//        pct_construction  % of the whole construction cost of the scope
//        pct_sales         % of all the sales of the scope
//        pct_land          % of the land cost of the scope
//        pct_collection    % of all the cash collected from buyers in the scope
//        Paid: cash (when it is incurred) or custom rows [{percent, days}] on each month's amount.
//
//    RUNNING EXPENSES  (other_opex, marketing, sales, general)   a monthly flow inside its months
//        monthly           the same amount every month
//        pct_sales | pct_construction | pct_collection
//                          % of what happens in each of its months
//        one_time          one amount, recognised evenly over `duration` months (amortised);
//                          the cash is paid as ONE amount in the first month (cash / custom rows)
//        Paid: monthly (when incurred), quarterly or annually IN ADVANCE (the expense of the
//        coming 3 / 12 months paid in the first month of each block), or custom rows.
//
//  EXPENSE (what the Results recognise) and CASH (what is paid) are two separate lists:
//  amortisation never depends on the payment terms. Months count from the study start (0 = first month).
// ══════════════════════════════════════════════════════════════════
class SoftCostEngine
{
    public const CATEGORIES = ['cost_of_service', 'other_opex', 'marketing_expenses', 'sales_expenses', 'general_expense'];

    /** The categories whose cost joins the cost of the buildings (cost per m²). The others are SG&A. */
    public const SERVICE_CATEGORIES = ['cost_of_service', 'other_opex'];

    public const SOFT_TYPES = ['lump_sum', 'pct_construction', 'pct_sales', 'pct_land', 'pct_collection'];

    public const RUNNING_TYPES = ['monthly', 'pct_sales', 'pct_construction', 'pct_collection', 'one_time'];

    public const BASES = ['land', 'bua', 'sellable', 'units', 'sales', 'manual'];

    public const PAYMENT_MODES = ['cash', 'custom', 'monthly', 'quarterly_advance', 'annual_advance'];

    public const DEFAULTS = [
        'category' => 'cost_of_service', 'expense_item_id' => null, 'item_name' => '',
        'scope' => 'phase', 'compound_land_id' => null, 'building_id' => null,
        'allocation_base' => 'bua', 'manual_split' => [],
        'amount_type' => 'lump_sum', 'amount' => 0.0, 'start_month' => 0, 'duration_months' => 12,
        'payment_mode' => 'cash', 'payment_rows' => [], 'notes' => '',
    ];

    public static function isSoft(string $category): bool
    {
        return $category === 'cost_of_service';
    }

    public static function isService(string $category): bool
    {
        return in_array($category, self::SERVICE_CATEGORIES, true);
    }

    public static function amountTypes(string $category): array
    {
        return self::isSoft($category) ? self::SOFT_TYPES : self::RUNNING_TYPES;
    }

    /** The payment choices that make sense for this category and amount type. */
    public static function paymentModes(string $category, string $amountType): array
    {
        if (self::isSoft($category) || $amountType === 'one_time') {
            return ['cash', 'custom'];
        }

        return ['monthly', 'quarterly_advance', 'annual_advance', 'custom'];
    }

    /** A valid payment mode: the one asked for, or the first choice. */
    public static function paymentMode(string $category, string $amountType, string $mode): string
    {
        $ok = self::paymentModes($category, $amountType);

        return in_array($mode, $ok, true) ? $mode : $ok[0];
    }

    /** The custom payment rows must add up to exactly 100%. */
    public static function rowsTotal(array $rows): float
    {
        return round(array_sum(array_map(fn ($r) => (float) ($r['percent'] ?? 0), $rows)), 4);
    }

    /**
     * @param  array  $plan    see DEFAULTS
     * @param  array  $series  ['construction' => float[], 'sales' => float[], 'collection' => float[], 'land' => float]
     * @return array{expense: float[], cash: float[], total: float, cash_total: float, first_month: int, last_month: int, base_total: float}
     */
    public static function schedule(array $plan, array $series): array
    {
        $plan   = $plan + self::DEFAULTS;
        $cat    = (string) $plan['category'];
        $type   = in_array($plan['amount_type'], self::amountTypes($cat), true) ? (string) $plan['amount_type'] : self::amountTypes($cat)[0];
        $amount = max(0.0, (float) $plan['amount']);
        $start  = max(0, (int) $plan['start_month']);
        $months = max(1, (int) $plan['duration_months']);
        $mode   = self::paymentMode($cat, $type, (string) $plan['payment_mode']);

        $expense = [];
        $baseTotal = 0.0;
        $seriesKey = ['pct_construction' => 'construction', 'pct_sales' => 'sales', 'pct_collection' => 'collection'][$type] ?? null;

        if (self::isSoft($cat)) {
            if ($type === 'lump_sum') {
                $total = $amount;
            } elseif ($type === 'pct_land') {
                $baseTotal = max(0.0, (float) ($series['land'] ?? 0));
                $total = $baseTotal * $amount / 100;
            } else {
                $baseTotal = array_sum(array_map('floatval', $series[$seriesKey] ?? []));
                $total = $baseTotal * $amount / 100;
            }
            for ($i = 0; $i < $months; $i++) {
                $expense[$start + $i] = $total / $months;
            }
        } elseif ($type === 'monthly') {
            for ($i = 0; $i < $months; $i++) {
                $expense[$start + $i] = $amount;
            }
        } elseif ($type === 'one_time') {
            for ($i = 0; $i < $months; $i++) {
                $expense[$start + $i] = $amount / $months;
            }
        } else {
            $baseTotal = array_sum(array_map('floatval', $series[$seriesKey] ?? []));
            for ($i = 0; $i < $months; $i++) {
                $expense[$start + $i] = (float) (($series[$seriesKey] ?? [])[$start + $i] ?? 0) * $amount / 100;
            }
        }

        $total = array_sum($expense);
        $cash = self::cash($plan, $type, $mode, $expense, $total, $start, $months);

        $last = max($expense === [] ? 0 : max(array_keys($expense)), $cash === [] ? 0 : max(array_keys($cash)));
        $dense = function (array $a) use ($last) {
            $o = [];
            for ($m = 0; $m <= $last; $m++) {
                $o[] = round($a[$m] ?? 0.0, 2);
            }

            return $o;
        };

        return [
            'expense' => $dense($expense), 'cash' => $dense($cash),
            'total' => round($total, 2), 'cash_total' => round(array_sum($cash), 2),
            'first_month' => $start, 'last_month' => $last, 'base_total' => round($baseTotal, 2),
        ];
    }

    /** @param float[] $expense month => amount */
    private static function cash(array $plan, string $type, string $mode, array $expense, float $total, int $start, int $months): array
    {
        $cash = [];
        $add = function (int $m, float $v) use (&$cash) {
            $cash[$m] = ($cash[$m] ?? 0.0) + $v;
        };

        // What is being paid for: one amount at the start (one-time), or each month's expense.
        $events = $type === 'one_time' ? [$start => $total] : $expense;

        if ($mode === 'custom') {
            $rows = array_values(array_filter((array) $plan['payment_rows'], fn ($r) => (float) ($r['percent'] ?? 0) > 0));
            foreach ($events as $m => $v) {
                foreach ($rows as $r) {
                    $add($m + ConstructionPlanEngine::lagMonths($r['days'] ?? 0), $v * (float) $r['percent'] / 100);
                }
            }
        } elseif ($mode === 'quarterly_advance' || $mode === 'annual_advance') {
            $size = $mode === 'quarterly_advance' ? 3 : 12;
            foreach ($events as $m => $v) {
                $block = intdiv($m - $start, $size);
                $add($start + $block * $size, $v);
            }
        } else {
            foreach ($events as $m => $v) {
                $add($m, $v);
            }
        }

        return $cash;
    }
}
