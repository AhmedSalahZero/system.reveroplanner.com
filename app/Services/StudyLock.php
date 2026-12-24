<?php

// ══════════════════════════════════════════════════════════════════
//  StudyLock — once something has been entered in a study, its set-up
//  type can no longer change, and a use that has data cannot be removed.
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

use App\Models\Project;
use Illuminate\Support\Facades\DB;

class StudyLock
{
    private const TABLES = [
        'project_lands', 'compound_lands', 'project_buildings', 'project_land_uses', 'project_setup_expenses',
        'price_cards', 'sales_plans', 'rent_plans', 'construction_plans', 'soft_cost_plans',
    ];

    public static function hasData(Project $project): bool
    {
        return collect(self::TABLES)->contains(fn ($t) => DB::table($t)->where('project_id', $project->id)->exists());
    }

    /** @return list<string> the uses that properties, permits or price cards already hold */
    public static function usedUses(Project $project): array
    {
        $uses = DB::table('project_land_uses')->where('project_id', $project->id)->pluck('category')
            ->concat(DB::table('price_cards')->where('project_id', $project->id)->pluck('project_type'));

        $buildings = $project->buildings()->with(['floors.units', 'wholeUnit'])->get();
        foreach ($project->compoundLands()->get() as $phase) {
            $buildings = $buildings->concat($phase->buildings()->with(['floors.units', 'wholeUnit'])->get());
        }
        foreach ($buildings as $b) {
            $uses = $uses->concat((array) $b->categories)->concat($b->floors->pluck('project_type'));
            foreach ($b->floors as $floor) {
                $uses = $uses->concat($floor->units->pluck('project_type'));
            }
            $uses->push($b->wholeUnit?->project_type);
        }

        return $uses->filter()->unique()->values()->all();
    }
}
