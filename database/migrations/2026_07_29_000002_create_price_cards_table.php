<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Price Cards — per-project (NOT a company-wide library, confirmed
//  explicitly). One card per unique unit-spec signature: Unit Name +
//  Saleable Area + Floor Type + "Type" (residential/commercial/
//  administrative/medical) — deliberately blind to which physical
//  building/land the unit sits on, so the same spec repeated across
//  many buildings (or Compound lands) collapses into ONE card. The
//  signature columns below are a snapshot of that match at the time
//  the card was created — coverage (which/how many units currently
//  match) is always recomputed live by PriceCardSignatureResolver,
//  never stored, same as every other derived value in this app.
//
//  No unique DB constraint on the signature columns: floor_type_id
//  is nullable (null for whole_building units), and MySQL treats
//  multiple NULLs in a unique index as distinct, so uniqueness is
//  enforced in PriceCardController instead (firstOrCreate against an
//  explicit whereNull-aware query), not at the schema level.
//
//  Three pricing methodologies, one explicit choice per card
//  (pricing_method) — never nested, never inferred:
//    - cost_plus:       Standard Price = Total Cost + Markup (both
//                        %-of-cost), Total Cost = Construction Cost
//                        + Marketing/Sales/Admin (%-of-cost each).
//    - margin_on_price: Standard Price = Construction Cost ÷
//                        (1 − (Marketing+Sales+Admin+Margin)%), all
//                        four %-of-PRICE — see PriceCardEngine.
//    - direct:           manual_price_per_sqm IS the Standard Price,
//                        nothing computed.
//
//  Unique Price and the four add-on prices (Garden/Parking/Storage/
//  Other) are derived attributes on the model, always off Standard
//  Price — never stored, confirmed explicitly in the design
//  discussion (add-ons always derive from Standard Price, never
//  Unique Price).
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();

            // ── Matching signature (snapshot at creation time) ────
            $table->string('unit_name');
            $table->foreignId('floor_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('project_type');
            $table->decimal('saleable_area_sqm', 10, 2);
            $table->enum('selling_structure', ['per_floor', 'whole_building']);

            // ── Pricing methodology ────────────────────────────────
            $table->enum('pricing_method', ['cost_plus', 'margin_on_price', 'direct']);

            // Shared by both calculated methods
            $table->decimal('construction_cost_per_sqm', 12, 2)->nullable();
            $table->decimal('marketing_percent', 6, 2)->nullable();
            $table->decimal('sales_percent', 6, 2)->nullable();
            $table->decimal('admin_percent', 6, 2)->nullable();

            // cost_plus only
            $table->decimal('markup_percent', 6, 2)->nullable();

            // margin_on_price only
            $table->decimal('margin_percent', 6, 2)->nullable();
            $table->boolean('tax_adjust_margin')->default(false);

            // direct only
            $table->decimal('manual_price_per_sqm', 12, 2)->nullable();

            // ── Applies regardless of method ───────────────────────
            $table->decimal('unique_rate_percent', 6, 2)->nullable();
            $table->decimal('garden_percent', 6, 2)->nullable();
            $table->decimal('parking_percent', 6, 2)->nullable();
            $table->decimal('storage_percent', 6, 2)->nullable();
            $table->decimal('other_percent', 6, 2)->nullable();
            $table->decimal('market_price_per_sqm', 12, 2)->nullable();

            $table->timestamps();

            $table->index(['project_id', 'unit_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_cards');
    }
};
