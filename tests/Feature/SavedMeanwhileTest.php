<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Project;
use App\Services\CompanyRemover;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\BuildsFullCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  Something else in the study changed while a page was open, or while a save was waiting for its turn.
//  What was typed is saved whole, or the person is told. Nothing goes missing without a word.
// ══════════════════════════════════════════════════════════════════
class SavedMeanwhileTest extends TestCase
{
    use BuildsFullCompany, RefreshDatabase;

    private array $full;

    protected function setUp(): void
    {
        parent::setUp();
        $this->full = $this->fullCompany('Palm');
        $this->actingAs($this->full['admin']);
    }

    private function sent(string $route, ?int $project = null): array
    {
        return collect($this->full['sent'])->last(fn ($s) => $s['route'] === $route && ($project === null || (int) $s['params'][0] === $project));
    }

    private function props(string $url): array
    {
        return json_decode(json_encode($this->get($url)->assertOk()->viewData('page')['props']), true);
    }

    /** Runs once, right before the save gets its turn (the lock on the study). */
    private function beforeTheLock(callable $do): void
    {
        $done = false;
        DB::listen(function ($query) use (&$done, $do) {
            if (! $done && str_contains($query->sql, 'for update')) {
                $done = true;
                $do();
            }
        });
    }

    // ── Quick Study ──────────────────────────────────────────────

    private function quick(): int
    {
        return (int) $this->full['params']['quick']['project'];
    }

    private function inputs(): array
    {
        return json_decode(DB::table('projects')->where('id', $this->quick())->value('quick_inputs'), true);
    }

    private function calculate(array $page, array $typed = [])
    {
        return $this->put(route('quick-studies.update', $this->quick()), ['version' => $page['version'], 'opened_name' => $page['inputs']['name'], 'inputs' => $typed + $page['inputs']]);
    }

    private function openInputs(): array
    {
        return $this->props(route('quick-studies.edit', $this->quick()));
    }

    private function ask(float $margin)
    {
        return $this->postJson(route('quick-studies.target', $this->quick()), ['basis' => 'margin', 'pct' => $margin])->assertOk();
    }

    public function test_a_colleagues_inputs_stay_when_the_target_price_was_being_worked_out(): void
    {
        $this->calculate($this->openInputs(), ['land_price' => 90000000])->assertSessionHasNoErrors();
        $saved = false;
        Event::listen(TransactionRolledBack::class, function () use (&$saved) {        // the calculation of the target ends with a roll back
            if (! $saved) {
                $saved = true;
                DB::table('projects')->where('id', $this->quick())->update(['quick_inputs' => json_encode(['land_price' => 95000000] + $this->inputs())]);
            }
        });
        $answer = $this->ask(40);
        $this->assertTrue($saved);
        $this->assertSame([95000000, 40], [(int) $this->inputs()['land_price'], (int) $this->inputs()['target']['pct']]);

        // the answer belongs to the inputs with 90 million: it is not applied to the ones with 95 million
        $prices = collect($this->inputs()['uses'])->pluck('price')->all();
        $this->post(route('quick-studies.apply-target', $this->quick()), ['shift' => $answer->json('shift'), 'version' => $answer->json('version')])->assertSessionHasErrors('version');
        $this->assertSame($prices, collect($this->inputs()['uses'])->pluck('price')->all());
    }

    public function test_one_answer_changes_the_prices_once(): void
    {
        $this->calculate($this->openInputs())->assertSessionHasNoErrors();
        $price = fn () => (float) collect($this->inputs()['uses'])->max('price');
        $before = $price();
        $answer = $this->ask(50);
        $apply = fn () => $this->post(route('quick-studies.apply-target', $this->quick()), ['shift' => $answer->json('shift'), 'version' => $answer->json('version')]);
        $apply()->assertSessionHasNoErrors();
        $once = $price();
        $this->assertEqualsWithDelta($before * (1 + $answer->json('shift') / 100), $once, 0.01);
        $apply()->assertSessionHasErrors(['version' => __('projects.changed_since_opened')]);        // the same answer, open in a second tab
        $this->assertSame($once, $price());
        $this->assertEqualsWithDelta(50.0, $this->ask(50)->json('margin_now') * 100, 0.1);
    }

    public function test_asking_for_a_target_price_is_not_a_change_of_the_inputs(): void
    {
        $this->calculate($this->openInputs())->assertSessionHasNoErrors();
        $page = $this->openInputs();
        $this->ask(35);
        $this->calculate($page, ['land_price' => 71000000])->assertSessionHasNoErrors();
        $this->assertSame([71000000, 35], [(int) $this->inputs()['land_price'], (int) $this->inputs()['target']['pct']]);
    }

    public function test_an_older_page_does_not_bring_the_old_name_back(): void
    {
        $this->calculate($this->openInputs())->assertSessionHasNoErrors();
        $name = fn () => DB::table('projects')->where('id', $this->quick())->value('name');
        $page = $this->openInputs();
        $this->patch(route('quick-studies.rename', $this->quick()), ['name' => 'Nile Tower'])->assertSessionHasNoErrors();
        $this->calculate($page)->assertSessionHasNoErrors();
        $this->assertSame(['Nile Tower', 'Nile Tower'], [$name(), $this->inputs()['name']]);
        // a name typed on the page itself is saved
        $this->calculate($this->openInputs(), ['name' => 'Palm Tower'])->assertSessionHasNoErrors();
        $this->assertSame(['Palm Tower', 'Palm Tower'], [$name(), $this->inputs()['name']]);
    }

    // ── properties and the plans that point at them ──────────────

    /** @return array{0: string, 1: string, 2: callable} edit page, save address, the form as the page holds it */
    private function property(string $route): array
    {
        $params = $this->sent("$route.update")['params'];
        $edit = route("$route.edit", $params);

        return [$edit, route("$route.update", $params), function () use ($edit) {
            $page = $this->props($edit);

            return ['version' => $page['version']] + array_diff_key($page['building'], ['id' => 1]);
        }];
    }

    private function renamed(array $form, string $name): array
    {
        $form['floors'][0]['units'][0]['name'] = $name;

        return $form;
    }

    public function test_a_unit_renamed_on_an_older_page_does_not_lose_its_plans(): void
    {
        [, $save, $form] = $this->property('projects.buildings');
        $project = $this->sent('projects.buildings.update')['params'][0];
        $plans = fn () => json_encode([DB::table('sales_plans')->where('project_id', $project)->pluck('unit_rows'), DB::table('price_cards')->where('project_id', $project)->pluck('unit_name')]);

        // from a page opened now: the plans follow the new name
        $this->put($save, $this->renamed($form(), 'Garden flat'))->assertSessionHasNoErrors();
        $this->assertStringContainsStringIgnoringCase('garden flat', $plans());

        // a colleague pressed Save without a change in between, so the units have new numbers
        $older = $form();
        $this->put($save, $form())->assertSessionHasNoErrors();
        $before = $plans();
        foreach ([[], ['confirm_removal' => true]] as $answer) {
            $this->put($save, $answer + $this->renamed($older, 'Roof flat'))->assertSessionHasErrors(['version' => __('projects.changed_since_opened')])->assertSessionDoesntHaveErrors('links_in_use');
        }
        $this->assertSame($before, $plans());
        $this->put($save, $older)->assertSessionHasNoErrors();             // nothing renamed: it goes through

        // a unit type that is really removed is still asked about
        $gone = $form();
        array_shift($gone['floors'][0]['units']);
        $this->put($save, $gone)->assertSessionHasErrors('links_in_use');
    }

    public function test_a_property_deleted_while_its_save_waited_is_not_found(): void
    {
        foreach (['projects.buildings' => 'project_buildings', 'projects.compound-lands.buildings' => 'compound_buildings'] as $route => $table) {
            [, $save, $form] = $this->property($route);
            $id = collect($this->sent("$route.update")['params'])->last();
            foreach ([true, false] as $withVersion) {
                $sent = $form();
                if (! $withVersion) {
                    unset($sent['version']);
                }
                $this->beforeTheLock(fn () => DB::table($table)->where('id', $id)->delete());
                $this->put($save, $sent)->assertNotFound();
            }
        }
    }

    public function test_a_unit_changed_while_the_sales_plan_was_typed_is_told(): void
    {
        [, $saveProperty, $form] = $this->property('projects.buildings');
        $project = (int) $this->sent('projects.buildings.update')['params'][0];
        $page = "/projects/$project/sales-plan/edit";
        $save = route('projects.sales-plan.update', $project);
        $phase = $this->sent('projects.sales-plan.update', $project)['data']['phases'][0];
        $rows = fn () => json_decode((string) DB::table('sales_plans')->where('project_id', $project)->value('unit_rows'), true) ?? [];
        $all = $rows();
        $this->assertGreaterThan(1, count($all));

        // the first plan of the study, and a plan that was saved before the unit was added
        foreach (['first plan' => null, 'a new unit' => array_slice($all, 1)] as $case => $saved) {
            $this->put($saveProperty, $this->renamed($form(), 'Flat') + ['confirm_removal' => true])->assertSessionHasNoErrors();
            DB::table('sales_plans')->where('project_id', $project)->delete();
            $unit = $this->props($page)['phases'][0]['inventory']['unit_types'];
            $typed = array_map(fn ($u, $i) => ['key' => $u['key'], 'units_for_sale' => $i === 0 ? 1 : 0, 'price_per_sqm' => 1000, 'installment_plan_id' => null], $unit, array_keys($unit));
            $plan = ['id' => null, 'unit_rows' => $typed] + $phase['plans'][0];
            if ($saved !== null) {
                $this->put($save, ['phases' => [['plans' => [['unit_rows' => array_slice($typed, 1)] + $plan]] + $phase]])->assertSessionHasNoErrors();
                $plan['id'] = DB::table('sales_plans')->where('project_id', $project)->value('id');
            }
            $mine = ['phases' => [['version' => $this->props($page)['phases'][0]['version'], 'plans' => [$plan]] + $phase]];
            $before = $rows();
            $this->put($saveProperty, $this->renamed($form(), 'Flat A') + ['confirm_removal' => true])->assertSessionHasNoErrors();
            $this->put($save, $mine)->assertSessionHasErrors(['version' => __('projects.changed_since_opened')]);
            $this->assertSame(count($before), count($rows()), $case);

            // control: nothing changed since the page was opened, every row is kept
            $this->put($saveProperty, $this->renamed($form(), 'Flat') + ['confirm_removal' => true])->assertSessionHasNoErrors();
            $mine['phases'][0]['version'] = $this->props($page)['phases'][0]['version'];
            $this->put($save, $mine)->assertSessionHasNoErrors();
            $this->assertCount(count($typed), $rows(), $case);
        }
    }

    /** Only what was typed for a unit that is gone is lost: anything else that changed in the property is no reason to refuse. */
    public function test_a_unit_added_while_the_sales_plan_was_typed_does_not_refuse_it(): void
    {
        [, $saveProperty, $form] = $this->property('projects.buildings');
        $project = (int) $this->sent('projects.buildings.update')['params'][0];
        $phase = $this->sent('projects.sales-plan.update', $project)['data']['phases'][0];
        $page = fn () => $this->props("/projects/$project/sales-plan/edit")['phases'][0];
        $plan = fn () => DB::table('sales_plans')->where('project_id', $project)->first();
        $mine = function (array $opened, float $commission, callable $row) use ($phase, $plan) {
            $rows = array_map(fn ($u) => ['key' => $u['key']] + $row($u) + ['units_for_sale' => null, 'price_per_sqm' => null, 'installment_plan_id' => null], $opened['inventory']['unit_types']);

            return ['phases' => [['version' => $opened['version'], 'plans' => [['id' => $plan()->id, 'agent_percent' => $commission, 'unit_rows' => $rows] + $phase['plans'][0]]] + $phase]];
        };
        $save = route('projects.sales-plan.update', $project);
        $priced = fn () => ['units_for_sale' => 1, 'price_per_sqm' => 21000];

        // a unit type is added
        $opened = $page();
        $property = $form();
        foreach ($property['floors'][0]['units'] as $i => $unit) {
            $property['floors'][0]['units'][$i]['count'] = max(1, $unit['count'] - 1);
        }
        $property['floors'][0]['units'][] = ['name' => 'Small flat', 'count' => 1, 'saleable_area_sqm' => 10] + array_diff_key($unit, ['id' => 1]);
        $this->put($saveProperty, $property)->assertSessionHasNoErrors();
        $this->put($save, $mine($opened, 3.5, $priced))->assertSessionHasNoErrors();
        $this->assertSame(3.5, (float) $plan()->agent_percent);
        $this->assertCount(count($opened['inventory']['unit_types']), json_decode($plan()->unit_rows, true));

        // a unit type is renamed: nothing was typed for it, so nothing is lost
        $opened = $page();
        $old = collect($opened['inventory']['unit_types'])->pluck('key');
        $this->put($saveProperty, $this->renamed($form(), 'Sea flat') + ['confirm_removal' => true])->assertSessionHasNoErrors();
        $gone = $old->diff(collect($page()['inventory']['unit_types'])->pluck('key'));
        $this->assertCount(1, $gone);
        $opened['version'] = $page()['version'];           // the rename changed the saved plan as well: this page has the plan of now, with the old unit
        $this->put($save, $mine($opened, 4.5, fn ($u) => $gone->contains($u['key']) ? [] : $priced()))->assertSessionHasNoErrors();
        $this->assertSame(4.5, (float) $plan()->agent_percent);

        // a price was typed for it: refused, and the saved plan stays
        $this->put($save, $mine($opened, 5.5, $priced))->assertSessionHasErrors('version');
        $opened['version'] = $page()['version'];
        $this->put($save, $mine($opened, 5.5, $priced))->assertSessionHasErrors(['version' => __('projects.changed_since_opened')]);
        $this->assertSame(4.5, (float) $plan()->agent_percent);
    }

    // ── a phase that was deleted meanwhile ───────────────────────

    /** @return array{0: int, 1: list<int>} a compound of 80 million with phases A 50%, B 25%, C 25% */
    private function compound(): array
    {
        $id = $this->insertRow('projects', ['company_id' => $this->full['company'], 'name' => 'Compound', 'currency' => 'EGP', 'project_types' => json_encode(['residential']), 'setup_type' => 'compound',
            'land_mode' => 'whole', 'status' => 'draft', 'start_month' => '2026-01-01', 'duration_months' => 60, 'created_by' => $this->full['admin']->id]);
        $this->insertRow('project_lands', ['project_id' => $id, 'land_area_sqm' => 10000, 'total_land_cost' => 80000000, 'payment_mode' => 'cash', 'cash_month_offset' => 0]);

        return [$id, array_map(fn ($share) => $this->insertRow('compound_lands', ['project_id' => $id, 'name' => "Phase $share", 'land_area_sqm' => 100 * $share, 'land_share_percent' => $share]), [50, 25, 25])];
    }

    public function test_a_phase_deleted_twice_shares_its_land_once(): void
    {
        [$id, $phases] = $this->compound();
        $delete = fn () => $this->delete(route('projects.compound-lands.destroy', [$id, $phases[2]]));

        // the first of the two is done while the second waits
        $this->beforeTheLock(fn () => DB::table('compound_lands')->where('id', $phases[2])->delete());
        $delete()->assertNotFound();

        // control: one delete hands its 25% over, and the land still costs 80 million
        $delete()->assertSessionHasNoErrors();
        $left = DB::table('compound_lands')->where('project_id', $id)->get();
        $this->assertEqualsWithDelta(100.0, $left->sum('land_share_percent'), 0.01);
        $this->assertEqualsWithDelta(80000000.0, $left->sum('total_land_cost'), 1);
    }

    public function test_the_land_use_of_a_deleted_phase_is_not_saved_on_another_one(): void
    {
        [$id, [$a, $b, $c]] = $this->compound();
        $save = fn (?int $phase, array $more = []) => $this->put("/projects/$id/land-use" . ($phase ? "?phase=$phase" : ''), $more + ['rows' => [['category' => 'residential', 'land_share_percent' => 35, 'construction_percent' => 50, 'max_floors' => 5]]]);
        $on = fn () => DB::table('project_land_uses')->where('project_id', $id)->pluck('compound_land_id')->all();

        $version = $this->props("/projects/$id/land-use?phase=$b")['version'];
        $this->delete(route('projects.compound-lands.destroy', [$id, $b]))->assertSessionHasNoErrors();
        $save($b, ['version' => $version])->assertNotFound();
        $save($b)->assertNotFound();
        $this->assertSame([], $on());

        // deleted while the save waits for its turn
        $this->beforeTheLock(fn () => DB::table('compound_lands')->where('id', $c)->delete());
        $save($c)->assertNotFound();
        $this->assertSame([], $on());

        // control
        $save($c)->assertSessionHasNoErrors();
        $this->assertSame([$c], $on());
        $save(null)->assertSessionHasNoErrors();           // no phase named: the first one, as the page opens it
        $this->assertEqualsCanonicalizing([$a, $c], $on());
    }

    // ── a phase deleted while the setup expenses are saved ───────

    public function test_no_setup_expense_stays_on_a_deleted_phase(): void
    {
        $id = $this->insertRow('projects', ['company_id' => $this->full['company'], 'name' => 'Three phases', 'currency' => 'EGP', 'project_types' => json_encode(['residential']), 'setup_type' => 'compound',
            'land_mode' => 'whole', 'status' => 'draft', 'start_month' => '2026-01-01', 'duration_months' => 60, 'created_by' => $this->full['admin']->id]);
        $phases = array_map(fn ($share) => $this->insertRow('compound_lands', ['project_id' => $id, 'name' => "Phase $share", 'land_area_sqm' => 1000, 'land_share_percent' => $share]), [50, 30, 20]);
        $permits = fn (array $shares) => ['expenses' => [['name' => 'Permits', 'month_offset' => 0, 'amount' => 3500000, 'payment_mode' => 'cash', 'cash_month_offset' => 0,
            'phase_shares' => array_map(fn ($p, $s) => ['id' => $p, 'share' => $s], array_keys($shares), $shares)]]];
        $url = route('projects.setup-expenses.update', $id);
        $three = array_combine($phases, [50, 25, 25]);

        // the phase goes first, while the save waits
        $version = $this->props("/projects/$id/setup-expenses")['version'];
        $this->beforeTheLock(fn () => DB::table('compound_lands')->where('id', $phases[2])->delete());
        $this->put($url, ['version' => $version] + $permits($three))->assertSessionHasErrors(['version' => __('projects.changed_since_opened')]);
        $this->assertSame(0, DB::table('project_setup_expenses')->where('project_id', $id)->count());

        // the save goes first: deleting the phase waits for the study before it touches anything
        $this->put($url, $permits($three))->assertSessionHasNoErrors();
        $this->assertHoldsTheStudyFirst(fn () => $this->delete(route('projects.compound-lands.destroy', [$id, $phases[2]]))->assertSessionHasNoErrors());
        $shares = json_decode(DB::table('project_setup_expenses')->where('project_id', $id)->value('phase_shares'), true);
        $this->assertSame([$phases[0], $phases[1]], array_keys($shares));
        $this->assertEqualsWithDelta(100.0, array_sum($shares), 0.001);
    }

    public function test_a_company_is_removed_after_the_saves_in_its_studies(): void
    {
        $this->assertHoldsTheStudyFirst(fn () => app(CompanyRemover::class)->remove(Company::findOrFail($this->full['company'])));
        $this->assertSame(0, Project::where('company_id', $this->full['company'])->count());
    }

    private function assertHoldsTheStudyFirst(callable $do): void
    {
        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (preg_match('/^(update|delete|insert)|for update/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });
        $do();
        $this->assertMatchesRegularExpression('/from `projects`.* for update/', $writes[0] ?? '');
    }
}
