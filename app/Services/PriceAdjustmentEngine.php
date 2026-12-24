<?php

namespace App\Services;

// ══════════════════════════════════════════════════════════════════
//  PriceAdjustmentEngine — the price-change (escalation) rule, no database.
//
//  A factor (cement, steel, fuel, a foreign currency, any Statistica series) has a
//  BASE price at a BASE date and a TOLERANCE (±%). Official rule (Law 191/2008, Decree 347/2010):
//    adjustment = work value at contract prices × weight × (price now − base price) ÷ base price
//  It only starts once the price leaves the band base ± tolerance. Once outside the band the
//  FULL change from the base price counts (not only the part above the band).
//
//  Prices are the ones the user typed by hand in Statistica. A month with no entry keeps the
//  last entered price; before the first entry the base price holds (no change); after the last
//  entry the price stays flat.
// ══════════════════════════════════════════════════════════════════
class PriceAdjustmentEngine
{
    /**
     * The price in effect for each month.
     *
     * @param  array<int, array{date: string, value: float}>  $entries  typed prices, any order
     * @param  string  $studyStart  first day of month 0, 'Y-m-d'
     * @return float[] indexed by month 0..$months-1
     */
    public static function monthlyPrices(array $entries, float $basePrice, string $studyStart, int $months): array
    {
        usort($entries, fn ($a, $b) => strcmp($a['date'], $b['date']));
        $out = [];
        $start = new \DateTimeImmutable(substr($studyStart, 0, 7) . '-01');
        for ($m = 0; $m < $months; $m++) {
            $monthEnd = $start->modify("+{$m} months")->modify('last day of this month')->format('Y-m-d');
            $price = $basePrice;
            foreach ($entries as $e) {
                if ($e['date'] <= $monthEnd) {
                    $price = (float) $e['value'];
                } else {
                    break;
                }
            }
            $out[$m] = $price;
        }

        return $out;
    }

    /**
     * The change of price from the base, per month (0.08 = +8%), zero while inside the band.
     * The band starts at the base DATE: months before it are never adjusted.
     *
     * @param  float[]  $prices  month => price
     */
    public static function changes(array $prices, float $basePrice, float $tolerancePercent, ?string $baseDate = null, string $studyStart = ''): array
    {
        $out = [];
        if ($basePrice <= 0) {
            return array_map(fn () => 0.0, $prices);
        }
        $firstMonth = 0;
        if ($baseDate && $studyStart) {
            $a = new \DateTimeImmutable(substr($studyStart, 0, 7) . '-01');
            $b = new \DateTimeImmutable(substr($baseDate, 0, 7) . '-01');
            $firstMonth = (int) round(((int) $b->format('Y') - (int) $a->format('Y')) * 12 + (int) $b->format('n') - (int) $a->format('n'));
        }
        foreach ($prices as $m => $p) {
            $change = ($p - $basePrice) / $basePrice;
            $outside = abs($change) * 100 > max(0.0, $tolerancePercent) + 1e-9;
            $out[$m] = ($m >= $firstMonth && $outside) ? $change : 0.0;
        }

        return $out;
    }

    /** The adjustment on one amount of work (the worked example of the official guide). */
    public static function amount(float $workAtContractPrices, float $weightPercent, float $indexNow, float $indexAtBase): float
    {
        if ($indexAtBase <= 0) {
            return 0.0;
        }

        return $workAtContractPrices * ($weightPercent / 100) * ($indexNow - $indexAtBase) / $indexAtBase;
    }
}
