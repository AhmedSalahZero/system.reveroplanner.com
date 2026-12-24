<?php

// ══════════════════════════════════════════════════════════════════
//  RentPlanService
//
//  Puts the parts together for ONE phase of a study:
//    1. the units that are FOR RENT = what exists − what the landowner got (frozen)
//       − what the saved Sales Plans sell (SalesPlanAllocator says what is left);
//    2. the rent typed for each unit type (per unit, or per m² when no unit rent is typed);
//    3. when the rent starts (months after the construction of the phase ends) —
//       and then RentPlanEngine works out the months.
//
//  The Rent Plan page asks it for a live preview while the user types, and the
//  Results will ask it for the same numbers later — one place only.
// ══════════════════════════════════════════════════════════════════

namespace App\Services;

use App\Models\Project;
use App\Models\RentPlan;
use App\Models\SalesPlan;

class RentPlanService
{
    /**
     * The unit types that have units left for rent, with how many (and how many the Sales Plan / landowner took).
     *
     * @return array{unit_types: array, sales_saved: bool}
     */
    public static function inventory(Project $project, ?int $phaseId): array
    {
        $inventory = SalesPlanInventory::forPhase($project, $phaseId);
        $models = $project->salesPlans()->where('compound_land_id', $phaseId)->orderBy('sort')->orderBy('id')->get();
        $plans = $models->map(fn (SalesPlan $m) => $m->toPlan() + SalesPlan::defaults())->all();
        $left = SalesPlanAllocator::allocate($inventory, $plans)['rent'];

        $types = [];
        foreach ($inventory['unit_types'] as $t) {
            $forRent = (int) floor((float) ($left[$t['key']] ?? 0) + 1e-9);
            if ($forRent <= 0 && (int) $t['free'] <= 0) {
                continue;     // all of it went to the landowner
            }
            $types[] = [
                'key' => $t['key'], 'building_id' => $t['building_id'], 'building_name' => $t['building_name'],
                'unit_name' => $t['unit_name'], 'floor_type_name' => $t['floor_type_name'], 'project_type' => $t['project_type'],
                'saleable_area_sqm' => (float) $t['saleable_area_sqm'],
                'total' => (int) $t['total'], 'frozen' => (int) $t['frozen'],
                'sold' => max(0, (int) $t['free'] - $forRent), 'for_rent' => $forRent,
            ];
        }

        return ['unit_types' => $types, 'sales_saved' => $models->isNotEmpty()];
    }

    /**
     * Who gets which units when a phase has several rent plans, so that no unit is counted twice.
     * Plans with a typed number take it first (in their order, never more than is left); a plan with the number
     * left blank then takes all that remains.
     *
     * @param  array<int|string, array>  $plans  in their order, each with `unit_rows`
     * @return array<int|string, array<string, int>>  plan → unit type key → units
     */
    public static function shares(array $inventory, array $plans): array
    {
        $typed = [];
        foreach ($plans as $i => $plan) {
            foreach ((array) ($plan['unit_rows'] ?? []) as $r) {
                $v = $r['units_for_rent'] ?? null;
                if ($v !== null && $v !== '') {
                    $typed[$i][(string) ($r['key'] ?? '')] = max(0, (int) $v);
                }
            }
        }

        $out = [];
        foreach ($inventory['unit_types'] as $t) {
            $key = $t['key'];
            $left = (int) $t['for_rent'];
            foreach ($plans as $i => $plan) {
                if (isset($typed[$i][$key])) {
                    $out[$i][$key] = min($typed[$i][$key], $left);
                    $left -= $out[$i][$key];
                }
            }
            foreach ($plans as $i => $plan) {
                if (! isset($typed[$i][$key])) {
                    $out[$i][$key] = $left;
                    $left = 0;
                }
            }
        }

        return $out;
    }

    /** The phase's units as ONE of its plans may use them: `for_rent` = its share. */
    public static function shareOf(array $inventory, array $share): array
    {
        foreach ($inventory['unit_types'] as &$t) {
            $t['for_rent'] = (int) ($share[$t['key']] ?? 0);
        }

        return $inventory;
    }

    /**
     * The phase's units as the form of one plan shows them: what the other plans have typed for themselves is taken
     * away (`in_other_plans`). A plan with a blank number gives way to a typed one.
     *
     * @param  array<int, array>  $plans  the phase's saved plans, keyed by id, in their order
     * @param  ?int  $id    the plan on the form (null = a new one, placed after the others)
     * @param  array  $plan  what the form holds for it
     */
    public static function viewFor(array $inventory, array $plans, ?int $id, array $plan): array
    {
        $typed = fn (array $p, string $key) => collect($p['unit_rows'] ?? [])->firstWhere('key', $key)['units_for_rent'] ?? null;
        $isTyped = fn ($v) => $v !== null && $v !== '';

        $others = $plans;
        unset($others[$id ?? 'new']);
        $shares = self::shares($inventory, $others);

        foreach ($inventory['unit_types'] as &$t) {
            $typedByOthers = 0;
            foreach ($others as $i => $other) {
                if ($isTyped($typed($other, $t['key']))) {
                    $typedByOthers += (int) $shares[$i][$t['key']];
                }
            }
            $free = max(0, (int) $t['for_rent'] - $typedByOthers);

            // left blank here, but an earlier plan is blank too: that one takes the rest
            if (! $isTyped($typed($plan, $t['key']))) {
                foreach ($plans as $i => $other) {
                    if ($i === $id) {
                        break;
                    }
                    if (! $isTyped($typed($other, $t['key']))) {
                        $free = 0;
                        break;
                    }
                }
            }

            $t['in_other_plans'] = (int) $t['for_rent'] - $free;
            $t['for_rent'] = $free;
        }

        return $inventory;
    }

    /** Every rent plan of a phase worked out, each on its own share of the units. @return array<int, array> keyed by plan id */
    public static function computePhase(Project $project, ?int $phaseId): array
    {
        return \App\Support\Calculated::once('RentPlanService.computePhase', $project, [$phaseId],
            static fn () => self::computePhaseFresh($project, $phaseId));
    }

    private static function computePhaseFresh(Project $project, ?int $phaseId): array
    {
        $models = $project->rentPlans()->where('compound_land_id', $phaseId)->get();
        if ($models->isEmpty()) {
            return [];
        }
        $inventory = self::inventory($project, $phaseId);
        $plans = $models->mapWithKeys(fn ($m) => [$m->id => $m->toPlan() + RentPlan::defaults()])->all();
        $shares = self::shares($inventory, $plans);
        $progress = ConstructionService::phaseProgress($project, $phaseId);

        $out = [];
        foreach ($plans as $id => $plan) {
            $mine = self::shareOf($inventory, $shares[$id] ?? []);
            $out[$id] = self::computeFrom($project, $mine, $plan, $progress) + ['inventory' => $mine, 'plan' => $plan];
        }

        return $out;
    }

    public static function compute(Project $project, ?int $phaseId, array $plan, ?array $progress = null): array
    {
        return self::computeFrom($project, self::inventory($project, $phaseId), $plan, $progress);
    }

    /** The longest rent duration (50 years). */
    public const MAX_DURATION = 600;

    /** The study duration as typed: a calculation may run on a longer in-memory copy of the study. */
    public static function studyMonths(Project $project): int
    {
        return max(1, (int) ($project->getOriginal('duration_months') ?: $project->duration_months ?: 60));
    }

    /**
     * How long a plan's rent is counted, from its first rent month: the typed number, else the study duration.
     * Never shorter than letting all the units plus one full year (the valuation uses that year).
     */
    public static function duration(Project $project, array $plan): int
    {
        $typed = (int) ($plan['rent_duration_months'] ?? 0);

        return min(self::MAX_DURATION, max($typed > 0 ? $typed : self::studyMonths($project), self::minDuration($plan)));
    }

    public static function minDuration(array $plan): int
    {
        return max(1, (int) ($plan['leasing_period_months'] ?? 1)) + 12;
    }

    public static function computeFrom(Project $project, array $inventory, array $plan, ?array $progress = null): array
    {
        $plan = $plan + RentPlan::defaults();
        [$lines, $rows, $counts] = self::lines($inventory['unit_types'], (array) $plan['unit_rows']);
        [$start, $pending, $constructionEnd] = self::rentStart($plan, $progress);

        $result = RentPlanEngine::compute([
            'start_month'      => $project->start_month?->format('Y-m') ?? now()->format('Y-m'),
            'duration_months'  => self::studyMonths($project),
            'rent_months'      => self::duration($project, $plan),
            'rent_start'       => $start,
            'period'           => (int) $plan['leasing_period_months'],
            'spread'           => (string) $plan['spread'],
            'lease_months'     => max(1, (int) $plan['lease_years']) * 12,
            'increase_percent' => (float) $plan['rent_increase_percent'],
            'collection'       => (string) $plan['collection'],
            'insurance_months' => (float) $plan['insurance_months'],
            'lines'            => $lines,
        ]);

        return [
            'rent_months'        => self::duration($project, $plan),
            'rows'               => $rows,
            'counts'             => $counts,
            'start_pending'      => $pending,
            'construction_end'   => $constructionEnd,
        ] + $result;
    }

    /**
     * One line per unit type that is rented: how many units and the monthly rent of one.
     *
     * @return array{0: array, 1: array, 2: array} lines, per-row figures (by key), totals
     */
    public static function lines(array $types, array $typedRows): array
    {
        $typed = [];
        foreach ($typedRows as $r) {
            $typed[(string) ($r['key'] ?? '')] = $r;
        }

        $lines = [];
        $rows = [];
        $counts = ['units_available' => 0, 'units_rent' => 0, 'area_rent' => 0.0, 'units_without_rent' => 0, 'units_sold' => 0, 'units_frozen' => 0];

        foreach ($types as $t) {
            $r = $typed[$t['key']] ?? [];
            $v = $r['units_for_rent'] ?? null;
            $units = ($v === null || $v === '') ? $t['for_rent'] : max(0, min((int) $t['for_rent'], (int) $v));
            $rent = self::unitRent($t, $r);

            $counts['units_available'] += $t['for_rent'];
            $counts['units_sold'] += $t['sold'];
            $counts['units_frozen'] += $t['frozen'];
            $counts['units_rent'] += $units;
            $counts['area_rent'] += $units * $t['saleable_area_sqm'];
            if ($units > 0 && $rent <= 0) {
                $counts['units_without_rent'] += $units;
            }

            $rows[$t['key']] = ['units' => $units, 'rent_per_unit' => round($rent, 2), 'monthly' => round($units * $rent, 2)];
            if ($units > 0 && $rent > 0) {
                $lines[] = ['label' => $t['unit_name'], 'units' => (float) $units, 'rent' => $rent];
            }
        }
        $counts['area_rent'] = round($counts['area_rent'], 2);

        return [$lines, $rows, $counts];
    }

    /** The monthly rent of ONE unit: the rent typed per unit, else the rent per m² × its area, else 0. */
    public static function unitRent(array $type, array $row): float
    {
        $perUnit = (float) ($row['rent_per_unit'] ?? 0);
        if ($perUnit > 0) {
            return $perUnit;
        }

        return max(0.0, (float) ($row['rent_per_sqm'] ?? 0)) * (float) $type['saleable_area_sqm'];
    }

    /**
     * The month the rent starts: the month the construction of the phase reaches 100% + the typed wait.
     *
     * @param  ?array  $progress  the phase's cumulative construction % by month, or null when no construction plan covers it
     * @return array{0: int, 1: bool, 2: ?int} start month, whether it is only a stand-in (no construction end known), the month construction ends
     */
    public static function rentStart(array $plan, ?array $progress = null): array
    {
        $after = max(0, (int) ($plan['rent_start_after'] ?? 0));
        $end = $progress !== null ? ConstructionPlanEngine::monthReaching($progress, 100.0) : null;

        if ($end === null) {
            return [$after, true, null];
        }

        return [$end + $after, false, $end];
    }
}
