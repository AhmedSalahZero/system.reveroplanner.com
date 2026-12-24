<?php

// ══════════════════════════════════════════════════════════════════
//  Calculated
//
//  Work out once, reuse. While a page is only being shown, the statements ask the engines the same
//  questions many times (per phase and per table). The answer is kept with the page's database reads
//  (see ReadsOnce): anything that changes data empties it, and it is gone when the page is finished.
//  The key holds everything the answer depends on besides the database: the study as held in memory
//  (it may be a longer copy), the what-if percentages and the arguments.
// ══════════════════════════════════════════════════════════════════

namespace App\Support;

use App\Models\Project;
use Illuminate\Support\Facades\DB;

class Calculated
{
    public static function once(string $name, Project $project, array $arguments, callable $work): mixed
    {
        $connection = DB::connection();
        if (! method_exists($connection, 'remember')) {
            return $work();
        }

        return $connection->remember(
            static fn () => md5($name . serialize([$project->getAttributes(), WhatIf::price(), WhatIf::cost(), $arguments])),
            $work
        );
    }
}
