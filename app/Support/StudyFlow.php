<?php

namespace App\Support;

use App\Models\Project;

// ══════════════════════════════════════════════════════════════════
//  StudyFlow — where "Save and Next" goes, in one place.
//
//  Order of a study: Study Info → Land & Setup → Land Use & Permits →
//  Properties → Land Cost → Governmental & Setup
//  Expenses → Price Cards. A study with phases walks every phase on the
//  pages that have one list per phase (Land Use, Properties)
//  before moving on to the next step.
// ══════════════════════════════════════════════════════════════════
class StudyFlow
{
    /** Phase ids of a study in screen order (empty when it has no phases). */
    public static function phaseIds(Project $project): array
    {
        if ($project->setup_type !== 'compound') {
            return [];
        }

        return $project->compoundLands()->pluck('id')->map(fn ($i) => (int) $i)->all();
    }

    /** The phase after $phaseId, or null (also null when there is no current phase). */
    public static function nextPhaseId(Project $project, ?int $phaseId): ?int
    {
        $ids = self::phaseIds($project);
        $at = $phaseId === null ? false : array_search($phaseId, $ids, true);

        return $at === false ? null : ($ids[$at + 1] ?? null);
    }

    public static function landUrl(Project $project): string
    {
        return $project->setup_type === 'compound'
            ? route('projects.compound-lands.index', $project)
            : route('projects.land.edit', $project);
    }

    /** After Land Use: the next phase's Land Use, else the Properties. */
    public static function afterLandUse(Project $project, ?int $phaseId): string
    {
        $next = self::nextPhaseId($project, $phaseId);
        if ($next) {
            return route('projects.land-use.edit', ['project' => $project->id, 'phase' => $next]);
        }

        return self::propertiesUrl($project);
    }

    /** After the Properties: Land Cost (it needs the properties, to hand units to the landowner). */
    public static function landCostUrl(Project $project): string
    {
        return route('projects.land-cost.edit', $project);
    }

    /** Properties: the first phase's page for a study with phases, the land list when there are none yet. */
    public static function propertiesUrl(Project $project): string
    {
        if ($project->setup_type !== 'compound') {
            return route('projects.buildings.index', $project);
        }
        $first = self::phaseIds($project)[0] ?? null;

        return $first
            ? route('projects.compound-lands.buildings.index', [$project, $first])
            : route('projects.compound-lands.index', $project);
    }
}
