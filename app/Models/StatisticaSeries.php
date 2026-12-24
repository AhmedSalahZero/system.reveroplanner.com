<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// One price / index / rate the company follows (cement, steel, USD/EGP …).
// Its dated entries are typed or imported by the company.
class StatisticaSeries extends Model
{
    protected $table = 'statistica_series';

    public const CATEGORIES = ['fx_rates', 'oil_energy', 'commodities', 'interest_rates', 'custom'];
    public const FREQUENCIES = ['daily', 'weekly', 'monthly', 'quarterly'];

    protected $fillable = [
        'company_id', 'name', 'category', 'unit', 'frequency', 'color',
        'description', 'source', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(StatisticaEntry::class, 'series_id')->orderBy('entry_date');
    }
}
