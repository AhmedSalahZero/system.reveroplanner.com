<?php

namespace Tests\Feature;

use App\Models\StatisticaEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  Prices of steel or cement brought in from a file: the way people really write dates and amounts.
// ══════════════════════════════════════════════════════════════════
class StatisticaImportDatesTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    /** @return array{0: array<string, float>, 1: string} the saved values by date, and the message */
    private function import(string $csv): array
    {
        $admin = $this->makeUser('company_admin');
        $series = $this->insertRow('statistica_series', ['company_id' => $admin->company_id, 'name' => 'Steel']);
        $this->actingAs($admin)->post("/statistica/$series/import", ['file' => UploadedFile::fake()->createWithContent('prices.csv', $csv)])->assertSessionHasNoErrors();
        $saved = StatisticaEntry::where('series_id', $series)->orderBy('entry_date')->get()->mapWithKeys(fn ($e) => [$e->entry_date->format('Y-m-d') => (float) $e->value])->all();

        return [$saved, (string) session('success')];
    }

    public function test_a_date_that_can_be_read_one_way_only_is_read_right(): void
    {
        foreach (['2026-04-03', '2026/04/03', '3 Apr 2026', '3-4-2026', '03.04.2026', '46115'] as $date) {      // 46115: the date as Excel counts it
            $this->assertSame([['2026-04-03' => 38500.5], '1 entries imported, 0 skipped.'], $this->import("Date,Value,Notes\n$date,38500.50,\n"), $date);
        }
        $this->assertSame(['2026-04-01' => 100.0], $this->import("Date,Value\nApr 2026,100\n")[0]);
        $this->assertSame([[], '0 entries imported, 1 skipped.'], $this->import("Date,Value\nnext to nothing,100\n"));
    }

    /** The first of every month, day first, as Excel writes dates on a computer set to Egypt: twelve months of steel prices. */
    public function test_day_month_year_dates_fall_in_their_own_months(): void
    {
        $rows = array_map(fn ($month) => sprintf('01/%02d/2026,%d', $month, 38000 + 100 * $month), range(1, 12));
        [$saved, $message] = $this->import("Date,Value\n" . implode("\n", $rows) . "\n");
        $this->assertSame('12 entries imported, 0 skipped.', $message);
        $months = count(array_unique(array_map(fn ($date) => substr($date, 0, 7), array_keys($saved))));
        $this->assertSame(12, $months);
        $this->assertSame(38400.0, $saved['2026-04-01']);
    }

    public function test_amounts_and_files_as_people_write_them_are_read(): void
    {
        $this->assertSame(['2026-04-03' => 38500.0], $this->import("Date,Value\n2026-04-03,38500\n")[0]);
        $read = 0;
        // a heading of two lines, and one that names the unit after a comma
        $this->assertSame(['2026-04-03' => 38500.0], $this->import("Date,\"Value\nEGP\"\n2026-04-03,38500\n")[0]);
        $this->assertSame(['2026-04-03' => 38500.0], $this->import("Date;Value, EGP;Notes\n2026-04-03;38500;\n")[0]);
        foreach (["Date,Value\n2026-04-03,\"38,500\"\n", "Date,Value\n2026-04-03,٣٨٥٠٠\n", "Date;Value\n2026-04-03;38500\n"] as $csv) {
            $read += $this->import($csv)[0] === ['2026-04-03' => 38500.0] ? 1 : 0;
        }
        $this->assertSame(3, $read);
        foreach (['"1,038,500.75"' => 1038500.75, '٣٨٬٥٠٠٫٥' => 38500.5, '-12.5' => -12.5] as $written => $amount) {
            $this->assertSame(['2026-04-03' => $amount], $this->import("Date,Value\n2026-04-03,$written\n")[0], $written);
        }
        // not an amount: skipped and counted, never guessed
        foreach (['"38,50"', '"3,8500"', 'n/a', '38 500'] as $written) {
            $this->assertSame([[], '0 entries imported, 1 skipped.'], $this->import("Date,Value\n2026-04-03,$written\n"), $written);
        }
    }

    public function test_dates_with_slashes_are_day_first(): void
    {
        foreach (['03/04/2026', '3/4/2026', '3/4/26', '٠٣/٠٤/٢٠٢٦', '03/04/2026 00:00'] as $date) {
            $this->assertSame(['2026-04-03' => 100.0], $this->import("Date,Value\n$date,100\n")[0], $date);
        }
        $this->assertSame(['2026-04-25' => 100.0], $this->import("Date,Value\n25/04/2026,100\n")[0]);
        // the 25th month, and a day that does not exist
        foreach (['04/25/2026', '31/02/2026'] as $date) {
            $this->assertSame([[], '0 entries imported, 1 skipped.'], $this->import("Date,Value\n$date,100\n"), $date);
        }
    }

    public function test_a_day_that_does_not_exist_is_skipped_not_moved(): void
    {
        foreach (['2026-02-30', '2026/02/30', '30-02-2026', '31.04.2026', '30 Feb 2026', '2026-02-29'] as $date) {
            $this->assertSame([[], '0 entries imported, 1 skipped.'], $this->import("Date,Value\n$date,100\n"), $date);
        }
        $this->assertSame(['2026-02-28' => 100.0, '2028-02-29' => 200.0], $this->import("Date,Value\n2026-02-28,100\n2028-02-29,200\n")[0]);
    }

    /** 38,500 without quotes in a file whose columns are separated by commas arrives as two cells. */
    public function test_an_amount_cut_by_its_own_comma_is_put_together_or_skipped(): void
    {
        $one = fn (string $csv) => $this->import($csv);
        foreach (["Date,Value\n2026-04-03,38,500\n" => 38500.0, "Date,Value\n2026-04-03,1,038,500.75\n" => 1038500.75, "Date,Value\n2026-04-03,-38,500\n" => -38500.0,
            "Date,Value,Notes\n2026-04-03,38,500,from the factory\n" => 38500.0, "Date,Value,Notes\n2026-04-03,38,500,\n" => 38500.0, "Date,Value\n2026-04-03,٣٨,٥٠٠\n" => 38500.0] as $csv => $amount) {
            $this->assertSame(['2026-04-03' => $amount], $one($csv)[0], $csv);
        }
        // the note stays the note
        $one("Date,Value,Notes\n2026-04-03,38,500,from the factory\n");
        $this->assertSame('from the factory', StatisticaEntry::latest('id')->value('notes'));
        // it could be 38 with the note 500, or an amount with two decimals: skipped and counted, never guessed
        foreach (["Date,Value,Notes\n2026-04-03,38,500\n", "Date,Value,Notes\n2026-04-03,1,038,500\n", "Date,Value\n2026-04-03,38,50\n", "Date,Value\n2026-04-03,38500,50\n"] as $csv) {
            $this->assertSame([[], '0 entries imported, 1 skipped.'], $one($csv), $csv);
        }
        // real small values with real notes are read as before
        foreach (["Date,Value,Notes\n2026-04-03,38.5,500\n" => 38.5, "Date,Value,Notes\n2026-04-03,38,from 500\n" => 38.0, "Date;Value;Notes\n2026-04-03;38;500\n" => 38.0, "Date,Value,Notes,\n2026-04-03,38,,\n" => 38.0, "Date,Value\n2026-04-03,38,a note\n" => 38.0] as $csv => $amount) {
            $this->assertSame(['2026-04-03' => $amount], $one($csv)[0], $csv);
        }
    }

    /** The same rows typed as text in a real Excel file, next to a cell that is a true date. */
    public function test_an_excel_file_is_read_the_same_way(): void
    {
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $sheet = $book->getActiveSheet();
        $text = \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING;
        $sheet->fromArray(['Date', 'Value'], null, 'A1');
        $sheet->setCellValueExplicit('A2', '03/04/2026', $text)->setCellValueExplicit('B2', '38,500', $text);
        $sheet->setCellValueExplicit('A3', '٠١/٠٥/٢٠٢٦', $text)->setCellValueExplicit('B3', '٣٩٠٠٠', $text);
        $sheet->setCellValue('A4', 46174)->setCellValue('B4', 39500);
        $sheet->getStyle('A4')->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        $path = tempnam(sys_get_temp_dir(), 'prices');
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);
        $admin = $this->makeUser('company_admin');
        $series = $this->insertRow('statistica_series', ['company_id' => $admin->company_id, 'name' => 'Steel']);
        $this->actingAs($admin)->post("/statistica/$series/import", ['file' => UploadedFile::fake()->createWithContent('prices.xlsx', file_get_contents($path))])->assertSessionHasNoErrors();
        unlink($path);
        $this->assertSame(['2026-04-03' => 38500.0, '2026-05-01' => 39000.0, '2026-06-01' => 39500.0],
            StatisticaEntry::where('series_id', $series)->orderBy('entry_date')->get()->mapWithKeys(fn ($e) => [$e->entry_date->format('Y-m-d') => (float) $e->value])->all());
    }

    /** A month typed in Excel is shown, and saved in a CSV, as Jan-25: January 2025, not 25 January of this year. */
    public function test_months_and_short_years_are_read_as_they_are_shown(): void
    {
        $months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        $csv = "Date,Value\n";
        $right = [];
        foreach ([24, 25, 26] as $year) {
            foreach ($months as $i => $month) {
                $csv .= "$month-$year," . ($year * 1000 + $i) . "\n";
                $right[sprintf('20%d-%02d-01', $year, $i + 1)] = (float) ($year * 1000 + $i);
            }
        }
        $this->assertSame([$right, '36 entries imported, 0 skipped.'], $this->import($csv));

        foreach (['03-04-26', '03.04.26', '3-Apr-26', '3 April 2026', '"April 3, 2026"', 'Apr 3 2026', '2026-04-03T10:30:00', '2026-04-03 10:30:00', '2026.04.03', '3-APR-2026', '03-04-2026 08:00'] as $date) {
            $this->assertSame(['2026-04-03' => 100.0], $this->import("Date,Value\n$date,100\n")[0], $date);
        }
        foreach (['04/2026', '4-2026', '2026-04', 'April-2026', 'April 2026', 'Apr-2026'] as $month) {
            $this->assertSame(['2026-04-01' => 100.0], $this->import("Date,Value\n$month,100\n")[0], $month);
        }
        $this->assertSame(['1999-12-31' => 100.0], $this->import("Date,Value\n31/12/99,100\n")[0]);
    }

    /** The long date of Windows and Excel, English and Arabic, with the name of the day, 3rd, or the month in Arabic. */
    public function test_long_dates_are_read(): void
    {
        foreach (['"Friday, April 3, 2026"', 'Fri 03-Apr-2026', 'Fri. 3 April 2026', '3rd April 2026', '"April 3rd, 2026"', '3.Apr.2026', '3. April 2026',
            '3 أبريل 2026', '3 ابريل 2026', '"الجمعة، 3 أبريل، 2026"', '٣ أبريل ٢٠٢٦', '3-إبريل-26', 'الجمعة 03/04/2026'] as $date) {
            $this->assertSame(['2026-04-03' => 100.0], $this->import("Date,Value\n$date,100\n")[0], $date);
        }
        // the months as a computer set to Arabic (Egypt) shows them, and the other ways to write them
        $months = [['يناير'], ['فبراير'], ['مارس'], ['أبريل', 'ابريل', 'إبريل'], ['مايو'], ['يونيو', 'يونيه'], ['يوليو', 'يوليه'], ['أغسطس', 'اغسطس'], ['سبتمبر'], ['أكتوبر', 'اكتوبر'], ['نوفمبر'], ['ديسمبر']];
        foreach ($months as $i => $names) {
            foreach ($names as $name) {
                foreach (["$name-25", "$name 2025"] as $date) {
                    $this->assertSame([sprintf('2025-%02d-01', $i + 1) => 100.0], $this->import("Date,Value\n$date,100\n")[0], $date);
                }
            }
        }
        // a day, a word or a day that does not exist is still no date
        foreach (['Friday', 'الجمعة', 'أبريل', '3rd', '30 فبراير 2026', '31st April 2026', 'Friday April', 'Sunrise 3 April 2026'] as $text) {
            $this->assertSame([[], '0 entries imported, 1 skipped.'], $this->import("Date,Value\n$text,100\n"), $text);
        }
    }

    /** Part of a date, or a word that a program would take for today: skipped and counted, never guessed. */
    public function test_what_is_not_a_whole_date_is_skipped(): void
    {
        foreach (['2024', '3/4', '25-Jan', 'Jan 25', '12:30', 'now', 'tomorrow', 'monday', '13/2026', '20260403', '0', '1.5', '30-Feb-26', '999999'] as $text) {
            $this->assertSame([[], '0 entries imported, 1 skipped.'], $this->import("Date,Value\n$text,100\n"), $text);
        }
    }

    public function test_files_saved_by_excel_in_other_forms_are_read(): void
    {
        $note = 'سعر المصنع';
        $csv = "Date,Value,Notes\n03/04/2026,38500,$note\n";
        $tabs = str_replace(',', "\t", $csv);
        foreach (['UTF-8' => $csv, 'Arabic Windows' => iconv('UTF-8', 'CP1256', $csv), 'tabs' => $tabs, 'Unicode text' => "\xFF\xFE" . iconv('UTF-8', 'UTF-16LE', $tabs)] as $kind => $file) {
            $this->assertSame(['2026-04-03' => 38500.0], $this->import($file)[0], $kind);
            $this->assertSame($note, StatisticaEntry::latest('id')->value('notes'), $kind);
        }
    }

    public function test_a_file_with_no_rows_says_so(): void
    {
        $admin = $this->makeUser('company_admin');
        $series = $this->insertRow('statistica_series', ['company_id' => $admin->company_id, 'name' => 'Steel']);
        foreach (["Date|Value\n2026-04-03|38500\n", "Date,Value\n", ''] as $csv) {
            $this->actingAs($admin)->post("/statistica/$series/import", ['file' => UploadedFile::fake()->createWithContent('prices.csv', $csv)])
                ->assertSessionHasErrors(['file' => __('statistica.file_no_rows')]);
        }
        $this->assertStringContainsString('first column', __('statistica.file_no_rows', [], 'en'));
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', __('statistica.file_no_rows', [], 'ar'));
    }

    /** @return array{0: array<string, float>, 1: ?string} the saved values by date, and the message of a refusal */
    private function importBook(callable $fill): array
    {
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $fill($book);
        $path = tempnam(sys_get_temp_dir(), 'prices');
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);
        $admin = $this->makeUser('company_admin');
        $series = $this->insertRow('statistica_series', ['company_id' => $admin->company_id, 'name' => 'Steel']);
        $this->actingAs($admin)->post("/statistica/$series/import", ['file' => UploadedFile::fake()->createWithContent('prices.xlsx', file_get_contents($path))]);
        unlink($path);

        return [StatisticaEntry::where('series_id', $series)->orderBy('entry_date')->get()->mapWithKeys(fn ($e) => [$e->entry_date->format('Y-m-d') => (float) $e->value])->all(), session('errors')?->first('file')];
    }

    /** Dates that follow each other by a formula, and a price that is 10% over the one before: 38,500 and 42,350. */
    public function test_cells_with_a_formula_give_the_result_shown_in_them(): void
    {
        [$saved, $refused] = $this->importBook(function ($book) {
            $sheet = $book->getActiveSheet();
            $sheet->fromArray(['Date', 'Value']);
            $sheet->setCellValue('A2', 46113)->setCellValue('B2', 38500)->setCellValue('A3', '=EDATE(A2,1)')->setCellValue('B3', '=B2*1.1');
            foreach (['A2', 'A3'] as $cell) {
                $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            }
        });
        $this->assertNull($refused);
        $this->assertSame(['2026-04-01' => 38500.0, '2026-05-01' => 42350.0], $saved);
    }

    public function test_only_the_sheet_that_is_read_is_counted(): void
    {
        $long = fn ($sheet) => $sheet->fromArray(array_map(fn ($i) => [$i, $i], range(1, 10500)));
        $prices = fn ($sheet) => $sheet->fromArray([['Date', 'Value'], ['2026-04-03', 38500]]);
        [$saved, $refused] = $this->importBook(function ($book) use ($long, $prices) {
            $prices($book->getActiveSheet());
            $long($book->createSheet());
            $book->setActiveSheetIndex(0);
        });
        $this->assertSame([['2026-04-03' => 38500.0], null], [$saved, $refused]);
        // one price far under the others is not left out without a word
        [$saved, $refused] = $this->importBook(function ($book) use ($prices) {
            $prices($book->getActiveSheet());
            $book->getActiveSheet()->fromArray(['2026-05-03', 39000], null, 'A10002');
        });
        $this->assertSame([[], __('statistica.file_too_long', ['max' => '10,000'])], [$saved, $refused]);
        // the sheet itself is too long
        [$saved, $refused] = $this->importBook(fn ($book) => $long($book->getActiveSheet()));
        $this->assertSame([[], __('statistica.file_too_long', ['max' => '10,000'])], [$saved, $refused]);
    }
}
