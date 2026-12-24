<?php

// ══════════════════════════════════════════════════════════════════
//  ExpenseItem
//
//  A line item under one of the fixed Cost Centers (see
//  App\Enums\CostCenter — not a user-managed category anymore).
// ══════════════════════════════════════════════════════════════════

namespace App\Models;

use App\Enums\CostCenter;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ExpenseItem extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'cost_center',
        'name',
        'sort_order',
    ];

    protected $casts = [
        'cost_center' => CostCenter::class,
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
