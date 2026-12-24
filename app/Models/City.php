<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class City extends Model
{
    protected $fillable = ['state_id', 'name_en', 'name_ar'];

    public $timestamps = true;

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }
}
