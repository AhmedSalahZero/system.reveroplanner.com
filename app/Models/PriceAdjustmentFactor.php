<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

// A price ONE STUDY follows for its construction cost (cement, steel, fuel, a currency, any Statistica series).
// Each study has its own factors: Cement may start at 5,000 in one study and 7,000 in another. Base price + base date + tolerance say when a rise or fall starts to change the cost.
class PriceAdjustmentFactor extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'company_id', 'project_id', 'name', 'unit', 'statistica_series_id', 'base_price', 'base_date', 'tolerance_percent', 'sort_order',
    ];

    protected $casts = [
        'base_price'        => 'float',
        'base_date'         => 'date:Y-m-d',
        'tolerance_percent' => 'float',
        'sort_order'        => 'integer',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function series(): BelongsTo
    {
        return $this->belongsTo(StatisticaSeries::class, 'statistica_series_id');
    }
}
