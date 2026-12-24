<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// A percentage of the sales given to the landowner — for one phase, or for all phases (phase_id empty).
class ProjectLandSalesShare extends Model
{
    protected $fillable = ['project_id', 'phase_id', 'percent', 'sort_order'];

    protected $casts = ['percent' => 'float'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function phase(): BelongsTo
    {
        return $this->belongsTo(CompoundLand::class, 'phase_id');
    }
}
