<?php

namespace App\Services;

use App\Models\Company;
use Carbon\CarbonImmutable;

// ══════════════════════════════════════════════════════════════════
//  CompanySubscriptionService
//
//  Ported as-is from vero-property — computes a Company's
//  subscription end date and current status (remaining days,
//  expired, expiring soon) from subscription_start_date +
//  subscription_duration_months. No vero-specific fields involved,
//  so this needed no adaptation for Magic ReveroPlanner.
// ══════════════════════════════════════════════════════════════════

class CompanySubscriptionService
{
    public function calculateEndDate(string $startDate, int $durationMonths): CarbonImmutable
    {
        return CarbonImmutable::parse($startDate, config('app.timezone'))
            ->startOfDay()
            ->addMonthsNoOverflow($durationMonths);
    }

    public function remainingDays(?Company $company): ?int
    {
        if (!$company || !$company->subscription_end_date) {
            return null;
        }

        $today = CarbonImmutable::now(config('app.timezone'))->startOfDay();
        $endDate = CarbonImmutable::parse($company->subscription_end_date, config('app.timezone'))->startOfDay();

        return $today->diffInDays($endDate, false);
    }

    public function isExpired(?Company $company): bool
    {
        $remainingDays = $this->remainingDays($company);

        return !is_null($remainingDays) && $remainingDays < 0;
    }

    public function isExpiringSoon(?Company $company): bool
    {
        $remainingDays = $this->remainingDays($company);
        $warningDays = (int) config('subscription.warning_days');

        return !is_null($remainingDays) && $remainingDays >= 0 && $remainingDays <= $warningDays;
    }

    /**
     * Everything the UI needs to show a subscription: dates, days left
     * and the colour state (ok / warning / expired).
     */
    public function summary(?Company $company): ?array
    {
        if (! $company || ! $company->subscription_end_date) {
            return null;
        }

        $status = $this->status($company);

        return [
            'start_date'     => $company->subscription_start_date?->toDateString(),
            'end_date'       => $company->subscription_end_date->toDateString(),
            'duration_months'=> $company->subscription_duration_months,
            'remaining_days' => $status['remaining_days'],
            'warning_days'   => $status['warning_days'],
            'is_expired'     => $status['is_expired'],
            'is_expiring_soon' => $status['is_expiring_soon'],
            'state'          => $status['is_expired'] ? 'expired' : ($status['is_expiring_soon'] ? 'warning' : 'ok'),
        ];
    }

    public function status(?Company $company): array
    {
        $remainingDays = $this->remainingDays($company);

        return [
            'remaining_days' => $remainingDays,
            'warning_days' => (int) config('subscription.warning_days'),
            'is_expired' => $this->isExpired($company),
            'is_expiring_soon' => $this->isExpiringSoon($company),
            'subscription_end_date' => $company?->subscription_end_date,
        ];
    }
}
