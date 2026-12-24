<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectBuildingFloor extends Model
{
    protected $fillable = [
        'project_building_id',
        'floor_type_id',
        'count',
        'construction_percent',
        'saleable_conversion_mode',
        'saleable_conversion_value',
        'project_type',
        'categories',
        'sort_order',
    ];

    protected $casts = [
        'categories'                 => 'array',
        'count'                      => 'integer',
        'construction_percent'       => 'float',
        'saleable_conversion_value'  => 'float',
    ];

    public function building(): BelongsTo
    {
        return $this->belongsTo(ProjectBuilding::class, 'project_building_id');
    }

    public function floorType(): BelongsTo
    {
        return $this->belongsTo(FloorType::class);
    }

    public function units(): HasMany
    {
        return $this->hasMany(ProjectBuildingUnit::class)->orderBy('sort_order');
    }

    /**
     * Gross built-up area for this row = footprint × construction% ×
     * count. Always derived from the parent building's footprint,
     * never stored.
     */
    public function constructionSqm(float $footprintSqm): float
    {
        return round($footprintSqm * $this->construction_percent / 100 * $this->count, 2);
    }

    /**
     * Net saleable area — converts constructionSqm() per this row's
     * chosen basis (markup adds a %, divide applies an efficiency
     * factor). See migration docblock for the reasoning on offering
     * both.
     */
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
