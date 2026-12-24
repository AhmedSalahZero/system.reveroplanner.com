<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

// ══════════════════════════════════════════════════════════════════
//  Base class of every test that starts the Laravel app.
//
//  SAFETY: tests wipe and rebuild their database. Before anything runs this
//  class checks that the database is the dedicated TEST one (its name must end
//  with "_test", e.g. revero_test) and stops otherwise — so a test can never
//  touch the real REVERO data by mistake.
//
//  The check sits in createApplication(), because the database is wiped inside
//  parent::setUp(): a check placed after it would speak too late.
// ══════════════════════════════════════════════════════════════════
abstract class TestCase extends BaseTestCase
{
    /** Runs BEFORE the database is wiped, so a wrong setup stops here. */
    public function createApplication(): Application
    {
        // A cached config makes Laravel ignore the test settings of phpunit.xml and use the ones of .env.
        // The path is read the way Laravel reads it, before anything starts.
        if (is_file(dirname(__DIR__) . '/bootstrap/cache/config.php')) {
            throw new RuntimeException('STOP: the config is cached, so the tests would use the real database. Run: php artisan config:clear');
        }

        $app = parent::createApplication();

        $connection = (string) $app['config']->get('database.default');
        self::assertTestDatabase($connection, (string) $app['config']->get("database.connections.$connection.database"));

        return $app;
    }

    /** Another person comes with a session of their own: the password of the one before is not in it. */
    public function be(\Illuminate\Contracts\Auth\Authenticatable $user, $guard = null)
    {
        $session = $this->app['session']->driver();
        $password = 'password_hash_' . $this->app['auth']->getDefaultDriver();
        if ($session->has($password)) {
            $session->start();      // reads the stored copy now, else a later withSession() brings the password back
            $session->forget($password);
        }

        return parent::be($user, $guard);
    }

    /** Stops unless the database is a test one (or sqlite). */
    public static function assertTestDatabase(string $connection, string $database): void
    {
        if ($connection !== 'sqlite' && ! str_ends_with($database, '_test')) {
            throw new RuntimeException(
                "STOP: tests are pointed at database '$database'. Tests may only run on a database whose name ends with _test (for example revero_test)."
            );
        }
    }
}
