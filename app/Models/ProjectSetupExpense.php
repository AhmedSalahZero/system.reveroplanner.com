<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// One Governmental & Setup expense of a study. In a study with phases,
// phase_shares says how it is split between them: {phaseId: percent}, adding up to 100.
class ProjectSetupExpense extends Model
{
    protected $fillable = [
        'project_id', 'name', 'governmental_expense_type_id', 'month_offset',
        'basis_percent', 'amount', 'payment_mode', 'cash_month_offset', 'installment_plan_id',
        'installment_start_month_offset', 'customized_rows', 'phase_shares', 'sort_order',
    ];

    protected $casts = [
        'basis_percent'   => 'float',
        'amount'          => 'float',
        'customized_rows' => 'array',
        'phase_shares'    => 'array',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
