<?php

namespace Tests\Feature\Golden;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Oracle\Months;
use Tests\Support\BuildsGoldenStudy;
use Tests\Support\ReadsStatements;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  Golden study G10 — how the land and the permits are paid.
//
//  The two pages count the payment months from different days, and say so next to each month:
//    land      from the month the land is bought ("Relative to the land purchase date above")
//    permits   from the first month of the study
// ══════════════════════════════════════════════════════════════════
class PaymentTermsStudyTest extends TestCase
{
    use BuildsGoldenStudy, ReadsStatements, RefreshDatabase;

    private function study(): int
    {
        $this->goldenAccount();

        return $this->saveStudy(['start_month' => '2026-01', 'duration_years' => 3, 'corporate_tax_rate' => 0]);
    }

    /** 20% at once, then 80% in 4 payments, one every 3 months from the 3rd. */
    private function installments(): int
    {
        return $this->saveInstallmentPlan(['signing_pct' => 20, 'signing_month' => 0, 'installment_rows' => [['pct' => 20, 'count' => 4, 'start_month' => 3, 'interval' => 'quarterly']]]);
    }

    /** What each way of paying 1,000,000 gives, in months after the month it is counted from. */
    private static function shapes(): array
    {
        return [
            'cash' => [['payment_mode' => 'cash', 'cash_month_offset' => 0], [0 => 1000000]],
            'installments' => [['payment_mode' => 'installments'], [0 => 200000, 3 => 200000, 6 => 200000, 9 => 200000, 12 => 200000]],
            'own payments' => [['payment_mode' => 'customized', 'customized_rows' => [['month_offset' => 0, 'amount' => 300000], ['month_offset' => 5, 'amount' => 700000]]], [0 => 300000, 5 => 700000]],
        ];
    }

    public static function modes(): array
    {
        return ['cash' => ['cash'], 'installments' => ['installments'], 'own payments' => ['own payments']];
    }

    private function terms(string $mode): array
    {
        [$terms] = self::shapes()[$mode];

        return $terms + ($mode === 'installments' ? ['installment_plan_id' => $this->installments(), 'installment_start_month_offset' => 0] : []);
    }

    private function paid(string $mode, int $from): array
    {
        $months = Months::make();
        foreach (self::shapes()[$mode][1] as $after => $amount) {
            $months->at($from + $after, -$amount);
        }

        return $months->take(36);
    }

    #[DataProvider('modes')]
    public function test_the_land_is_paid_from_the_month_it_is_bought(string $mode): void
    {
        $id = $this->study();
        $this->saveLand($id, 1000, 1000000, ['land_purchase_month_offset' => 4] + $this->terms($mode));

        $this->assertMonths($this->paid($mode, 4), $this->row($this->cashFlow($id), 'land'), 'land');
        $this->assertBalances($this->balanceSheet($id));
    }

    #[DataProvider('modes')]
    public function test_permits_of_the_first_month(string $mode): void
    {
        $id = $this->study();
        $this->saveSetup($id, ['amount' => 1000000] + $this->terms($mode));

        $this->assertMonths($this->paid($mode, 0), $this->row($this->cashFlow($id), 'setup'), 'permits');
    }

    // Permits due in month 6. The page shows "Jul 2026" (month 6) next to the payment month 6 as well.
    #[DataProvider('modes')]
    public function test_permits_of_a_later_month_are_paid_in_the_month_the_page_shows(string $mode): void
    {
        $id = $this->study();
        $terms = $this->terms($mode);
        $terms = match ($mode) {
            'cash' => ['cash_month_offset' => 6] + $terms,
            'installments' => ['installment_start_month_offset' => 6] + $terms,
            'own payments' => ['customized_rows' => [['month_offset' => 6, 'amount' => 300000], ['month_offset' => 11, 'amount' => 700000]]] + $terms,
        };
        $this->saveSetup($id, ['amount' => 1000000, 'month_offset' => 6] + $terms);

        $this->assertMonths($this->paid($mode, 6), $this->row($this->cashFlow($id), 'setup'), 'permits');
    }

    // One land bought whole for two phases: 60% and 40% of its area.
    public function test_one_land_shared_between_the_phases(): void
    {
        $this->goldenAccount();
        $id = $this->saveStudy(['setup_type' => 'compound', 'start_month' => '2026-01', 'duration_years' => 1, 'corporate_tax_rate' => 0]);
        $this->submit('put', 'projects.compound-lands.mode', [$id], ['land_mode' => 'whole']);
        $phases = [];
        foreach (['A', 'B'] as $name) {
            $this->submit('post', 'projects.compound-lands.store', [$id], ['name' => $name]);
            $phases[$name] = (int) \App\Models\CompoundLand::query()->max('id');
        }
        $this->submit('put', 'projects.compound-lands.whole', [$id], ['land_area_sqm' => 3000]);
        $this->submit('put', 'projects.compound-lands.split', [$id], ['shares' => [['id' => $phases['A'], 'share' => 60], ['id' => $phases['B'], 'share' => 40]]]);
        foreach ($phases as $name => $phase) {
            $this->savePhaseProperty($id, $phase, [["Flat $name", 10, 100]]);
            $this->savePrice($id, "Flat $name", 100, 10000);
        }
        $this->submit('put', 'projects.land-cost.update', [$id], ['pay_cash' => true, 'pay_units' => false, 'pay_sales' => false,
            'lands' => [['key' => 'project', 'total_land_cost' => 1000001, 'land_purchase_month_offset' => 0, 'payment_mode' => 'cash', 'cash_month_offset' => 0]]]);
        $this->savePhaseSales($id, [$phases['A'] => [['sales_start_after' => 1]], $phases['B'] => [['sales_start_after' => 3]]]);

        $this->assertMonths([-1000001], $this->row($this->cashFlow($id), 'land'), 'land');
        $this->assertMonths([0, -600000.60, 0, -400000.40], $this->row($this->income($id), 'cost_of_sales'), 'cost of sales');
        $this->assertBalances($this->balanceSheet($id));

        // permits of month 2 paid 20% at once and the rest after 2 months: each phase pays its 75% / 25% in the same months
        $plan = $this->saveInstallmentPlan(['signing_pct' => 20, 'signing_month' => 0, 'installment_rows' => [['pct' => 80, 'count' => 1, 'start_month' => 2, 'interval' => 'monthly']]]);
        $this->saveSetup($id, ['amount' => 1000000, 'month_offset' => 2, 'payment_mode' => 'installments', 'installment_plan_id' => $plan, 'installment_start_month_offset' => 2,
            'phase_shares' => [['id' => $phases['A'], 'share' => 75], ['id' => $phases['B'], 'share' => 25]]]);
        $setup = \App\Services\StudyService::setupSchedule(\App\Models\Project::findOrFail($id));
        $this->assertMonths([0, 0, 150000, 0, 600000], $setup[$phases['A']]['cash'], 'permits of phase A');
        $this->assertMonths([0, 0, 50000, 0, 200000], $setup[$phases['B']]['cash'], 'permits of phase B');
        $this->assertMonths([0, 0, 750000], $setup[$phases['A']]['incurred'], 'permits of phase A, incurred');
    }

    /** One flat sold for 2,000,000 in month 0, and its building paid in month 1. */
    private function saleBeforeBuilding(float $cost): int
    {
        $id = $this->study();
        $this->saveProperty($id, [['Flat', 1, 100]]);
        $this->savePrice($id, 'Flat', 100, 20000);
        $this->saveSales($id, []);
        $this->saveConstruction($id, ['rate' => $cost, 'start_month' => 1, 'duration_months' => 1, 'down_percent' => 100, 'balance_rows' => []]);

        return $id;
    }

    // Money comes in before any is paid, so no yearly return exists (the page cannot say "−99.97% a year").
    public function test_no_return_is_shown_when_the_money_comes_in_first(): void
    {
        $cf = $this->cashFlow($this->saleBeforeBuilding(1000000));

        $this->assertMonths([2000000, -1000000], $this->row($cf, 'project_cash_flow'), 'project cash flow');
        $this->assertNull($cf['kpis']['project_irr']);
    }

    // The same sale, but the building costs 3,000,000: a loss of 1,000,000 cannot show a yearly return of +12,875%.
    public function test_no_return_is_shown_for_a_loss_whose_money_comes_in_first(): void
    {
        $cf = $this->cashFlow($this->saleBeforeBuilding(3000000));

        $this->assertMonths([2000000, -3000000], $this->row($cf, 'project_cash_flow'), 'project cash flow');
        $this->assertNull($cf['kpis']['project_irr']);
    }

    // The page needs the month of the first money of each payment plan: nothing at signing and the first installment after 6 months = 6.
    public function test_the_setup_page_knows_when_each_payment_plan_starts_to_pay(): void
    {
        $this->goldenAccount();
        $late = $this->saveInstallmentPlan(['signing_pct' => 0, 'signing_month' => 0, 'installment_rows' => [['pct' => 25, 'count' => 4, 'start_month' => 6, 'interval' => 'monthly']]]);
        $signing = $this->saveInstallmentPlan(['signing_pct' => 10, 'signing_month' => 0, 'installment_rows' => [['pct' => 90, 'count' => 1, 'start_month' => 6, 'interval' => 'monthly']]]);
        $id = $this->saveStudy(['start_month' => '2026-01', 'duration_years' => 3]);

        $plans = collect(json_decode(json_encode($this->get(route('projects.setup-expenses.edit', $id))->viewData('page')['props']['installmentPlans']), true))->keyBy('id');
        $this->assertSame([6, 0], [$plans[$late]['first_month'], $plans[$signing]['first_month']]);
    }
}
