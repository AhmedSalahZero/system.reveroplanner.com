<?php

use App\Support\CompanyDefaults;
use Illuminate\Database\Migrations\Migration;

// ══════════════════════════════════════════════════════════════════
//  Every company gets the ready-made Floor Types and Property Types
//  (new companies get them when they are created). A name the company
//  already has, or deleted on purpose, is left alone.
// ══════════════════════════════════════════════════════════════════
return new class extends Migration
{
    public function up(): void
    {
        CompanyDefaults::seedAll();
    }

    public function down(): void
    {
        // The lists belong to each company from now on — nothing is taken away.
    }
};
