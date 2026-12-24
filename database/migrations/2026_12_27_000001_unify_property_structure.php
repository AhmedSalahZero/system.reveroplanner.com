<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  One structure for a property, wherever it lives
//  (Property Bank, a single-building study, a phase of a compound).
//
//  Buildings   get "categories"  the uses the building has (several allowed).
//  Floors      get "categories"  the uses the floor offers (never more than the building).
//  Units       get a use that is always filled (the old per-floor use is copied down),
//              plus a Type (Apartment, Shop …), a Position, roof area and parking slots —
//              what the Property Bank already had and the projects did not.
//  Bank floors move from the fixed list of seven floor kinds to the company's own
//              Floor Types (floor_type_id), so bank and project share one list.
//  Bank units  get the uniqueness price % so a copy loses nothing.
//
//  Existing data is converted here: nothing is lost and every number stays the same.
// ══════════════════════════════════════════════════════════════════
return new class extends Migration
{
    private const KINDS = ['basement', 'podium', 'mezzanine', 'ground_floor', 'repeating_floor', 'service_floor', 'roof_floor'];

    public function up(): void
    {
        foreach (['project', 'compound'] as $p) {
            Schema::table("{$p}_buildings", function (Blueprint $t) {
                $t->json('categories')->nullable();
            });
            Schema::table("{$p}_building_floors", function (Blueprint $t) {
                $t->json('categories')->nullable();
            });
            Schema::table("{$p}_building_units", function (Blueprint $t) use ($p) {
                $t->foreignId('property_type_id')->nullable()->constrained('property_types')->nullOnDelete();
                $t->string('position', 20)->nullable();
                $t->decimal('roof_sqm', 10, 2)->nullable();
                $t->unsignedInteger('parking_slot_count')->nullable();
            });
        }

        Schema::table('property_bank_units', function (Blueprint $t) {
            $t->decimal('uniqueness_price_percent', 8, 2)->nullable();
        });

        Schema::table('property_bank_floors', function (Blueprint $t) {
            $t->foreignId('floor_type_id')->nullable()->constrained('floor_types')->nullOnDelete();
        });

        // ── convert what is already saved ──
        foreach (['project', 'compound'] as $p) {
            $this->convertFloorsAndUnits($p);
        }
        $this->convertBankFloors();

        Schema::table('property_bank_floors', function (Blueprint $t) {
            $t->dropColumn('floor_type');
        });
    }

    public function down(): void
    {
        Schema::table('property_bank_floors', function (Blueprint $t) {
            $t->string('floor_type', 30)->default('repeating_floor');
        });
        Schema::table('property_bank_floors', function (Blueprint $t) {
            $t->dropConstrainedForeignId('floor_type_id');
        });
        Schema::table('property_bank_units', function (Blueprint $t) {
            $t->dropColumn('uniqueness_price_percent');
        });
        foreach (['project', 'compound'] as $p) {
            Schema::table("{$p}_building_units", function (Blueprint $t) {
                $t->dropConstrainedForeignId('property_type_id');
                $t->dropColumn(['position', 'roof_sqm', 'parking_slot_count']);
            });
            Schema::table("{$p}_building_floors", fn (Blueprint $t) => $t->dropColumn('categories'));
            Schema::table("{$p}_buildings", fn (Blueprint $t) => $t->dropColumn('categories'));
        }
    }

    /** Floors keep their use as a one-item list, units copy it, buildings list every use they hold. */
    private function convertFloorsAndUnits(string $p): void
    {
        $floors = DB::table("{$p}_building_floors")->get(['id', "{$p}_building_id as building_id", 'project_type']);
        $byBuilding = [];

        foreach ($floors as $f) {
            DB::table("{$p}_building_floors")->where('id', $f->id)->update(['categories' => json_encode([$f->project_type])]);
            DB::table("{$p}_building_units")->where("{$p}_building_floor_id", $f->id)->whereNull('project_type')->update(['project_type' => $f->project_type]);
            $byBuilding[$f->building_id][] = $f->project_type;
        }

        $wholeUnits = DB::table("{$p}_building_units")->whereNotNull("{$p}_building_id")->get(["{$p}_building_id as building_id", 'project_type']);
        foreach ($wholeUnits as $u) {
            if ($u->project_type) {
                $byBuilding[$u->building_id][] = $u->project_type;
            }
        }

        foreach (DB::table("{$p}_buildings")->pluck('id') as $id) {
            $cats = array_values(array_unique(array_filter($byBuilding[$id] ?? []))) ?: ['residential'];
            DB::table("{$p}_buildings")->where('id', $id)->update(['categories' => json_encode($cats)]);
        }
    }

    /** The seven fixed floor kinds become the company's Floor Types of the same name. */
    private function convertBankFloors(): void
    {
        $rows = DB::table('property_bank_floors as f')
            ->join('property_banks as b', 'b.id', '=', 'f.property_bank_id')
            ->get(['f.id', 'f.floor_type', 'b.company_id']);

        $cache = [];
        foreach ($rows as $r) {
            $name = ucwords(str_replace('_', ' ', $r->floor_type));
            $key = $r->company_id . '|' . $name;

            if (! isset($cache[$key])) {
                $found = DB::table('floor_types')->where('company_id', $r->company_id)->where('name', $name)->first();
                if ($found) {
                    if ($found->deleted_at !== null) {
                        DB::table('floor_types')->where('id', $found->id)->update(['deleted_at' => null]);
                    }
                    $cache[$key] = $found->id;
                } else {
                    $order = array_search($r->floor_type, self::KINDS, true);
                    $cache[$key] = DB::table('floor_types')->insertGetId([
                        'company_id' => $r->company_id, 'name' => $name,
                        'sort_order' => $order === false ? 0 : $order + 1,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }

            DB::table('property_bank_floors')->where('id', $r->id)->update(['floor_type_id' => $cache[$key]]);
        }
    }
};
