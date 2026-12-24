<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

// The list of known issues and the marks in the tests say the same thing, so nothing is forgotten on either side.
class KnownIssuesListTest extends TestCase
{
    public function test_every_known_issue_is_on_the_list_and_every_listed_one_has_a_test(): void
    {
        $used = [];
        $files = new \AppendIterator();
        foreach (['/Feature', '/Unit'] as $folder) {
            $files->append(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__) . $folder, \FilesystemIterator::SKIP_DOTS)));
        }
        foreach ($files as $file) {
            preg_match_all("/knownIssue\('(N\d+)'/", (string) file_get_contents((string) $file), $found);
            $used = array_merge($used, $found[1]);
        }
        foreach (glob(dirname(__DIR__) . '/js/guards/*.js') as $file) {
            $pattern = basename($file) === '_known.js' ? '/\b(N\d+)\b/' : "/knownIssue\('(N\d+)'/";
            preg_match_all($pattern, (string) file_get_contents($file), $found);
            $used = array_merge($used, $found[1]);
        }
        foreach ([...glob(dirname(__DIR__) . '/browser/*.spec.js'), dirname(__DIR__) . '/browser/kit/known.js'] as $file) {
            preg_match_all("/(?:knownIssue\(|\[)'(N\d+)'/", (string) file_get_contents($file), $found);
            $used = array_merge($used, $found[1]);
        }
        $used = array_values(array_unique($used));
        $listed = array_keys(require dirname(__DIR__) . '/Support/known-issues.php');
        sort($used);
        sort($listed);

        $this->assertSame($listed, $used);
    }
}
