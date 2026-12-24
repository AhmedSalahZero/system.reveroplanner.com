<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// One Soft Cost & Expenses plan of a study: an expense item with its scope,
// amount, timing and payment terms. A study has as many as it needs.
class SoftCostPlan extends Model
{
    public const MAX_PLANS = 80;

    public const SCOPES = ['project', 'phase', 'property'];

    /** What a cost belongs to: the units for sale, the units for rent, or both (shared by area). */
    public const APPLIES_TO = ['sold', 'rented', 'both'];

    protected $fillable = [
        'project_id', 'category', 'expense_item_id', 'item_name', 'sort',
        'scope', 'compound_land_id', 'building_id', 'allocation_base', 'manual_split',
        'amount_type', 'amount', 'start_month', 'duration_months', 'payment_mode', 'payment_rows', 'applies_to', 'notes',
    ];

    protected $casts = [
        'sort'            => 'integer',
        'manual_split'    => 'array',
        'amount'          => 'float',
        'start_month'     => 'integer',
        'duration_months' => 'integer',
        'payment_rows'    => 'array',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ExpenseItem::class, 'expense_item_id')->withTrashed();
    }

    /** What a new plan starts with (the same list the calculation uses). */
    public static function defaults(): array
    {
        return \App\Services\SoftCostEngine::DEFAULTS;
    }
}
