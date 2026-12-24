<?php

// ══════════════════════════════════════════════════════════════════
//  ExpenseCategory
//
//  A named grouping of Expense Items (Cost of Service, Sales &
//  Marketing, ...), owned by a Company. Also referenced by
//  ManpowerDepartment/ManpowerTitle — the same category list is
//  shared across both settings screens.
// ══════════════════════════════════════════════════════════════════

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ExpenseCategory extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['company_id', 'name', 'sort_order'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ExpenseItem::class)->orderBy('sort_order')->orderBy('name');
    }
}
