<?php

namespace App\Services;

use Carbon\Carbon;

// ══════════════════════════════════════════════════════════════════
//  ExpenseScheduleEngine
//
//  Ported from zavero-service-pro's ExpensesProjectionController
//  (app/Http/Controllers/ExpensesProjectionController.php —
//  fixedRecurringMonthlyAmount(), oneTimeMonthlyAmount(), and the
//  percentage/per_employee branches inside calculate()). The
//  calculation math itself is untouched; what changed is the
//  packaging, so this can be called from any tool/page/company
//  instead of only zavero's own Expenses Projection screen:
//
//    - Generalized from a hardcoded 12-month calendar year to any
//      $months length starting at any $startMonth (zavero's Business
//      Plan variant already needed 60 months, so this isn't a new
//      idea, just made a parameter instead of a second copy-pasted
//      class).
//    - monthly_revenue is passed in directly as a plain array instead
//      of being pulled from zavero's service-item/customer revenue
//      tables — Magic ReveroPlanner doesn't have that data model
//      (yet), so this tool takes it as input like the Loan Calculator
//      takes its parameters.
//    - Collection is DERIVED from Revenue via PaymentTermsEngine
//      instead of being a second directly-typed-in figure. zavero's
//      pct_basis (pct_revenue | pct_collection) meant "revenue as
//      recognized" vs "revenue as actually collected in cash" — and
//      "actually collected in cash" is exactly what PaymentTermsEngine
//      already answers, given a payment/collection term. So instead
//      of a second disconnected number, the two engines are composed:
//      pass a collection_terms config (same shape PaymentTermsEngine
//      expects) and this class calls PaymentTermsEngine::applyToSeries()
//      on the revenue stream to get the collection stream.
//    - percentage split into two distinct row types —
//      'percentage_revenue' and 'percentage_collection' — instead of
//      one 'percentage' type with a basis flag, since they calculate
//      against genuinely different bases and read clearer as
//      separate types than a type + a sub-flag.
//    - per_employee takes a flat headcount number per row (with the
//      same annual-increase escalation as fixed_recurring) instead of
//      joining zavero's manpower tables by department/title, for the
//      same reason as monthly_revenue above.
//    - cost_per_unit added alongside per_employee — same underlying
//      math (amount x quantity, same escalation), kept as a genuinely
//      separate type rather than merged into per_employee with a
//      "unit label" flag. Confirmed with the business owner: users
//      consistently reach for "cost per unit" for square meters or
//      product quantity and "per employee" for headcount, and merging
//      them confuses people in practice even though the calculation
//      is identical — so both exist, sharing one private
//      implementation (perUnitAmount()) internally.
//
//  Deliberately NOT ported (flagged, not silently dropped):
//    - employee_bonus — zavero computes this at income-statement time
//      from % of GP/EBITDA, which doesn't exist as a concept here.
//    - Business Unit allocation splits (equally/by_revenue/by_manpower
//      /custom) — tied to zavero's Business Unit structure, which
//      this app doesn't have.
// ══════════════════════════════════════════════════════════════════

class ExpenseScheduleEngine
{
    private const MAX_MONTHS = 120;

    /**
     * @param array $params {
     *   months: int,                      // schedule length, 1..120
     *   start_month: string,              // 'YYYY-MM'
     *   monthly_revenue: float[],         // 0-indexed, used by 'percentage_revenue' rows
     *   collection_terms: array,          // PaymentTermsEngine terms — drives 'percentage_collection' rows.
     *                                     // Omit (or leave as ['preset' => 'cash']) to make collection == revenue.
     *   rows: array[] {
     *     label: string,
     *     type: 'percentage_revenue'|'percentage_collection'|'fixed_recurring'|'one_time'|'per_employee'|'cost_per_unit',
     *     rate: float,                    // percentage_revenue / percentage_collection
     *     amount: float,                  // fixed_recurring / one_time / per_employee / cost_per_unit (per head/unit)
     *     headcount: float,               // per_employee
     *     quantity: float,                // cost_per_unit (e.g. m², product units — whatever the business counts)
     *     unit_label: ?string,            // cost_per_unit — display-only label for what's being counted
     *     frequency: 'monthly'|'quarterly'|'semi_annual'|'annual', // fixed_recurring
     *     amortization_months: int,       // one_time
     *     start_month: ?string,           // 'YYYY-MM', defaults to the schedule's start_month
     *     end_month: ?string,             // 'YYYY-MM', open-ended if omitted
     *     annual_increase_pct: float,     // fixed_recurring / per_employee / cost_per_unit
     *   }
     * }
     */
    public static function generate(array $params): array
    {
        $months     = max(1, min(self::MAX_MONTHS, (int) ($params['months'] ?? 12)));
        $startMonth = $params['start_month'] ?? now()->format('Y-m');
        $revenue    = array_values($params['monthly_revenue'] ?? []);
        $rows       = $params['rows'] ?? [];

        // Collection = revenue run through a payment/collection term —
        // 'cash' (the default) means collection == revenue, i.e. every
        // month's revenue is collected in cash that same month.
        $collectionTerms = $params['collection_terms'] ?? ['preset' => 'cash'];
        // One extra month after the plan catches everything collected later: that money belongs to no month of the plan.
        $inPlan          = array_pad(array_slice($revenue, 0, $months), $months + 1, 0.0);
        $collection      = PaymentTermsEngine::applyToSeries($inPlan, $collectionTerms);
        $collectedAfter  = array_pop($collection);

        $monthLabels = [];
        for ($i = 0; $i < $months; $i++) {
            $monthLabels[$i] = Carbon::parse($startMonth . '-01')->addMonths($i)->format('M Y');
        }

        $totalsByType = [
            'percentage_revenue'    => array_fill(0, $months, 0.0),
            'percentage_collection' => array_fill(0, $months, 0.0),
            'fixed_recurring'       => array_fill(0, $months, 0.0),
            'one_time'              => array_fill(0, $months, 0.0),
            'per_employee'          => array_fill(0, $months, 0.0),
            'cost_per_unit'         => array_fill(0, $months, 0.0),
        ];
        $grandTotal = array_fill(0, $months, 0.0);

        $lines = [];

        foreach ($rows as $row) {
            $type = in_array($row['type'] ?? null, array_keys($totalsByType), true)
                ? $row['type']
                : 'fixed_recurring';

            $monthly = array_fill(0, $months, 0.0);

            for ($m = 1; $m <= $months; $m++) {
                $mi  = $m - 1;
                $amt = match ($type) {
                    'percentage_revenue'    => self::percentageAmount($row, $revenue[$mi] ?? 0.0),
                    'percentage_collection' => self::percentageAmount($row, $collection[$mi] ?? 0.0),
                    'fixed_recurring'       => self::fixedRecurringAmount($row, $m, $startMonth),
                    'one_time'              => self::oneTimeAmount($row, $m, $startMonth),
                    'per_employee'          => self::perUnitAmount($row, $m, $startMonth, 'headcount'),
                    'cost_per_unit'         => self::perUnitAmount($row, $m, $startMonth, 'quantity'),
                };
                $monthly[$mi] = round($amt, 2);

                $totalsByType[$type][$mi] += $monthly[$mi];
                $grandTotal[$mi]          += $monthly[$mi];
            }

            $lines[] = [
                'label'     => $row['label'] ?? 'Expense',
                'type'      => $type,
                'unit_label'=> $row['unit_label'] ?? null,
                'monthly'   => $monthly,
                'annual'    => round(array_sum($monthly), 2),
            ];
        }

        return [
            'month_labels'      => $monthLabels,
            'lines'             => $lines,
            'monthly_revenue'   => array_map(fn ($v) => round($v, 2), $revenue),
            'monthly_collection'=> $collection,
            'collected_after'   => $collectedAfter,
            'totals_by_type'    => array_map(fn ($arr) => array_map(fn ($v) => round($v, 2), $arr), $totalsByType),
            'grand_total'       => array_map(fn ($v) => round($v, 2), $grandTotal),
            'annual_total'      => round(array_sum($grandTotal), 2),
        ];
    }

    // ── percentage — rate% of a supplied monthly base (revenue) ────
    private static function percentageAmount(array $row, float $base): float
    {
        $rate = (float) ($row['rate'] ?? 0);
        return $base * $rate / 100;
    }

    // ── fixed_recurring — ported from fixedRecurringMonthlyAmount() ─
    private static function fixedRecurringAmount(array $row, int $monthIndex, string $scheduleStart): float
    {
        $amount    = (float) ($row['amount'] ?? 0);
        $frequency = $row['frequency'] ?? 'monthly';
        $startYm   = $row['start_month'] ?? $scheduleStart;
        $endYm     = $row['end_month']   ?? null;

        $monthYm = Carbon::parse($scheduleStart . '-01')->addMonths($monthIndex - 1)->format('Y-m');
        if ($monthYm < $startYm) return 0.0;
        if ($endYm && $monthYm > $endYm) return 0.0;

        $diff = (int) Carbon::parse($startYm . '-01')->diffInMonths(Carbon::parse($monthYm . '-01'));

        $yearNum    = (int) floor($diff / 12);
        $multiplier = pow(1 + (float) ($row['annual_increase_pct'] ?? 0) / 100, $yearNum);
        $baseAmount = $amount * $multiplier;

        return match ($frequency) {
            'monthly'     => $baseAmount,
            'quarterly'   => ($diff % 3  === 0) ? $baseAmount : 0.0,
            'semi_annual' => ($diff % 6  === 0) ? $baseAmount : 0.0,
            'annual'      => ($diff % 12 === 0) ? $baseAmount : 0.0,
            default       => $baseAmount,
        };
    }

    // ── one_time — ported from oneTimeMonthlyAmount() ──────────────
    private static function oneTimeAmount(array $row, int $monthIndex, string $scheduleStart): float
    {
        $amount   = (float) ($row['amount'] ?? 0);
        $amMonths = max(1, (int) ($row['amortization_months'] ?? 1));
        $startYm  = $row['start_month'] ?? $scheduleStart;

        $monthYm   = Carbon::parse($scheduleStart . '-01')->addMonths($monthIndex - 1)->format('Y-m');
        $startDate = Carbon::parse($startYm . '-01');
        $thisDate  = Carbon::parse($monthYm . '-01');

        if ($thisDate < $startDate) return 0.0;
        $diff = (int) $startDate->diffInMonths($thisDate);
        if ($diff >= $amMonths) return 0.0;

        // every month is a rounded part; the last one takes what is left, so the parts add up to the amount
        $part = round($amount / $amMonths, 2);

        return $diff === $amMonths - 1 ? $amount - $part * ($amMonths - 1) : $part;
    }

    // ── per_employee & cost_per_unit — identical math (amount x
    //    quantity, same escalation pattern as fixed_recurring),
    //    deliberately kept as two separate row TYPES rather than one
    //    type with a label flag — real users of this consistently
    //    reach for "cost per unit" for square meters/product quantity
    //    and "per employee" for headcount, and conflating them into
    //    one confused people in practice, per direct feedback.
    //    $quantityField is 'headcount' for per_employee, 'quantity'
    //    for cost_per_unit — same underlying number either way.
    private static function perUnitAmount(array $row, int $monthIndex, string $scheduleStart, string $quantityField): float
    {
        $amount    = (float) ($row['amount'] ?? 0);
        $quantity  = (float) ($row[$quantityField] ?? 0);
        $startYm   = $row['start_month'] ?? $scheduleStart;
        $endYm     = $row['end_month']   ?? null;

        $monthYm = Carbon::parse($scheduleStart . '-01')->addMonths($monthIndex - 1)->format('Y-m');
        if ($monthYm < $startYm) return 0.0;
        if ($endYm && $monthYm > $endYm) return 0.0;

        $diff = (int) Carbon::parse($startYm . '-01')->diffInMonths(Carbon::parse($monthYm . '-01'));

        $yearNum    = (int) floor($diff / 12);
        $multiplier = pow(1 + (float) ($row['annual_increase_pct'] ?? 0) / 100, $yearNum);

        return $amount * $quantity * $multiplier;
    }
}
