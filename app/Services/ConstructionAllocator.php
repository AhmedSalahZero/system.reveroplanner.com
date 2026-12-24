<?php

namespace App\Services;

// ══════════════════════════════════════════════════════════════════
//  ConstructionAllocator — shares one cost between phases or properties (no database).
//
//  BASES the user can choose for a cost typed for "all phases":
//    bua, sellable, land, units, sales  — each target brings its own number
//    equal                              — the same share each
//    manual                             — the user's own %, which must add up to 100
//  A base that adds up to zero cannot be divided: the cost is shared by built-up area instead
//  (and the result says so), and if that is zero too, equally. Never a division by zero.
// ══════════════════════════════════════════════════════════════════
class ConstructionAllocator
{
    public const BASES = ['bua', 'sellable', 'land', 'units', 'sales', 'equal', 'manual'];

    /**
     * @param  array<int|string, array<string, float>>  $targets  key => ['bua'=>…, 'sellable'=>…, 'land'=>…, 'units'=>…, 'sales'=>…]
     * @param  array<int|string, float>|null  $manual  key => % (only for 'manual')
     * @return array{shares: array<int|string, float>, base_used: string, fallback: bool}
     */
    public static function allocate(float $amount, array $targets, string $base, ?array $manual = null): array
    {
        $keys = array_keys($targets);
        if ($keys === []) {
            return ['shares' => [], 'base_used' => $base, 'fallback' => false];
        }
        $fallback = false;
        $used = $base;

        if ($base === 'manual') {
            $weights = [];
            foreach ($keys as $k) {
                $weights[$k] = max(0.0, (float) ($manual[$k] ?? 0));
            }
        } elseif ($base === 'equal') {
            $weights = array_fill_keys($keys, 1.0);
        } else {
            $weights = [];
            foreach ($keys as $k) {
                $weights[$k] = max(0.0, (float) ($targets[$k][$base] ?? 0));
            }
        }

        if (array_sum($weights) <= 0) {
            $fallback = true;
            $used = 'bua';
            foreach ($keys as $k) {
                $weights[$k] = max(0.0, (float) ($targets[$k]['bua'] ?? 0));
            }
            if (array_sum($weights) <= 0) {
                $used = 'equal';
                $weights = array_fill_keys($keys, 1.0);
            }
        }

        $total = array_sum($weights);
        $shares = [];
        $given = 0.0;
        $last = end($keys);
        foreach ($keys as $k) {
            // The last target takes the remainder, so the shares always add up to the amount exactly.
            $shares[$k] = $k === $last ? round($amount - $given, 2) : round($amount * $weights[$k] / $total, 2);
            $given += $shares[$k];
        }

        return ['shares' => $shares, 'base_used' => $used, 'fallback' => $fallback];
    }

    /** The base cost of a plan at today's prices, before contingency. */
    public static function baseCost(string $mode, float $rate, float $bua, float $units): float
    {
        return round(match ($mode) {
            'lump_sum' => $rate,
            'per_unit' => $rate * $units,
            default    => $rate * $bua,     // per_m2: cost per built m²
        }, 2);
    }
}
