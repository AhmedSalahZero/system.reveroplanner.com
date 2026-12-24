<?php

namespace Tests\Feature\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

// ══════════════════════════════════════════════════════════════════
//  Reads the source for the few patterns that open a hole. There are none today, so any new one fails here
//  and gets looked at. PHP is read as code: a word in a comment or a text is not a finding.
//  A secret is reported by file and line, its value is never printed.
// ══════════════════════════════════════════════════════════════════
class SourceCodeSecurityTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    private const SHELL = ['exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'pcntl_exec', 'eval', 'unserialize', 'extract', 'assert'];

    private const RAW_SQL = ['raw', 'selectraw', 'whereraw', 'orwhereraw', 'orderbyraw', 'groupbyraw', 'havingraw', 'orhavingraw', 'fromraw', 'unprepared', 'statement'];

    private const LEFTOVERS = ['dd', 'dump', 'ray', 'var_dump', 'print_r', 'phpinfo'];

    private const SECRETS = '/(?:sk[_]live_|AKIA[0-9A-Z]{12}|ghp_[A-Za-z0-9]{20}|xox[bp]-|-----BEGIN [A-Z ]*PRIVATE KEY|base64:[A-Za-z0-9+\/]{40}|(?:DB|MAIL|REDIS)_PASSWORD[ \t]*=[ \t]*(?!null\b)[^\s"\'<]{3,})/';

    /** @return list<string> "file:line what" */
    private static function calls(string $code, array $names, string $file = 'code'): array
    {
        $tokens = array_values(array_filter(token_get_all($code), fn ($t) => ! is_array($t) || ! in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
        $found = [];
        foreach ($tokens as $i => $token) {
            if (! is_array($token) || ! in_array(strtolower(ltrim($token[1], '\\')), $names, true) || ($tokens[$i + 1] ?? null) !== '(') {
                continue;
            }
            if (is_array($tokens[$i - 1] ?? null) && ($tokens[$i - 1][0] === T_FUNCTION || ($tokens[$i - 1][0] === T_DOUBLE_COLON && ($tokens[$i - 2][1] ?? '') === 'parent'))) {
                continue;       // a definition, or the original of a method it replaces
            }
            $found[] = "$file:{$token[2]} {$token[1]}()";
        }

        return $found;
    }

    /** @return iterable<string, string> file => content */
    private static function files(array $folders, string $pattern): iterable
    {
        foreach ((new Finder)->files()->in(array_map(fn ($f) => self::ROOT . "/$f", $folders))->name($pattern) as $file) {
            yield str_replace(realpath(self::ROOT) . '/', '', $file->getRealPath()) => $file->getContents();
        }
    }

    private static function lines(array $folders, string $pattern, string $regex): array
    {
        [$found, $read] = [[], 0];
        foreach (self::files($folders, $pattern) as $name => $content) {
            $read++;
            foreach (explode("\n", $content) as $n => $line) {
                if (preg_match($regex, $line)) {
                    $found[] = "$name:" . ($n + 1);
                }
            }
        }
        self::assertGreaterThan(0, $read);

        return $found;
    }

    public static function callsToAvoid(): array
    {
        return [
            'commands of the computer, or code built from text' => [self::SHELL],
            'SQL written by hand' => [self::RAW_SQL],
            'debug output left behind' => [self::LEFTOVERS],
        ];
    }

    #[DataProvider('callsToAvoid')]
    public function test_the_app_never_calls(array $names): void
    {
        [$found, $read] = [[], 0];
        foreach (self::files(['app', 'routes', 'config', 'bootstrap'], '*.php') as $name => $content) {
            if (! str_starts_with($name, 'bootstrap/cache')) {
                $read++;
                $found = [...$found, ...self::calls($content, $names, $name)];
            }
        }
        $this->assertGreaterThan(100, $read);
        $this->assertSame([], $found);
    }

    public function test_the_reader_sees_a_real_call_and_ignores_a_comment(): void
    {
        $this->assertSame(['code:1 exec()'], self::calls('<?php exec("ls");', self::SHELL));
        $this->assertSame(['code:1 selectRaw()'], self::calls('<?php $q->selectRaw("a");', self::RAW_SQL));
        $this->assertSame([], self::calls('<?php // exec("ls")' . "\n" . '$a = "exec(1)"; function dump() {}', [...self::SHELL, 'dump']));
        $this->assertSame(1, preg_match(self::SECRETS, 'DB_PASSWORD=' . 'hunter22'));
    }

    public function test_no_model_accepts_every_field(): void
    {
        $this->assertSame([], self::lines(['app'], '*.php', '/\$guarded\s*=\s*\[\s*\]|::unguard\(|->(create|update|fill|forceFill)\(\s*\$request->(all|input)\(\s*\)/'));
    }

    public function test_no_page_or_email_prints_text_as_html(): void
    {
        $this->assertSame([], self::lines(['resources/views'], '*.blade.php', '/\{!!/'));
        // the only two uses print the icons that are written in the page itself (the constant list "features")
        $this->assertSame(2, substr_count(file_get_contents(self::ROOT . '/resources/js/Pages/Auth/Login.vue'), 'v-html="f.svg"'));
        $this->assertSame([], self::lines(['resources/js'], '/\.(vue|js)$/', '/v-html(?!="f\.svg")|\.innerHTML|outerHTML|insertAdjacentHTML|document\.write|\beval\(|new Function\(/'));
    }

    public function test_no_password_or_key_is_written_in_the_files(): void
    {
        $this->assertSame([], self::lines(['app', 'config', 'routes', 'database', 'resources', 'tests', 'doc'], '/\.(php|js|vue|md|json|txt|css)$/', self::SECRETS));
        foreach (['.env.example', 'phpunit.xml', 'vite.config.js', 'package.json', 'composer.json'] as $file) {
            $this->assertSame(0, preg_match(self::SECRETS, file_get_contents(self::ROOT . "/$file")), $file);
        }
        $ignored = file(self::ROOT . '/.gitignore', FILE_IGNORE_NEW_LINES);
        $this->assertContains('.env', $ignored);
        $this->assertContains('/phpunit.local.xml', $ignored);
    }

    public function test_the_public_folder_holds_no_code_or_copies(): void
    {
        $files = [];
        foreach ((new Finder)->files()->in(self::ROOT . '/public')->ignoreDotFiles(false)->notPath('build') as $file) {
            if ($file->getRelativePathname() !== 'index.php' && preg_match('/\.(php|phtml|sql|zip|gz|env|bak|log|map)$|^\.env/i', $file->getRelativePathname())) {
                $files[] = $file->getRelativePathname();
            }
        }
        $this->assertSame([], $files);
    }
}
