<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// One construction plan of a study: an activity (with an optional sub-activity name) for a scope,
// with its own cost, time, payment terms and price adjustment. A study has as many as it needs.
class ConstructionPlan extends Model
{
    public const SCOPES = ['project', 'phase', 'property'];

    public const COST_MODES = ['per_m2', 'lump_sum', 'per_unit'];

    public const KINDS = ['building', 'service'];

    public const MAX_PLANS = 60;

    protected $fillable = [
        'project_id', 'kind', 'construction_activity_id', 'activity_name', 'sub_activity', 'sort',
        'scope', 'compound_land_id', 'building_id', 'allocation_base', 'manual_split',
        'cost_mode', 'rate', 'quantity_sqm', 'contingency_percent', 'inflation_percent',
        'start_month', 'duration_months', 'curve',
        'down_percent', 'balance_rows', 'retention_percent', 'retention_release_months',
        'adjust_prices', 'adjust_weights', 'notes',
    ];

    protected $casts = [
        'sort'                     => 'integer',
        'manual_split'             => 'array',
        'rate'                     => 'float',
        'quantity_sqm'             => 'float',
        'contingency_percent'      => 'float',
        'inflation_percent'        => 'float',
        'start_month'              => 'integer',
        'duration_months'          => 'integer',
        'down_percent'             => 'float',
        'balance_rows'             => 'array',
        'retention_percent'        => 'float',
        'retention_release_months' => 'integer',
        'adjust_prices'            => 'boolean',
        'adjust_weights'           => 'array',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(ConstructionActivity::class, 'construction_activity_id')->withTrashed();
    }

    public function phase(): BelongsTo
    {
        return $this->belongsTo(CompoundLand::class, 'compound_land_id');
    }

    /** What a new plan starts with (the same list the calculation uses). */
    public static function defaults(): array
    {
        return \App\Services\ConstructionPlanEngine::DEFAULTS;
    }
}
