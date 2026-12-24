<?php

// ══════════════════════════════════════════════════════════════════
//  PriceCard
//
//  Per-project (never a company-wide library — confirmed explicitly).
//  Standard Price/m² is ALWAYS derived, never stored, regardless of
//  method — for 'direct' it's a straight passthrough of
//  manual_price_per_sqm, for the two calculated methods it comes from
//  PriceCardEngine. Unique Price and the four add-on prices are
//  likewise always derived off Standard Price (never Unique Price,
//  confirmed explicitly), never off the card's own stored inputs
//  directly. Variance% is derived from Market Price the same way.
// ══════════════════════════════════════════════════════════════════

namespace App\Models;

use App\Services\PriceCardEngine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceCard extends Model
{
    protected $fillable = [
        'project_id',
        'unit_name',
        'floor_type_id',
        'project_type',
        'saleable_area_sqm',
        'selling_structure',
        'pricing_method',
        'construction_cost_per_sqm',
        'marketing_percent',
        'sales_percent',
        'admin_percent',
        'markup_percent',
        'margin_percent',
        'tax_adjust_margin',
        'manual_price_per_sqm',
        'unique_rate_percent',
        'garden_percent',
        'parking_percent',
        'storage_percent',
        'other_percent',
        'market_price_per_sqm',
    ];

    protected $casts = [
        'saleable_area_sqm'          => 'float',
        'construction_cost_per_sqm'  => 'float',
        'marketing_percent'          => 'float',
        'sales_percent'              => 'float',
        'admin_percent'              => 'float',
        'markup_percent'             => 'float',
        'margin_percent'             => 'float',
        'tax_adjust_margin'          => 'boolean',
        'manual_price_per_sqm'       => 'float',
        'unique_rate_percent'        => 'float',
        'garden_percent'             => 'float',
        'parking_percent'            => 'float',
        'storage_percent'            => 'float',
        'other_percent'              => 'float',
        'market_price_per_sqm'       => 'float',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function floorType(): BelongsTo
    {
        return $this->belongsTo(FloorType::class);
    }

    /**
     * The one number everything else in this model is derived from.
     * $corporateTaxRate is passed in (from the parent Project) rather
     * than loaded here, keeping this model free of a project() query
     * on every access.
     */
    public function standardPricePerSqm(?float $corporateTaxRate = null): float
    {
        return match ($this->pricing_method) {
            'cost_plus' => PriceCardEngine::costPlus(
                $this->construction_cost_per_sqm ?? 0,
                $this->marketing_percent ?? 0,
                $this->sales_percent ?? 0,
                $this->admin_percent ?? 0,
                $this->markup_percent ?? 0,
            )['standard_price'],
            'margin_on_price' => PriceCardEngine::marginOnPrice(
                $this->construction_cost_per_sqm ?? 0,
                $this->marketing_percent ?? 0,
                $this->sales_percent ?? 0,
                $this->admin_percent ?? 0,
                $this->margin_percent ?? 0,
                $this->tax_adjust_margin,
                $corporateTaxRate,
            )['standard_price'],
            'direct' => (float) ($this->manual_price_per_sqm ?? 0),
            default  => 0.0,
        };
    }

    /**
     * The full step-by-step build-up, for the "Price Breakdown"
     * panel — null (nothing to show) for Direct, which has no
     * formula to walk through.
     */
    public function breakdown(?float $corporateTaxRate = null): ?array
    {
        return match ($this->pricing_method) {
            'cost_plus' => PriceCardEngine::costPlus(
                $this->construction_cost_per_sqm ?? 0,
                $this->marketing_percent ?? 0,
                $this->sales_percent ?? 0,
                $this->admin_percent ?? 0,
                $this->markup_percent ?? 0,
            )['steps'],
            'margin_on_price' => PriceCardEngine::marginOnPrice(
                $this->construction_cost_per_sqm ?? 0,
                $this->marketing_percent ?? 0,
                $this->sales_percent ?? 0,
                $this->admin_percent ?? 0,
                $this->margin_percent ?? 0,
                $this->tax_adjust_margin,
                $corporateTaxRate,
            )['steps'],
            default => null,
        };
    }

    /**
     * Preview only — a representative figure so the user can sanity
     * check the rate. Real per-unit revenue math (Sales Projections)
     * always multiplies each matched unit row's OWN stored
     * uniqueness_price_percent against standardPricePerSqm(), not
     * this card's unique_rate_percent.
     */
    public function uniquePricePerSqm(?float $corporateTaxRate = null): float
    {
        return round($this->standardPricePerSqm($corporateTaxRate) * (1 + ($this->unique_rate_percent ?? 0) / 100), 2);
    }

    /**
     * Garden/Parking/Storage/Other — always a % of STANDARD price,
     * never Unique price, confirmed explicitly. The rate lives here;
     * the actual area (garden_sqm etc.) lives on each matched unit
     * row and is multiplied in downstream at the point of use.
     */
    public function addonPricePerSqm(string $type, ?float $corporateTaxRate = null): float
    {
        $percent = match ($type) {
            'garden'  => $this->garden_percent,
            'parking' => $this->parking_percent,
            'storage' => $this->storage_percent,
            'other'   => $this->other_percent,
            default   => null,
        };

        return round($this->standardPricePerSqm($corporateTaxRate) * ($percent ?? 0) / 100, 2);
    }

    public function variancePercent(?float $corporateTaxRate = null): ?float
    {
        if ($this->market_price_per_sqm === null) {
            return null;
        }

        $standard = $this->standardPricePerSqm($corporateTaxRate);

        return $standard > 0 ? round(($this->market_price_per_sqm / $standard - 1) * 100, 2) : null;
    }
}
