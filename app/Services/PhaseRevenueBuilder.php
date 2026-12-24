<?php

// ═══════════════════════════════════════════════════════════
//  PhaseRevenueBuilder
//
//  Takes the result of SalesPlanService::computePhase(…, withCohorts: true) for ONE phase
//  (every sales plan of the phase) and the phase's construction progress, and hands them to
//  DeliveryRecognitionEngine: when each sale is delivered, the revenue, the customer advances
//  and the receivables, month by month.
//
//  It also says how much of the units for sale have been delivered by each month
//  (`delivered_share`, 0 to 1): the inventory cost of the delivered units leaves inventory by it.
//  What is not sold (sell-through below 100%) never reaches 1.
//
//  Pure arithmetic on plain arrays — no database.
// ═══════════════════════════════════════════════════════════

namespace App\Services;

class PhaseRevenueBuilder
{
    /**
     * @param  array   $phaseResult  SalesPlanService::computePhase()/computePhaseFrom() result, computed with cohorts
     * @param  ?array  $progress     the phase's cumulative construction % by month, or null when no construction plan covers it
     * @param  int     $months       length of the study in months
     */
    public static function build(array $phaseResult, ?array $progress, int $months): array
    {
        $cohorts = [];
        $potentialTotal = 0.0;      // the worth of all the units of the plans, at today's prices, also of a plan that sells nothing
        foreach (($phaseResult['plans'] ?? []) as $planIndex => $r) {
            $potentialTotal += (float) ($r['potential_today'] ?? 0);
            foreach (($r['cohorts'] ?? []) as $c) {
                $c['plan'] = $planIndex;
                $cohorts[] = $c;
            }
        }

        $end = $progress !== null ? ConstructionPlanEngine::monthReaching($progress, 100.0) : null;

        $r = DeliveryRecognitionEngine::compute([
            'months' => max(1, $months),
            'construction_end' => $end,
            'cohorts' => $cohorts,
        ]);

        // the share of the units for sale that is delivered by the end of each month
        $step = array_fill(0, $r['months'], 0.0);
        foreach ($r['deliveries'] as $d) {
            if ($d['delivery_month'] < $r['months'] && $potentialTotal > 0) {
                $step[$d['delivery_month']] += $d['value_today'] / $potentialTotal;
            }
        }
        $run = 0.0;
        $share = array_map(function ($v) use (&$run) {
            $run += $v;

            return round(min(1.0, $run), 6);
        }, $step);

        // the agent commission of every sales plan of the phase, paid month by month
        $commission = array_fill(0, $r['months'], 0.0);
        foreach (($phaseResult['plans'] ?? []) as $plan) {
            foreach (($plan['agent_paid'] ?? []) as $m => $v) {
                if ($m < $r['months']) {
                    $commission[$m] += (float) $v;
                }
            }
        }
        $commission = array_map(fn ($v) => round($v, 2), $commission);

        return $r + ['commission' => $commission, 'construction_end' => $end, 'construction_linked' => $progress !== null, 'delivered_share' => $share, 'potential_today' => round($potentialTotal, 2)];
    }
}
