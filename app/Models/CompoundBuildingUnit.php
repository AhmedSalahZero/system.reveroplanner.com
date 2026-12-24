<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompoundBuildingUnit extends Model
{
    protected $fillable = [
        'compound_building_floor_id',
        'compound_building_id',
        'project_type',
        'property_type_id',
        'position',
        'name',
        'count',
        'unique_count',
        'uniqueness_price_percent',
        'saleable_area_sqm',
        'garden_sqm',
        'parking_sqm',
        'storage_sqm',
        'roof_sqm',
        'parking_slot_count',
        'other_sqm',
        'other_label',
        'sort_order',
    ];

    protected $casts = [
        'count'                       => 'integer',
        'unique_count'                => 'integer',
        'uniqueness_price_percent'    => 'float',
        'saleable_area_sqm'           => 'float',
        'garden_sqm'                  => 'float',
        'parking_sqm'                 => 'float',
        'storage_sqm'                 => 'float',
        'other_sqm'                   => 'float',
        'roof_sqm'                    => 'float',
        'parking_slot_count'          => 'integer',
    ];

    public function propertyType(): BelongsTo
    {
        return $this->belongsTo(PropertyType::class);
    }

    public function floor(): BelongsTo
    {
        return $this->belongsTo(CompoundBuildingFloor::class, 'compound_building_floor_id');
    }

    /**
     * Only set when this unit attaches directly to a building
     * (selling_structure = 'whole_building') rather than a floor.
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(CompoundBuilding::class, 'compound_building_id');
    }

    public function totalSaleableSqm(): float
    {
        return round($this->count * $this->saleable_area_sqm, 2);
    }
}
