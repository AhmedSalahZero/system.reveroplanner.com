<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

// A construction activity (Structure, Masonry, Finishing …): the line
// the Construction step spends against. Company-owned and editable.
class ConstructionActivity extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['company_id', 'name', 'sort_order'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
