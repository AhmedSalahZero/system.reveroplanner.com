<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Quick Study: a quick study is a small, hidden full study that the Quick Study page builds from its few inputs.
// is_quick keeps it out of the Full Study list; quick_inputs holds what was typed on the Quick Study page.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->boolean('is_quick')->default(false)->index();
            $table->json('quick_inputs')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropIndex(['is_quick']);
            $table->dropColumn(['is_quick', 'quick_inputs']);
        });
    }
};
