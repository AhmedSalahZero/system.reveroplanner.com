<?php

namespace Tests\Support;

use App\Models\Project;
use App\Models\ProjectBuilding;

// ══════════════════════════════════════════════════════════════════
//  BuildsGoldenStudy — fills a study the way a person does: every step is
//  sent to the real form of its page and must be accepted. Nothing of the study is
//  written straight into the database; only the company's settings lists are.
//
//  Every value that has a default on the screen is written out here, so a golden number
//  never depends on a default nobody noticed.
// ══════════════════════════════════════════════════════════════════
trait BuildsGoldenStudy
{
    use MakesAccounts, MakesTenantData;

    /** The Sales Plan page as it opens, written out. */
    private const SALES = [
        'name' => 'Sales plan 1', 'pricing_mode' => 'unit', 'launch_mode' => 'date', 'launch_progress_percent' => 0, 'launch_wait_months' => 0,
        'phase_start_month' => 0, 'sales_start_after' => 0, 'sales_period_months' => 1, 'spread' => 'even', 'yearly_percents' => [],
        'sell_through_percent' => 100, 'price_rise_percent' => 0, 'price_rise_every_months' => 12,
        'agent_percent' => 0, 'agent_base' => 'sales', 'agent_pay' => 'monthly', 'unit_rows' => [],
    ];

    /** @var array<string, int> ids of the company's settings lists */
    protected array $lists = [];

    protected function goldenAccount(): void
    {
        $company = $this->makeCompany();
        $this->actingAs($this->makeUser('company_admin', $company));
        $cid = ['company_id' => $company->id];
        $this->lists = [
            'floor' => $this->insertRow('floor_types', $cid + ['name' => 'Typical floor']),
            'residential' => $this->insertRow('property_types', $cid + ['name' => 'Flat', 'category' => 'residential']),
            'commercial' => $this->insertRow('property_types', $cid + ['name' => 'Shop', 'category' => 'commercial']),
            'activity' => $this->insertRow('construction_activities', $cid + ['name' => 'Building works']),
        ];
        foreach (['cost_of_service', 'other_opex', 'marketing_expenses', 'sales_expenses', 'general_expense'] as $center) {
            $this->lists[$center] = $this->insertRow('expense_items', $cid + ['name' => "Item $center", 'cost_center' => $center]);
        }
    }

    /** Send a form and insist that it was accepted. */
    protected function submit(string $method, string $route, array $params, array $data): void
    {
        $this->{$method}(route($route, $params), $data)->assertSessionHasNoErrors()->assertRedirect();
    }

    protected function saveStudy(array $info = []): int
    {
        $this->submit('post', 'projects.store', [], $this->projectPayload($info + ['tax_payment_month' => 4]));

        return (int) Project::query()->max('id');
    }

    /** One property whose single floor holds exactly the given units. $units: list of [name, count, area, extra?]. */
    protected function saveProperty(int $id, array $units, string $use = 'residential', array $over = []): int
    {
        $area = array_sum(array_map(fn ($u) => $u[1] * $u[2], $units));
        $base = ['name' => 'Tower', 'categories' => [$use], 'plot_area_sqm' => $area, 'count' => 1, 'permitted_construction_percent' => 100];
        $this->submit('post', 'projects.buildings.store', [$id], $over + $base);
        $building = (int) ProjectBuilding::query()->max('id');
        $this->submit('put', 'projects.buildings.update', [$id, $building], $over + $base + $this->oneFloor($units, $use));

        return $building;
    }

    protected function saveLand(int $id, float $area, float $cost, array $terms = []): void
    {
        $this->submit('put', 'projects.land.update', [$id], ['land_area_sqm' => $area]);
        $this->submit('put', 'projects.land-cost.update', [$id], [
            'pay_cash' => true, 'pay_units' => false, 'pay_sales' => false,
            'lands' => [$terms + [
                'key' => 'project', 'total_land_cost' => $cost, 'land_purchase_month_offset' => 0,
                'payment_mode' => 'cash', 'cash_month_offset' => 0,
            ]],
        ]);
    }

    protected function saveSetup(int $id, array ...$expenses): void
    {
        $this->submit('put', 'projects.setup-expenses.update', [$id], ['expenses' => array_map(fn ($e) => $e + [
            'name' => 'Permits', 'month_offset' => 0, 'payment_mode' => 'cash', 'cash_month_offset' => 0,
        ], $expenses)]);
    }

    protected function savePrice(int $id, string $unit, float $area, float $perMetre, string $use = 'residential', array $over = []): void
    {
        $this->submit('post', 'projects.price-cards.store', [$id], $over + [
            'unit_name' => $unit, 'floor_type_id' => $this->lists['floor'], 'project_type' => $use, 'saleable_area_sqm' => $area,
            'selling_structure' => 'per_floor', 'pricing_method' => 'direct', 'manual_price_per_sqm' => $perMetre,
        ]);
    }

    protected function saveInstallmentPlan(array $plan): int
    {
        $this->submit('post', 'installment-plans.store', [], $plan + ['name' => 'Plan ' . uniqid()]);

        return (int) \App\Models\InstallmentCollectionPlan::query()->max('id');
    }

    /** The key the Sales Plan and Rent Plan pages use for a unit type, read from the page. */
    protected function unitKey(int $id, string $unit): string
    {
        $phases = $this->get(route('projects.sales-plan.edit', $id))->assertOk()->viewData('page')['props']['phases'];
        foreach (json_decode(json_encode($phases), true) as $phase) {
            foreach ($phase['inventory']['unit_types'] as $t) {
                if ($t['unit_name'] === $unit) {
                    return $t['key'];
                }
            }
        }
        $this->fail("no unit type $unit on the Sales Plan page");
    }

    protected function saveSales(int $id, array $plan, ?int $phase = null): void
    {
        $this->savePhaseSales($id, [(int) $phase => [$plan]]);
    }

    protected function saveRent(int $id, array $plan, ?int $phase = null): void
    {
        $this->submit('put', 'projects.rent-plan.update', [$id], ['phases' => [['phase_id' => $phase, 'plan' => $plan + [
            'name' => 'Rent plan 1', 'rent_start_after' => 0, 'leasing_period_months' => 1, 'rent_duration_months' => 24, 'spread' => 'even',
            'collection' => 'monthly', 'lease_years' => 1, 'insurance_months' => 0, 'rent_increase_percent' => 0, 'unit_rows' => [],
        ]]]]);
    }

    protected function saveConstruction(int $id, array ...$plans): void
    {
        $this->submit('put', 'projects.construction.update', [$id], ['plans' => array_map(fn ($p) => $p + [
            'kind' => 'building', 'construction_activity_id' => $this->lists['activity'], 'scope' => 'phase', 'compound_land_id' => null,
            'allocation_base' => 'bua', 'manual_split' => [], 'cost_mode' => 'lump_sum', 'contingency_percent' => 0, 'inflation_percent' => 0,
            'start_month' => 0, 'curve' => 'even', 'down_percent' => 20, 'balance_rows' => [['percent' => 80, 'days' => 30]],
            'retention_percent' => 0, 'retention_release_months' => 0, 'adjust_prices' => false, 'adjust_weights' => [],
        ], $plans)]);
    }

    protected function saveSoftCosts(int $id, array ...$plans): void
    {
        $this->submit('put', 'projects.soft-costs.update', [$id], ['plans' => array_map(fn ($p) => $p + [
            'expense_item_id' => $this->lists[$p['category']], 'scope' => 'phase', 'compound_land_id' => null, 'allocation_base' => 'bua',
            'manual_split' => [], 'start_month' => 0, 'payment_mode' => $p['category'] === 'cost_of_service' ? 'cash' : 'monthly',
            'payment_rows' => [], 'applies_to' => 'both',
        ], $plans)]);
    }

    protected function saveFunding(int $id, array $terms = []): void
    {
        $this->submit('put', 'projects.funding.update', [$id], $terms + [
            'loan_percent' => 0, 'cushion_percent' => 0, 'equity_month_offset' => 0, 'loan_annual_rate' => 0, 'loan_term_months' => 12,
            'loan_installment_interval' => 'monthly', 'loan_disbursement_month_offset' => 0, 'loan_schedule_type' => 'normal',
            'loan_grace_months' => 0, 'loan_step_pct' => 0, 'loan_step_interval' => 'annual', 'loan_payment_timing' => 'end', 'loan_rate_changes' => [],
        ]);
    }

    protected function saveValuation(int $id, float $costOfEquity, float $capRate): void
    {
        $this->submit('put', 'projects.valuation.update', [$id], ['cost_of_equity' => $costOfEquity, 'cap_rate' => $capRate]);
    }

    // ── a compound: phases, each with its own land and properties ──

    /** @return int the id of the new phase */
    protected function savePhase(int $id, string $name, float $area): int
    {
        $this->submit('post', 'projects.compound-lands.store', [$id], ['name' => $name, 'land_area_sqm' => $area]);

        return (int) \App\Models\CompoundLand::query()->max('id');
    }

    /** As saveProperty(), inside a phase. */
    protected function savePhaseProperty(int $id, int $phase, array $units, string $use = 'residential', array $over = []): int
    {
        $area = array_sum(array_map(fn ($u) => $u[1] * $u[2], $units));
        $base = ['name' => "Tower $phase", 'categories' => [$use], 'plot_area_sqm' => $area, 'count' => 1, 'permitted_construction_percent' => 100];
        $this->submit('post', 'projects.compound-lands.buildings.store', [$id, $phase], $over + $base);
        $building = (int) \App\Models\CompoundBuilding::query()->max('id');
        $this->submit('put', 'projects.compound-lands.buildings.update', [$id, $phase, $building], $over + $base + $this->oneFloor($units, $use));

        return $building;
    }

    private function oneFloor(array $units, string $use): array
    {
        return ['selling_structure' => 'per_floor', 'building_unit' => null, 'floors' => [[
            'floor_type_id' => $this->lists['floor'], 'count' => 1, 'construction_percent' => 100, 'categories' => [$use],
            'saleable_conversion_mode' => 'markup', 'saleable_conversion_value' => 0,
            'units' => array_map(fn ($u) => ($u[3] ?? []) + [
                'category' => $use, 'property_type_id' => $this->lists[$use], 'name' => $u[0], 'count' => $u[1], 'saleable_area_sqm' => $u[2],
            ], $units),
        ]]];
    }

    /** Every phase's sales plans together, the way the page sends them. $phases: phase id => list of plans. */
    protected function savePhaseSales(int $id, array $phases): void
    {
        $this->submit('put', 'projects.sales-plan.update', [$id], ['phases' => array_map(fn ($phase, $plans) => [
            'phase_id' => $phase ?: null, 'plans' => array_map(fn ($p) => $p + self::SALES, $plans),
        ], array_keys($phases), $phases)]);
    }
}
