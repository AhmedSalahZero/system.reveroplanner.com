<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompoundLand extends Model
{
    protected $fillable = [
        'project_id',
        'name',
        'land_share_percent',
        'land_area_sqm',
        'total_land_cost',
        'land_purchase_month_offset',
        'payment_mode',
        'cash_month_offset',
        'installment_plan_id',
        'installment_start_month_offset',
        'loan_down_payment_percent',
        'loan_amount',
        'loan_annual_rate',
        'loan_term_months',
        'loan_installment_interval',
        'loan_disbursement_month_offset',
        'loan_schedule_type',
        'loan_grace_months',
        'loan_step_pct',
        'loan_step_interval',
        'loan_payment_timing',
        'loan_rate_changes',
        'customized_rows',
        'sort_order',
    ];

    protected $casts = [
        'land_share_percent'          => 'float',
        'land_area_sqm'               => 'float',
        'total_land_cost'             => 'float',
        'loan_down_payment_percent'   => 'float',
        'loan_amount'                 => 'float',
        'loan_annual_rate'            => 'float',
        'loan_step_pct'               => 'float',
        'loan_rate_changes'           => 'array',
        'customized_rows'             => 'array',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function installmentPlan(): BelongsTo
    {
        return $this->belongsTo(InstallmentCollectionPlan::class);
    }

    public function buildings(): HasMany
    {
        return $this->hasMany(CompoundBuilding::class)->orderBy('sort_order');
    }
}
