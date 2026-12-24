<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsFullCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  A person of company A sends a valid form of their own, with ONE record number swapped for a record of
//  company B, or with extra fields the page does not have.
//
//  Two companies send the same forms, so every place where they differ holds a record number: a new field in a
//  form is attacked by itself. A swapped number is either refused, or saved as a number that means nothing: B's
//  rows stay as they were and nothing of B shows on A's pages.
// ══════════════════════════════════════════════════════════════════
class ForeignIdsInBodiesTest extends TestCase
{
    use BuildsFullCompany, RefreshDatabase;

    /** Every value of a form with its path. */
    private function leaves(array $data, array $path = []): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            $at = [...$path, $key];
            $out = is_array($value) && $value !== [] ? [...$out, ...$this->leaves($value, $at)] : [...$out, [$at, $value]];
        }

        return $out;
    }

    private function at(array $data, array $path): mixed
    {
        foreach ($path as $key) {
            if (! is_array($data) || ! array_key_exists($key, $data)) {
                return null;
            }
            $data = $data[$key];
        }

        return $data;
    }

    private function with(array $data, array $path, mixed $value): array
    {
        $spot = &$data;
        foreach ($path as $key) {
            $spot = &$spot[$key];
        }
        $spot = $value;

        return $data;
    }

    /** Everything a company owns, as one text per table. */
    private function rowsOf(int $company): array
    {
        $studies = DB::table('projects')->where('company_id', $company)->pluck('id');
        $out = [];
        foreach (Schema::getTableListing(DB::getDatabaseName(), false) as $table) {
            $column = Schema::hasColumn($table, 'project_id') ? 'project_id' : (Schema::hasColumn($table, 'company_id') ? 'company_id' : null);
            if ($column) {
                $out[$table] = DB::table($table)->whereIn($column, $column === 'project_id' ? $studies : [$company])->orderBy('id')->get()->toJson();
            }
        }

        return $out;
    }

    private function answer(array $form, array $data): array
    {
        $response = $this->{$form['method']}(route($form['route'], $form['params']), $data);
        $errors = session('errors')?->getBag('default')->keys() ?? [];
        session()->forget('errors');

        return [$response->getStatusCode(), $errors];
    }

    public function test_a_record_of_another_company_inside_a_form_is_refused_or_means_nothing(): void
    {
        [$a, $b] = [$this->fullCompany('AAA'), $this->fullCompany('BBB')];
        $theirStudies = DB::table('projects')->where('company_id', $b['company'])->pluck('id');
        DB::table('project_buildings')->whereIn('project_id', $theirStudies)->update(['name' => 'SECRET-BBB']);
        DB::table('compound_buildings')->whereIn('compound_land_id', DB::table('compound_lands')->whereIn('project_id', $theirStudies)->pluck('id'))->update(['name' => 'SECRET-BBB']);
        $before = $this->rowsOf($b['company']);
        $this->assertGreaterThan(20, count(array_filter($before, fn ($rows) => $rows !== '[]')));
        $this->actingAs($a['admin']);

        [$tried, $refused, $wrong] = [0, 0, []];
        foreach ($a['sent'] as $n => $form) {
            $theirs = $b['sent'][$n];
            $this->assertSame($form['route'], $theirs['route']);
            foreach ($this->leaves($form['data']) as [$path, $mine]) {
                $other = $this->at($theirs['data'], $path);
                if ($other === null || $other === $mine || in_array(end($path), ['name', 'email'], true)) {
                    continue;
                }
                $what = $form['route'] . ' ' . implode('.', $path);
                $tried++;
                DB::beginTransaction();
                [$status, $errors] = $this->answer($form, $this->with($form['data'], $path, $other));
                if ($errors !== [] || $status === 404) {
                    $refused++;
                } elseif ($status !== 302) {
                    $wrong[] = "$what -> $status";
                } else {
                    $page = str_replace('.update', str_contains($form['route'], 'sales-plan') || str_contains($form['route'], 'rent-plan') ? '.index' : '.edit', $form['route']);
                    foreach (array_filter([\Illuminate\Support\Facades\Route::has($page) ? route($page, $form['params']) : null,
                        isset($form['params'][0]) && str_starts_with($form['route'], 'projects.') ? route('projects.results-statement.edit', $form['params'][0]) : null]) as $url) {
                        $shown = $this->get($url)->assertOk()->getContent();
                        if (str_contains($shown, 'BBB')) {
                            $wrong[] = "$what: a name of B shows on $url";
                        }
                    }
                }
                if ($this->rowsOf($b['company']) !== $before) {
                    $wrong[] = "$what: changed the data of B";
                }
                DB::rollBack();
            }
        }

        $this->assertGreaterThan(50, $tried);
        $this->assertGreaterThan(40, $refused);
        $this->assertSame([], $wrong);
    }

    public function test_extra_fields_in_a_form_change_nothing(): void
    {
        [$a, $b] = [$this->fullCompany('AAA'), $this->fullCompany('BBB')];
        $before = $this->rowsOf($b['company']);
        $this->actingAs($a['admin']);
        $extra = ['company_id' => $b['company'], 'project_id' => $b['params']['buildings']['project'], 'created_by' => $b['admin']->id, 'user_id' => $b['admin']->id,
            'is_system' => 1, 'is_quick' => 1, 'quick_inputs' => ['x' => 1], 'email_verified_at' => null, 'remember_token' => 'taken', 'deleted_at' => '2026-01-01'];
        $everywhere = function (array $data, bool $top = true) use (&$everywhere, $extra) {
            $out = array_map(fn ($v) => is_array($v) && $v !== [] ? $everywhere($v, false) : $v, $data);

            return ! $top && array_is_list($data) ? $out : $out + $extra;
        };
        $own = fn () => DB::table('projects')->where('company_id', $a['company'])->orderBy('id')->get(['id', 'created_by', 'is_quick', 'company_id'])->toJson();

        $wrong = [];
        foreach ($a['sent'] as $form) {
            if (str_starts_with($form['route'], 'quick-studies.')) {
                continue;       // its inputs are read one by one, never stored as sent
            }
            DB::beginTransaction();
            $study = $own();
            $data = $everywhere($form['data']);
            if ($form['route'] === 'company-users.store') {
                $data['email'] = 'new-person@example.test';
            }
            [$status, $errors] = $this->answer($form, $data);
            if ($status !== 302) {
                $wrong[] = "{$form['route']} -> $status";
            }
            if ($this->rowsOf($b['company']) !== $before) {
                $wrong[] = "{$form['route']}: wrote into B";
            }
            if ($form['route'] !== 'projects.store' && $own() !== $study) {
                $wrong[] = "{$form['route']}: changed what the study is";
            }
            $made = DB::table('projects')->where('company_id', $a['company'])->latest('id')->first();
            if ($form['route'] === 'projects.store' && $errors === [] && ($made->is_quick || $made->created_by !== $a['admin']->id)) {
                $wrong[] = 'projects.store: took the fields that were added';
            }
            DB::rollBack();
        }
        $this->assertSame([], $wrong);
    }
}
