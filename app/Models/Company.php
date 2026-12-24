<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Company extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'status',
        'created_by',
        // ── Ported from vero-property (parent/modules excluded) ──
        'trade_name',
        'legal_structure',
        'established_year',
        'tax_type',
        'currency',
        'fiscal_year_start',
        'registration_number',
        'tax_id',
        'subscription_start_date',
        'subscription_duration_months',
        'subscription_end_date',
        'country',
        'city',
        'address',
        'phone',
        'email',
        'website',
        'notes',
    ];

    protected $casts = [
        'created_by' => 'integer',
        'established_year' => 'integer',
        'subscription_start_date' => 'date',
        'subscription_duration_months' => 'integer',
        'subscription_end_date' => 'date',
    ];

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    // ── Relationships ─────────────────────────────────────────

    /**
     * This company's reusable, named Installment Collection Plans
     * (Settings library) — see InstallmentCollectionPlan.
     */
    public function installmentCollectionPlans(): HasMany
    {
        return $this->hasMany(InstallmentCollectionPlan::class);
    }

    /**
     * This company's Expense Items — each classified under one of
     * the fixed Cost Centers (App\Enums\CostCenter), not a
     * user-managed category table.
     */
    public function expenseItems(): HasMany
    {
        return $this->hasMany(ExpenseItem::class);
    }

    /**
     * This company's Governmental & Setup Expense Types (Settings
     * library) — flat list, purpose-built for land-stage one-off
     * costs. Separate from expenseItems() (Cost Center library).
     */
    public function governmentalExpenseTypes(): HasMany
    {
        return $this->hasMany(GovernmentalExpenseType::class);
    }

    /** This company's Construction Activities (Settings library). */
    public function constructionActivities(): HasMany
    {
        return $this->hasMany(ConstructionActivity::class);
    }

    /** This company's Service & Common Area types (Settings library). */
    public function serviceTypes(): HasMany
    {
        return $this->hasMany(ServiceType::class);
    }

    /** The price / index series this company follows (Statistica). */
    public function statisticaSeries(): HasMany
    {
        return $this->hasMany(StatisticaSeries::class);
    }

    /**
     * This company's Floor Types (Settings library) — Basement,
     * Ground Floor, Repeating Floors, Roof, extensible. The Building
     * Composition repeater picks from this list per row.
     */
    public function floorTypes(): HasMany
    {
        return $this->hasMany(FloorType::class);
    }

    /**
     * This company's Property Bank — complete, reusable building
     * templates (e.g. "Topaz Residential Building Type A"), built
     * once and available to clone into any project (clone-in action
     * comes later, once the Quick/Detailed workflow is agreed).
     */
    public function propertyBanks(): HasMany
    {
        return $this->hasMany(PropertyBank::class);
    }

    /**
     * This company's Property Types — company-editable list nested
     * under one of the 4 FIXED categories (residential/commercial/
     * administrative/medical). Category itself is not a library —
     * only the Types inside each category are user-managed.
     */
    public function propertyTypes(): HasMany
    {
        return $this->hasMany(PropertyType::class);
    }

    /**
     * The Super Admin who created this company (audit trail only —
     * not used for access control).
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Company Admins and Users belonging to this company.
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function admins(): HasMany
    {
        return $this->hasMany(User::class)->where('role', 'company_admin');
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }
}
