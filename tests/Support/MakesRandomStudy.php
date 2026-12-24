<?php

namespace Tests\Support;

use Random\Engine\Mt19937;
use Random\Randomizer;

// ══════════════════════════════════════════════════════════════════
//  MakesRandomStudy — a study with random but realistic values, typed through the real forms.
//  The same seed always gives the same study, so a failure can be repeated.
//
//  It returns what was typed, added up here: the statements must agree with it.
//  $prices, $works and $rest multiply the selling prices, the building cost and every other amount; nothing else changes.
// ══════════════════════════════════════════════════════════════════
trait MakesRandomStudy
{
    use BuildsGoldenStudy;

    /** @return array{id: int, start: string, sales: float, deposit: float, land: float, setup: float, construction: float, soft: float, general: float, rent: float, loan: bool, tax: float, says: string} */
    protected function randomStudy(int $seed, float $prices = 1, float $works = 1, float $rest = 1, array $funding = []): array
    {
        $dice = new Randomizer(new Mt19937($seed));
        $pick = fn (array $of) => $of[$dice->getInt(0, count($of) - 1)];
        $between = fn (int $low, int $high, int $step = 1) => $low + $step * $dice->getInt(0, intdiv($high - $low, $step));

        $this->goldenAccount();
        $phases = $between(1, 3);
        $typed = ['sales' => 0.0, 'deposit' => 0.0, 'land' => 0.0, 'setup' => 0.0, 'construction' => 0.0, 'soft' => 0.0, 'general' => 0.0, 'rent' => 0.0];
        $start = sprintf('%d-%02d', $between(2026, 2028), $between(1, 12));
        $typed += ['start' => $start, 'tax' => $pick([0, 20, 22.5, 25])];
        $years = $between(2, 5);
        $id = $this->saveStudy(['start_month' => $start, 'duration_years' => $years, 'corporate_tax_rate' => $typed['tax'],
            'setup_type' => $phases > 1 ? 'compound' : 'single_building']);

        // ── the way the customers pay: signing, quarterly installments, sometimes a maintenance deposit and a part at delivery ──
        $signing = $pick([10, 20, 30]);
        $maintenance = $pick([0, 5, 8]);
        $delivery = $pick([0, 25, 40]);
        $plan = $this->saveInstallmentPlan([
            'signing_pct' => $signing, 'signing_month' => 0,
            'installment_rows' => [['pct' => (100 - $signing - $maintenance - $delivery) / 8, 'count' => 8, 'start_month' => $between(1, 6), 'interval' => $pick(['monthly', 'quarterly'])]],
            'has_maintenance' => $maintenance > 0, 'maintenance_pct' => $maintenance, 'maintenance_start_month' => $between(6, 24), 'maintenance_count' => 1, 'maintenance_interval' => 'monthly',
            'has_delivery' => $delivery > 0, 'delivery_pct' => $delivery, 'delivery_start_month' => $between(12, 30), 'delivery_count' => 1, 'delivery_interval' => 'monthly',
        ]);

        $sales = $rents = $building = $lands = [];
        $withRent = $pick([true, false]);
        for ($p = 1; $p <= $phases; $p++) {
            [$count, $area, $price] = [$between(4, 40), $between(60, 240, 5), $between(9000, 60000, 500)];
            $kept = $withRent ? $between(1, 6) : 0;
            $value = $count * $area * $price;        // before any multiplying: the costs are a part of it
            $units = [["Flat $p", $count, $area]];
            $kept && $units[] = ["Rented flat $p", $kept, 100];
            if ($phases > 1) {
                $phase = $this->savePhase($id, "Phase $p", 5000);
                $this->savePhaseProperty($id, $phase, $units);
            } else {
                $phase = 0;
                $this->saveProperty($id, $units);
            }
            $this->savePrice($id, "Flat $p", $area, $price * $prices);
            $kept && $this->savePrice($id, "Rented flat $p", 100, $price * $prices);

            [$first, $months, $sold] = [$between(0, 18), $between(1, 24), $pick([60, 75, 80, 100])];
            [$rise, $every] = [$pick([0, 5, 10]), $pick([3, 6, 12])];
            $contracts = 0.0;
            for ($m = $first; $m < $first + $months; $m++) {
                $contracts += $value * $prices * $sold / 100 / $months * (1 + $rise / 100) ** intdiv($m, $every);
            }
            $typed['sales'] += $contracts * (1 - $maintenance / 100);
            $typed['deposit'] += $contracts * $maintenance / 100;
            $rows = [['key' => $this->unitKey($id, "Flat $p"), 'units_for_sale' => $count]];
            $kept && $rows[] = ['key' => $this->unitKey($id, "Rented flat $p"), 'units_for_sale' => 0];
            $sales[$phase] = [['sales_start_after' => $first, 'sales_period_months' => $months, 'sell_through_percent' => $sold, 'installment_plan_id' => $plan,
                'price_rise_percent' => $rise, 'price_rise_every_months' => $every, 'agent_percent' => $pick([0, 2, 5]), 'agent_base' => $pick(['sales', 'cash']),
                'agent_pay' => $pick(['monthly', 'quarterly']), 'unit_rows' => $rows]];
            if ($kept) {
                $length = $between(24, 60, 12);
                $rent = $between(8000, 40000, 1000) * $rest;
                $typed['rent'] += $kept * $rent * $length;
                $rents[] = ['phase_id' => $phase ?: null, 'plan' => ['name' => "Rent $p", 'rent_start_after' => $between(0, 6), 'leasing_period_months' => 1,
                    'rent_duration_months' => $length, 'spread' => 'even', 'collection' => $pick(['monthly', 'quarterly']), 'lease_years' => 1, 'insurance_months' => $pick([0, 1, 2]),
                    'rent_increase_percent' => 0, 'unit_rows' => [['key' => $this->unitKey($id, "Rented flat $p"), 'units_for_rent' => $kept, 'rent_per_unit' => $rent]]]];
            }

            $cost = round($value * $between(25, 45) / 100) * $works;
            $down = $pick([0, 10, 25]);
            $typed['construction'] += $cost;
            $building[] = ['compound_land_id' => $phase ?: null, 'rate' => $cost, 'start_month' => $between(0, 9), 'duration_months' => $between(6, 30),
                'curve' => $pick(['even', 's_curve', 'front', 'back']), 'down_percent' => $down, 'balance_rows' => [['percent' => 100 - $down, 'days' => $pick([0, 30, 45, 60])]],
                'retention_percent' => $pick([0, 5, 10]), 'retention_release_months' => $pick([0, 6, 12])];

            $land = round($value * $between(8, 25) / 100) * $rest;
            $typed['land'] += $land;
            $terms = match ($pick(['cash', 'customized', 'loan'])) {
                'cash' => ['payment_mode' => 'cash', 'cash_month_offset' => $between(0, 3)],
                'customized' => ['payment_mode' => 'customized', 'customized_rows' => [
                    ['month_offset' => 0, 'percent' => 50, 'amount' => $land - floor($land / 2)], ['month_offset' => $between(6, 18), 'percent' => 50, 'amount' => floor($land / 2)]]],
                'loan' => ['payment_mode' => 'loan', 'loan_down_payment_percent' => $between(10, 50, 10), 'loan_annual_rate' => $between(12, 28), 'loan_term_months' => $between(12, 48, 12),
                    'loan_installment_interval' => $pick(['monthly', 'quarterly', 'semi_annual']), 'loan_disbursement_month_offset' => 0,
                    'loan_schedule_type' => $pick(['normal', 'variable', 'grace_cap', 'step_up']), 'loan_grace_months' => 6, 'loan_step_pct' => 5, 'loan_step_interval' => 'annual', 'loan_payment_timing' => $pick(['end', 'begin'])],
            };
            $lands[] = $terms + ['key' => $phase ? "phase-$phase" : 'project', 'total_land_cost' => $land, 'land_purchase_month_offset' => $between(0, 6), 'cash_month_offset' => 0];
        }
        if ($phases === 1) {
            $this->submit('put', 'projects.land.update', [$id], ['land_area_sqm' => 5000]);
        }
        $this->submit('put', 'projects.land-cost.update', [$id], ['pay_cash' => true, 'pay_units' => false, 'pay_sales' => false, 'lands' => $lands]);

        $typed['setup'] = $between(100000, 3000000, 50000) * $rest;
        $shares = [1 => [100], 2 => [35.5, 64.5], 3 => [33.33, 33.33, 33.34]][$phases];
        $this->saveSetup($id, ['amount' => $typed['setup'], 'month_offset' => $m = $between(0, 12), 'cash_month_offset' => $m + $between(0, 4)]
            + ($phases > 1 ? ['phase_shares' => array_map(fn ($phase, $share) => ['id' => $phase, 'share' => $share], array_keys($sales), $shares)] : []));
        $this->savePhaseSales($id, $sales);
        $rents && $this->submit('put', 'projects.rent-plan.update', [$id], ['phases' => $rents]);
        $this->saveConstruction($id, ...$building);

        [$design, $monthly, $length] = [$between(200000, 2000000, 100000) * $rest, $between(20000, 150000, 10000) * $rest, $between(6, 36)];
        $typed['soft'] = $design;
        $typed['general'] = $monthly * $length;
        $this->saveSoftCosts($id,
            ['category' => 'cost_of_service', 'scope' => 'project', 'amount_type' => 'lump_sum', 'amount' => $design, 'duration_months' => $between(1, 12), 'allocation_base' => $pick(['bua', 'units', 'sales'])],
            ['category' => 'general_expense', 'scope' => 'project', 'amount_type' => 'monthly', 'amount' => $monthly, 'duration_months' => $length,
                'payment_mode' => $pick(['monthly', 'quarterly_advance', 'annual_advance'])],
        );
        $percent = $pick([0, 30, 50, 70, 100]);
        $typed['loan'] = $percent > 0;
        $this->saveFunding($id, $funding + ['loan_percent' => $percent, 'cushion_percent' => $pick([0, 5, 10]), 'loan_annual_rate' => $between(12, 28), 'loan_term_months' => $between(12, 48, 6),
            'loan_installment_interval' => $pick(['monthly', 'quarterly', 'semi_annual']), 'loan_schedule_type' => $pick(['normal', 'variable', 'grace_cap', 'grace_no_cap', 'step_up']),
            'loan_grace_months' => 6, 'loan_step_pct' => 5, 'loan_payment_timing' => $pick(['end', 'begin'])]);
        $this->saveValuation($id, $between(15, 30), $between(7, 12));

        return ['id' => $id, 'says' => "seed $seed ($phases phase(s), $years years from $start, loan $percent%, " . ($rents ? 'with rent' : 'no rent') . ')'] + $typed;
    }
}
