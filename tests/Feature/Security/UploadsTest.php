<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsGoldenStudy;
use Tests\Support\SendsHostileRequests;
use Tests\TestCase;
use ZipArchive;

// ══════════════════════════════════════════════════════════════════
//  The one place that takes a file: Statistica > a price series > Import (CSV or Excel, up to 5 MB).
// ══════════════════════════════════════════════════════════════════
class UploadsTest extends TestCase
{
    use BuildsGoldenStudy, RefreshDatabase, SendsHostileRequests;

    private const HEADER = "Date,Value,Notes\n";

    private int $series;

    private array $made = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => false]);
        $this->goldenAccount();
        $this->submit('post', 'statistica.store', [], ['name' => 'Steel', 'category' => 'commodities', 'unit' => 'EGP/ton', 'frequency' => 'monthly']);
        $this->series = (int) DB::table('statistica_series')->max('id');
    }

    protected function tearDown(): void
    {
        array_map('unlink', $this->made);
        parent::tearDown();
    }

    /** An Excel file whose rows are written by hand, so that it can hold what Excel itself would never save. */
    private function excel(string $rows): string
    {
        $this->made[] = $path = sys_get_temp_dir() . '/' . uniqid('revero') . '.xlsx';
        (new Xlsx(new Spreadsheet))->save($path);
        $zip = new ZipArchive;
        $zip->open($path);
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $rows . '</sheetData></worksheet>');
        $zip->close();

        return $path;
    }

    private function row(int $n, string $date, string $value): string
    {
        return "<row r=\"$n\"><c r=\"A$n\" t=\"inlineStr\"><is><t>$date</t></is></c><c r=\"B$n\"><v>$value</v></c></row>";
    }

    private function upload(string $name, string $content): array
    {
        $response = $this->post(route('statistica.import', $this->series), ['file' => UploadedFile::fake()->createWithContent($name, $content)]);
        $refused = (bool) session('errors');
        session()->forget('errors');

        return [$response->getStatusCode(), $refused, DB::table('statistica_entries')->where('series_id', $this->series)->count()];
    }

    public function test_good_files_are_read(): void
    {
        $this->assertSame([302, false, 1], $this->upload('prices.csv', self::HEADER . "2026-01-01,38000,first\n"));
        $this->assertSame([302, false, 2], $this->upload('prices.xlsx', file_get_contents($this->excel($this->row(1, 'Date', '0') . $this->row(2, '2026-02-01', '39000')))));
    }

    public function test_other_kinds_of_files_and_big_ones_are_refused(): void
    {
        foreach (['shell.php', 'prices.csv.php', 'page.html', 'prices'] as $name) {
            $this->assertSame([302, true, 0], $this->upload($name, self::HEADER . "2026-01-01,1\n"), $name);
        }
        $this->assertSame([302, true, 0], $this->upload('prices.csv', self::HEADER . str_repeat("2026-01-01,1\n", 450000)));
        $this->post(route('statistica.import', $this->series), ['file' => 'just a text'])->assertSessionHasErrors('file');
        $this->post(route('statistica.import', $this->series), [])->assertSessionHasErrors('file');
    }

    public function test_code_and_formulas_inside_a_csv_are_skipped(): void
    {
        $this->assertSame([302, false, 0], $this->upload('prices.csv', "<?php echo 1; ?>\n<?php system('id'); ?>,1\n"));
        $this->assertSame([302, false, 1], $this->upload('prices.csv', self::HEADER . "2026-01-01,=1+1\n2026-01-02,1e999\n2026-01-03,NAN\n2026-01-04,5,=cmd|'/c calc'!A1\n"));
        $this->assertSame("=cmd|'/c calc'!A1", DB::table('statistica_entries')->value('notes'));     // kept as a text, see HostileTextTest for what goes out to Excel
    }

    public function test_an_excel_file_cannot_read_files_of_the_server(): void
    {
        $this->made[] = $path = tempnam(sys_get_temp_dir(), 'revero');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<!DOCTYPE x [<!ENTITY a SYSTEM "file:///etc/passwd">]><x>&a;</x>');
        $zip->close();
        $response = $this->post(route('statistica.import', $this->series), ['file' => UploadedFile::fake()->createWithContent('prices.xlsx', file_get_contents($path))]);
        $this->assertStringNotContainsString('root:x:0', $response->getContent());
        $this->assertSame(0, DB::table('statistica_entries')->count());
    }

    public static function brokenFiles(): array
    {
        return [
            'not an Excel file' => ['prices.xlsx', 'just words'],
            'empty Excel file' => ['prices.xlsx', ''],
            'a damaged one' => ['prices.xls', "\xD0\xCF\x11\xE0" . 'cut off here'],
            'a date with zeros' => ['prices.csv', self::HEADER . "0000-00-00,4\n"],
        ];
    }

    #[DataProvider('brokenFiles')]
    public function test_a_broken_file_gets_a_message(string $name, string $content): void
    {
        [$status, $refused, $entries] = $this->upload($name, $content);
        $this->assertSame(0, $entries);
        $this->assertSame(302, $status);
        if (! str_contains($content, '0000')) {
            $this->assertTrue($refused);
        }
    }

    public function test_a_small_file_with_one_price_in_the_last_row(): void
    {
        $file = $this->excel($this->row(1, 'Date', '0') . $this->row(1048576, '2026-02-01', '39000'));
        $this->assertLessThan(20000, filesize($file));
        $this->assertSame(422, $this->hostile("import=$file")['status'] ?? null);
    }

    public function test_a_file_that_unpacks_into_very_many_rows(): void
    {
        $rows = '';
        for ($i = 2; $i <= 200000; $i++) {
            $rows .= "<row r=\"$i\"><c r=\"A$i\"><v>1</v></c><c r=\"B$i\"><v>1</v></c></row>";
        }
        $file = $this->excel($rows);
        $this->assertLessThan(5 * 1024 * 1024, filesize($file));
        $this->assertSame(422, $this->hostile("import=$file")['status'] ?? null);
    }

    public function test_a_csv_with_very_many_prices(): void
    {
        $this->made[] = $file = sys_get_temp_dir() . '/' . uniqid('revero') . '.csv';
        $lines = self::HEADER;
        for ($i = 0; $i < 60000; $i++) {
            $lines .= date('Y-m-d', $i * 86400) . ",1\n";
        }
        file_put_contents($file, $lines);
        $this->assertLessThan(2 * 1024 * 1024, filesize($file));
        $this->assertSame(422, $this->hostile("import=$file")['status'] ?? null);
    }

    private function prices(int $count, string $value = '5'): string
    {
        $lines = self::HEADER;
        for ($i = 0; $i < $count; $i++) {
            $lines .= date('Y-m-d', $i * 86400) . ",$value\n";
        }

        return $lines;
    }

    public function test_the_longest_file_allowed_is_read_and_one_row_more_is_not(): void
    {
        $this->made[] = $file = sys_get_temp_dir() . '/' . uniqid('revero') . '.csv';
        file_put_contents($file, $this->prices(10000));
        $done = $this->hostile("import=$file");
        $this->assertSame(302, $done['status'] ?? null);
        $this->assertLessThan(15, $done['seconds']);

        $this->assertSame([302, true, 0], $this->upload('prices.csv', $this->prices(10001)));
        $rows = $this->row(1, 'Date', '0');
        for ($i = 0; $i < 10000; $i++) {
            $rows .= $this->row($i + 2, date('Y-m-d', $i * 86400), '5');
        }
        $this->assertSame([302, false, 10000], $this->upload('prices.xlsx', file_get_contents($this->excel($rows))));
    }

    public function test_the_message_says_what_to_do(): void
    {
        $send = fn (string $content) => $this->post(route('statistica.import', $this->series), ['file' => UploadedFile::fake()->createWithContent('prices.xlsx', $content)]);
        $send('just words')->assertSessionHasErrors(['file' => __('statistica.file_unreadable')]);
        $send(file_get_contents($this->excel($this->row(1, 'Date', '0') . $this->row(1048576, '2026-02-01', '39000'))))
            ->assertSessionHasErrors(['file' => __('statistica.file_too_long', ['max' => '10,000'])]);
    }

    public function test_a_date_that_already_has_a_price_is_replaced_and_the_others_stay(): void
    {
        $this->upload('prices.csv', self::HEADER . "2026-01-01,10,old\n2026-01-02,20,stays\n");
        $this->assertSame([302, false, 3], $this->upload('prices.csv', self::HEADER . "2026-01-01,11,new\n2026-01-03,30\n2026-01-03,31\nno date,5\n"));
        $this->assertSame(['2026-01-01' => ['11.000000', 'new'], '2026-01-02' => ['20.000000', 'stays'], '2026-01-03' => ['31.000000', null]],
            DB::table('statistica_entries')->orderBy('entry_date')->get()->mapWithKeys(fn ($e) => [$e->entry_date => [$e->value, $e->notes]])->all());
        $this->assertSame(3, DB::table('statistica_entries')->whereNotNull('created_at')->where('created_by', auth()->id())->count());
    }

    public function test_a_web_page_or_a_csv_named_like_excel_is_still_read(): void
    {
        $this->assertSame([302, false, 1], $this->upload('prices.xls', '<html><table><tr><td>Date</td><td>Value</td></tr><tr><td>2026-01-01</td><td>5</td></tr></table></html>'));
        $this->assertSame([302, false, 2], $this->upload('prices.xlsx', self::HEADER . "2026-01-02,6\n"));
    }
}
