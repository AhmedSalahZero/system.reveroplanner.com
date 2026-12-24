<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

// A service & common area type (Roads, Gates, Fence, Clubhouse …): the
// names offered when a Construction plan is for a service area.
// Company-owned and editable; new names typed in a plan are added here.
class ServiceType extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['company_id', 'name', 'sort_order'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
