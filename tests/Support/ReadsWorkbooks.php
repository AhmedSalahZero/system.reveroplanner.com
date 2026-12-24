<?php

namespace Tests\Support;

use PhpOffice\PhpSpreadsheet\IOFactory;

/** Opens a downloaded Excel file with a reader that shares nothing with the code that wrote it. */
trait ReadsWorkbooks
{
    /** @return array<string, list<list<mixed>>> sheet name => rows of raw cell values */
    protected function workbook(string $bytes): array
    {
        $file = tempnam(sys_get_temp_dir(), 'same');
        file_put_contents($file, $bytes);
        $book = IOFactory::createReader('Xlsx')->load($file);
        unlink($file);
        $out = [];
        foreach ($book->getAllSheets() as $sheet) {
            $out[$sheet->getTitle()] = $sheet->toArray(null, false, false, false);
        }
        $book->disconnectWorksheets();

        return $out;
    }

    /** Fixtures shared with the JS tests. UPDATE_FIXTURES=1 writes them again; otherwise a stale one fails here. */
    protected function assertFixture(string $name, array $data): void
    {
        $path = base_path("tests/Fixtures/same-number/$name.json");
        $round = function ($v) use (&$round) {
            return is_array($v) ? array_map($round, $v) : (is_float($v) ? round($v, 6) + 0.0 : $v);
        };
        $lines = [];
        foreach ($round($data) as $k => $v) {
            $lines[] = json_encode((string) $k) . ': ' . json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        }
        $json = "{\n" . implode(",\n", $lines) . "\n}\n";
        if (getenv('UPDATE_FIXTURES')) {
            file_put_contents($path, $json);
        }
        $this->assertFileExists($path);
        $this->assertTrue(file_get_contents($path) === $json,
            "tests/Fixtures/same-number/$name.json is not what the server gives now. If the change is meant, run this test with UPDATE_FIXTURES=1, then npm test.");
    }
}
