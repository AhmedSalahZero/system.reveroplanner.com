<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StatisticaEntry extends Model
{
    protected $table = 'statistica_entries';

    protected $fillable = ['series_id', 'entry_date', 'value', 'notes', 'created_by'];

    protected $casts = [
        'entry_date' => 'date:Y-m-d',
        'value' => 'float',
    ];

    public function series(): BelongsTo
    {
        return $this->belongsTo(StatisticaSeries::class, 'series_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
