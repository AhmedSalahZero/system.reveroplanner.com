<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Units handed to the landowner as (part of) the price of the land.
class ProjectLandUnitSwap extends Model
{
    protected $fillable = [
        'project_id', 'phase_id', 'building_id', 'building_name', 'unit_name',
        'floor_type_id', 'project_type', 'saleable_area_sqm', 'units', 'sort_order',
    ];

    protected $casts = [
        'saleable_area_sqm' => 'float',
        'units'             => 'integer',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function phase(): BelongsTo
    {
        return $this->belongsTo(CompoundLand::class, 'phase_id');
    }

    /** Total saleable m² of these units. */
    public function totalAreaSqm(): float
    {
        return round($this->units * $this->saleable_area_sqm, 2);
    }
}
