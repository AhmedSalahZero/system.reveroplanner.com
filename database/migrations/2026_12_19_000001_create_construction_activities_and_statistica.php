<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Construction Activities (Settings library), Statistica (price
//  series + dated entries), and the starting lists for the companies
//  that already exist (new companies get them when created).
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        $this->create('construction_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        $this->create('statistica_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('category', 30)->default('custom');
            $table->string('unit', 30)->default('');
            $table->string('frequency', 20)->default('monthly');
            $table->string('color', 20)->default('#3b82f6');
            $table->string('description', 500)->nullable();
            $table->string('source', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $this->create('statistica_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('series_id')->constrained('statistica_series')->cascadeOnDelete();
            $table->date('entry_date');
            $table->decimal('value', 18, 6);
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // One value per series per day: typing a date again replaces it.
            $table->unique(['series_id', 'entry_date']);
        });

        // The companies get their ready-made lists from the update of 25 December: these also fill service_types, which does not exist yet.
    }

    /** On some servers an earlier form of this update stopped after its tables were made, so it is run there again. */
    private function create(string $table, \Closure $columns): void
    {
        if (! Schema::hasTable($table)) {
            Schema::create($table, $columns);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('statistica_entries');
        Schema::dropIfExists('statistica_series');
        Schema::dropIfExists('construction_activities');
    }
};
