<?php

// ══════════════════════════════════════════════════════════════════
//  InstallmentPricingEngine
//
//  Answers the pricing question from the feasibility-workflow
//  discussion: given a cash price and a payment plan's shape (a set
//  of {percentage of price, month offset} events — see
//  InstallmentCollectionPlanScheduler::expandToWeightedPeriods()),
//  what nominal price makes the PV of those installment payments,
//  discounted at a given annual rate, equal the cash price? This
//  keeps a buyer who chooses installments from getting a secretly
//  better or worse deal than a cash buyer, judged at that rate.
//
//  IMPORTANT — this makes a single unit's installment price PV-fair
//  relative to its own cash price at the given rate. It does NOT by
//  itself guarantee the overall PROJECT-level IRR is unaffected by
//  the sales mix — the project IRR depends on the full combined
//  month-by-month cash flow across every unit and cost stream, and
//  shifting collection timing still moves that, even when each sale
//  was individually priced fairly. Only exactly at rate = the
//  project's own resulting IRR would the two coincide, which is
//  circular to enforce. Flagged here so this stays visible at the
//  one place the formula lives, not just in a chat reply.
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

class InstallmentPricingEngine
{
    /**
     * @param  array  $weightedPeriods  [{type, pct, month}, ...]
     * @param  float  $annualRate  Decimal, e.g. 0.12 for 12%.
     */
    public static function pvFactor(array $weightedPeriods, float $annualRate): float
    {
        $factor = 0.0;

        foreach ($weightedPeriods as $event) {
            $years    = ((float) $event['month']) / 12;
            $discount = (1 + $annualRate) ** $years;
            $factor  += ((float) $event['pct'] / 100) / $discount;
        }

        return $factor;
    }

    public static function recommendedPrice(float $cashPrice, array $weightedPeriods, float $annualRate): array
    {
        $pvFactor = self::pvFactor($weightedPeriods, $annualRate);
        $price    = $pvFactor > 0 ? $cashPrice / $pvFactor : $cashPrice;

        return [
            'pv_factor'         => round($pvFactor, 6),
            'recommended_price' => round($price, 2),
            'uplift_pct'        => $cashPrice > 0 ? round((($price / $cashPrice) - 1) * 100, 2) : 0.0,
            'total_pct_of_plan' => round(array_sum(array_column($weightedPeriods, 'pct')), 2),
        ];
    }
}
