<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// One sales plan of a selling phase (or of the whole study when it has no phases).
// A phase can have several; each sells its own categories / properties.
class SalesPlan extends Model
{
    public const MODES = ['unit', 'property', 'area'];

    public const LAUNCH_MODES = ['date', 'construction'];

    public const SPREADS = ['s_curve', 'even', 'front', 'back', 'yearly'];

    public const AGENT_BASES = ['sales', 'cash'];

    public const AGENT_PAYS = ['monthly', 'quarterly'];

    public const RISE_EVERY = [3, 6, 12];

    protected $fillable = [
        'project_id', 'compound_land_id', 'name', 'sort', 'categories', 'building_ids', 'pricing_mode', 'launch_mode', 'launch_progress_percent', 'launch_wait_months',
        'phase_start_month', 'sales_start_after', 'sales_period_months', 'spread', 'yearly_percents', 'sell_through_percent',
        'price_rise_percent', 'price_rise_every_months', 'installment_plan_id',
        'agent_percent', 'agent_base', 'agent_pay', 'unit_rows', 'property_rows', 'use_rows',
    ];

    protected $casts = [
        'sort'                    => 'integer',
        'categories'              => 'array',
        'building_ids'            => 'array',
        'launch_progress_percent' => 'float',
        'launch_wait_months'      => 'integer',
        'phase_start_month'       => 'integer',
        'sales_start_after'       => 'integer',
        'sales_period_months'     => 'integer',
        'yearly_percents'         => 'array',
        'sell_through_percent'    => 'float',
        'price_rise_percent'      => 'float',
        'price_rise_every_months' => 'integer',
        'agent_percent'           => 'float',
        'unit_rows'               => 'array',
        'property_rows'           => 'array',
        'use_rows'                => 'array',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function phase(): BelongsTo
    {
        return $this->belongsTo(CompoundLand::class, 'compound_land_id');
    }

    public function installmentPlan(): BelongsTo
    {
        return $this->belongsTo(InstallmentCollectionPlan::class, 'installment_plan_id');
    }

    /** The values a phase starts with before anything is saved. */
    /** The plan as the sales calculation reads it (the same list the Sales Plan page sends). */
    public function toPlan(): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'categories' => $this->categories, 'building_ids' => $this->building_ids,
            'pricing_mode' => $this->pricing_mode, 'launch_mode' => $this->launch_mode,
            'launch_progress_percent' => (float) $this->launch_progress_percent, 'launch_wait_months' => (int) $this->launch_wait_months,
            'phase_start_month' => (int) $this->phase_start_month, 'sales_start_after' => (int) $this->sales_start_after,
            'sales_period_months' => (int) $this->sales_period_months, 'spread' => $this->spread,
            'yearly_percents' => array_map('floatval', $this->yearly_percents ?? []),
            'sell_through_percent' => (float) $this->sell_through_percent,
            'price_rise_percent' => (float) $this->price_rise_percent, 'price_rise_every_months' => (int) $this->price_rise_every_months,
            'installment_plan_id' => $this->installment_plan_id, 'agent_percent' => (float) $this->agent_percent,
            'agent_base' => $this->agent_base, 'agent_pay' => $this->agent_pay,
            'unit_rows' => $this->unit_rows ?? [], 'property_rows' => $this->property_rows ?? [], 'use_rows' => $this->use_rows ?? [],
        ];
    }

    public static function defaults(): array
    {
        return [
            'name' => 'Sales plan 1', 'categories' => null, 'building_ids' => null,
            'pricing_mode' => 'unit', 'launch_mode' => 'date', 'launch_progress_percent' => 30.0, 'launch_wait_months' => 0,
            'phase_start_month' => 0, 'sales_start_after' => 0, 'sales_period_months' => 36, 'spread' => 's_curve',
            'yearly_percents' => [], 'sell_through_percent' => 100.0, 'price_rise_percent' => 0.0, 'price_rise_every_months' => 12,
            'installment_plan_id' => null, 'agent_percent' => 0.0, 'agent_base' => 'sales', 'agent_pay' => 'monthly',
            'unit_rows' => [], 'property_rows' => [], 'use_rows' => [],
        ];
    }
}
