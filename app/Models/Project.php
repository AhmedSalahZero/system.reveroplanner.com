<?php

// ══════════════════════════════════════════════════════════════════
//  Project
//
//  The core Feasibility Study entity. See the migration for the
//  date-handling rule this model enforces: end_month is ALWAYS
//  derived from start_month + duration_months, never stored, so
//  editing start_month can never leave a stale end date behind —
//  every downstream section reads this same derived value.
// ══════════════════════════════════════════════════════════════════

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Project extends Model
{
    use HasFactory;           // no SoftDeletes: a deleted study is gone for good

    /** A study is removed for good, with everything entered in it: all of it or nothing. */
    public function delete()
    {
        return \Illuminate\Support\Facades\DB::transaction(function () {
            self::whereKey($this->id)->lockForUpdate()->value('id');       // a save in this study is over first, see OpenedVersion
            \App\Support\StudyRemover::empty((int) $this->id, (int) $this->company_id, (bool) $this->is_quick);

            return parent::delete();
        });
    }

    protected $fillable = [
        'company_id',
        'created_by',
        'parent_project_id',
        'name',
        'currency',
        'country_id',
        'state_id',
        'city_id',
        'location',
        'project_types',
        'setup_type',
        'land_mode',
        'service_default_basis',
        'land_pay_cash',
        'land_pay_units',
        'land_pay_sales',
        'start_month',
        'duration_months',
        'corporate_tax_rate',
        'tax_payment_month',
        'salary_tax_rate',
        'social_insurance_rate',
        'status',
        'is_active',
        'is_quick',
        'quick_inputs',
    ];

    protected $casts = [
        'project_types'          => 'array',
        'start_month'            => 'date:Y-m-d',
        'duration_months'        => 'integer',
        'corporate_tax_rate'     => 'float',
        'tax_payment_month'      => 'integer',
        'salary_tax_rate'        => 'float',
        'social_insurance_rate'  => 'float',
        'is_active'              => 'boolean',
        'is_quick'               => 'boolean',
        'quick_inputs'           => 'array',
        'land_pay_cash'          => 'boolean',
        'land_pay_units'         => 'boolean',
        'land_pay_sales'         => 'boolean',
    ];

    // ── Relationships ────────────────────────────────────────────

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function parentProject(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'parent_project_id');
    }

    public function land(): HasOne
    {
        return $this->hasOne(ProjectLand::class);
    }

    public function buildings(): HasMany
    {
        return $this->hasMany(ProjectBuilding::class)->orderBy('sort_order');
    }

    public function landUses(): HasMany
    {
        return $this->hasMany(ProjectLandUse::class)->orderBy('sort_order');
    }

    public function setupExpenses(): HasMany
    {
        return $this->hasMany(ProjectSetupExpense::class)->orderBy('sort_order')->orderBy('id');
    }

    public function compoundLands(): HasMany
    {
        return $this->hasMany(CompoundLand::class)->orderBy('sort_order');
    }

    /** Land Cost: units handed to the landowner (taken out of the units for sale or rent). */
    public function landUnitSwaps(): HasMany
    {
        return $this->hasMany(ProjectLandUnitSwap::class)->orderBy('sort_order')->orderBy('id');
    }

    /** Land Cost: % of the sales given to the landowner. */
    public function landSalesShares(): HasMany
    {
        return $this->hasMany(ProjectLandSalesShare::class)->orderBy('sort_order')->orderBy('id');
    }

    public function modifiedPlans(): HasMany
    {
        return $this->hasMany(Project::class, 'parent_project_id');
    }

    public function priceCards(): HasMany
    {
        return $this->hasMany(PriceCard::class);
    }

    /** The prices this study follows (cement, steel, fuel …). */
    public function priceAdjustmentFactors(): HasMany
    {
        return $this->hasMany(PriceAdjustmentFactor::class)->orderBy('sort_order')->orderBy('name');
    }

    public function softCostPlans(): HasMany
    {
        return $this->hasMany(SoftCostPlan::class)->orderBy('sort')->orderBy('id');
    }

    public function constructionPlans(): HasMany
    {
        return $this->hasMany(ConstructionPlan::class)->orderBy('sort')->orderBy('id');
    }

    /** Sales Plan: one row per selling phase (one row for a study without phases). */
    public function salesPlans(): HasMany
    {
        return $this->hasMany(SalesPlan::class)->orderBy('id');
    }

    /** Rent Plan: one row per phase (one row for a study without phases). */
    public function rentPlans(): HasMany
    {
        return $this->hasMany(RentPlan::class)->orderBy('sort')->orderBy('id');
    }

    // ── Derived timeline ─────────────────────────────────────────

    /**
     * End month is start + duration - 1 (inclusive) — e.g. Jan 2026
     * + 12 months = Dec 2026, not Jan 2027. Always computed, never
     * stored, so it can never drift from start_month/duration_months.
     */
    public function getEndMonthAttribute(): ?Carbon
    {
        if (!$this->start_month || !$this->duration_months) {
            return null;
        }

        return Carbon::parse($this->start_month)
            ->startOfMonth()
            ->addMonths($this->duration_months - 1);
    }

    /**
     * duration_months expressed as years for the UI (supports
     * fractional years like 1.5 → 18 months, round-tripped exactly).
     */
    public function getDurationYearsAttribute(): ?float
    {
        return $this->duration_months !== null
            ? round($this->duration_months / 12, 2)
            : null;
    }
}
