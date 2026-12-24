<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

// ══════════════════════════════════════════════════════════════════
//  BuildsFullCompany — a company with one of everything, typed through the real forms: a study of
//  separate buildings, a compound of two phases, a Quick Study, the settings lists, prices and people.
//
//  Every form that is sent is kept in $sent, so the security tests can send the same forms again with
//  another company's record in them, or with hostile values. Two companies built here send the same forms in
//  the same order: where the two differ, the value is a record number.
// ══════════════════════════════════════════════════════════════════
trait BuildsFullCompany
{
    use BuildsGoldenStudy {
        submit as private send;
    }

    /** @var list<array{method: string, route: string, params: array, data: array}> */
    protected array $sent = [];

    protected function submit(string $method, string $route, array $params, array $data): void
    {
        $this->sent[] = compact('method', 'route', 'params', 'data');
        $this->send($method, $route, $params, $data);
    }

    /**
     * @return array{admin: \App\Models\User, company: int, sent: list<array>, params: array<string, array<string, int|string>>}
     *         params: the records of the company by route parameter, for the study of buildings and for the compound
     */
    protected function fullCompany(string $tag): array
    {
        $this->sent = [];
        $this->goldenAccount();
        $admin = auth()->user();
        $company = (int) $admin->company_id;
        $last = fn (string $table) => (int) DB::table($table)->max('id');
        $list = $this->lists;

        // ── settings lists, prices, people ──
        foreach (['governmental-expense-types' => 'governmental_expense_types', 'service-types' => 'service_types', 'floor-types' => 'floor_types', 'construction-activities' => 'construction_activities'] as $route => $table) {
            $this->submit('post', "$route.store", [], ['name' => "$tag $route"]);
            $list[$table] = $last($table);
        }
        $this->submit('post', 'property-types.store', [], ['name' => "$tag villa", 'category' => 'residential']);
        $list['property_types'] = $last('property_types');
        $this->submit('post', 'expense-items.store', [], ['name' => "$tag cost", 'cost_center' => 'general_expense']);
        $list['expense_items'] = $last('expense_items');
        $plan = $this->saveInstallmentPlan(['name' => "$tag plan", 'signing_pct' => 20, 'signing_month' => 0, 'installment_rows' => [['pct' => 20, 'count' => 4, 'start_month' => 3, 'interval' => 'quarterly']]]);
        $this->submit('post', 'statistica.store', [], ['name' => "$tag steel", 'category' => 'commodities', 'unit' => 'EGP/ton', 'frequency' => 'monthly']);
        $series = $last('statistica_series');
        $this->submit('post', 'statistica.entries.store', [$series], ['entry_date' => '2026-01-01', 'value' => 38000]);
        $this->submit('post', 'statistica.entries.store', [$series], ['entry_date' => '2026-02-01', 'value' => 39000]);
        $entry = $last('statistica_entries');
        $this->submit('post', 'company-users.store', [], ['name' => "$tag person", 'email' => uniqid('person') . '@example.test', 'role' => 'user',
            'password' => 'Str0ng-pass-9', 'password_confirmation' => 'Str0ng-pass-9']);
        $user = $last('users');
        auth()->setUser($admin);

        // ── a study of separate buildings ──
        $b = $this->saveStudy(['name' => "$tag buildings", 'setup_type' => 'multi_building', 'start_month' => '2026-01']);
        $this->saveLand($b, 2000, 5000000, ['payment_mode' => 'installments', 'installment_plan_id' => $plan, 'installment_start_month_offset' => 0]);
        $building = $this->saveProperty($b, [['Flat', 10, 100], ['Rented flat', 4, 100]]);
        $this->submit('post', 'projects.buildings.to-bank', [$b, $building], []);
        $bank = $last('property_banks');
        $this->submit('post', 'projects.buildings.from-bank', [$b], ['property_bank_id' => $bank, 'count' => 1]);
        $this->savePrice($b, 'Flat', 100, 20000);
        $card = $last('price_cards');
        $this->submit('post', 'projects.price-factors.store', [$b], ['name' => 'Steel', 'unit' => 'ton', 'statistica_series_id' => $series, 'base_price' => 38000, 'base_date' => '2026-01-01', 'tolerance_percent' => 5]);
        $factor = $last('price_adjustment_factors');
        $this->saveSetup($b, ['amount' => 400000, 'governmental_expense_type_id' => $list['governmental_expense_types'], 'payment_mode' => 'installments', 'installment_plan_id' => $plan, 'installment_start_month_offset' => 0]);
        [$flat, $rented] = [$this->unitKey($b, 'Flat'), $this->unitKey($b, 'Rented flat')];
        $sales = ['sales_period_months' => 6, 'installment_plan_id' => $plan, 'building_ids' => [$building], 'unit_rows' => [['key' => $flat, 'units_for_sale' => 10], ['key' => $rented, 'units_for_sale' => 0]],
            'property_rows' => [['building_id' => $building, 'sale_percent' => 100, 'price_per_sqm' => 20000]]];
        $this->saveSales($b, $sales);
        $this->saveSales($b, ['id' => $sale = $last('sales_plans')] + $sales);
        $rent = ['unit_rows' => [['key' => $rented, 'units_for_rent' => 4, 'rent_per_unit' => 15000]]];
        $this->saveRent($b, $rent);
        $this->saveRent($b, ['id' => $rentPlan = $last('rent_plans')] + $rent);
        $works = ['rate' => 12000000, 'duration_months' => 10, 'scope' => 'property', 'building_id' => $building, 'adjust_prices' => true, 'adjust_weights' => [['factor_id' => $factor, 'weight' => 40]]];
        $this->saveConstruction($b, $works);
        $this->saveConstruction($b, ['id' => $last('construction_plans')] + $works);
        $soft = ['category' => 'general_expense', 'amount_type' => 'monthly', 'amount' => 50000, 'duration_months' => 12, 'scope' => 'property', 'building_id' => $building];
        $this->saveSoftCosts($b, $soft);
        $this->saveSoftCosts($b, ['id' => $softPlan = $last('soft_cost_plans')] + $soft);
        $this->submit('put', 'projects.land-use.update', [$b], ['rows' => [['category' => 'residential', 'land_share_percent' => 100, 'construction_percent' => 100, 'max_floors' => 5, 'count_basements' => false, 'count_roofs' => false, 'planned_bua' => 2000, 'planned_sellable' => 1400]]]);
        $this->saveFunding($b, ['loan_percent' => 40, 'loan_annual_rate' => 20, 'loan_term_months' => 24, 'loan_rate_changes' => [['month' => '2026-09', 'rate' => 22]]]);
        $this->saveValuation($b, 20, 9);

        // ── a compound of two phases, with a landowner ──
        $c = $this->saveStudy(['name' => "$tag compound", 'setup_type' => 'compound', 'start_month' => '2026-01']);
        [$one, $two] = [$this->savePhase($c, "$tag one", 2000), $this->savePhase($c, "$tag two", 1000)];
        $tower = $this->savePhaseProperty($c, $one, [['Flat', 10, 100]]);
        $this->savePhaseProperty($c, $two, [['Studio', 10, 50]]);
        $this->submit('post', 'projects.compound-lands.buildings.from-bank', [$c, $two], ['property_bank_id' => $bank, 'count' => 1]);
        $cash = ['payment_mode' => 'cash', 'cash_month_offset' => 0, 'land_purchase_month_offset' => 0];
        $this->submit('put', 'projects.land-cost.update', [$c], ['pay_cash' => true, 'pay_units' => true, 'pay_sales' => true,
            'lands' => [['key' => "phase-$one", 'total_land_cost' => 3000000] + $cash, ['key' => "phase-$two", 'total_land_cost' => 1000000] + $cash],
            'swaps' => [['building_id' => $tower, 'unit_name' => 'Flat', 'floor_type_id' => $this->lists['floor'], 'project_type' => 'residential', 'saleable_area_sqm' => 100, 'units' => 2]],
            'shares' => [['phase_id' => $two, 'percent' => 5]]]);
        $this->saveSetup($c, ['amount' => 300000, 'phase_shares' => [['id' => $one, 'share' => 60], ['id' => $two, 'share' => 40]]]);
        $this->savePrice($c, 'Flat', 100, 15000);
        $this->savePrice($c, 'Studio', 50, 18000);
        $this->savePhaseSales($c, [$one => [['sales_period_months' => 6]], $two => [['sales_period_months' => 6]]]);
        $split = [$one => 70, $two => 30];
        $this->saveConstruction($c, ['compound_land_id' => $one, 'rate' => 5000000, 'duration_months' => 8],
            ['kind' => 'service', 'service_name' => 'Roads', 'scope' => 'project', 'allocation_base' => 'manual', 'manual_split' => $split, 'rate' => 1000000, 'duration_months' => 4]);
        $this->saveSoftCosts($c, ['category' => 'cost_of_service', 'compound_land_id' => $two, 'amount_type' => 'lump_sum', 'amount' => 500000, 'duration_months' => 5]);
        $this->saveFunding($c);

        // ── a Quick Study ──
        $this->submit('post', 'quick-studies.store', [], ['name' => "$tag quick"]);
        $quick = $last('projects');
        $inputs = $this->get(route('quick-studies.edit', $quick))->assertOk()->viewData('page')['props']['inputs'];
        $this->submit('put', 'quick-studies.update', [$quick], ['inputs' => json_decode(json_encode($inputs), true)]);

        $same = ['type' => null, 'installmentPlan' => $plan, 'propertyBank' => $bank, 'activity' => $list['construction_activities'], 'item' => $list['expense_items'],
            'series' => $series, 'entry' => $entry, 'user' => $user, 'company' => $company, 'report' => 'schedule'];

        return ['admin' => $admin, 'company' => $company, 'sent' => $this->sent, 'lists' => $list, 'params' => [
            'buildings' => $same + ['project' => $b, 'building' => $building, 'priceCard' => $card, 'factor' => $factor, 'salesPlan' => $sale, 'rentPlan' => $rentPlan, 'softCostPlan' => $softPlan],
            'compound' => $same + ['project' => $c, 'land' => $one, 'building' => $tower],
            'quick' => ['project' => $quick] + $same,
        ]];
    }
}
