<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class PropertyBank extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'name',
        'categories',
        'plot_area_sqm',
        'permitted_construction_percent',
        'selling_structure',
        'sort_order',
    ];

    protected $casts = [
        'categories'                      => 'array',
        'plot_area_sqm'                   => 'float',
        'permitted_construction_percent'  => 'float',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function floors(): HasMany
    {
        return $this->hasMany(PropertyBankFloor::class)->orderBy('sort_order');
    }

    /**
     * The single Unit Description that attaches directly to this
     * template (only used when selling_structure = 'whole_building'),
     * same dual-parent pattern as ProjectBuilding::wholeUnit().
     */
    public function wholeUnit(): HasOne
    {
        return $this->hasOne(PropertyBankUnit::class);
    }

    /**
     * Property Footprint Area = this template's Land Plot Area ×
     * its Permitted Construction %. A single ground-level "stamp",
     * NOT the same thing as total BUA (the sum across every floor —
     * see PropertyBankFloor::constructionSqm()). Always derived,
     * never stored.
     */
    public function footprintSqm(): float
    {
        return round(($this->plot_area_sqm ?? 0) * $this->permitted_construction_percent / 100, 2);
    }
}
