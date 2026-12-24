<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// The rent plan of one phase (or of the whole study when it has no phases).
class RentPlan extends Model
{
    public const SPREADS = ['s_curve', 'even', 'front', 'back'];

    public const COLLECTIONS = ['monthly', 'quarterly'];

    protected $fillable = [
        'project_id', 'compound_land_id', 'name', 'sort', 'rent_start_after', 'leasing_period_months', 'rent_duration_months', 'spread',
        'collection', 'lease_years', 'insurance_months', 'rent_increase_percent', 'unit_rows',
    ];

    protected $casts = [
        'rent_start_after'      => 'integer',
        'leasing_period_months' => 'integer',
        'rent_duration_months'  => 'integer',
        'lease_years'           => 'integer',
        'insurance_months'      => 'float',
        'rent_increase_percent' => 'float',
        'unit_rows'             => 'array',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function phase(): BelongsTo
    {
        return $this->belongsTo(CompoundLand::class, 'compound_land_id');
    }

    /** What a phase starts with before anything is saved. */
    public static function defaults(): array
    {
        return [
            'rent_start_after' => 3, 'leasing_period_months' => 12, 'spread' => 's_curve',
            'rent_duration_months' => null,       // null = as long as the study
            'collection' => 'monthly', 'lease_years' => 1, 'insurance_months' => 2.0, 'rent_increase_percent' => 0.0,
            'unit_rows' => [],
        ];
    }

    /** The plan as the calculation reads it. */
    public function toPlan(): array
    {
        return [
            'rent_start_after' => (int) $this->rent_start_after, 'leasing_period_months' => (int) $this->leasing_period_months,
            'rent_duration_months' => $this->rent_duration_months,
            'spread' => $this->spread, 'collection' => $this->collection, 'lease_years' => (int) $this->lease_years,
            'insurance_months' => (float) $this->insurance_months, 'rent_increase_percent' => (float) $this->rent_increase_percent,
            'unit_rows' => $this->unit_rows ?? [],
        ];
    }
}
