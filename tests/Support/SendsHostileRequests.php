<?php

namespace Tests\Support;

use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/** Sends a request that may kill the server program, from a program of its own (hostile-request.php). */
trait SendsHostileRequests
{
    /** @return array{status: int, seconds: float, mb: int}|null null when it ran out of memory or time */
    protected function hostile(string $what, int $memoryMb = 512, int $seconds = 20): ?array
    {
        $database = config('database.connections.mysql');
        $process = new Process([PHP_BINARY, "-dmemory_limit={$memoryMb}M", '-dxdebug.mode=off', __DIR__ . '/hostile-request.php', $what], base_path(), [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_HOST' => $database['host'], 'DB_PORT' => (string) $database['port'], 'DB_DATABASE' => $database['database'],
            'DB_USERNAME' => $database['username'], 'DB_PASSWORD' => $database['password'], 'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array', 'BCRYPT_ROUNDS' => '4', 'LOG_CHANNEL' => 'null',
        ], null, $seconds);
        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            return null;
        }
        $lines = preg_grep('/^\{"status"/', explode("\n", $process->getOutput()));
        if ($lines === []) {
            $this->assertMatchesRegularExpression('/Allowed memory size|Maximum execution time/', $process->getOutput() . $process->getErrorOutput(), "$what stopped for another reason");

            return null;
        }

        return json_decode(end($lines), true);
    }
}
