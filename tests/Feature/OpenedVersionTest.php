<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsFullCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  Two people have the same page of a study open. The one who saves second may not remove what the first one added.
// ══════════════════════════════════════════════════════════════════
class OpenedVersionTest extends TestCase
{
    use BuildsFullCompany, RefreshDatabase;

    /** page, its address, its table, the column an edit changes */
    private const PAGES = [
        'setup-expenses' => ['setup-expenses', 'project_setup_expenses', 'amount'],
        'soft-costs' => ['soft-costs/edit', 'soft_cost_plans', 'amount'],
        'construction' => ['construction', 'construction_plans', 'rate'],
        'sales-plan' => ['sales-plan/edit', 'sales_plans', 'agent_percent'],
    ];

    /** The form as the page sends it back without a change, with the version it was opened with. */
    private function opened(int $id, string $page, string $address, array $form): array
    {
        $props = json_decode(json_encode($this->get("/projects/$id/$address")->assertOk()->viewData('page')['props']), true);
        if ($page !== 'sales-plan') {
            return ['version' => $props['version']] + $form;
        }
        foreach ($form['phases'] as $i => $phase) {
            $form['phases'][$i]['version'] = collect($props['phases'])->firstWhere('id', $phase['phase_id'] ?? null)['version'];
        }

        return $form;
    }

    public function test_an_older_page_is_refused_and_the_colleagues_line_stays(): void
    {
        $full = $this->fullCompany('Palm');
        $this->actingAs($full['admin']);
        foreach (self::PAGES as $page => [$address, $table, $column]) {
            foreach (['buildings', 'compound'] as $kind) {
                $id = $full['params'][$kind]['project'];
                $form = collect($full['sent'])->last(fn ($s) => $s['route'] === "projects.$page.update" && ($s['params'][0] ?? null) === $id)['data'] ?? null;
                if ($form === null) {
                    continue;
                }
                $say = "$page, $kind";
                $url = "/projects/$id/$page";
                $lines = fn () => DB::table($table)->where('project_id', $id)->orderBy('id')->pluck($column)->all();

                // saved again without a change, twice from the same page: nothing to refuse
                $this->put($url, $form)->assertSessionHasNoErrors();
                $mine = $this->opened($id, $page, $address, $form);
                $this->put($url, $mine)->assertSessionHasNoErrors();
                $this->put($url, $mine)->assertSessionHasNoErrors();

                // a colleague changes one amount: the page opened before it is refused, a page opened now is not
                $row = DB::table($table)->where('project_id', $id)->first();
                DB::table($table)->where('id', $row->id)->update([$column => $row->$column + 1]);
                $before = $lines();
                $this->put($url, $mine)->assertSessionHasErrors(['version' => __('projects.changed_since_opened')]);
                $this->assertSame($before, $lines(), $say);
                $this->put($url, $this->opened($id, $page, $address, $form))->assertSessionHasNoErrors();

                // a colleague adds a line, or removes one
                $mine = $this->opened($id, $page, $address, $form);
                $copy = array_diff_key((array) DB::table($table)->where('project_id', $id)->first(), ['id' => 1]);
                $added = DB::table($table)->insertGetId($copy);
                $this->put($url, $mine)->assertSessionHasErrors('version');
                $this->assertDatabaseHas($table, ['id' => $added]);
                $mine = $this->opened($id, $page, $address, $form);
                DB::table($table)->where('id', $added)->delete();
                $this->put($url, $mine)->assertSessionHasErrors('version');

                // a page from before the check sends nothing about it
                $this->put($url, $form)->assertSessionHasNoErrors();
                $done[$page] = true;
            }
        }
        $this->assertSame(array_keys(self::PAGES), array_keys($done));
    }

    public function test_the_other_phases_of_the_sales_plan_are_not_in_the_way(): void
    {
        $full = $this->fullCompany('Palm');
        $this->actingAs($full['admin']);
        $id = $full['params']['compound']['project'];
        $props = fn () => collect(json_decode(json_encode($this->get("/projects/$id/sales-plan/edit")->viewData('page')['props']['phases']), true))->pluck('version', 'id');
        $before = $props();
        $this->assertGreaterThan(1, $before->count());
        $first = $before->keys()->first();
        $this->insertRow('sales_plans', ['project_id' => $id, 'compound_land_id' => $first, 'unit_rows' => '[]']);
        $changed = $before->diffAssoc($props())->keys()->all();
        $this->assertSame([$first], $changed);
    }

    /** The pages where one save writes several tables: a colleague adds a line, or changes a box, in any of them. */
    public function test_the_land_the_properties_and_the_quick_study_are_kept_too(): void
    {
        $full = $this->fullCompany('Palm');
        $this->actingAs($full['admin']);
        $all = collect($full['sent']);
        $sent = fn (string $route, ?int $project = null) => $all->last(fn ($s) => $s['route'] === $route && ($project === null || (int) $s['params'][0] === $project));
        $bank = $full['params']['buildings']['propertyBank'];
        $building = $sent('projects.buildings.update');
        $inPhase = $sent('projects.compound-lands.buildings.update');
        $landUse = $sent('projects.land-use.update');
        $landCost = $sent('projects.land-cost.update');
        $quick = $sent('quick-studies.update');
        $floorOf = fn (string $floors, string $owner, int $id) => ['add', $floors, [$owner => $id]];
        $pages = [
            // route, its edit page, parameters, form, what a colleague does meanwhile
            ['projects.land-use', $landUse['params'], $landUse['data'], [['add', 'project_land_uses', ['project_id' => $landUse['params'][0]], ['category' => 'medical']], ['change', 'project_land_uses', ['project_id' => $landUse['params'][0]], 'max_floors'], ['set', 'projects', $landUse['params'][0], ['service_default_basis' => 'equal']]]],
            ['projects.land-cost', $landCost['params'], $landCost['data'], [['add', 'project_land_unit_swaps', ['project_id' => $landCost['params'][0]]], ['add', 'project_land_sales_shares', ['project_id' => $landCost['params'][0]]], ['set', 'projects', $landCost['params'][0], ['land_pay_units' => 0]]]],
            ['projects.buildings', $building['params'], $building['data'], [$floorOf('project_building_floors', 'project_building_id', $building['params'][1]), ['set', 'project_buildings', $building['params'][1], ['count' => 7]]]],
            ['projects.compound-lands.buildings', $inPhase['params'], $inPhase['data'], [$floorOf('compound_building_floors', 'compound_building_id', $inPhase['params'][2]), ['set', 'compound_buildings', $inPhase['params'][2], ['count' => 7]]]],
            ['property-bank', [$bank], $building['data'], [$floorOf('property_bank_floors', 'property_bank_id', $bank), ['set', 'property_banks', $bank, ['name' => 'Renamed']]]],
            ['quick-studies', $quick['params'], $quick['data'], [['quick', $quick['params'][0]]]],
        ];
        $lost = [];
        foreach ($pages as [$name, $params, $data, $meanwhile]) {
            $url = route("$name.update", $params);
            $open = fn () => ['version' => $this->get(route("$name.edit", $params))->assertOk()->viewData('page')['props']['version'] ?? null] + $data;
            $this->put($url, $data)->assertSessionHasNoErrors();            // a page from before the check
            $mine = $open();
            $this->put($url, $mine)->assertSessionHasNoErrors();             // nothing changed, twice from the same page
            $this->put($url, $mine)->assertSessionHasNoErrors();
            foreach ($meanwhile as $step) {
                $mine = $open();
                $this->meanwhile($step);
                $before = $this->everything();
                $this->put($url, $mine);
                if ($this->everything() !== $before || session('errors')?->first('version') !== __('projects.changed_since_opened')) {
                    $lost[] = $name . ': ' . $step[0] . ' ' . $step[1];
                }
                $this->put($url, $open())->assertSessionHasNoErrors();       // opened again: it goes through
            }
        }
        $this->assertSame([], $lost);
    }

    private function meanwhile(array $step): void
    {
        [$what, $table] = $step;
        if ($what === 'set') {
            DB::table($table)->where('id', $step[2])->update($step[3]);
        } elseif ($what === 'quick') {
            $inputs = json_decode(DB::table('projects')->where('id', $table)->value('quick_inputs'), true);
            $inputs['land_price'] += 1000000;
            DB::table('projects')->where('id', $table)->update(['quick_inputs' => json_encode($inputs)]);
        } else {
            $row = (array) DB::table($table)->where($step[2])->latest('id')->first();
            $this->assertNotSame([], $row, $table);
            $what === 'change' ? DB::table($table)->where('id', $row['id'])->update([$step[3] => $row[$step[3]] + 1])
                : DB::table($table)->insert(($step[3] ?? []) + array_diff_key($row, ['id' => 1]));
        }
    }

    /** every line the saves above write */
    private function everything(): string
    {
        $tables = ['projects', 'project_lands', 'compound_lands', 'project_land_uses', 'project_land_unit_swaps', 'project_land_sales_shares', 'project_buildings', 'project_building_floors', 'project_building_units',
            'compound_buildings', 'compound_building_floors', 'compound_building_units', 'property_banks', 'property_bank_floors', 'property_bank_units', 'sales_plans', 'price_cards'];

        return md5(json_encode(array_map(fn ($t) => DB::table($t)->orderBy('id')->get(), $tables)));
    }

    /** One phase is saved while a colleague works on the other one, and another person only renames the quick study. */
    public function test_what_is_not_on_the_page_is_not_in_the_way(): void
    {
        $full = $this->fullCompany('Palm');
        $this->actingAs($full['admin']);
        $id = $full['params']['compound']['project'];
        [$one, $two] = DB::table('compound_lands')->where('project_id', $id)->orderBy('id')->pluck('id')->all();
        $rows = fn (int $share) => ['rows' => [['category' => 'residential', 'land_share_percent' => $share, 'construction_percent' => 50, 'max_floors' => 5]]];
        $url = fn (int $phase) => route('projects.land-use.update', ['project' => $id, 'phase' => $phase]);
        $version = fn (int $phase) => $this->get(route('projects.land-use.edit', ['project' => $id, 'phase' => $phase]))->viewData('page')['props']['version'];
        $opened = $version($one);
        $this->put($url($two), $rows(60))->assertSessionHasNoErrors();
        $this->put($url($one), ['version' => $opened] + $rows(80))->assertSessionHasNoErrors();

        $quick = collect($full['sent'])->last(fn ($s) => $s['route'] === 'quick-studies.update');
        $opened = $this->get(route('quick-studies.edit', $quick['params']))->viewData('page')['props']['version'];
        $this->patch(route('quick-studies.rename', $quick['params']), ['name' => 'New name'])->assertSessionHasNoErrors();
        $this->put(route('quick-studies.update', $quick['params']), ['version' => $opened] + $quick['data'])->assertSessionHasNoErrors();
    }

    public function test_the_reason_is_told_in_both_languages(): void
    {
        $this->assertSame('This page was changed after you opened it. Reload it, then make your change again.', __('projects.changed_since_opened', [], 'en'));
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', __('projects.changed_since_opened', [], 'ar'));
    }
}
