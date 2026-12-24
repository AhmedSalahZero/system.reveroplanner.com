<?php

// ══════════════════════════════════════════════════════════════════
//  PriceCardMethod
//
//  The three Price Card pricing methodologies — one explicit choice
//  per card, presented as a single 3-way toggle (not Calculated vs.
//  Direct with a nested Cost-Plus vs. Margin-on-Price underneath).
// ══════════════════════════════════════════════════════════════════

namespace App\Enums;

enum PriceCardMethod: string
{
    case CostPlus       = 'cost_plus';
    case MarginOnPrice  = 'margin_on_price';
    case Direct         = 'direct';

    public function label(): string
    {
        return match ($this) {
            self::CostPlus      => 'Cost-Plus',
            self::MarginOnPrice => 'Margin-on-Price',
            self::Direct        => 'Direct',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $case) => ['value' => $case->value, 'label' => $case->label()],
            self::cases(),
        );
    }
}
