<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

// ══════════════════════════════════════════════════════════════════
//  OpenedVersion
//
//  Saving a page replaces its whole list, so a page that was opened before a colleague saved would remove the lines
//  they added. The page is given the version of what it shows and sends it back with the save. When that is no longer
//  what is saved, nothing is saved and the person is told why.
// ══════════════════════════════════════════════════════════════════
class OpenedVersion
{
    /** Changes when a line is added, removed or changed. A save that changes nothing keeps it. */
    public static function of(Collection $rows): string
    {
        $lines = $rows->map(fn ($row) => serialize(array_diff_key($row->getAttributes(), ['id' => 1, 'created_at' => 1, 'updated_at' => 1])));

        return md5($lines->sort()->implode('|'));
    }

    /** The same for a page whose save writes several tables: the values it shows. */
    public static function ofValues(array $values): string
    {
        return md5(json_encode(self::withoutIds(json_decode(json_encode($values), true))));
    }

    /** The units of a property get new ids with every save, also when nothing was changed. */
    private static function withoutIds(array $values): array
    {
        unset($values['id']);

        return array_map(fn ($value) => is_array($value) ? self::withoutIds($value) : $value, $values);
    }

    /** Nobody else saves in this study until the transaction is over. A study deleted a moment ago is not found. */
    public static function hold(Model $held): void
    {
        $held->newQuery()->whereKey($held->getKey())->lockForUpdate()->firstOrFail([$held->getKeyName()]);
    }

    /**
     * Call it first in the transaction of the save. The study (or the design) is held until the save is over, so of two
     * people who save in the same instant the second one is compared with what the first one saved.
     * A page opened before this check existed sends no version and is saved as before.
     *
     * @param  Closure(): string  $now  reads the version from the database
     */
    public static function check(mixed $opened, Model $held, Closure $now): void
    {
        self::hold($held);

        if ($opened !== null && $opened !== $now()) {
            throw ValidationException::withMessages(['version' => __('projects.changed_since_opened')]);
        }
    }
}
