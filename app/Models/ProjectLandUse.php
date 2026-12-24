<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectLandUse extends Model
{
    /** The four property categories plus the not-sold service line. */
    public const CATEGORIES = ['residential', 'commercial', 'administrative', 'medical', 'service'];

    protected $fillable = [
        'project_id', 'compound_land_id', 'category', 'land_share_percent',
        'construction_percent', 'max_floors', 'max_bua',
        'count_basements', 'count_roofs', 'planned_bua', 'planned_sellable', 'sort_order',
    ];

    protected $casts = [
        'land_share_percent'   => 'float',
        'construction_percent' => 'float',
        'max_floors'           => 'integer',
        'max_bua'              => 'float',
        'count_basements'      => 'boolean',
        'count_roofs'          => 'boolean',
        'planned_bua'          => 'float',
        'planned_sellable'     => 'float',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function compoundLand(): BelongsTo
    {
        return $this->belongsTo(CompoundLand::class);
    }
}
