<?php

// ══════════════════════════════════════════════════════════════════
//  XlsxWriter
//
//  A small, self-contained writer of .xlsx files (no library needed): several sheets, fonts, fills, borders,
//  number formats, column widths, merged cells, frozen panes, right-to-left sheets and landscape printing.
//  Used by the Excel report. Text is written inline, numbers as numbers (so Excel can add them up).
//
//    $x = new XlsxWriter();
//    $s = $x->sheet('Cash Flow', rtl: false);
//    $s->set(1, 1, 'Title', 'title');        // row, column (both from 1), value, style
//    $s->widths([1 => 42, 2 => 14]); $s->freeze(5, 2); $s->merge(1, 1, 1, 6);
//    $bytes = $x->toString();
// ══════════════════════════════════════════════════════════════════

namespace App\Support;

use RuntimeException;
use ZipArchive;

class XlsxWriter
{
    /** @var XlsxSheet[] */
    private array $sheets = [];

    /** The named styles: [font, fill, border, numFmt, horizontal alignment, wrap, indent]. */
    public const STYLES = [
        'default'    => ['normal', null, null, null, null, false, 0],
        'title'      => ['title', null, null, null, 'start', false, 0],
        'subtitle'   => ['muted', null, null, null, 'start', false, 0],
        'header'     => ['white', 'head', 'thin', null, 'center', true, 0],
        'header_l'   => ['white', 'head', 'thin', null, 'start', true, 0],
        'section'    => ['section', 'section', 'thin', null, 'start', false, 0],
        'label'      => ['normal', null, 'hair', null, 'start', false, 1],
        'num'        => ['normal', null, 'hair', 'money', 'end', false, 0],
        'label_sub'  => ['bold', 'sub', 'top', null, 'start', false, 0],
        'num_sub'    => ['bold', 'sub', 'top', 'money', 'end', false, 0],
        'label_tot'  => ['totalfont', 'total', 'topbottom', null, 'start', false, 0],
        'num_tot'    => ['totalfont', 'total', 'topbottom', 'money', 'end', false, 0],
        'label_bal'  => ['italic', null, 'hair', null, 'start', false, 1],
        'num_bal'    => ['italic', null, 'hair', 'money', 'end', false, 0],
        'ok'         => ['good', null, 'hair', null, 'center', false, 0],
        'bad'        => ['badfont', 'bad', 'hair', null, 'center', false, 0],
        'kpi_label'  => ['normal', 'kpi', 'hair', null, 'start', false, 0],
        'kpi_money'  => ['bold', null, 'hair', 'money', 'end', false, 0],
        'kpi_pct'    => ['bold', null, 'hair', 'pct', 'end', false, 0],
        'kpi_times'  => ['bold', null, 'hair', 'times', 'end', false, 0],
        'kpi_text'   => ['bold', null, 'hair', null, 'end', false, 0],
        'alert'      => ['badfont', 'bad', null, null, 'start', true, 0],
        'note'       => ['muted', null, null, null, 'start', true, 0],
    ];

    private const FONTS = [
        'normal'    => '<font><sz val="10"/><color rgb="FF1F2937"/><name val="Calibri"/></font>',
        'bold'      => '<font><b/><sz val="10"/><color rgb="FF1F2937"/><name val="Calibri"/></font>',
        'italic'    => '<font><i/><sz val="10"/><color rgb="FF4B5563"/><name val="Calibri"/></font>',
        'muted'     => '<font><i/><sz val="9"/><color rgb="FF6B7280"/><name val="Calibri"/></font>',
        'title'     => '<font><b/><sz val="16"/><color rgb="FF1D54D8"/><name val="Calibri"/></font>',
        'white'     => '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>',
        'section'   => '<font><b/><sz val="10"/><color rgb="FF1D54D8"/><name val="Calibri"/></font>',
        'totalfont' => '<font><b/><sz val="11"/><color rgb="FF1D54D8"/><name val="Calibri"/></font>',
        'good'      => '<font><b/><sz val="11"/><color rgb="FF15803D"/><name val="Calibri"/></font>',
        'badfont'   => '<font><b/><sz val="11"/><color rgb="FFB91C1C"/><name val="Calibri"/></font>',
    ];

    private const FILLS = [
        'head'    => 'FF1D54D8',
        'section' => 'FFE8EEFC',
        'sub'     => 'FFF3F4F6',
        'total'   => 'FFDDE7FB',
        'bad'     => 'FFFEE2E2',
        'kpi'     => 'FFF9FAFB',
    ];

    private const NUMFMTS = [
        'money' => [164, '#,##0;(#,##0);"-"'],
        'pct'   => [165, '0.0%'],
        'times' => [166, '0.00"×"'],
    ];

    public function sheet(string $name, bool $rtl = false): XlsxSheet
    {
        $clean = trim(preg_replace('/[\[\]\:\*\?\/\\\\]/u', ' ', $name));
        $clean = mb_substr($clean === '' ? 'Sheet' . (count($this->sheets) + 1) : $clean, 0, 31);
        $taken = array_map(fn (XlsxSheet $s) => mb_strtolower($s->name), $this->sheets);
        $base = $clean;
        for ($i = 2; in_array(mb_strtolower($clean), $taken, true); $i++) {
            $clean = mb_substr($base, 0, 28) . ' ' . $i;
        }

        return $this->sheets[] = new XlsxSheet($clean, $rtl);
    }

    /** @return string the .xlsx file */
    public function toString(): string
    {
        if ($this->sheets === []) {
            $this->sheet('Sheet1');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
            throw new RuntimeException('Cannot create the Excel file.');
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypes());
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/></Relationships>');
        $zip->addFromString('docProps/core.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:creator>REVERO</dc:creator><dcterms:created xsi:type="dcterms:W3CDTF">' . gmdate('Y-m-d\TH:i:s\Z') . '</dcterms:created></cp:coreProperties>');
        $zip->addFromString('xl/workbook.xml', $this->workbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRels());
        $zip->addFromString('xl/styles.xml', $this->styles());
        foreach ($this->sheets as $i => $s) {
            $zip->addFromString('xl/worksheets/sheet' . ($i + 1) . '.xml', $s->xml($this->styleIndex()));
        }
        $zip->close();
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $bytes;
    }

    /** style name => index in cellXfs */
    public function styleIndex(): array
    {
        return array_flip(array_keys(self::STYLES));
    }

    private function contentTypes(): string
    {
        $o = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>';
        foreach ($this->sheets as $i => $_) {
            $o .= '<Override PartName="/xl/worksheets/sheet' . ($i + 1) . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return $o . '</Types>';
    }

    private function workbook(): string
    {
        $o = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><bookViews><workbookView activeTab="0"/></bookViews><sheets>';
        foreach ($this->sheets as $i => $s) {
            $o .= '<sheet name="' . self::esc($s->name) . '" sheetId="' . ($i + 1) . '" r:id="rId' . ($i + 1) . '"/>';
        }

        return $o . '</sheets></workbook>';
    }

    private function workbookRels(): string
    {
        $o = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        foreach ($this->sheets as $i => $_) {
            $o .= '<Relationship Id="rId' . ($i + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . ($i + 1) . '.xml"/>';
        }

        return $o . '<Relationship Id="rId' . (count($this->sheets) + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
    }

    private function styles(): string
    {
        $o = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';

        $o .= '<numFmts count="' . count(self::NUMFMTS) . '">';
        foreach (self::NUMFMTS as [$id, $code]) {
            $o .= '<numFmt numFmtId="' . $id . '" formatCode="' . self::esc($code) . '"/>';
        }
        $o .= '</numFmts>';

        $fontKeys = array_keys(self::FONTS);
        $o .= '<fonts count="' . count($fontKeys) . '">' . implode('', self::FONTS) . '</fonts>';

        $fillKeys = array_keys(self::FILLS);
        $o .= '<fills count="' . (count($fillKeys) + 2) . '"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>';
        foreach (self::FILLS as $rgb) {
            $o .= '<fill><patternFill patternType="solid"><fgColor rgb="' . $rgb . '"/><bgColor indexed="64"/></patternFill></fill>';
        }
        $o .= '</fills>';

        $line = fn (string $side, string $style, string $rgb) => "<$side style=\"$style\"><color rgb=\"$rgb\"/></$side>";
        $borders = [
            'none'      => '<border><left/><right/><top/><bottom/><diagonal/></border>',
            'thin'      => '<border>' . $line('left', 'thin', 'FFD1D5DB') . $line('right', 'thin', 'FFD1D5DB') . $line('top', 'thin', 'FFD1D5DB') . $line('bottom', 'thin', 'FFD1D5DB') . '<diagonal/></border>',
            'hair'      => '<border><left/><right/><top/>' . $line('bottom', 'hair', 'FFD1D5DB') . '<diagonal/></border>',
            'top'       => '<border><left/><right/>' . $line('top', 'thin', 'FF9CA3AF') . $line('bottom', 'hair', 'FFD1D5DB') . '<diagonal/></border>',
            'topbottom' => '<border><left/><right/>' . $line('top', 'medium', 'FF1D54D8') . $line('bottom', 'thin', 'FF1D54D8') . '<diagonal/></border>',
        ];
        $borderKeys = array_keys($borders);
        $o .= '<borders count="' . count($borders) . '">' . implode('', $borders) . '</borders>';

        $o .= '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>';

        $o .= '<cellXfs count="' . count(self::STYLES) . '">';
        foreach (self::STYLES as [$font, $fill, $border, $fmt, $align, $wrap]) {
            $fontId = array_search($font, $fontKeys, true);
            $fillId = $fill === null ? 0 : array_search($fill, $fillKeys, true) + 2;
            $borderId = $border === null ? 0 : array_search($border, $borderKeys, true);
            $fmtId = $fmt === null ? 0 : self::NUMFMTS[$fmt][0];
            $o .= '<xf numFmtId="' . $fmtId . '" fontId="' . $fontId . '" fillId="' . $fillId . '" borderId="' . $borderId . '" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyNumberFormat="1" applyAlignment="1">'
                // "start" is left in English and right in Arabic: the sheet's own direction decides (general alignment)
                . '<alignment' . ($align === 'end' ? ' horizontal="right"' : ($align === 'center' ? ' horizontal="center"' : '')) . ' vertical="center"' . ($wrap ? ' wrapText="1"' : '') . '/></xf>';
        }
        $o .= '</cellXfs>';

        return $o . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }

    public static function esc(string $s): string
    {
        // control characters are not allowed in XML
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $s) ?? '';

        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}

class XlsxSheet
{
    /** @var array<int, array<int, array{0: string|float|int|null, 1: string}>> */
    private array $cells = [];

    private array $widths = [];

    private array $merges = [];

    private ?array $freeze = null;

    private array $heights = [];

    public function __construct(public readonly string $name, private readonly bool $rtl = false) {}

    /** A cell: row and column from 1; a number is written as a number, anything else as text. */
    public function set(int $row, int $col, string|float|int|null $value, string $style = 'default'): self
    {
        $this->cells[$row][$col] = [$value, $style];

        return $this;
    }

    /** @param array<int, float> $widths column number => width in characters */
    public function widths(array $widths): self
    {
        $this->widths = $widths + $this->widths;

        return $this;
    }

    public function height(int $row, float $points): self
    {
        $this->heights[$row] = $points;

        return $this;
    }

    /** Rows above $row and columns before $col stay in view when scrolling. */
    public function freeze(int $row, int $col): self
    {
        $this->freeze = [$row, $col];

        return $this;
    }

    public function merge(int $r1, int $c1, int $r2, int $c2): self
    {
        $this->merges[] = self::ref($c1, $r1) . ':' . self::ref($c2, $r2);

        return $this;
    }

    public static function colName(int $c): string
    {
        $n = '';
        while ($c > 0) {
            $c--;
            $n = chr(65 + $c % 26) . $n;
            $c = intdiv($c, 26);
        }

        return $n;
    }

    public static function ref(int $col, int $row): string
    {
        return self::colName($col) . $row;
    }

    /** @param array<string,int> $styleIndex */
    public function xml(array $styleIndex): string
    {
        ksort($this->cells);
        $maxCol = 1;
        foreach ($this->cells as $r) {
            $maxCol = max($maxCol, max(array_keys($r)));
        }
        $maxRow = $this->cells === [] ? 1 : max(array_keys($this->cells));

        $o = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        $o .= '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>';
        $o .= '<dimension ref="A1:' . self::ref($maxCol, $maxRow) . '"/>';
        $o .= '<sheetViews><sheetView workbookViewId="0" showGridLines="0"' . ($this->rtl ? ' rightToLeft="1"' : '') . '>';
        if ($this->freeze) {
            [$fr, $fc] = $this->freeze;
            $x = $fc - 1;
            $y = $fr - 1;
            $o .= '<pane' . ($x > 0 ? ' xSplit="' . $x . '"' : '') . ($y > 0 ? ' ySplit="' . $y . '"' : '') . ' topLeftCell="' . self::ref($fc, $fr) . '" activePane="' . ($x > 0 && $y > 0 ? 'bottomRight' : ($y > 0 ? 'bottomLeft' : 'topRight')) . '" state="frozen"/>';
        }
        $o .= '</sheetView></sheetViews><sheetFormatPr defaultRowHeight="18"/>';

        if ($this->widths) {
            ksort($this->widths);
            $o .= '<cols>';
            foreach ($this->widths as $c => $w) {
                $o .= '<col min="' . $c . '" max="' . $c . '" width="' . $w . '" customWidth="1"/>';
            }
            $o .= '</cols>';
        }

        $o .= '<sheetData>';
        foreach ($this->cells as $r => $cols) {
            ksort($cols);
            $o .= '<row r="' . $r . '"' . (isset($this->heights[$r]) ? ' ht="' . $this->heights[$r] . '" customHeight="1"' : '') . '>';
            foreach ($cols as $c => [$v, $style]) {
                $s = $styleIndex[$style] ?? 0;
                $ref = self::ref($c, $r);
                if ($v === null || $v === '') {
                    $o .= '<c r="' . $ref . '" s="' . $s . '"/>';
                } elseif (is_int($v) || is_float($v)) {
                    $o .= is_finite((float) $v)
                        ? '<c r="' . $ref . '" s="' . $s . '"><v>' . (is_int($v) ? $v : rtrim(rtrim(sprintf('%.6F', $v), '0'), '.')) . '</v></c>'
                        : '<c r="' . $ref . '" s="' . $s . '"/>';
                } else {
                    $o .= '<c r="' . $ref . '" s="' . $s . '" t="inlineStr"><is><t xml:space="preserve">' . XlsxWriter::esc($v) . '</t></is></c>';
                }
            }
            $o .= '</row>';
        }
        $o .= '</sheetData>';

        if ($this->merges) {
            $o .= '<mergeCells count="' . count($this->merges) . '">';
            foreach ($this->merges as $m) {
                $o .= '<mergeCell ref="' . $m . '"/>';
            }
            $o .= '</mergeCells>';
        }

        return $o . '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/><pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/></worksheet>';
    }
}
