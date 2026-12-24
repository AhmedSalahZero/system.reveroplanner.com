<?php

namespace Tests\Support;

// ══════════════════════════════════════════════════════════════════
//  ReportsKnownIssues — for a wrong number we have FOUND and not fixed yet.
//
//  The test states the CORRECT number and the wrong one shown today:
//    correct number   -> green (the problem is fixed, remove the marker)
//    today's wrong one -> yellow "incomplete", with the reason
//    any third number  -> red (something else broke)
// ══════════════════════════════════════════════════════════════════
trait ReportsKnownIssues
{
    /** null stands for "no number is shown". */
    protected function knownIssue(string $id, ?float $correct, ?float $wrongToday, ?float $actual, string $why, float $delta = 0.01): void
    {
        $same = fn (?float $a, ?float $b): bool => $a === null || $b === null ? $a === $b : abs($a - $b) <= $delta;
        $say = fn (?float $v): string => $v === null ? 'no number' : (string) round($v, 6);

        $this->assertTrue($same($correct, $actual) || $same($wrongToday, $actual),
            "$id: {$say($actual)} is neither the correct answer ({$say($correct)}) nor the known wrong one ({$say($wrongToday)})");
        if (! $same($correct, $actual)) {
            $this->markTestIncomplete("KNOWN ISSUE $id: $why (correct {$say($correct)}, shown {$say($actual)})");
        }
    }
}
