<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  The tests wipe their database. These checks prove that they can only
//  ever wipe the test one, and that no test sends a real email or job.
// ══════════════════════════════════════════════════════════════════
class SafetyNetTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_connected_database_is_a_test_database(): void
    {
        $this->assertStringEndsWith('_test', (string) DB::selectOne('select database() as name')->name);
    }

    #[DataProvider('realDatabases')]
    public function test_a_real_database_name_is_refused(string $name): void
    {
        $this->expectException(RuntimeException::class);
        self::assertTestDatabase('mysql', $name);
    }

    public static function realDatabases(): array
    {
        return [['system_reveoplanner'], ['revero'], ['test'], ['revero_test_old'], ['']];
    }

    public function test_the_check_runs_before_the_database_is_wiped(): void
    {
        // the wipe happens in setUpTraits(), after createApplication(): the check has to live in the latter
        $this->assertSame(TestCase::class, (new ReflectionMethod($this, 'createApplication'))->getDeclaringClass()->getName());
        self::assertTestDatabase('mysql', 'revero_test');
    }

    public function test_nothing_leaves_the_computer_during_a_test(): void
    {
        $this->assertSame('array', config('mail.default'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('cache.default'));
    }
}
