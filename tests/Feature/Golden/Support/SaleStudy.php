<?php

namespace Tests\Feature\Golden\Support;

use Tests\Oracle\Months;

// The study of G1 (its story is at the top of SaleStudyTest), used again with a loan by DevelopmentLoanTest.
trait SaleStudy
{
    protected function saleStudy(float $tax, array $funding = []): int
    {
        $this->goldenAccount();
        $id = $this->saveStudy(['start_month' => '2027-01', 'duration_years' => 2, 'corporate_tax_rate' => $tax]);
        $this->saveLand($id, 1000, 1200000);
        $this->saveProperty($id, [['Flat', 10, 100]]);
        $this->saveSetup($id, ['amount' => 100000]);
        $this->savePrice($id, 'Flat', 100, 10000);
        $plan = $this->saveInstallmentPlan([
            'signing_pct' => 10, 'signing_month' => 0,
            'installment_rows' => [['pct' => 10, 'count' => 4, 'start_month' => 3, 'interval' => 'quarterly']],
            'has_delivery' => true, 'delivery_pct' => 50, 'delivery_start_month' => 12, 'delivery_count' => 1, 'delivery_interval' => 'monthly',
        ]);
        $this->saveSales($id, ['sales_period_months' => 10, 'installment_plan_id' => $plan, 'agent_percent' => 2]);
        $this->saveConstruction($id, ['rate' => 4000000, 'duration_months' => 10]);
        $this->saveSoftCosts($id, ['category' => 'general_expense', 'amount_type' => 'monthly', 'amount' => 10000, 'duration_months' => 24]);
        $this->saveFunding($id, $funding);
        $this->saveValuation($id, 20, 9);

        return $id;
    }

    protected function collections(): Months
    {
        $in = Months::make();
        for ($sale = 0; $sale <= 9; $sale++) {
            $in->at($sale, 100000)->at($sale + 3, 100000)->at($sale + 6, 100000)->at($sale + 9, 100000)->at($sale + 12, 100000 + 500000);
        }

        return $in;
    }

    protected function projectCash(float $tax = 0): Months
    {
        return $this->collections()
            ->at(0, -1200000)->at(0, -100000)
            ->at(0, -800000)->each(1, 10, -320000)
            ->each(0, 23, -10000)
            ->each(0, 9, -20000)
            ->at(27, -$tax);
    }
}
