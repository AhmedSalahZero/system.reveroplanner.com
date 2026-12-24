<?php

// ═══════════════════════════════════════════════════════════
//  SoftCostPhaseSeries
//
//  SoftCostService gives the soft cost and expenses of the whole study, month by month, and
//  how each plan is shared between the phases (its `slices`). This turns that into one monthly
//  series PER PHASE, split in the two groups the accounting needs:
//    service  soft cost + other OPEX: part of the cost of the units (goes into inventory)
//    sga      marketing, sales and general expenses: expensed as they happen
//  `expense` is what is incurred (amortised), `cash` is what is paid.
//
//  Pure arithmetic on plain arrays — no database.
// ═══════════════════════════════════════════════════════════

namespace App\Services;

class SoftCostPhaseSeries
{
    /**
     * @param  array  $result  SoftCostService::compute() result
     * @return array<string, array{service_expense: float[], service_cash: float[], sga_expense: float[], sga_cash: float[]}>
     */
    public static function build(array $result, int $months): array
    {
        $months = max(1, $months);
        $blank = fn () => ['service_expense' => array_fill(0, $months, 0.0), 'service_cash' => array_fill(0, $months, 0.0),
            'sga_expense' => array_fill(0, $months, 0.0), 'sga_cash' => array_fill(0, $months, 0.0)];
        $out = [];

        foreach (($result['plans'] ?? []) as $p) {
            // the part charged on rent: an expense of its own phase, paid in the same month
            foreach (($p['rent_by_phase'] ?? []) as $phase => $byMonth) {
                $phase = (string) $phase;
                $out[$phase] ??= $blank();
                foreach ($byMonth as $m => $v) {
                    if ($m < $months) {
                        $out[$phase]['sga_expense'][$m] += (float) $v;
                        $out[$phase]['sga_cash'][$m] += (float) $v;
                    }
                }
            }

            $total = (float) ($p['sales_total'] ?? $p['total'] ?? 0);
            if ($total <= 0) {
                continue;
            }
            $group = SoftCostEngine::isService((string) ($p['category'] ?? '')) ? 'service' : 'sga';

            $byPhase = [];
            foreach (($p['slices'] ?? []) as $s) {
                $byPhase[(string) $s['phase']] = ($byPhase[(string) $s['phase']] ?? 0.0) + (float) $s['amount'];
            }
            foreach ($byPhase as $phase => $amount) {
                $share = $amount / $total;
                $out[$phase] ??= $blank();
                foreach (['expense', 'cash'] as $kind) {
                    foreach (($p[$kind] ?? []) as $m => $v) {
                        if ($m < $months) {
                            $out[$phase][$group . '_' . $kind][$m] += (float) $v * $share;
                        }
                    }
                }
            }
        }

        foreach ($out as $phase => $series) {
            foreach ($series as $k => $a) {
                $out[$phase][$k] = array_map(fn ($v) => round($v, 2), $a);
            }
        }

        return $out;
    }
}
