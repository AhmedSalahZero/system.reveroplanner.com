<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PropertyBankUnit extends Model
{
    protected $fillable = [
        'property_bank_floor_id',
        'property_bank_id',
        'category',
        'property_type_id',
        'position',
        'name',
        'count',
        'unique_count',
        'uniqueness_price_percent',
        'saleable_area_sqm',
        'garden_sqm',
        'roof_sqm',
        'parking_sqm',
        'parking_slot_count',
        'storage_sqm',
        'other_sqm',
        'other_label',
        'sort_order',
    ];

    protected $casts = [
        'count'                => 'integer',
        'unique_count'         => 'integer',
        'uniqueness_price_percent' => 'float',
        'saleable_area_sqm'    => 'float',
        'garden_sqm'           => 'float',
        'roof_sqm'             => 'float',
        'parking_sqm'          => 'float',
        'parking_slot_count'   => 'integer',
        'storage_sqm'          => 'float',
        'other_sqm'            => 'float',
    ];

    public function floor(): BelongsTo
    {
        return $this->belongsTo(PropertyBankFloor::class, 'property_bank_floor_id');
    }

    /**
     * Only set when this unit attaches directly to a template
     * (selling_structure = 'whole_building') rather than a floor.
     */
    public function propertyBank(): BelongsTo
    {
        return $this->belongsTo(PropertyBank::class, 'property_bank_id');
    }

    public function propertyType(): BelongsTo
    {
        return $this->belongsTo(PropertyType::class);
    }

    public function totalSaleableSqm(): float
    {
        return round($this->count * $this->saleable_area_sqm, 2);
    }
}
