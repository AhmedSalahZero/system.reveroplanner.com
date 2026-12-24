<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// How long a rent plan's rent is counted, from its first rent month. Empty = as long as the study.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rent_plans', function (Blueprint $table) {
            $table->unsignedSmallInteger('rent_duration_months')->nullable()->after('leasing_period_months');
        });
    }

    public function down(): void
    {
        Schema::table('rent_plans', function (Blueprint $table) {
            $table->dropColumn('rent_duration_months');
        });
    }
};
