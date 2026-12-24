<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

// doc/TEST_INDEX.md got old once: it named files that were gone and left out a third of the tests. This keeps it right.
class TestIndexTest extends TestCase
{
    private const ENDINGS = ['Feature' => 'Test.php', 'Unit' => 'Test.php', 'js' => '.test.js', 'browser' => '.spec.js'];

    public function test_the_index_names_every_test_file_and_nothing_else(): void
    {
        $tests = dirname(__DIR__);
        $files = [];
        foreach (self::ENDINGS as $folder => $ending) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$tests/$folder", \FilesystemIterator::SKIP_DOTS)) as $file) {
                if (str_ends_with($file->getFilename(), $ending)) {
                    $files[] = substr($file->getPathname(), strlen("$tests/"), $ending === 'Test.php' ? -4 : -strlen($ending));
                }
            }
        }
        $this->assertGreaterThan(200, count($files));

        [, $list] = explode("\n## ", (string) file_get_contents("$tests/../doc/TEST_INDEX.md"), 2);      // the lines above the first heading are an example
        preg_match_all('~`((?:Feature|Unit|js|browser)/[\w/]+)`~', $list, $named);
        $named = array_unique($named[1]);

        $this->assertSame([], array_values(array_diff($files, $named)), 'add these to doc/TEST_INDEX.md');
        $this->assertSame([], array_values(array_diff($named, $files)), 'doc/TEST_INDEX.md names files that do not exist');
    }

    public function test_the_files_named_in_the_readmes_exist(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (['tests/README.md', 'tests/Feature/Security/README.md', 'doc/TEST_INDEX.md'] as $readme) {
            preg_match_all('~(?<![\w/.])((?:tests|doc)/[\w./-]*\w)~', (string) file_get_contents("$root/$readme"), $paths);
            $this->assertNotEmpty($paths[1], $readme);
            foreach (array_diff(array_unique($paths[1]), ['tests/browser/.run']) as $path) {
                $this->assertFileExists("$root/$path", $readme);
            }
        }
    }
}
