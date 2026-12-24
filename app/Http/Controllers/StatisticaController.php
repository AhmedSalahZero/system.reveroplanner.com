<?php

// ══════════════════════════════════════════════════════════════════
//  StatisticaController
//
//  The company's price library: series (cement, steel, USD/EGP …)
//  with dated entries the company types or imports. Pages: list,
//  one series (chart, growth, forecast, entries), compare, and a
//  multi-series forecast.
//
//  Everyone in the company can look; only the company admin (and the
//  super admin working inside a company) can change data.
//
//  The prices that drive a study are the ones typed here BY HAND. The
//  forecast is for looking at direction only and is never connected to
//  construction cost.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Models\StatisticaEntry;
use App\Models\StatisticaSeries;
use App\Services\StatisticaForecast;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class StatisticaController extends Controller
{
    /** Rows one file may hold: a price a day for 27 years. */
    private const MAX_IMPORT_ROWS = 10000;

    private const MAX_UNPACKED_BYTES = 20 * 1024 * 1024;

    public function __construct(private StatisticaForecast $forecasts)
    {
    }

    // ── helpers ──────────────────────────────────────────────────

    private function canEdit(): bool
    {
        $user = Auth::user();

        return $user->isSuperAdmin() || $user->isCompanyAdmin();
    }

    private function authorizeWrite(): void
    {
        abort_unless($this->canEdit(), 403, __('statistica.read_only'));
    }

    private function own(Request $request, StatisticaSeries $series): StatisticaSeries
    {
        abort_unless($series->company_id === $request->activeCompany()->id, 404);

        return $series;
    }

    /** [{entry_date, value}] oldest first, as plain arrays. */
    private function entriesOf(StatisticaSeries $series): array
    {
        return $series->entries()->get(['entry_date', 'value'])
            ->map(fn ($e) => ['entry_date' => $e->entry_date->format('Y-m-d'), 'value' => (float) $e->value])
            ->all();
    }

    private function seriesFields(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'category' => ['required', Rule::in(StatisticaSeries::CATEGORIES)],
            'unit' => ['nullable', 'string', 'max:30'],
            'frequency' => ['required', Rule::in(StatisticaSeries::FREQUENCIES)],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'description' => ['nullable', 'string', 'max:500'],
            'source' => ['nullable', 'string', 'max:100'],
        ]);
    }

    private function pickList(Request $request)
    {
        return $request->activeCompany()->statisticaSeries()
            ->where('is_active', true)
            ->orderBy('category')->orderBy('name')
            ->get(['id', 'name', 'category', 'unit', 'color', 'frequency']);
    }

    // ── list ─────────────────────────────────────────────────────

    public function index(Request $request): Response
    {
        $series = $request->activeCompany()->statisticaSeries()
            ->with('entries:id,series_id,entry_date,value')
            ->orderBy('sort_order')->orderBy('category')->orderBy('name')
            ->get()
            ->map(function (StatisticaSeries $s) {
                $entries = $s->entries;
                $count = $entries->count();
                $latest = $entries->last();
                $previous = $count >= 2 ? $entries[$count - 2] : null;

                $change = $changePct = null;
                if ($latest && $previous && (float) $previous->value != 0.0) {
                    $change = round((float) $latest->value - (float) $previous->value, 4);
                    $changePct = round((($latest->value - $previous->value) / abs($previous->value)) * 100, 2);
                }

                return [
                    'id' => $s->id,
                    'name' => $s->name,
                    'category' => $s->category,
                    'unit' => $s->unit,
                    'frequency' => $s->frequency,
                    'color' => $s->color,
                    'description' => $s->description,
                    'source' => $s->source,
                    'is_active' => $s->is_active,
                    'entry_count' => $count,
                    'latest_value' => $latest ? (float) $latest->value : null,
                    'latest_date' => $latest?->entry_date->format('Y-m-d'),
                    'change' => $change,
                    'change_pct' => $changePct,
                    'sparkline' => $entries->slice(-20)->values()->map(fn ($e) => [
                        'date' => $e->entry_date->format('Y-m-d'),
                        'value' => (float) $e->value,
                    ]),
                ];
            });

        return Inertia::render('Statistica/Index', [
            'series' => $series,
            'canEdit' => $this->canEdit(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeWrite();
        $data = $this->seriesFields($request);

        $company = $request->activeCompany();
        $series = StatisticaSeries::create([
            'company_id' => $company->id,
            'name' => $data['name'],
            'category' => $data['category'],
            'unit' => $data['unit'] ?? '',
            'frequency' => $data['frequency'],
            'color' => $data['color'] ?? '#3b82f6',
            'description' => $data['description'] ?? null,
            'source' => $data['source'] ?? null,
            'is_active' => true,
            'sort_order' => ((int) $company->statisticaSeries()->max('sort_order')) + 1,
        ]);

        return redirect()->route('statistica.show', $series)
            ->with('success', __('statistica.series_created', ['name' => $series->name]));
    }

    // ── one series ───────────────────────────────────────────────

    public function show(Request $request, StatisticaSeries $series): Response
    {
        $this->own($request, $series);

        // Forecast, growth and the range buttons always use every entry.
        $every = $this->entriesOf($series);
        $first = $every ? $every[0]['entry_date'] : null;
        $last = $every ? $every[count($every) - 1]['entry_date'] : null;

        // Default window: the year up to the LAST entry (so prices typed for
        // coming months are not cut off). Both dates empty means "all".
        // (Laravel turns an empty box into null, so "sent but empty" is has() && !filled().)
        // a date that cannot be read is treated as not typed
        $date = fn (string $key) => is_string($v = $request->input($key)) && $v !== '' ? $this->parseDate($v) : null;
        $all = $request->has('start_date') && ! $request->filled('start_date') && ! $request->filled('end_date');
        $anchor = Carbon::parse($last ?? now()->format('Y-m-d'));
        $start = $date('start_date') ?? $anchor->copy()->subYear()->format('Y-m-d');
        $end = $date('end_date') ?? $anchor->format('Y-m-d');

        $query = $series->entries()->with('createdBy:id,name');
        if (! $all) {
            $query->whereBetween('entry_date', [$start, $end]);
        }

        $entries = $query->get()->map(fn (StatisticaEntry $e) => [
            'id' => $e->id,
            'entry_date' => $e->entry_date->format('Y-m-d'),
            'value' => (float) $e->value,
            'notes' => $e->notes,
            'created_by_name' => $e->createdBy?->name,
        ]);

        return Inertia::render('Statistica/Show', [
            'series' => $series->only(['id', 'name', 'category', 'unit', 'frequency', 'color', 'description', 'source', 'is_active']),
            'entries' => $entries,
            'forecast' => $this->forecasts->forecast($every, $series->frequency),
            'growth' => $this->forecasts->growth($every),
            'filters' => [
                'start_date' => $all ? '' : $start,
                'end_date' => $all ? '' : $end,
                'mode' => $all ? 'all' : 'range',
            ],
            'bounds' => ['first' => $first, 'last' => $last, 'count' => count($every)],
            'canEdit' => $this->canEdit(),
        ]);
    }

    public function update(Request $request, StatisticaSeries $series): RedirectResponse
    {
        $this->authorizeWrite();
        $this->own($request, $series);
        $data = $this->seriesFields($request);

        $series->update([
            'name' => $data['name'],
            'category' => $data['category'],
            'unit' => $data['unit'] ?? '',
            'frequency' => $data['frequency'],
            'color' => $data['color'] ?? '#3b82f6',
            'description' => $data['description'] ?? null,
            'source' => $data['source'] ?? null,
        ]);

        return back()->with('success', __('statistica.series_updated', ['name' => $series->name]));
    }

    public function destroy(Request $request, StatisticaSeries $series): RedirectResponse
    {
        $this->authorizeWrite();
        $this->own($request, $series);

        $name = $series->name;
        $series->delete();   // its entries go with it (cascade)

        return redirect()->route('statistica.index')
            ->with('success', __('statistica.series_deleted', ['name' => $name]));
    }

    // ── entries ──────────────────────────────────────────────────

    public function storeEntry(Request $request, StatisticaSeries $series): RedirectResponse
    {
        $this->authorizeWrite();
        $this->own($request, $series);

        $data = $request->validate([
            'entry_date' => ['required', 'date'],
            'value' => ['required', 'numeric', 'between:-999999999999,999999999999'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        // A date typed twice replaces the earlier value.
        StatisticaEntry::updateOrCreate(
            ['series_id' => $series->id, 'entry_date' => Carbon::parse($data['entry_date'])->format('Y-m-d')],
            ['value' => $data['value'], 'notes' => $data['notes'] ?? null, 'created_by' => Auth::id()],
        );

        return back()->with('success', __('statistica.entry_saved'));
    }

    public function updateEntry(Request $request, StatisticaSeries $series, StatisticaEntry $entry): RedirectResponse
    {
        $this->authorizeWrite();
        $this->own($request, $series);
        abort_unless($entry->series_id === $series->id, 404);

        $data = $request->validate([
            'entry_date' => ['required', 'date', Rule::unique('statistica_entries', 'entry_date')
                ->where('series_id', $series->id)->ignore($entry->id)],
            'value' => ['required', 'numeric', 'between:-999999999999,999999999999'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['entry_date.unique' => __('statistica.date_taken')]);

        $entry->update([
            'entry_date' => Carbon::parse($data['entry_date'])->format('Y-m-d'),
            'value' => $data['value'],
            'notes' => $data['notes'] ?? null,
        ]);

        return back()->with('success', __('statistica.entry_updated'));
    }

    public function destroyEntry(Request $request, StatisticaSeries $series, StatisticaEntry $entry): RedirectResponse
    {
        $this->authorizeWrite();
        $this->own($request, $series);
        abort_unless($entry->series_id === $series->id, 404);

        $entry->delete();

        return back()->with('success', __('statistica.entry_deleted'));
    }

    public function bulkDeleteEntries(Request $request, StatisticaSeries $series): RedirectResponse
    {
        $this->authorizeWrite();
        $this->own($request, $series);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:5000'],
            'ids.*' => ['required', 'integer'],
        ]);

        $deleted = StatisticaEntry::where('series_id', $series->id)->whereIn('id', $data['ids'])->delete();

        return back()->with('success', __('statistica.entries_deleted', ['count' => $deleted]));
    }

    // ── import / template ────────────────────────────────────────

    public function importCsv(Request $request, StatisticaSeries $series): RedirectResponse
    {
        $this->authorizeWrite();
        $this->own($request, $series);

        $request->validate(['file' => ['required', 'file', 'max:5120']]);

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, ['csv', 'txt', 'xlsx', 'xls'], true)) {
            return back()->withErrors(['file' => __('statistica.file_type')]);
        }

        try {
            $rows = in_array($extension, ['xlsx', 'xls'], true)
                ? $this->rowsFromExcel($file->getRealPath())
                : $this->rowsFromCsv($file->getRealPath());
        } catch (\PhpOffice\PhpSpreadsheet\Exception|\ErrorException|\ValueError|\TypeError) {
            // a damaged file, or one that only carries the name of an Excel file
            return back()->withErrors(['file' => __('statistica.file_unreadable')]);
        }
        if ($rows === []) {
            return back()->withErrors(['file' => __('statistica.file_no_rows')]);
        }
        if ($rows === null) {
            return back()->withErrors(['file' => __('statistica.file_too_long', ['max' => number_format(self::MAX_IMPORT_ROWS)])]);
        }

        $imported = 0;
        $skipped = 0;
        $entries = [];
        foreach ($rows as $row) {
            $date = $this->parseDate($row['date']);
            $value = $this->readAmount($row['value']);

            if ($date === null || $value === null || abs($value) >= 1e12) {
                $skipped++;
                continue;
            }

            // a date written twice keeps the last value
            $entries[$date] = ['series_id' => $series->id, 'entry_date' => $date, 'value' => $value,
                'notes' => $row['notes'] !== '' ? mb_substr($row['notes'], 0, 500) : null, 'created_by' => Auth::id()];
            $imported++;
        }

        // all or nothing; a date that already has a value is replaced
        DB::transaction(function () use ($entries) {
            foreach (array_chunk($entries, 500) as $part) {
                StatisticaEntry::upsert($part, ['series_id', 'entry_date'], ['value', 'notes', 'created_by']);
            }
        });

        return back()->with('success', __('statistica.imported', ['imported' => $imported, 'skipped' => $skipped]));
    }

    /** null when the file has more than MAX_IMPORT_ROWS rows. */
    private function rowsFromCsv(string $path): ?array
    {
        $rows = [];
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $this->utf8((string) file_get_contents($path)));
        rewind($handle);
        $between = $this->separator((string) fgets($handle));
        rewind($handle);
        $columns = count(fgetcsv($handle, null, $between) ?: []);           // header row
        while (count($rows) <= self::MAX_IMPORT_ROWS && ($row = fgetcsv($handle, null, $between)) !== false) {
            if (count($row) >= 2 && trim((string) $row[0]) !== '') {
                $row = $between === ',' ? $this->joinAmount($row, count($row) - $columns) : $row;
                $rows[] = ['date' => trim($row[0]), 'value' => trim($row[1]), 'notes' => trim($row[2] ?? '')];
            }
        }
        fclose($handle);

        return count($rows) > self::MAX_IMPORT_ROWS ? null : $rows;
    }

    /** Excel saves a CSV in the letters of Windows (Arabic ones here), and its "Unicode Text" in UTF-16. */
    private function utf8(string $text): string
    {
        if (str_starts_with($text, "\xFF\xFE") || str_starts_with($text, "\xFE\xFF")) {
            return mb_convert_encoding(substr($text, 2), 'UTF-8', $text[0] === "\xFF" ? 'UTF-16LE' : 'UTF-16BE');
        }
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            return substr($text, 3);
        }

        return mb_check_encoding($text, 'UTF-8') ? $text : (string) iconv('CP1256', 'UTF-8//IGNORE', $text);
    }

    /** null when the sheet goes past MAX_IMPORT_ROWS. */
    private function rowsFromExcel(string $path): ?array
    {
        // files saved by websites are often a web page or a CSV with the name of an Excel file
        $type = IOFactory::identify($path, ['Xlsx', 'Xls', 'Xml', 'Html', 'Csv']);
        $reader = IOFactory::createReader($type);
        if ($this->excelIsTooLong($type, $path)) {
            return null;
        }
        // Rows past the limit are not kept in memory, only remembered: how far each sheet goes.
        $filter = new class(self::MAX_IMPORT_ROWS + 1) implements IReadFilter {
            public array $furthest = [];

            public function __construct(private int $lastRow)
            {
            }

            public function readCell($columnAddress, $row, $worksheetName = ''): bool
            {
                $this->furthest[$worksheetName] = max($this->furthest[$worksheetName] ?? 0, $row);

                return $row <= $this->lastRow && in_array($columnAddress, ['A', 'B', 'C'], true);
            }
        };
        $reader->setReadFilter($filter);
        $reader->setReadDataOnly(false);   // dates need their format to be recognised
        $sheet = $reader->load($path)->getActiveSheet();
        // some kinds of file do not name the sheet
        if (max($filter->furthest[$sheet->getTitle()] ?? 0, $filter->furthest[''] ?? 0) > self::MAX_IMPORT_ROWS + 1) {
            return null;
        }

        $rows = [];
        for ($i = 2; $i <= $sheet->getHighestDataRow(); $i++) {
            $dateCell = $sheet->getCell('A' . $i);
            $raw = $this->shown($dateCell);
            $value = $this->shown($sheet->getCell('B' . $i));
            if (($raw === null || $raw === '') || ($value === null || $value === '')) {
                continue;
            }

            $date = is_numeric($raw) && ExcelDate::isDateTime($dateCell, $raw)
                ? ExcelDate::excelToDateTimeObject($raw)->format('Y-m-d')
                : trim((string) $raw);

            $rows[] = ['date' => $date, 'value' => (string) $value, 'notes' => trim((string) $this->shown($sheet->getCell('C' . $i)))];
        }

        if ($rows === [] && $type === 'Csv') {
            throw new \PhpOffice\PhpSpreadsheet\Reader\Exception('Plain text with no values, not an Excel file.');
        }

        return $rows;
    }

    /** The result Excel saved in a cell with a formula, or what was typed in any other cell. */
    private function shown(Cell $cell): mixed
    {
        return $cell->getDataType() === DataType::TYPE_FORMULA ? $cell->getOldCalculatedValue() ?? $cell->getValue() : $cell->getValue();
    }

    /** Looked at before the file is loaded, because loading a very large file uses up the memory of the server. */
    private function excelIsTooLong(string $type, string $path): bool
    {
        if ($type === 'Html') {
            return substr_count(strtolower((string) file_get_contents($path)), '<tr') > self::MAX_IMPORT_ROWS + 1;
        }
        if ($type === 'Xlsx') {
            // an xlsx is a packed file: a small one can hold hundreds of MB
            $zip = new \ZipArchive;
            $size = 0;
            if ($zip->open($path) === true) {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $size += $zip->statIndex($i)['size'] ?? 0;
                }
                $zip->close();
            }
            if ($size > self::MAX_UNPACKED_BYTES) {
                return true;
            }
        }

        return false;
    }

    private function parseDate(string $text): ?string
    {
        try {
            $date = $this->readDate($text);
        } catch (\Throwable) {
            return null;
        }

        // 0000-00-00 is read as a date before year 1, which the database cannot hold
        return preg_match('/^[1-9]\d{3}-/', $date) ? $date : null;
    }

    /** Excel writes a CSV with ; between the columns on a computer that uses the comma in numbers, and a text file with tabs. */
    private function separator(string $header): string
    {
        $found = array_map(fn ($mark) => substr_count($header, $mark), [',' => ',', ';' => ';', "\t" => "\t"]);

        return (string) array_search(max($found), $found, true);
    }

    /**
     * 38,500 without quotes was cut at its comma into 38 and 500. It is put together when the row has that many cells more
     * than the heading. When 500 could also be the note, or the cut is not at the thousands, the amount is left empty, so
     * the row is counted as skipped.
     */
    private function joinAmount(array $row, int $extra): array
    {
        $cells = array_map(fn ($cell) => $this->latinDigits((string) $cell), $row);
        $groups = 0;
        while (preg_match('/^[+-]?[1-9]\d{0,2}$/', $cells[1]) && preg_match('/^\d{3}(\.\d+)?$/', $cells[2 + $groups] ?? '')) {
            $groups++;
            if (str_contains($cells[1 + $groups], '.')) {
                break;
            }
        }
        if ($groups > 0 && $extra >= $groups) {
            array_splice($row, 1, $groups + 1, [implode('', array_slice($cells, 1, $groups + 1))]);
        } elseif ($groups > 0 || ($extra > 0 && ctype_digit($cells[2] ?? ''))) {
            $row[1] = '';
        }

        return $row;
    }

    /** 38500, 38,500 and ٣٨٬٥٠٠ are the same amount. Anything else that is not a number gives null. */
    private function readAmount(string $text): ?float
    {
        $text = $this->latinDigits($text);
        if (preg_match('/^[+-]?\d{1,3}(,\d{3})+(\.\d+)?$/', $text)) {
            $text = str_replace(',', '', $text);
        }

        return is_numeric($text) ? (float) $text : null;
    }

    /** The digits and marks of an Arabic keyboard, as latinDigits() of arabicDigits.js does it for the boxes. */
    private function latinDigits(string $text): string
    {
        return trim(strtr($text, array_combine(mb_str_split('٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹'), str_split('01234567890123456789'))
            + ['٫' => '.', '٬' => ',', '،' => ',', "\u{200E}" => '', "\u{200F}" => '', "\u{061C}" => '']));
    }

    /** Only a date written in full, or a month with its year. Anything else is refused: a guess would be saved as another date. */
    private function readDate(string $text): string
    {
        $text = $this->plainDate($this->latinDigits($text));
        $time = '(?:[T\s]\s*\d{1,2}:.*)?';
        $year = '(?<year>\d{4}|\d{2})';
        $name = '(?<name>[a-z]{3,9})\.?';

        // the date as Excel counts it, from 1950 to 2099
        if (preg_match('/^\d{5}(\.\d+)?$/', $text) && $text >= 18264 && $text < 73051) {
            return ExcelDate::excelToDateTimeObject((float) $text)->format('Y-m-d');
        }

        $forms = [
            "~^(?<year>\d{4})[-/.](?<month>\d{1,2})[-/.](?<day>\d{1,2})$time$~i",       // 2026-04-03
            "~^(?<day>\d{1,2})[-/.](?<month>\d{1,2})[-/.]$year$time$~i",                // 03/04/2026 is 3 April
            "~^(?<day>\d{1,2})[-/.\s]\s*{$name}[-/.,\s]\s*$year$time$~i",             // 3 April 2026, 3-Apr-26, 3.Apr.2026
            "~^$name\s+(?<day>\d{1,2})(?:,\s*|\s+)(?<year>\d{4})$time$~i",              // April 3, 2026
            '~^(?<year>\d{4})[-/](?<month>\d{1,2})$~',                                  // 2026-04
            '~^(?<month>\d{1,2})[-/](?<year>\d{4})$~',                                  // 04/2026
            "~^$name(?:-$year|\s+(?<fullyear>\d{4}))$~i",                               // Apr-26, April 2026
        ];
        foreach ($forms as $form) {
            if (preg_match($form, $text, $part)) {
                $month = isset($part['name']) ? $this->monthOf($part['name']) : (int) $part['month'];
                $y = (int) (($part['fullyear'] ?? '') ?: $part['year']);
                $y += $y >= 100 ? 0 : ($y < 70 ? 2000 : 1900);
                $day = (int) ($part['day'] ?? 1);
                if (checkdate($month, $day, $y)) {
                    return sprintf('%04d-%02d-%02d', $y, $month, $day);
                }
            }
        }

        throw new \InvalidArgumentException('Not a date.');
    }

    /** Apr, Sept or April. 0 when it is not a month. */
    /** Friday, 3rd April 2026 and الجمعة، 3 أبريل 2026 without the name of the day and the ending of 3rd, the month in English. */
    private function plainDate(string $text): string
    {
        $day = '(?:mon|tues?|wed(?:nes)?|thu(?:rs?)?|fri|sat(?:ur)?|sun)(?:day)?|(?:ال)?(?:سبت|[أا]حد|[إا]ثنين|ثلاثاء|[أا]ربعاء|خميس|جمعة)';
        $text = preg_replace(["~^(?:$day)[.,]?\s+~iu", '~\b(\d{1,2})(?:st|nd|rd|th)\b~i'], ['', '$1'], $text);

        $months = ['يناير' => 'january', 'فبراير' => 'february', 'مارس' => 'march', 'ابريل' => 'april', 'مايو' => 'may', 'يونيو' => 'june', 'يونيه' => 'june',
            'يوليو' => 'july', 'يوليه' => 'july', 'اغسطس' => 'august', 'سبتمبر' => 'september', 'اكتوبر' => 'october', 'نوفمبر' => 'november', 'ديسمبر' => 'december'];

        return strtr(strtr($text, ['أ' => 'ا', 'إ' => 'ا']), $months);
    }

    private function monthOf(string $name): int
    {
        foreach (['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december'] as $i => $month) {
            if (str_starts_with($month, strtolower($name))) {
                return $i + 1;
            }
        }

        return 0;
    }

    public function downloadTemplate()
    {
        $csv = "Date,Value,Notes\n2026-01-01,30.50,Optional note\n2026-02-01,30.55,\n2026-03-01,30.48,\n";

        return response($csv, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="statistica_import_template.csv"',
        ]);
    }

    // ── compare ──────────────────────────────────────────────────

    public function compare(Request $request): Response
    {
        $company = $request->activeCompany();
        $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $request->input('series', ''))))));

        $seriesData = [];
        foreach ($ids as $id) {
            $series = $company->statisticaSeries()->find($id);
            if (! $series) {
                continue;     // a series of another company is simply not found
            }

            $seriesData[] = [
                'id' => $series->id,
                'name' => $series->name,
                'unit' => $series->unit,
                'color' => $series->color,
                'entries' => $series->entries()->pluck('value', 'entry_date')
                    ->mapWithKeys(fn ($v, $d) => [Carbon::parse($d)->format('Y-m-d') => (float) $v]),
            ];
        }

        return Inertia::render('Statistica/Compare', [
            'allSeries' => $this->pickList($request),
            'seriesData' => $seriesData,
            'selected' => array_column($seriesData, 'id'),
        ]);
    }

    // ── multi-series forecast ────────────────────────────────────

    public function multivariate(Request $request): Response
    {
        $company = $request->activeCompany();
        $allSeries = $this->pickList($request);

        $targetId = (int) $request->input('target', 0);
        $predictorIds = array_values(array_filter(array_map('intval', explode(',', (string) $request->input('predictors', '')))));

        $page = fn (?array $result, ?string $error) => Inertia::render('Statistica/Multivariate', [
            'allSeries' => $allSeries,
            'targetId' => $targetId ?: null,
            'predictorIds' => $predictorIds,
            'result' => $result,
            'error' => $error,
        ]);

        if (! $targetId || ! $predictorIds) {
            return $page(null, null);
        }

        $target = $company->statisticaSeries()->find($targetId);
        if (! $target) {
            return $page(null, __('statistica.mv_target_missing'));
        }

        $predictors = [];
        foreach ($predictorIds as $id) {
            if ($id === $targetId) {
                continue;
            }
            $p = $company->statisticaSeries()->find($id);
            if ($p) {
                $predictors[] = [
                    'id' => $p->id, 'name' => $p->name, 'unit' => $p->unit, 'color' => $p->color,
                    'frequency' => $p->frequency, 'entries' => $this->entriesOf($p),
                ];
            }
        }
        $predictorIds = array_column($predictors, 'id');

        $targetEntries = $this->entriesOf($target);
        $out = $this->forecasts->multivariate(['entries' => $targetEntries, 'frequency' => $target->frequency], $predictors);

        if (isset($out['error'])) {
            return $page(null, match ($out['error']) {
                'target_too_short' => __('statistica.mv_target_short'),
                'no_predictors' => __('statistica.mv_no_predictors'),
                'overlap_too_small' => __('statistica.mv_overlap', ['found' => $out['found'], 'needed' => $out['needed']]),
                default => __('statistica.mv_collinear'),
            });
        }

        $predictorIds = array_column($predictors, 'id');

        return Inertia::render('Statistica/Multivariate', [
            'allSeries' => $allSeries,
            'targetId' => $targetId,
            'predictorIds' => $predictorIds,
            'result' => [
                'target' => [
                    'id' => $target->id, 'name' => $target->name, 'unit' => $target->unit,
                    'color' => $target->color, 'frequency' => $target->frequency,
                    'historical' => array_map(fn ($e) => ['date' => $e['entry_date'], 'value' => $e['value']], $targetEntries),
                    'forecast' => $out['forecast'],
                ],
                'predictors' => $out['predictors'],
                'r_squared' => $out['r_squared'],
                'overlap_count' => $out['overlap_count'],
                'coefficients' => $out['coefficients'],
            ],
            'error' => null,
        ]);
    }
}
