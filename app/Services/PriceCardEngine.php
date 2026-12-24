<?php

// ══════════════════════════════════════════════════════════════════
//  PriceCardEngine
//
//  Pure calculation for the two Calculated pricing methodologies.
//  Formulas confirmed against the company's own reference model
//  (Price_Model.xlsx):
//
//  Cost-Plus (build UP from cost):
//    Total Cost   = Construction Cost × (1 + Marketing% + Sales% + Admin%)
//                   — each % is a share of CONSTRUCTION COST.
//    Standard Price = Total Cost × (1 + Markup%)
//                   — Markup% is a share of TOTAL COST, not raw cost.
//
//  Margin-on-Price (solve BACKWARD from price):
//    Standard Price = Construction Cost ÷ (1 − (Marketing% + Sales%
//                     + Admin% + Margin%))
//                   — all four % are a share of the final SELLING
//                     PRICE, which is what makes "margin" here a true
//                     %-of-price rather than %-of-cost. Confirmed by
//                     the reference model's own reverse check:
//                     (Price − Cost − Opex) ÷ Price lands back on the
//                     input Margin% exactly.
//
//  Optional tax adjustment (Margin-on-Price only, per the reference
//  model): grosses up the margin so the AFTER-TAX margin still hits
//  the stated target, using the project's own corporate_tax_rate
//  (stored as a plain percentage, e.g. 22.5, not a decimal fraction)
//  instead of a hardcoded rate.
//    Adjusted Margin% = Margin% ÷ (1 − corporate_tax_rate / 100)
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

class PriceCardEngine
{
    /**
     * @return array{steps: array<int, array{label: string, amount: float}>, total_cost: float, standard_price: float}
     */
    public static function costPlus(
        float $costPerSqm,
        float $marketingPercent,
        float $salesPercent,
        float $adminPercent,
        float $markupPercent
    ): array {
        $marketingAmount = round($costPerSqm * $marketingPercent / 100, 2);
        $salesAmount     = round($costPerSqm * $salesPercent / 100, 2);
        $adminAmount     = round($costPerSqm * $adminPercent / 100, 2);
        $totalCost       = round($costPerSqm + $marketingAmount + $salesAmount + $adminAmount, 2);
        $markupAmount    = round($totalCost * $markupPercent / 100, 2);
        $standardPrice   = round($totalCost + $markupAmount, 2);

        return [
            'steps' => [
                ['label' => 'Construction Cost/m²', 'amount' => $costPerSqm],
                ['label' => "Marketing ({$marketingPercent}%)", 'amount' => $marketingAmount],
                ['label' => "Sales ({$salesPercent}%)", 'amount' => $salesAmount],
                ['label' => "Admin ({$adminPercent}%)", 'amount' => $adminAmount],
                ['label' => 'Total Cost', 'amount' => $totalCost, 'subtotal' => true],
                ['label' => "Markup ({$markupPercent}%)", 'amount' => $markupAmount],
                ['label' => 'Standard Price/m²', 'amount' => $standardPrice, 'total' => true],
            ],
            'total_cost'     => $totalCost,
            'standard_price' => $standardPrice,
        ];
    }

    /**
     * @return array{steps: array<int, array{label: string, amount: float}>, adjusted_margin_percent: float, standard_price: float}
     */
    public static function marginOnPrice(
        float $costPerSqm,
        float $marketingPercent,
        float $salesPercent,
        float $adminPercent,
        float $marginPercent,
        bool $taxAdjust,
        ?float $corporateTaxRate
    ): array {
        $adjustedMargin = $marginPercent;
        if ($taxAdjust && $corporateTaxRate !== null && $corporateTaxRate < 100) {
            $adjustedMargin = round($marginPercent / (1 - $corporateTaxRate / 100), 4);
        }

        $denominator = 1 - ($marketingPercent + $salesPercent + $adminPercent + $adjustedMargin) / 100;

        // Guard against an impossible combination (percentages sum
        // to 100% or more — division would blow up or go negative).
        // Standard Price falls back to 0 rather than a nonsense or
        // infinite number; the UI is expected to flag this state.
        $standardPrice = $denominator > 0 ? round($costPerSqm / $denominator, 2) : 0.0;

        return [
            'steps' => [
                ['label' => 'Construction Cost/m²', 'amount' => $costPerSqm],
                ['label' => "Marketing ({$marketingPercent}% of price)", 'amount' => null],
                ['label' => "Sales ({$salesPercent}% of price)", 'amount' => null],
                ['label' => "Admin ({$adminPercent}% of price)", 'amount' => null],
                [
                    'label'  => $taxAdjust
                        ? "Margin ({$marginPercent}% → adjusted {$adjustedMargin}% for tax)"
                        : "Margin ({$marginPercent}% of price)",
                    'amount' => null,
                ],
                ['label' => 'Standard Price/m²', 'amount' => $standardPrice, 'total' => true],
            ],
            'adjusted_margin_percent' => $adjustedMargin,
            'standard_price'          => $standardPrice,
        ];
    }
}
