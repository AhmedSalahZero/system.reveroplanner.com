<?php

namespace Tests\Support;

// ══════════════════════════════════════════════════════════════════
//  A study where nearly every line of every statement has money in it: two phases, flats sold and shops rented,
//  the landowner takes a part of the sales, a land loan and a development loan, tax, deposits, advance rent,
//  customers who still pay after the study ends. It is used to compare places, not to prove an amount.
// ══════════════════════════════════════════════════════════════════
trait BuildsCrowdedStudy
{
    use BuildsGoldenStudy;

    protected function crowdedStudy(): int
    {
        $this->goldenAccount();
        $id = $this->saveStudy(['name' => 'Palm Hills', 'setup_type' => 'compound', 'start_month' => '2026-11', 'duration_years' => 2, 'corporate_tax_rate' => 22.5,
            'project_types' => ['residential', 'commercial']]);
        $a = $this->savePhase($id, 'Phase A', 4000);
        $b = $this->savePhase($id, 'Phase B', 3000);
        $this->savePhaseProperty($id, $a, [['Flat', 21, 107.5]]);
        $this->savePhaseProperty($id, $b, [['Shop', 6, 63.25]], 'commercial');
        $this->savePhaseProperty($id, $b, [['Large flat', 9, 151]]);
        $this->submit('put', 'projects.land-cost.update', [$id], [
            'pay_cash' => true, 'pay_units' => false, 'pay_sales' => true, 'swaps' => [],
            'lands' => [
                ['key' => "phase-$a", 'total_land_cost' => 7300000, 'land_purchase_month_offset' => 0, 'payment_mode' => 'loan', 'loan_principal' => 7300000, 'loan_down_payment_percent' => 0,
                    'loan_annual_rate' => 21, 'loan_term_months' => 18, 'loan_grace_months' => 0, 'loan_installment_interval' => 'monthly', 'loan_schedule_type' => 'normal',
                    'loan_step_pct' => 0, 'loan_step_interval' => 'annual', 'loan_payment_timing' => 'end', 'loan_disbursement_month_offset' => 0, 'loan_rate_changes' => []],
                ['key' => "phase-$b", 'total_land_cost' => 3100000, 'land_purchase_month_offset' => 4, 'payment_mode' => 'cash', 'cash_month_offset' => 0],
            ],
            'shares' => [['phase_id' => null, 'percent' => 4]],
        ]);
        $this->saveSetup($id, ['amount' => 415000, 'month_offset' => 2, 'cash_month_offset' => 2, 'phase_shares' => [['id' => $a, 'share' => 60], ['id' => $b, 'share' => 40]]]);
        $this->savePrice($id, 'Flat', 107.5, 18350);
        $this->savePrice($id, 'Large flat', 151, 19770);
        $this->savePrice($id, 'Shop', 63.25, 52000, 'commercial');
        $plan = $this->saveInstallmentPlan([
            'signing_pct' => 15, 'signing_month' => 0, 'installment_rows' => [['pct' => 5, 'count' => 10, 'start_month' => 2, 'interval' => 'quarterly']],
            'has_delivery' => true, 'delivery_pct' => 30, 'delivery_start_month' => 14, 'delivery_count' => 1, 'delivery_interval' => 'monthly',
            'has_maintenance' => true, 'maintenance_pct' => 5, 'maintenance_start_month' => 14, 'maintenance_count' => 1, 'maintenance_interval' => 'monthly',
        ]);
        $this->savePhaseSales($id, [
            $a => [['name' => 'Flats', 'sales_start_after' => 1, 'sales_period_months' => 9, 'spread' => 's_curve', 'installment_plan_id' => $plan, 'agent_percent' => 2.5, 'price_rise_percent' => 7]],
            $b => [['name' => 'Large flats', 'sales_start_after' => 6, 'sales_period_months' => 7, 'installment_plan_id' => $plan, 'agent_percent' => 2,
                'unit_rows' => [['key' => $this->unitKey($id, 'Shop'), 'units_for_sale' => 0]]]],
        ]);
        $this->saveConstruction($id,
            ['compound_land_id' => $a, 'rate' => 13400000, 'duration_months' => 11, 'curve' => 's_curve'],
            ['compound_land_id' => $b, 'rate' => 9100000, 'start_month' => 4, 'duration_months' => 9, 'retention_percent' => 5, 'retention_release_months' => 6],
        );
        $this->saveSoftCosts($id,
            ['category' => 'cost_of_service', 'amount_type' => 'lump_sum', 'amount' => 610000, 'duration_months' => 8, 'scope' => 'project'],
            ['category' => 'marketing_expenses', 'amount_type' => 'monthly', 'amount' => 33000, 'duration_months' => 15, 'scope' => 'project'],
            ['category' => 'general_expense', 'amount_type' => 'monthly', 'amount' => 21000, 'duration_months' => 24, 'scope' => 'project', 'payment_mode' => 'quarterly_advance'],
        );
        $this->saveRent($id, ['rent_start_after' => 1, 'rent_duration_months' => 20, 'leasing_period_months' => 3, 'collection' => 'quarterly', 'insurance_months' => 2, 'rent_increase_percent' => 10,
            'unit_rows' => [['key' => $this->unitKey($id, 'Shop'), 'units_for_rent' => 6, 'rent_per_unit' => 27500]]], $b);
        $this->saveFunding($id, ['loan_percent' => 45, 'cushion_percent' => 5, 'loan_annual_rate' => 23, 'loan_term_months' => 14]);
        $this->saveValuation($id, 24, 11);

        return $id;
    }
}
