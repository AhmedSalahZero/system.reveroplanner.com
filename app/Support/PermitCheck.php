<?php

namespace App\Support;

// ══════════════════════════════════════════════════════════════════
//  PermitCheck
//
//  Compares the building area the properties add up to with what the
//  Land Use permit allows, USE BY USE (residential, commercial ...).
//
//   permit for a use = land area × the use's land share % × its permitted
//                      construction % × its maximum floors
//   used by a use    = the building area of every property slice of that use,
//                      leaving out basements and roofs when the permit says they
//                      do not count.
//
//  A use with no permit entered (no share, no construction % or no floors) is
//  never checked. A floor type counts as a basement / roof by its name.
//  Pure: no database, so it can be run and tested on plain numbers.
// ══════════════════════════════════════════════════════════════════
class PermitCheck
{
    /** The permitted building area of one Land Use row, or null when the permit is not fully entered. */
    public static function permitBua(?float $landArea, array $row): ?float
    {
        $share  = self::num($row['land_share_percent'] ?? null);
        $pct    = self::num($row['construction_percent'] ?? null);
        $floors = self::num($row['max_floors'] ?? null);

        if ($landArea === null || $landArea <= 0 || $share === null || $share <= 0 || $pct === null || $pct <= 0 || $floors === null || $floors <= 0) {
            return null;
        }

        return round($landArea * $share / 100 * $pct / 100 * $floors, 2);
    }

    public static function isBasement(?string $floorName): bool
    {
        return $floorName !== null && str_contains(mb_strtolower($floorName), 'basement');
    }

    public static function isRoof(?string $floorName): bool
    {
        return $floorName !== null && str_contains(mb_strtolower($floorName), 'roof');
    }

    /**
     * @param  array<int, array<string, mixed>>  $useRows  Land Use rows (category, land_share_percent, construction_percent, max_floors, count_basements, count_roofs)
     * @param  list<array{category:?string, bua:float, floor_name:?string}>  $slices
     * @return array<string, array{permit: ?float, used: float, left: ?float, over: bool}>  keyed by use
     */
    public static function evaluate(?float $landArea, array $useRows, array $slices): array
    {
        // A use that has properties but no Land Use row yet is still shown (used area, no permit, never blocked).
        $known = array_column($useRows, 'category');
        foreach (array_unique(array_column($slices, 'category')) as $cat) {
            if ($cat !== null && $cat !== 'service' && ! in_array($cat, $known, true)) {
                $useRows[] = ['category' => $cat];
            }
        }

        $out = [];
        foreach ($useRows as $row) {
            $cat = $row['category'] ?? null;
            if ($cat === null || $cat === 'service') {
                continue;
            }
            $countBasements = (bool) ($row['count_basements'] ?? false);
            $countRoofs     = (bool) ($row['count_roofs'] ?? false);

            $used = 0.0;
            foreach ($slices as $s) {
                if (($s['category'] ?? null) !== $cat) {
                    continue;
                }
                $name = $s['floor_name'] ?? null;
                if (! $countBasements && self::isBasement($name)) {
                    continue;
                }
                if (! $countRoofs && self::isRoof($name)) {
                    continue;
                }
                $used += $s['bua'];
            }

            $permit = self::permitBua($landArea, $row);
            $used   = round($used, 2);
            $out[$cat] = [
                'permit' => $permit,
                'used'   => $used,
                'left'   => $permit === null ? null : round($permit - $used, 2),
                'over'   => $permit !== null && $used > $permit + 0.01,
            ];
        }

        return $out;
    }

    private static function num(mixed $v): ?float
    {
        return ($v === null || $v === '') ? null : (float) $v;
    }
}
