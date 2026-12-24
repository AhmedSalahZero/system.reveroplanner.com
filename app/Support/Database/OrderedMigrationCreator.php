<?php

namespace App\Support\Database;

use Illuminate\Database\Migrations\MigrationCreator;

/**
 * "php artisan make:migration" stamps a new file with today's date. Some of this app's files are dated later than
 * that, and a fresh installation runs them in name order, so a new file would run too early. A new file is
 * therefore never dated before the newest one that exists: it gets the day after it.
 */
class OrderedMigrationCreator extends MigrationCreator
{
    private string $folder = '';

    public function create($name, $path, $table = null, $create = false)
    {
        $this->folder = $path;

        return parent::create($name, $path, $table, $create);
    }

    protected function getDatePrefix()
    {
        $today = parent::getDatePrefix();
        $dates = array_map(fn ($f) => substr(basename($f), 0, 10), glob($this->folder . '/????_??_??_??????_*.php') ?: []);
        $newest = $dates === [] ? '' : max($dates);
        if ($newest < substr($today, 0, 10)) {
            return $today;
        }
        $next = \DateTimeImmutable::createFromFormat('!Y_m_d', $newest)->modify('+1 day');

        return $next->format('Y_m_d') . substr($today, 10);
    }
}
