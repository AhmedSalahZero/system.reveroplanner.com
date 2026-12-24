<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

// The texts the server writes: every one exists in both languages, with the same :placeholders.
class LanguageFilesTest extends TestCase
{
    /** @return array<string, string> */
    private function texts(string $language): array
    {
        $out = [];
        $flat = function (array $rows, string $at) use (&$flat, &$out) {
            foreach ($rows as $key => $value) {
                is_array($value) ? $flat($value, "$at.$key") : $out["$at.$key"] = (string) $value;
            }
        };
        foreach (glob(dirname(__DIR__, 2) . "/lang/$language/*.php") as $file) {
            $flat(require $file, basename($file, '.php'));
        }

        return $out;
    }

    public function test_both_languages_have_the_same_texts(): void
    {
        [$en, $ar] = [$this->texts('en'), $this->texts('ar')];
        $this->assertGreaterThan(200, count($en));
        $this->assertSame([], array_keys(array_diff_key($en, $ar)), 'no Arabic');
        $this->assertSame([], array_keys(array_diff_key($ar, $en)), 'no English');
        $names = function (string $text) {
            preg_match_all('/:([a-z_]+)/i', $text, $found);
            $names = array_unique(array_map('strtolower', $found[1]));
            sort($names);

            return $names;
        };
        $different = array_filter(array_keys($en), fn ($key) => $names($en[$key]) !== $names($ar[$key]));
        $this->assertSame([], array_values($different), 'the two languages do not have the same :placeholders');
        $this->assertSame([], array_keys(array_filter($ar, fn ($text) => trim($text) === '')), 'empty');
    }
}
