<?php

// ══════════════════════════════════════════════════════════════════
//  CostCenter
//
//  The five cost centers Expense Items and Manpower Departments/
//  Titles are classified under. Fixed and built into the
//  application — NOT a user-managed list (there's no add/edit/
//  delete for these, unlike Expense Items which are freely
//  editable). Same five values for every company.
// ══════════════════════════════════════════════════════════════════

namespace App\Enums;

enum CostCenter: string
{
    case CostOfService     = 'cost_of_service';
    case OtherOpex         = 'other_opex';
    case MarketingExpenses = 'marketing_expenses';
    case SalesExpenses     = 'sales_expenses';
    case GeneralExpense    = 'general_expense';

    public function label(): string
    {
        return match($this) {
            self::CostOfService     => 'Soft Cost',
            self::OtherOpex         => 'Other OPEX',
            self::MarketingExpenses => 'Marketing Expenses',
            self::SalesExpenses     => 'Sales Expenses',
            self::GeneralExpense    => 'General Expense',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return array<int, array{value: string, label: string}> — the
     *         shape the Vue pages expect for select options.
     */
    public static function options(): array
    {
        return array_map(
            fn (self $case) => ['value' => $case->value, 'label' => $case->label()],
            self::cases(),
        );
    }
}
