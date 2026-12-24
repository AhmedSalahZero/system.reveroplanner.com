<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Country extends Model
{
    protected $fillable = ['name_en', 'name_ar'];

    public $timestamps = true;

    public function states(): HasMany
    {
        return $this->hasMany(State::class)->orderBy('name_en');
    }
}
