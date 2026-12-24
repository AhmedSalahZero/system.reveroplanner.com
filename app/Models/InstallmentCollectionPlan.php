<?php

// ══════════════════════════════════════════════════════════════════
//  InstallmentCollectionPlan
//
//  A named, reusable payment-plan template owned by a Company —
//  defined once under Settings, then reused across any project's
//  saleable areas by name. See the migration for why every field is
//  a percentage + month-offset rather than a fixed amount + date.
// ══════════════════════════════════════════════════════════════════

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class InstallmentCollectionPlan extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'name',
        'description',
        'signing_pct',
        'signing_month',
        'reservation_pct',
        'reservation_month',
        'installment_rows',
        'has_annual',
        'annual_pct',
        'annual_start_month',
        'annual_count',
        'has_delivery',
        'delivery_pct',
        'delivery_start_month',
        'delivery_count',
        'delivery_interval',
        'has_maintenance',
        'maintenance_pct',
        'maintenance_start_month',
        'maintenance_count',
        'maintenance_interval',
    ];

    protected $casts = [
        'installment_rows'  => 'array',
        'has_annual'        => 'boolean',
        'has_delivery'      => 'boolean',
        'has_maintenance'   => 'boolean',
        'signing_pct'       => 'float',
        'reservation_pct'   => 'float',
        'annual_pct'        => 'float',
        'delivery_pct'      => 'float',
        'maintenance_pct'   => 'float',
        'signing_month'     => 'integer',
        'reservation_month' => 'integer',
        'annual_start_month'      => 'integer',
        'annual_count'            => 'integer',
        'delivery_start_month'    => 'integer',
        'delivery_count'          => 'integer',
        'maintenance_start_month' => 'integer',
        'maintenance_count'       => 'integer',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
