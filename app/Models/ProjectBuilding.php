<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ProjectBuilding extends Model
{
    protected $fillable = [
        'project_id',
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

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function floors(): HasMany
    {
        return $this->hasMany(ProjectBuildingFloor::class)->orderBy('sort_order');
    }

    /**
     * The single Unit Description that attaches directly to this
     * building (only used when selling_structure = 'whole_building',
     * e.g. a Villa sold as one unit rather than per-floor).
     */
    public function wholeUnit(): HasOne
    {
        return $this->hasOne(ProjectBuildingUnit::class);
    }

    /**
     * Total plot area for this row = plot_area_sqm (per building) ×
     * count. Always derived, never stored.
     */
    public function totalPlotAreaSqm(): float
    {
        return round(($this->plot_area_sqm ?? 0) * ($this->count ?: 1), 2);
    }

    /**
     * Footprint PER BUILDING = this row's own plot area × its
     * permitted construction %. Confirmed explicitly: each building
     * is allocated its own plot from a site plan, and its
     * construction % applies to that plot, not the whole land
     * parcel. Always derived, never stored.
     */
    public function footprintSqm(): float
    {
        return round(($this->plot_area_sqm ?? 0) * $this->permitted_construction_percent / 100, 2);
    }

    /**
     * Total construction area (footprint) across all `count`
     * identical buildings in this row.
     */
    public function totalFootprintSqm(): float
    {
        return round($this->footprintSqm() * ($this->count ?: 1), 2);
    }
}
