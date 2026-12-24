<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Services\QuickStudyBuilder;
use App\Services\StudyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  QuickStudyTest — Quick Study: the saved list, building the hidden full study, and its results.
//
//  The worked study (everything simple, so the answer can be checked by hand):
//    one use, 1,200 m² saleable, 10 units, 10,000 a m², no price increase, all paid at the sale (down payment 100%)
//    sold evenly over 24 months; land 3,000,000 paid at once; construction 1,200 m² x 2,000 = 2,400,000, no
//    contingency or increase, paid at once over 6 months; no fees; no loan, no cushion, no tax, cost of equity 0%.
//  Cash in 12,000,000, cash out 5,400,000: 6,600,000 for the owners, and at a cost of equity of 0% that is the value.
// ══════════════════════════════════════════════════════════════════
class QuickStudyTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private function simple(array $over = []): array
    {
        $out = array_replace_recursive(QuickStudyBuilder::defaults(), [
            'name' => 'Simple', 'start' => '2027-01', 'years' => 2, 'sales_start' => 0, 'plot_area' => 1000, 'land_price' => 3000000,
            'land' => ['down' => 100, 'n' => 0],
            'uses' => [
                'res' => ['area' => 1200, 'unit_size' => 120, 'price' => 10000, 'infl' => 0, 'auto_sales' => true,
                    'cons' => ['built' => 0, 'eff' => 100, 'rate' => 2000, 'cont' => 0, 'infl' => 0, 'start' => 0, 'months' => 6, 'curve' => 'even', 'ret' => 0, 'ret_months' => 12]],
                'com' => ['area' => 0], 'adm' => ['area' => 0], 'med' => ['area' => 0],
            ],
            'tax' => 0, 'funding' => ['loan_pct' => 0, 'rate' => 0, 'term' => 0, 'cushion' => 0], 'valuation' => ['coe' => 0, 'cap_rate' => 9],
        ], $over);
        // lists are replaced, not merged: array_replace_recursive would keep the default rows after the typed ones
        $out['uses']['res']['cons']['pay'] = $over['uses']['res']['cons']['pay'] ?? [['p' => 100, 'days' => 0]];
        foreach ($over['uses'] ?? [] as $k => $u) {
            if (isset($u['cons']['pay'])) {
                $out['uses'][$k]['cons']['pay'] = $u['cons']['pay'];
            }
        }
        $out['lines'] = $over['lines'] ?? [];

        return $out;
    }

    private function account(): array
    {
        $company = $this->makeCompany();

        // every study sells with an installment plan of the company (the one made under Settings)
        $plan = $this->insertRow('installment_collection_plans', ['company_id' => $company->id, 'name' => 'Cash 100', 'signing_pct' => 100, 'signing_month' => 0, 'installment_rows' => json_encode([])]);

        return ['company' => $company, 'user' => $this->makeUser('company_admin', $company), 'plan' => $plan];
    }

    private function create(array $a, ?array $inputs = null): Project
    {
        $this->actingAs($a['user'])->post('/quick-studies', ['name' => 'Simple'])->assertRedirect();
        $project = Project::where('company_id', $a['company']->id)->where('is_quick', true)->latest('id')->firstOrFail();
        if ($inputs !== null) {
            $inputs['lines'] = $inputs['lines'] ?? [];
            foreach (['res', 'com', 'adm', 'med'] as $k) {
                $inputs['uses'][$k]['plan_id'] = $inputs['uses'][$k]['plan_id'] ?? $a['plan'];
            }
            $this->actingAs($a['user'])->put("/quick-studies/{$project->id}", ['inputs' => $inputs])->assertSessionHasNoErrors();
        }

        return $project->fresh();
    }

    // ── access ──
    public function test_only_the_owning_company_can_open_a_quick_study(): void
    {
        $a = $this->account();
        $project = $this->create($a);
        $stranger = $this->makeUser('company_admin', $this->makeCompany());

        \Illuminate\Support\Facades\Auth::forgetGuards();   // the helper above signed the owner in; a guest has no session
        $this->get('/quick-studies')->assertRedirect('/login');
        $this->get("/quick-studies/{$project->id}")->assertRedirect('/login');
        foreach (['', '/results'] as $tail) {
            $this->actingAs($stranger)->get("/quick-studies/{$project->id}{$tail}")->assertNotFound();
        }
        $this->actingAs($stranger)->put("/quick-studies/{$project->id}", ['inputs' => $this->simple()])->assertNotFound();
        $this->actingAs($stranger)->delete("/quick-studies/{$project->id}")->assertNotFound();
    }

    public function test_a_full_study_is_not_a_quick_study(): void
    {
        $a = $this->account();
        $id = $this->insertRow('projects', [
            'company_id' => $a['company']->id, 'name' => 'Full one', 'project_types' => json_encode(['residential']), 'setup_type' => 'single_building',
            'start_month' => '2026-01-01', 'duration_months' => 60, 'currency' => 'EGP',
        ]);
        $this->actingAs($a['user'])->get("/quick-studies/{$id}")->assertNotFound();
    }

    // ── the list ──
    public function test_a_new_quick_study_is_listed_there_and_not_in_the_full_study_list(): void
    {
        $a = $this->account();
        $this->actingAs($a['user'])->post('/quick-studies', ['name' => 'Zamalek plot'])->assertRedirect();
        $project = Project::where('is_quick', true)->firstOrFail();

        $this->assertSame('Zamalek plot', $project->name);
        $this->actingAs($a['user'])->get('/quick-studies')->assertOk()
            ->assertInertia(fn ($p) => $p->component('QuickStudies/Index')->has('studies', 1)->where('studies.0.id', $project->id)->where('studies.0.name', 'Zamalek plot'));
        $this->actingAs($a['user'])->get('/')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Projects/Index')->where('yearGroups', []));
    }

    public function test_the_study_starts_from_the_egypt_template_and_opens_with_its_inputs(): void
    {
        $a = $this->account();
        $project = $this->create($a);

        $this->actingAs($a['user'])->get("/quick-studies/{$project->id}")->assertOk()
            ->assertInertia(fn ($p) => $p->component('QuickStudies/Edit')
                ->where('project.id', $project->id)->where('inputs.uses.res.price', 65000)->where('inputs.uses.res.cons.rate', 14000)->where('inputs.tax', 22.5)
                ->has('inputs.lines', 12)->where('issues', []));
    }

    public function test_a_quick_study_can_be_deleted_and_the_companys_plans_stay(): void
    {
        $a = $this->account();
        $project = $this->create($a);

        $this->actingAs($a['user'])->delete("/quick-studies/{$project->id}")->assertRedirect('/quick-studies');

        $this->assertNull(Project::find($project->id));
        $this->assertSame(1, DB::table('installment_collection_plans')->where('id', $a['plan'])->count());      // a plan belongs to the company, not to the study
    }

    // ── building the hidden study ──
    public function test_calculate_builds_the_records_of_a_full_study(): void
    {
        $a = $this->account();
        $q = $this->simple(['lines' => [['name' => 'Brokerage', 'type' => 'setup', 'basis' => 'land_pct', 'value' => 2.5, 'vat' => 0, 'start' => 0, 'months' => 1],
            ['name' => 'Ads', 'type' => 'marketing', 'basis' => 'sales_pct', 'value' => 3, 'vat' => 0, 'start' => 0, 'months' => 1]]]);
        $project = $this->create($a, $q);
        $id = $project->id;

        $this->assertSame('Simple', $project->name);
        $this->assertSame(24, (int) $project->duration_months);
        $this->assertSame('2027-01', $project->start_month->format('Y-m'));
        $this->assertSame(1, DB::table('project_lands')->where('project_id', $id)->count());
        $this->assertEquals(3000000, DB::table('project_lands')->where('project_id', $id)->value('total_land_cost'));
        $this->assertSame(1, DB::table('project_buildings')->where('project_id', $id)->count());
        $this->assertSame(1, DB::table('price_cards')->where('project_id', $id)->count());
        $this->assertSame(1, DB::table('sales_plans')->where('project_id', $id)->count());
        $this->assertSame(1, DB::table('construction_plans')->where('project_id', $id)->count());
        $this->assertEquals(2400000, DB::table('construction_plans')->where('project_id', $id)->value('rate'));
        $this->assertSame('property', DB::table('construction_plans')->where('project_id', $id)->value('scope'));
        $this->assertSame(1, DB::table('project_setup_expenses')->where('project_id', $id)->count());
        $this->assertEquals(75000, DB::table('project_setup_expenses')->where('project_id', $id)->value('amount'));       // 2.5% of 3,000,000
        $this->assertSame(1, DB::table('soft_cost_plans')->where('project_id', $id)->count());
        $this->assertSame(1, DB::table('project_funding')->where('project_id', $id)->count());
        $this->assertSame(1, DB::table('project_valuation')->where('project_id', $id)->count());
        $units = DB::table('project_building_units')->get();
        $this->assertSame(10, (int) $units->sum('count'));
    }

    public function test_calculating_again_replaces_the_records_instead_of_piling_them_up(): void
    {
        $a = $this->account();
        $project = $this->create($a, $this->simple());
        $this->actingAs($a['user'])->put("/quick-studies/{$project->id}", ['inputs' => $this->simple(['land_price' => 4000000, 'uses' => [
            'res' => ['plan_id' => $a['plan']], 'com' => ['plan_id' => $a['plan']], 'adm' => ['plan_id' => $a['plan']], 'med' => ['plan_id' => $a['plan']],
        ]])])->assertSessionHasNoErrors();

        $id = $project->id;
        foreach (['project_lands', 'project_buildings', 'price_cards', 'sales_plans', 'construction_plans', 'project_funding', 'project_valuation'] as $t) {
            $this->assertSame(1, DB::table($t)->where('project_id', $id)->count(), $t);
        }
        $this->assertSame(1, DB::table('installment_collection_plans')->where('company_id', $a['company']->id)->count());    // no plan is made by a study
        $this->assertEquals(4000000, DB::table('project_lands')->where('project_id', $id)->value('total_land_cost'));
    }

    public function test_the_land_is_paid_by_its_instalments(): void
    {
        $a = $this->account();
        $project = $this->create($a, $this->simple(['land' => ['mode' => 'installments', 'down' => 40, 'n' => 3, 'every' => 3, 'grace' => 0]]));

        $rows = json_decode(DB::table('project_lands')->where('project_id', $project->id)->value('customized_rows'), true);
        $this->assertSame([0, 3, 6, 9], array_column($rows, 'month_offset'));
        $this->assertEquals([1200000, 600000, 600000, 600000], array_column($rows, 'amount'));
        $this->assertEquals(3000000, array_sum(array_column($rows, 'amount')));
    }

    public function test_the_land_can_be_bought_by_a_loan_like_the_land_cost_page(): void
    {
        $a = $this->account();
        $project = $this->create($a, $this->simple(['years' => 3, 'land' => ['mode' => 'loan', 'down' => 20, 'loan' => [
            'rate' => 12, 'term' => 24, 'interval' => 'quarterly', 'disb' => 1, 'type' => 'normal', 'grace' => 0, 'step_pct' => 0, 'step_interval' => 'annual', 'timing' => 'end',
        ]]]));

        $land = DB::table('project_lands')->where('project_id', $project->id)->first();
        $this->assertSame('loan', $land->payment_mode);
        $this->assertEquals(20, $land->loan_down_payment_percent);
        $this->assertEquals(2400000, $land->loan_amount);              // 3,000,000 less the 20% down payment
        $this->assertEquals(12, $land->loan_annual_rate);
        $this->assertEquals(24, $land->loan_term_months);
        $this->assertSame('quarterly', $land->loan_installment_interval);
        $this->assertEquals(1, $land->loan_disbursement_month_offset);
        $this->assertSame('normal', $land->loan_schedule_type);

        // the loan reaches the Project Cash Flow through the same engine as the Full Study
        $cf = \App\Services\StudyService::cashFlow($project->fresh());
        $row = fn (string $key) => collect($cf['rows'])->firstWhere('key', $key)['values'] ?? [];
        $this->assertEqualsWithDelta(2400000, array_sum($row('land_loan_draw')), 1);               // the bank pays the seller its share
        $this->assertEqualsWithDelta(2400000, -array_sum($row('land_loan_principal')), 1);         // and is repaid in full
        $this->assertLessThan(0, array_sum($row('land_loan_interest')));                           // with interest
    }

    public function test_a_stepped_loan_with_grace_keeps_its_terms(): void
    {
        $a = $this->account();
        $project = $this->create($a, $this->simple(['land' => ['mode' => 'loan', 'down' => 30, 'loan' => [
            'rate' => 10, 'term' => 36, 'interval' => 'monthly', 'disb' => 0, 'type' => 'step_up_grace', 'grace' => 6, 'step_pct' => 5, 'step_interval' => 'semi_annual', 'timing' => 'begin',
        ]]]));
        $land = DB::table('project_lands')->where('project_id', $project->id)->first();
        $this->assertSame('step_up_grace', $land->loan_schedule_type);
        $this->assertEquals(6, $land->loan_grace_months);
        $this->assertEquals(5, $land->loan_step_pct);
        $this->assertSame('semi_annual', $land->loan_step_interval);
    }

    public function test_the_price_needed_for_a_target_is_worked_out_and_saves_nothing(): void
    {
        $a = $this->account();
        $project = $this->create($a, $this->simple());
        $before = DB::table('price_cards')->where('project_id', $project->id)->pluck('manual_price_per_sqm', 'id')->all();

        $r = $this->actingAs($a['user'])->postJson("/quick-studies/{$project->id}/target", ['basis' => 'margin', 'pct' => 40])->assertOk();
        // sales 12,000,000, cost 5,400,000 → a margin of 55% now; a 40% target needs LOWER prices
        $this->assertLessThan(0, $r->json('shift'));
        $this->assertEquals($before, DB::table('price_cards')->where('project_id', $project->id)->pluck('manual_price_per_sqm', 'id')->all());

        $this->actingAs($a['user'])->postJson("/quick-studies/{$project->id}/target", ['basis' => 'margin', 'pct' => 95])->assertStatus(422);
    }

    public function test_applying_the_target_changes_every_price_and_calculates_again(): void
    {
        $a = $this->account();
        $project = $this->create($a, $this->simple());
        $old = (float) DB::table('price_cards')->where('project_id', $project->id)->value('manual_price_per_sqm');

        $this->actingAs($a['user'])->post("/quick-studies/{$project->id}/apply-target", ['shift' => 10])->assertRedirect();
        $this->assertEqualsWithDelta($old * 1.1, (float) DB::table('price_cards')->where('project_id', $project->id)->value('manual_price_per_sqm'), 0.01);
        $this->assertEqualsWithDelta($old * 1.1, $project->fresh()->quick_inputs['uses']['res']['price'], 0.01);
    }

    public function test_the_target_belongs_to_the_owner_company(): void
    {
        $a = $this->account();
        $b = $this->account();
        $project = $this->create($a, $this->simple());
        $this->actingAs($b['user'])->postJson("/quick-studies/{$project->id}/target", ['basis' => 'margin', 'pct' => 20])->assertNotFound();
        $this->actingAs($b['user'])->post("/quick-studies/{$project->id}/apply-target", ['shift' => 5])->assertNotFound();
    }

    public function test_every_use_gets_its_own_construction_plan_with_its_own_payment_terms(): void
    {
        $a = $this->account();
        $project = $this->create($a, $this->simple(['uses' => [
            'res' => ['cons' => ['rate' => 2000, 'start' => 0, 'months' => 6, 'pay' => [['p' => 20, 'days' => 0], ['p' => 50, 'days' => 30], ['p' => 30, 'days' => 90]], 'ret' => 5, 'ret_months' => 9]],
            'com' => ['area' => 300, 'unit_size' => 60, 'price' => 20000, 'infl' => 0,
                'cons' => ['eff' => 100, 'rate' => 5000, 'cont' => 0, 'infl' => 0, 'start' => 2, 'months' => 4, 'curve' => 'even', 'pay' => [['p' => 100, 'days' => 0]], 'ret' => 0]],
        ]]));

        $plans = DB::table('construction_plans')->where('project_id', $project->id)->orderBy('sort')->get();
        $this->assertCount(2, $plans);
        $res = DB::table('project_buildings')->where('project_id', $project->id)->where('name', 'Residential')->value('id');
        $this->assertSame('property', $plans[0]->scope);
        $this->assertEquals($res, $plans[0]->building_id);
        $this->assertEquals(2400000, $plans[0]->rate);                                        // 1,200 m² x 2,000
        $this->assertEquals(20, $plans[0]->down_percent);
        $this->assertEquals([['percent' => 50, 'days' => 30], ['percent' => 30, 'days' => 90]], json_decode($plans[0]->balance_rows, true));
        $this->assertEquals(5, $plans[0]->retention_percent);
        $this->assertEquals(9, $plans[0]->retention_release_months);
        $this->assertEquals(1500000, $plans[1]->rate);                                        // 300 m² x 5,000
        $this->assertEquals(100, $plans[1]->down_percent);
        $this->assertSame('even', $plans[1]->curve);
        $this->assertEquals(2, $plans[1]->start_month);

        // the Project Cash Flow pays both plans (everything falls inside the 24 months of the study)
        $cf = \App\Services\StudyService::cashFlow($project->fresh());
        $paid = collect($cf['rows'])->firstWhere('key', 'construction')['values'] ?? [];
        $calc = \App\Services\ConstructionService::compute($project->fresh(), $project->fresh()->constructionPlans()->get()->map(fn ($p) => $p->toArray())->all());
        $each = array_map(fn ($c) => round($c['totals']['total'], 2), $calc['plans'] ?? []);
        $this->assertEqualsWithDelta(2400000, $each[0] ?? 0, 1, 'cost of the residential plan; all plans: ' . json_encode($each));
        $this->assertEqualsWithDelta(1500000, $each[1] ?? 0, 1, 'cost of the commercial plan; all plans: ' . json_encode($each));
        $this->assertEqualsWithDelta(3900000, abs(array_sum($paid)), 1, 'cash paid by month: ' . json_encode(array_map('round', $paid)));
    }

    public function test_several_uses_get_a_property_a_price_and_a_sales_plan_each(): void
    {
        $a = $this->account();
        $project = $this->create($a, $this->simple(['uses' => ['com' => ['area' => 300, 'unit_size' => 60, 'price' => 20000, 'infl' => 0]]]));

        $this->assertSame('multi_building', $project->setup_type);
        $this->assertSame(2, DB::table('project_buildings')->where('project_id', $project->id)->count());
        $this->assertSame(2, DB::table('price_cards')->where('project_id', $project->id)->count());
        $this->assertSame(2, DB::table('sales_plans')->where('project_id', $project->id)->count());
        $this->assertEqualsCanonicalizing(['residential', 'commercial'], $project->project_types);
    }

    // ── the numbers ──
    public function test_the_worked_study_gives_the_numbers_worked_out_by_hand(): void
    {
        $a = $this->account();
        $project = $this->create($a, $this->simple());

        $cf = StudyService::cashFlow($project);
        $this->assertEqualsWithDelta(6600000, $cf['kpis']['project_cash_flow'], 1);
        $this->assertEqualsWithDelta(12000000, $cf['kpis']['cash_in'], 1);
        $this->assertEqualsWithDelta(5400000, $cf['kpis']['cash_out'], 1);

        $v = StudyService::valuation($project);
        $this->assertEqualsWithDelta(6600000, $v['kpis']['npv'], 1);              // 0% cost of equity: the value is the cash left for the owners
    }

    public function test_the_results_page_has_the_four_views_and_all_three_periods(): void
    {
        $a = $this->account();
        $project = $this->create($a, $this->simple());

        foreach (['monthly', 'quarterly', 'annual'] as $view) {
            $this->actingAs($a['user'])->get("/quick-studies/{$project->id}/results?view={$view}")->assertOk()
                ->assertInertia(fn ($p) => $p->component('QuickStudies/Results')
                    ->where('view', $view)->has('funding')->has('kpis')->has('tables.cash_flow.rows')->has('tables.results.rows')->has('tables.valuation.rows'));
        }
        $this->actingAs($a['user'])->get("/quick-studies/{$project->id}/results")->assertOk()
            ->assertInertia(fn ($p) => $p->where('view', 'annual')->where('tables.cash_flow.periods', ['2027', '2028'])
                ->where('kpis.npv', fn ($v) => abs($v - 6600000) < 1));
    }

    public function test_the_loan_is_funded_with_no_gap(): void
    {
        $a = $this->account();
        $project = $this->create($a, $this->simple(['funding' => ['loan_pct' => 50, 'rate' => 20, 'term' => 24, 'cushion' => 5]]));

        $f = StudyService::funding($project);
        $this->assertGreaterThan(0, $f['loan']);
        $this->assertGreaterThan(0, $f['equity']);
        $this->assertEqualsWithDelta(0, $f['gap'] ?? 0, 1);
        $this->actingAs($a['user'])->get("/quick-studies/{$project->id}/results")->assertOk()
            ->assertInertia(fn ($p) => $p->where('funding.loan', fn ($v) => $v > 0));
    }

    public function test_the_excel_of_a_quick_study_has_only_the_four_sheets(): void
    {
        $a = $this->account();
        $project = $this->create($a, $this->simple());

        $bytes = $this->actingAs($a['user'])->get("/projects/{$project->id}/reports/excel?lang=en")->assertOk()->streamedContent();
        $tmp = tempnam(sys_get_temp_dir(), 'qs');
        file_put_contents($tmp, $bytes);
        $zip = new \ZipArchive();
        $zip->open($tmp);
        $wb = (string) $zip->getFromName('xl/workbook.xml');
        $zip->close();
        unlink($tmp);

        foreach (['Funding', 'Project Cash Flow', 'Project Results', 'Valuation'] as $name) {
            $this->assertStringContainsString('name="' . $name . '"', $wb);
        }
        $this->assertStringNotContainsString('Balance Sheet', $wb);
        $this->assertStringNotContainsString('Income Statement', $wb);
    }

    public function test_the_default_template_calculates_without_error(): void
    {
        $a = $this->account();
        $project = $this->create($a);                                   // the Egypt template as it is

        $this->actingAs($a['user'])->get("/quick-studies/{$project->id}/results")->assertOk()
            ->assertInertia(fn ($p) => $p->where('kpis.revenue', fn ($v) => $v > 0)->where('kpis.sales', fn ($v) => $v > 0)->has('kpis.rent'));
    }

    public function test_a_new_study_starts_with_the_first_plan_of_the_company(): void
    {
        $a = $this->account();
        $project = $this->create($a);
        $this->assertEquals($a['plan'], $project->fresh()->quick_inputs['uses']['res']['plan_id']);
        $this->assertEquals($a['plan'], DB::table('sales_plans')->where('project_id', $project->id)->value('installment_plan_id'));
    }

    public function test_every_use_sells_with_the_plan_chosen_for_it(): void
    {
        $a = $this->account();
        $second = $this->insertRow('installment_collection_plans', ['company_id' => $a['company']->id, 'name' => 'Over 5 years', 'signing_pct' => 10, 'signing_month' => 0,
            'installment_rows' => json_encode([['pct' => 90, 'count' => 60, 'start_month' => 1, 'interval' => 'monthly']])]);
        $project = $this->create($a, $this->simple(['uses' => [
            'res' => ['plan_id' => $second],
            'com' => ['area' => 300, 'unit_size' => 60, 'price' => 20000, 'infl' => 0, 'plan_id' => $a['plan']],
        ]]));

        $plans = DB::table('sales_plans')->where('project_id', $project->id)->orderBy('sort')->pluck('installment_plan_id')->map(fn ($i) => (int) $i)->all();
        $this->assertSame([$second, $a['plan']], $plans);
    }

    public function test_a_plan_of_another_company_cannot_be_used(): void
    {
        $a = $this->account();
        $b = $this->account();
        $project = $this->create($a);
        $inputs = $this->simple(['uses' => ['res' => ['plan_id' => $b['plan']]]]);
        $this->actingAs($a['user'])->put("/quick-studies/{$project->id}", ['inputs' => $inputs])->assertSessionHasErrors('inputs');
    }

    public function test_calculate_asks_for_a_plan_when_none_is_chosen(): void
    {
        $a = $this->account();
        $project = $this->create($a);
        $inputs = $this->simple(['uses' => ['res' => ['plan_id' => null]]]);
        $this->actingAs($a['user'])->put("/quick-studies/{$project->id}", ['inputs' => $inputs])->assertSessionHasErrors('inputs');
    }

    public function test_the_edit_page_lists_the_plans_of_the_company_only(): void
    {
        $a = $this->account();
        $b = $this->account();
        $project = $this->create($a);
        $this->actingAs($a['user'])->get("/quick-studies/{$project->id}")->assertInertia(fn ($p) => $p->has('installmentPlans', 1)->where('installmentPlans.0.id', $a['plan']));
    }
}
