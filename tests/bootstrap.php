<?php

// ══════════════════════════════════════════════════════════════════
//  tests/bootstrap.php — starts the PHP test run, and refuses to start a
//  second run at the same time (two runs on one test database fight over the
//  same rows and fail at random with "Deadlock found"). The lock is released
//  automatically when the run ends or crashes, so it can never get stuck.
// ══════════════════════════════════════════════════════════════════

require __DIR__ . '/../vendor/autoload.php';

$lockPath = __DIR__ . '/../storage/framework/test-suite.lock';

if (! is_dir(dirname($lockPath))) {
    @mkdir(dirname($lockPath), 0777, true);
}

$GLOBALS['__revero_test_suite_lock'] = @fopen($lockPath, 'c');

if ($GLOBALS['__revero_test_suite_lock'] !== false
    && ! flock($GLOBALS['__revero_test_suite_lock'], LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, "\n  STOP: another test run is already in progress on this computer.\n"
        . "  Wait for it to finish (or close its window), then run again.\n\n");
    exit(1);
}
