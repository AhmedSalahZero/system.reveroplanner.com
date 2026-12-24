<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Governmental Expense Types — Settings library, company-wide.
//  Deliberately separate from Expense Items/Cost Centers: those are
//  for ongoing OPEX/marketing-style tracking, this is purpose-built
//  for land-stage one-off setup costs (permits, architecture design,
//  utility connections, ...). The Land & Setup page's expense
//  selector reads from this list.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('governmental_expense_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('governmental_expense_types');
    }
};
