<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// The rates of one study's Valuation: the owners' cost of equity and the cap rate of the units kept for rent.
class ProjectValuation extends Model
{
    protected $table = 'project_valuation';

    protected $fillable = ['project_id', 'cost_of_equity', 'cap_rate'];

    protected $casts = ['cost_of_equity' => 'float', 'cap_rate' => 'float'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public static function defaults(): array
    {
        return ['cost_of_equity' => 20.0, 'cap_rate' => 9.0];
    }

    /** The saved rates of a study, or the defaults. */
    public static function forProject(Project $project): array
    {
        $row = static::where('project_id', $project->id)->first();

        return $row ? array_intersect_key($row->toArray(), static::defaults()) + static::defaults() : static::defaults();
    }
}
