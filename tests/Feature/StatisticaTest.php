<?php

namespace Tests\Feature;

use App\Models\StatisticaEntry;
use App\Models\StatisticaSeries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\Support\ReportsKnownIssues;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  StatisticaTest — the company price library:
//    list, one series, compare, forecast with influencing series;
//    add / change / delete a series; add / replace / change / delete
//    values; import CSV and Excel; template; who may change data;
//    and that one company never sees or touches another's series.
// ══════════════════════════════════════════════════════════════════
class StatisticaTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase, ReportsKnownIssues;

    private function admin(): array
    {
        $company = $this->makeCompany();

        return [$company, $this->makeUser('company_admin', $company)];
    }

    private function series($company, string $name = 'Steel', array $extra = []): StatisticaSeries
    {
        $id = $this->insertRow('statistica_series', $extra + [
            'company_id' => $company->id, 'name' => $name, 'category' => 'commodities',
            'unit' => 'EGP / ton', 'frequency' => 'monthly', 'color' => '#1D9E75',
            'is_active' => 1, 'sort_order' => 1,
        ]);

        return StatisticaSeries::findOrFail($id);
    }

    /** @param array<string,float|int> $values date => value */
    private function entries(StatisticaSeries $series, array $values): void
    {
        foreach ($values as $date => $value) {
            $this->insertRow('statistica_entries', ['series_id' => $series->id, 'entry_date' => $date, 'value' => $value]);
        }
    }

    /** Monthly values from 2024-01-01 for $count months, rising 10 a month from 100. */
    private function monthly(StatisticaSeries $series, int $count): void
    {
        $values = [];
        for ($i = 0; $i < $count; $i++) {
            $values[date('Y-m-d', strtotime("2024-01-01 +$i month"))] = 100 + 10 * $i;
        }
        $this->entries($series, $values);
    }

    // ── list ───────────────────────────────────────────────────────

    public function test_the_list_shows_only_my_companys_series_with_latest_value_and_change(): void
    {
        [$company, $user] = $this->admin();
        $steel = $this->series($company, 'Steel');
        $this->entries($steel, ['2026-01-01' => 100, '2026-02-01' => 120]);
        $this->series($company, 'Cement');
        $this->series($this->makeCompany(), 'Not Mine');

        $this->actingAs($user)->get('/statistica')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Statistica/Index')
                ->has('series', 2)
                ->where('canEdit', true)
                ->where('series.1.name', 'Steel')
                ->where('series.1.latest_value', fn ($v) => (float) $v === 120.0)
                ->where('series.1.change', fn ($v) => (float) $v === 20.0)
                ->where('series.1.change_pct', fn ($v) => (float) $v === 20.0)
                ->where('series.1.entry_count', 2)
                ->has('series.1.sparkline', 2))
            ->assertDontSee('Not Mine');
    }

    // From 0 to 5: the page of the series says +5 (with no percent, nothing divides by zero). The list has to say the same.
    public function test_a_value_after_a_zero_shows_its_change_in_the_list_too(): void
    {
        [$company, $user] = $this->admin();
        $this->entries($this->series($company, 'Fee'), ['2026-01-01' => 0, '2026-02-01' => 5]);
        $row = null;
        $this->actingAs($user)->get('/statistica')->assertOk()->assertInertia(function ($p) use (&$row) {
            $row = $p->toArray()['props']['series'][0];
        });

        $this->assertNull($row['change_pct']);
        $this->knownIssue('N42', 5, null, $row['change'] === null ? null : (float) $row['change'], 'the list hides a change that starts from zero');
    }

    public function test_a_series_with_no_values_has_no_latest_and_no_change(): void
    {
        [$company, $user] = $this->admin();
        $this->series($company, 'Empty');

        $this->actingAs($user)->get('/statistica')
            ->assertInertia(fn ($p) => $p->where('series.0.latest_value', null)->where('series.0.change', null)->where('series.0.entry_count', 0));
    }

    public function test_a_plain_user_can_look_but_not_change(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('user', $company);
        $series = $this->series($company);

        $this->actingAs($user)->get('/statistica')->assertOk()->assertInertia(fn ($p) => $p->where('canEdit', false));
        $this->actingAs($user)->get("/statistica/{$series->id}")->assertOk()->assertInertia(fn ($p) => $p->where('canEdit', false));
    }

    public function test_a_signed_out_visitor_is_sent_to_login(): void
    {
        foreach (['/statistica', '/statistica/compare', '/statistica/multivariate-forecast', '/statistica/template', '/statistica/1'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    // ── series: add / change / delete ──────────────────────────────

    public function test_a_series_can_be_added_and_opens_on_its_own_page(): void
    {
        [$company, $user] = $this->admin();

        $response = $this->actingAs($user)->post('/statistica', [
            'name' => 'Diesel', 'category' => 'oil_energy', 'frequency' => 'weekly',
            'unit' => 'EGP / litre', 'color' => '#D85A30', 'source' => 'Ministry', 'description' => 'Pump price',
        ]);

        $series = StatisticaSeries::where('company_id', $company->id)->where('name', 'Diesel')->firstOrFail();
        $response->assertRedirect("/statistica/{$series->id}")->assertSessionHas('success');
        $this->assertSame('oil_energy', $series->category);
        $this->assertSame('weekly', $series->frequency);
        $this->assertSame('#D85A30', $series->color);
        $this->assertTrue($series->is_active);
    }

    public function test_a_series_without_a_colour_gets_the_default_one(): void
    {
        [$company, $user] = $this->admin();

        $this->actingAs($user)->post('/statistica', ['name' => 'Plain', 'category' => 'custom', 'frequency' => 'monthly']);

        $this->assertSame('#3b82f6', StatisticaSeries::where('company_id', $company->id)->where('name', 'Plain')->firstOrFail()->color);
    }

    public function test_bad_series_input_is_refused_on_the_right_box(): void
    {
        [, $user] = $this->admin();

        $this->actingAs($user)->post('/statistica', ['name' => '', 'category' => 'custom', 'frequency' => 'monthly'])->assertSessionHasErrors('name');
        $this->actingAs($user)->post('/statistica', ['name' => 'X', 'category' => 'bogus', 'frequency' => 'monthly'])->assertSessionHasErrors('category');
        $this->actingAs($user)->post('/statistica', ['name' => 'X', 'category' => 'custom', 'frequency' => 'hourly'])->assertSessionHasErrors('frequency');
        $this->actingAs($user)->post('/statistica', ['name' => 'X', 'category' => 'custom', 'frequency' => 'monthly', 'color' => 'red'])->assertSessionHasErrors('color');
    }

    public function test_a_series_can_be_changed(): void
    {
        [$company, $user] = $this->admin();
        $series = $this->series($company);

        $this->actingAs($user)->put("/statistica/{$series->id}", [
            'name' => 'Steel rebar', 'category' => 'commodities', 'frequency' => 'weekly', 'unit' => 'EGP', 'color' => '#378ADD',
        ])->assertRedirect()->assertSessionHas('success');

        $series->refresh();
        $this->assertSame('Steel rebar', $series->name);
        $this->assertSame('weekly', $series->frequency);
        $this->assertSame('#378ADD', $series->color);
    }

    public function test_deleting_a_series_deletes_its_values_too(): void
    {
        [$company, $user] = $this->admin();
        $series = $this->series($company);
        $this->monthly($series, 3);

        $this->actingAs($user)->delete("/statistica/{$series->id}")->assertRedirect('/statistica')->assertSessionHas('success');

        $this->assertNull(StatisticaSeries::find($series->id));
        $this->assertSame(0, StatisticaEntry::where('series_id', $series->id)->count());
    }

    public function test_a_plain_user_cannot_add_change_or_delete_a_series(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('user', $company);
        $series = $this->series($company);

        $this->actingAs($user)->post('/statistica', ['name' => 'X', 'category' => 'custom', 'frequency' => 'monthly'])->assertForbidden();
        $this->actingAs($user)->put("/statistica/{$series->id}", ['name' => 'Y', 'category' => 'custom', 'frequency' => 'monthly'])->assertForbidden();
        $this->actingAs($user)->delete("/statistica/{$series->id}")->assertForbidden();

        $this->assertSame('Steel', $series->fresh()->name);
        $this->assertSame(1, StatisticaSeries::where('company_id', $company->id)->count());
    }

    // ── one series ─────────────────────────────────────────────────

    public function test_the_series_page_defaults_to_the_year_up_to_the_last_value(): void
    {
        [$company, $user] = $this->admin();
        $series = $this->series($company);
        $this->monthly($series, 27); // 2024-01-01 … 2026-03-01

        $this->actingAs($user)->get("/statistica/{$series->id}")->assertOk()
            ->assertInertia(fn ($p) => $p->component('Statistica/Show')
                ->where('series.name', 'Steel')
                ->where('filters.mode', 'range')
                ->where('filters.start_date', '2025-03-01')
                ->where('filters.end_date', '2026-03-01')
                ->has('entries', 13)
                ->where('bounds.count', 27)
                ->where('bounds.first', '2024-01-01')
                ->where('bounds.last', '2026-03-01'));
    }

    public function test_values_typed_for_the_future_are_not_cut_off_by_the_default_window(): void
    {
        [$company, $user] = $this->admin();
        $series = $this->series($company);
        $this->entries($series, ['2026-01-01' => 100, '2026-02-01' => 110, '2031-06-01' => 150]);

        $this->actingAs($user)->get("/statistica/{$series->id}")
            ->assertInertia(fn ($p) => $p->where('bounds.last', '2031-06-01')->has('entries', 1)->where('entries.0.entry_date', '2031-06-01'));
    }

    public function test_empty_dates_mean_all_values(): void
    {
        [$company, $user] = $this->admin();
        $series = $this->series($company);
        $this->monthly($series, 27);

        $this->actingAs($user)->get("/statistica/{$series->id}?start_date=&end_date=")
            ->assertInertia(fn ($p) => $p->where('filters.mode', 'all')->has('entries', 27)->where('filters.start_date', ''));
    }

    public function test_a_chosen_window_limits_the_table_but_not_the_forecast_or_growth(): void
    {
        [$company, $user] = $this->admin();
        $series = $this->series($company);
        $this->monthly($series, 27);

        $this->actingAs($user)->get("/statistica/{$series->id}?start_date=2025-01-01&end_date=2025-03-01")
            ->assertInertia(fn ($p) => $p
                ->has('entries', 3)
                ->where('bounds.count', 27)
                ->has('forecast', 6)           // monthly series → 6 steps, from every value
                ->has('growth.pop', 26)
                ->has('growth.yoy', 15));      // 2025-01 … 2026-03 each have a value a year before
    }

    public function test_fewer_than_four_values_give_no_forecast(): void
    {
        [$company, $user] = $this->admin();
        $series = $this->series($company);
        $this->entries($series, ['2026-01-01' => 1, '2026-02-01' => 2, '2026-03-01' => 3]);

        $this->actingAs($user)->get("/statistica/{$series->id}")->assertInertia(fn ($p) => $p->has('forecast', 0));
    }

    public function test_a_series_with_no_values_opens_without_error(): void
    {
        [$company, $user] = $this->admin();
        $series = $this->series($company);

        $this->actingAs($user)->get("/statistica/{$series->id}")->assertOk()
            ->assertInertia(fn ($p) => $p->has('entries', 0)->where('bounds.count', 0)->where('bounds.last', null));
    }

    // ── values ─────────────────────────────────────────────────────

    public function test_a_value_can_be_added(): void
    {
        [$company, $user] = $this->admin();
        $series = $this->series($company);

        $this->actingAs($user)->post("/statistica/{$series->id}/entries", ['entry_date' => '2026-05-01', 'value' => '131.5', 'notes' => 'Mill price'])
            ->assertRedirect()->assertSessionHas('success');

        $entry = StatisticaEntry::where('series_id', $series->id)->firstOrFail();
        $this->assertSame('2026-05-01', $entry->entry_date->format('Y-m-d'));
        $this->assertEquals(131.5, (float) $entry->value);
        $this->assertSame('Mill price', $entry->notes);
        $this->assertEquals($user->id, $entry->created_by);
    }

    public function test_typing_the_same_date_again_replaces_the_value(): void
    {
        [$company, $user] = $this->admin();
        $series = $this->series($company);

        $this->actingAs($user)->post("/statistica/{$series->id}/entries", ['entry_date' => '2026-05-01', 'value' => 100]);
        $this->actingAs($user)->post("/statistica/{$series->id}/entries", ['entry_date' => '2026-05-01', 'value' => 105]);

        $this->assertSame(1, StatisticaEntry::where('series_id', $series->id)->count());
        $this->assertEquals(105, (float) StatisticaEntry::where('series_id', $series->id)->first()->value);
    }

    public function test_a_bad_value_or_date_is_refused(): void
    {
        [$company, $user] = $this->admin();
        $series = $this->series($company);

        $this->actingAs($user)->post("/statistica/{$series->id}/entries", ['entry_date' => '', 'value' => 1])->assertSessionHasErrors('entry_date');
        $this->actingAs($user)->post("/statistica/{$series->id}/entries", ['entry_date' => 'nonsense', 'value' => 1])->assertSessionHasErrors('entry_date');
        $this->actingAs($user)->post("/statistica/{$series->id}/entries", ['entry_date' => '2026-05-01', 'value' => 'abc'])->assertSessionHasErrors('value');
        $this->actingAs($user)->post("/statistica/{$series->id}/entries", ['entry_date' => '2026-05-01', 'value' => ''])->assertSessionHasErrors('value');
        $this->assertSame(0, StatisticaEntry::where('series_id', $series->id)->count());
    }

    public function test_a_negative_value_is_allowed(): void
    {
        [$company, $user] = $this->admin();
        $series = $this->series($company, 'Rate');

        $this->actingAs($user)->post("/statistica/{$series->id}/entries", ['entry_date' => '2026-05-01', 'value' => -2.5])->assertSessionHasNoErrors();

        $this->assertEquals(-2.5, (float) StatisticaEntry::where('series_id', $series->id)->first()->value);
    }

    public function test_a_value_can_be_changed(): void
    {
        [$company, $user] = $this->admin();
        $series = $this->series($company);
        $this->entries($series, ['2026-01-01' => 100]);
        $entry = StatisticaEntry::where('series_id', $series->id)->firstOrFail();

        $this->actingAs($user)->put("/statistica/{$series->id}/entries/{$entry->id}", ['entry_date' => '2026-01-15', 'value' => 111, 'notes' => 'moved'])
            ->assertRedirect()->assertSessionHas('success');

        $entry->refresh();
        $this->assertSame('2026-01-15', $entry->entry_date->format('Y-m-d'));
        $this->assertEquals(111, (float) $entry->value);
    }

    public function test_changing_a_value_onto_a_date_that_already_has_one_is_refused(): void
    {
        [$company, $user] = $this->admin();
        $series = $this->series($company);
        $this->entries($series, ['2026-01-01' => 100, '2026-02-01' => 110]);
        $entry = StatisticaEntry::where('series_id', $series->id)->where('entry_date', '2026-01-01')->firstOrFail();

        $this->actingAs($user)->put("/statistica/{$series->id}/entries/{$entry->id}", ['entry_date' => '2026-02-01', 'value' => 100])
            ->assertSessionHasErrors('entry_date');

        $this->assertSame('2026-01-01', $entry->fresh()->entry_date->format('Y-m-d'));
    }

    public function test_saving_a_value_on_its_own_date_is_not_a_clash(): void
    {
        [$company, $user] = $this->admin();
        $series = $this->series($company);
        $this->entries($series, ['2026-01-01' => 100]);
        $entry = StatisticaEntry::where('series_id', $series->id)->firstOrFail();

        $this->actingAs($user)->put("/statistica/{$series->id}/entries/{$entry->id}", ['entry_date' => '2026-01-01', 'value' => 101])
            ->assertSessionHasNoErrors();

        $this->assertEquals(101, (float) $entry->fresh()->value);
    }

    public function test_a_value_can_be_deleted(): void
    {
        [$company, $user] = $this->admin();
        $series = $this->series($company);
        $this->entries($series, ['2026-01-01' => 100]);
        $entry = StatisticaEntry::where('series_id', $series->id)->firstOrFail();

        $this->actingAs($user)->delete("/statistica/{$series->id}/entries/{$entry->id}")->assertRedirect()->assertSessionHas('success');

        $this->assertNull(StatisticaEntry::find($entry->id));
    }

    public function test_several_values_can_be_deleted_at_once_and_only_from_this_series(): void
    {
        [$company, $user] = $this->admin();
        $series = $this->series($company);
        $other = $this->series($company, 'Cement');
        $this->entries($series, ['2026-01-01' => 1, '2026-02-01' => 2, '2026-03-01' => 3]);
        $this->entries($other, ['2026-01-01' => 9]);
        $ids = StatisticaEntry::where('series_id', $series->id)->whereIn('entry_date', ['2026-01-01', '2026-02-01'])->pluck('id')->all();
        $foreign = StatisticaEntry::where('series_id', $other->id)->value('id');

        $this->actingAs($user)->post("/statistica/{$series->id}/entries/bulk-delete", ['ids' => array_merge($ids, [$foreign])])
            ->assertRedirect()->assertSessionHas('success');

        $this->assertSame(1, StatisticaEntry::where('series_id', $series->id)->count());
        $this->assertSame(1, StatisticaEntry::where('series_id', $other->id)->count());
    }

    public function test_bulk_delete_needs_at_least_one_id(): void
    {
        [$company, $user] = $this->admin();
        $series = $this->series($company);

        $this->actingAs($user)->post("/statistica/{$series->id}/entries/bulk-delete", ['ids' => []])->assertSessionHasErrors('ids');
    }

    public function test_a_value_cannot_be_reached_through_another_series(): void
    {
        [$company, $user] = $this->admin();
        $a = $this->series($company, 'A');
        $b = $this->series($company, 'B');
        $this->entries($b, ['2026-01-01' => 1]);
        $entry = StatisticaEntry::where('series_id', $b->id)->firstOrFail();

        $this->actingAs($user)->put("/statistica/{$a->id}/entries/{$entry->id}", ['entry_date' => '2026-01-01', 'value' => 5])->assertNotFound();
        $this->actingAs($user)->delete("/statistica/{$a->id}/entries/{$entry->id}")->assertNotFound();
        $this->assertEquals(1, (float) $entry->fresh()->value);
    }

    public function test_a_plain_user_cannot_change_values_or_import(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('user', $company);
        $series = $this->series($company);
        $this->entries($series, ['2026-01-01' => 1]);
        $entry = StatisticaEntry::where('series_id', $series->id)->firstOrFail();

        $this->actingAs($user)->post("/statistica/{$series->id}/entries", ['entry_date' => '2026-02-01', 'value' => 2])->assertForbidden();
        $this->actingAs($user)->put("/statistica/{$series->id}/entries/{$entry->id}", ['entry_date' => '2026-01-01', 'value' => 9])->assertForbidden();
        $this->actingAs($user)->delete("/statistica/{$series->id}/entries/{$entry->id}")->assertForbidden();
        $this->actingAs($user)->post("/statistica/{$series->id}/entries/bulk-delete", ['ids' => [$entry->id]])->assertForbidden();
        $this->actingAs($user)->post("/statistica/{$series->id}/import", ['file' => UploadedFile::fake()->createWithContent('a.csv', "Date,Value\n2026-02-01,5\n")])->assertForbidden();

        $this->assertSame(1, StatisticaEntry::where('series_id', $series->id)->count());
        $this->assertEquals(1, (float) $entry->fresh()->value);
    }

    // ── import / template ──────────────────────────────────────────

    public function test_a_csv_is_imported_and_existing_dates_are_replaced(): void
    {
        [$company, $user] = $this->admin();
        $series = $this->series($company);
        $this->entries($series, ['2026-01-01' => 1]);
        $csv = "Date,Value,Notes\n2026-01-01,30.5,first\n2026-02-01,31,\n2026-03-01,32.25,third\n";

        $this->actingAs($user)->post("/statistica/{$series->id}/import", ['file' => UploadedFile::fake()->createWithContent('prices.csv', $csv)])
            ->assertRedirect()->assertSessionHas('success');

        $rows = StatisticaEntry::where('series_id', $series->id)->orderBy('entry_date')->get();
        $this->assertCount(3, $rows);
        $this->assertEquals(30.5, (float) $rows[0]->value);
        $this->assertSame('first', $rows[0]->notes);
        $this->assertNull($rows[1]->notes);
        $this->assertEquals(32.25, (float) $rows[2]->value);
    }

    public function test_a_csv_saved_with_a_byte_order_mark_is_read_correctly(): void
    {
        [$company, $user] = $this->admin();
        $series = $this->series($company);
        $csv = "\xEF\xBB\xBFDate,Value\n2026-01-01,10\n2026-02-01,11\n";

        $this->actingAs($user)->post("/statistica/{$series->id}/import", ['file' => UploadedFile::fake()->createWithContent('bom.csv', $csv)]);

        $this->assertSame(2, StatisticaEntry::where('series_id', $series->id)->count());
    }

    public function test_bad_rows_are_skipped_and_the_good_ones_kept(): void
    {
        [$company, $user] = $this->admin();
        $series = $this->series($company);
        $csv = "Date,Value\n2026-01-01,10\nnot-a-date,5\n2026-03-01,abc\n2026-04-01,12\n";

        $this->actingAs($user)->post("/statistica/{$series->id}/import", ['file' => UploadedFile::fake()->createWithContent('mixed.csv', $csv)])
            ->assertSessionHas('success', '2 entries imported, 2 skipped.');

        $this->assertSame(2, StatisticaEntry::where('series_id', $series->id)->count());
    }

    public function test_an_excel_file_is_imported_with_real_dates(): void
    {
        [$company, $user] = $this->admin();
        $series = $this->series($company);

        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setCellValue('A1', 'Date')->setCellValue('B1', 'Value')->setCellValue('C1', 'Notes');
        $sheet->setCellValue('A2', ExcelDate::PHPToExcel(new \DateTime('2026-01-05')))->setCellValue('B2', 12.5)->setCellValue('C2', 'from excel');
        $sheet->getStyle('A2')->getNumberFormat()->setFormatCode('yyyy-mm-dd');
        $sheet->setCellValue('A3', '2026-02-05')->setCellValue('B3', 13);
        $path = tempnam(sys_get_temp_dir(), 'stat') . '.xlsx';
        (new Xlsx($book))->save($path);

        $this->actingAs($user)->post("/statistica/{$series->id}/import", ['file' => new UploadedFile($path, 'prices.xlsx', null, null, true)])
            ->assertSessionHas('success');
        @unlink($path);

        $rows = StatisticaEntry::where('series_id', $series->id)->orderBy('entry_date')->get();
        $this->assertCount(2, $rows);
        $this->assertSame('2026-01-05', $rows[0]->entry_date->format('Y-m-d'));
        $this->assertEquals(12.5, (float) $rows[0]->value);
        $this->assertSame('from excel', $rows[0]->notes);
        $this->assertSame('2026-02-05', $rows[1]->entry_date->format('Y-m-d'));
    }

    public function test_another_kind_of_file_is_refused(): void
    {
        [$company, $user] = $this->admin();
        $series = $this->series($company);

        $this->actingAs($user)->post("/statistica/{$series->id}/import", ['file' => UploadedFile::fake()->createWithContent('prices.pdf', 'x')])
            ->assertSessionHasErrors('file');
        $this->actingAs($user)->post("/statistica/{$series->id}/import", [])->assertSessionHasErrors('file');
        $this->assertSame(0, StatisticaEntry::where('series_id', $series->id)->count());
    }

    public function test_the_template_is_a_csv_with_the_three_columns(): void
    {
        [, $user] = $this->admin();

        $response = $this->actingAs($user)->get('/statistica/template')->assertOk();

        $this->assertStringContainsString('statistica_import_template.csv', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('Date,Value,Notes', $response->getContent());
    }

    // ── compare ────────────────────────────────────────────────────

    public function test_compare_lists_the_active_series_and_loads_the_chosen_ones(): void
    {
        [$company, $user] = $this->admin();
        $a = $this->series($company, 'Steel');
        $b = $this->series($company, 'Cement');
        $this->series($company, 'Retired', ['is_active' => 0]);
        $this->entries($a, ['2026-01-01' => 100, '2026-02-01' => 110]);
        $this->entries($b, ['2026-01-01' => 50]);

        $this->actingAs($user)->get("/statistica/compare?series={$a->id},{$b->id}")->assertOk()
            ->assertInertia(fn ($p) => $p->component('Statistica/Compare')
                ->has('allSeries', 2)
                ->has('seriesData', 2)
                ->where('selected', [$a->id, $b->id])
                ->where('seriesData.0.entries', fn ($e) => (float) ($e['2026-01-01'] ?? 0) === 100.0 && (float) ($e['2026-02-01'] ?? 0) === 110.0));
    }

    public function test_compare_ignores_other_companys_series(): void
    {
        [$company, $user] = $this->admin();
        $mine = $this->series($company, 'Mine');
        $theirs = $this->series($this->makeCompany(), 'Theirs');

        $this->actingAs($user)->get("/statistica/compare?series={$mine->id},{$theirs->id}")
            ->assertInertia(fn ($p) => $p->has('seriesData', 1)->where('selected', [$mine->id]));
    }

    public function test_compare_with_nothing_chosen_is_just_the_picker(): void
    {
        [$company, $user] = $this->admin();
        $this->series($company);

        $this->actingAs($user)->get('/statistica/compare')->assertOk()
            ->assertInertia(fn ($p) => $p->has('seriesData', 0)->has('selected', 0)->has('allSeries', 1));
    }

    // ── forecast with influencing series ───────────────────────────

    public function test_the_forecast_page_opens_empty_until_series_are_chosen(): void
    {
        [$company, $user] = $this->admin();
        $this->series($company);

        $this->actingAs($user)->get('/statistica/multivariate-forecast')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Statistica/Multivariate')->where('result', null)->where('error', null)->has('allSeries', 1));
    }

    public function test_a_target_driven_by_another_series_gives_a_forecast_and_a_perfect_fit(): void
    {
        [$company, $user] = $this->admin();
        $target = $this->series($company, 'Steel');
        $driver = $this->series($company, 'USD');
        $pv = [5, 9, 6, 12, 8, 15, 10, 18];
        $t = $d = [];
        foreach ($pv as $i => $v) {
            $date = date('Y-m-d', strtotime("2025-01-01 +$i month"));
            $d[$date] = $v;
            $t[$date] = 10 + 2 * $v;
        }
        $this->entries($target, $t);
        $this->entries($driver, $d);

        $this->actingAs($user)->get("/statistica/multivariate-forecast?target={$target->id}&predictors={$driver->id}")->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('error', null)
                ->where('targetId', $target->id)
                ->where('result.target.name', 'Steel')
                ->where('result.overlap_count', 8)
                ->has('result.target.forecast', 6)
                ->has('result.coefficients', 1)
                ->where('result.coefficients.0.series_id', $driver->id)
                ->where('result.r_squared', fn ($r) => abs($r - 1) < 1e-6));
    }

    public function test_the_forecast_page_explains_why_it_cannot_run(): void
    {
        [$company, $user] = $this->admin();
        $target = $this->series($company, 'Steel');
        $driver = $this->series($company, 'USD');
        $this->monthly($target, 3);
        $this->monthly($driver, 8);

        $this->actingAs($user)->get("/statistica/multivariate-forecast?target={$target->id}&predictors={$driver->id}")
            ->assertInertia(fn ($p) => $p->where('result', null)->where('error', 'The series to forecast needs at least 4 entries.'));

        $this->actingAs($user)->get("/statistica/multivariate-forecast?target=99999&predictors={$driver->id}")
            ->assertInertia(fn ($p) => $p->where('result', null)->where('error', 'The series to forecast was not found.'));
    }

    public function test_the_forecast_page_cannot_use_another_companys_series(): void
    {
        [$company, $user] = $this->admin();
        $theirs = $this->series($this->makeCompany(), 'Theirs');
        $mine = $this->series($company, 'Mine');
        $this->monthly($mine, 8);

        $this->actingAs($user)->get("/statistica/multivariate-forecast?target={$theirs->id}&predictors={$mine->id}")
            ->assertInertia(fn ($p) => $p->where('result', null)->where('error', 'The series to forecast was not found.'));
    }

    // ── other companies ────────────────────────────────────────────

    public function test_another_companys_series_cannot_be_opened_changed_or_filled(): void
    {
        [, $user] = $this->admin();
        $theirs = $this->series($this->makeCompany(), 'Theirs');
        $this->entries($theirs, ['2026-01-01' => 5]);
        $entry = StatisticaEntry::where('series_id', $theirs->id)->firstOrFail();

        $this->actingAs($user)->get("/statistica/{$theirs->id}")->assertNotFound();
        $this->actingAs($user)->put("/statistica/{$theirs->id}", ['name' => 'Mine now', 'category' => 'custom', 'frequency' => 'monthly'])->assertNotFound();
        $this->actingAs($user)->delete("/statistica/{$theirs->id}")->assertNotFound();
        $this->actingAs($user)->post("/statistica/{$theirs->id}/entries", ['entry_date' => '2026-02-01', 'value' => 1])->assertNotFound();
        $this->actingAs($user)->put("/statistica/{$theirs->id}/entries/{$entry->id}", ['entry_date' => '2026-01-01', 'value' => 9])->assertNotFound();
        $this->actingAs($user)->delete("/statistica/{$theirs->id}/entries/{$entry->id}")->assertNotFound();
        $this->actingAs($user)->post("/statistica/{$theirs->id}/entries/bulk-delete", ['ids' => [$entry->id]])->assertNotFound();
        $this->actingAs($user)->post("/statistica/{$theirs->id}/import", ['file' => UploadedFile::fake()->createWithContent('a.csv', "Date,Value\n2026-02-01,5\n")])->assertNotFound();

        $this->assertSame('Theirs', $theirs->fresh()->name);
        $this->assertSame(1, StatisticaEntry::where('series_id', $theirs->id)->count());
        $this->assertEquals(5, (float) $entry->fresh()->value);
    }
}
