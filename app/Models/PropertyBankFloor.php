<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PropertyBankFloor extends Model
{
    protected $fillable = [
        'property_bank_id',
        'floor_type_id',
        'count',
        'construction_percent',
        'categories',
        'saleable_conversion_mode',
        'saleable_conversion_value',
        'sort_order',
    ];

    protected $casts = [
        'categories'                 => 'array',
        'count'                      => 'integer',
        'construction_percent'       => 'float',
        'saleable_conversion_value'  => 'float',
    ];

    public function propertyBank(): BelongsTo
    {
        return $this->belongsTo(PropertyBank::class);
    }

    public function floorType(): BelongsTo
    {
        return $this->belongsTo(FloorType::class);
    }

    public function units(): HasMany
    {
        return $this->hasMany(PropertyBankUnit::class)->orderBy('sort_order');
    }

    /**
     * Gross built-up area for this row = footprint × construction% ×
     * count. Always derived from the parent template's footprint,
     * never stored. This is one row's contribution to total BUA —
     * NOT the same thing as PropertyBank::footprintSqm(), which is a
     * single, non-repeating ground-level number.
     */
    public function constructionSqm(float $footprintSqm): float
    {
        return round($footprintSqm * $this->construction_percent / 100 * $this->count, 2);
    }

    public function saleableSqm(float $footprintSqm): float
    {
        $construction = $this->constructionSqm($footprintSqm);

        if ($this->saleable_conversion_mode === 'markup') {
            return round($construction * (1 + $this->saleable_conversion_value / 100), 2);
        }

        return $this->saleable_conversion_value > 0
            ? round($construction / $this->saleable_conversion_value, 2)
            : 0.0;
    }
}
