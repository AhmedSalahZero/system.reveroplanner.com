<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CompoundBuilding extends Model
{
    protected $fillable = [
        'compound_land_id',
        'name',
        'categories',
        'plot_area_sqm',
        'count',
        'permitted_construction_percent',
        'selling_structure',
        'sort_order',
    ];

    protected $casts = [
        'categories'                        => 'array',
        'plot_area_sqm'                     => 'float',
        'count'                              => 'integer',
        'permitted_construction_percent'    => 'float',
    ];

    public function land(): BelongsTo
    {
        return $this->belongsTo(CompoundLand::class, 'compound_land_id');
    }

    public function floors(): HasMany
    {
        return $this->hasMany(CompoundBuildingFloor::class)->orderBy('sort_order');
    }

    /**
     * The single Unit Description that attaches directly to this
     * building (only used when selling_structure = 'whole_building').
     */
    public function wholeUnit(): HasOne
    {
        return $this->hasOne(CompoundBuildingUnit::class);
    }

    public function totalPlotAreaSqm(): float
    {
        return round(($this->plot_area_sqm ?? 0) * ($this->count ?: 1), 2);
    }

    public function footprintSqm(): float
    {
        return round(($this->plot_area_sqm ?? 0) * $this->permitted_construction_percent / 100, 2);
    }

    public function totalFootprintSqm(): float
    {
        return round($this->footprintSqm() * ($this->count ?: 1), 2);
    }
}
