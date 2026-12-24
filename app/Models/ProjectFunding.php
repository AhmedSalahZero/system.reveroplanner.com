<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// The funding choices of one study: equity %, loan %, cushion % and the development loan's terms.
class ProjectFunding extends Model
{
    protected $table = 'project_funding';

    protected $fillable = [
        'project_id', 'equity_percent', 'loan_percent', 'cushion_percent', 'equity_month_offset',
        'loan_annual_rate', 'loan_term_months', 'loan_installment_interval', 'loan_disbursement_month_offset',
        'loan_schedule_type', 'loan_grace_months', 'loan_step_pct', 'loan_step_interval', 'loan_payment_timing', 'loan_rate_changes',
    ];

    protected $casts = [
        'equity_percent' => 'float', 'loan_percent' => 'float', 'cushion_percent' => 'float',
        'equity_month_offset' => 'integer', 'loan_annual_rate' => 'float', 'loan_term_months' => 'integer',
        'loan_disbursement_month_offset' => 'integer', 'loan_grace_months' => 'integer', 'loan_step_pct' => 'float',
        'loan_rate_changes' => 'array',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** What a study starts with before anything is saved. */
    public static function defaults(): array
    {
        return [
            'equity_percent' => 40.0, 'loan_percent' => 60.0, 'cushion_percent' => 10.0, 'equity_month_offset' => 0,
            'loan_annual_rate' => 0.0, 'loan_term_months' => 36, 'loan_installment_interval' => 'monthly',
            'loan_disbursement_month_offset' => 0, 'loan_schedule_type' => 'normal', 'loan_grace_months' => 0,
            'loan_step_pct' => null, 'loan_step_interval' => 'annual', 'loan_payment_timing' => 'end', 'loan_rate_changes' => null,
        ];
    }

    /** The saved choices of a study, or the defaults. */
    public static function forProject(Project $project): array
    {
        $row = static::where('project_id', $project->id)->first();

        return $row ? array_intersect_key($row->toArray(), static::defaults()) + static::defaults() : static::defaults();
    }
}
