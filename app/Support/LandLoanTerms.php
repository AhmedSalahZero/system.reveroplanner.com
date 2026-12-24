<?php

namespace App\Support;

use App\Services\LoanEngine;
use Carbon\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

// ══════════════════════════════════════════════════════════════════
//  The terms of a loan taken to buy land, in ONE place.
//
//  The loan type, grace period, step and "rate changes by the bank" are the
//  same ones the Loan Calculator offers — this class only turns what the
//  user typed (percentages, calendar months) into what LoanEngine expects
//  (decimals, dates), so the Land Cost page, the schedule preview and,
//  later, the cash flow all read the loan the same way.
// ══════════════════════════════════════════════════════════════════
class LandLoanTerms
{
    /** Every type the Loan Calculator has. */
    public const TYPES = [
        'normal', 'variable', 'step_up', 'step_down', 'grace_no_cap', 'grace_cap',
        'step_up_grace', 'step_down_grace', 'step_up_grace_no_cap', 'step_down_grace_no_cap',
    ];

    /** 50 years, the longest study. A longer loan would also use up the memory of the server. */
    public const MAX_MONTHS = 600;

    public const STEP_INTERVALS = ['quarterly', 'semi_annual', 'annual'];

    public const TIMINGS = ['end', 'begin'];

    /** The columns on project_lands / compound_lands that hold these terms. */
    public const COLUMNS = [
        'loan_schedule_type', 'loan_grace_months', 'loan_step_pct', 'loan_step_interval',
        'loan_payment_timing', 'loan_rate_changes',
    ];

    public static function hasGrace(string $type): bool
    {
        // the grace types of the Loan Calculator (a variable loan is paid from the first period)
        return in_array($type, LoanEngine::GRACE_TYPES, true);
    }

    public static function hasSteps(string $type): bool
    {
        return str_starts_with($type, 'step_');
    }

    /** Validation rules for the loan-type fields (the amount, rate, term... keep their own rules). */
    public static function rules(string $when = 'loan'): array
    {
        return [
            'loan_schedule_type'            => ['nullable', Rule::in(self::TYPES)],
            'loan_grace_months'             => ['nullable', 'integer', 'min:0', 'max:360'],
            'loan_step_pct'                 => ['nullable', 'numeric', 'min:0', 'max:100'],
            'loan_step_interval'            => ['nullable', Rule::in(self::STEP_INTERVALS)],
            'loan_payment_timing'           => ['nullable', Rule::in(self::TIMINGS)],
            'loan_rate_changes'             => ['nullable', 'array', 'max:60'],
            'loan_rate_changes.*.month'     => ['required', 'date_format:Y-m', 'distinct'],
            'loan_rate_changes.*.rate'      => ['required', 'numeric', 'min:0', 'max:100'],
        ];
    }

    /** The grace period must be shorter than the loan, and a step loan needs its step %. */
    public static function checkGraceAndStep(Validator $v, array $d): void
    {
        $type = $d['loan_schedule_type'] ?? 'normal';
        if (self::hasGrace($type) && (int) ($d['loan_grace_months'] ?? 0) >= (int) ($d['loan_term_months'] ?? 0)) {
            $v->errors()->add('loan_grace_months', __('projects.loan_grace_too_long'));
        }
        if (self::hasSteps($type) && (float) ($d['loan_step_pct'] ?? 0) <= 0) {
            $v->errors()->add('loan_step_pct', __('projects.loan_step_required'));
        }
    }

    /**
     * The values to store, cleaned: a grace or step the chosen type does not use is not kept,
     * and the rate changes are sorted by month.
     */
    public static function clean(array $d): array
    {
        $type = $d['loan_schedule_type'] ?? 'normal';

        $changes = array_map(
            fn ($c) => ['month' => $c['month'], 'rate' => round((float) $c['rate'], 4)],
            array_values($d['loan_rate_changes'] ?? [])
        );
        usort($changes, fn ($a, $b) => strcmp($a['month'], $b['month']));

        return [
            'loan_schedule_type'  => $type,
            'loan_grace_months'   => self::hasGrace($type) ? (int) ($d['loan_grace_months'] ?? 0) : 0,
            'loan_step_pct'       => self::hasSteps($type) ? ($d['loan_step_pct'] ?? 0) : null,
            'loan_step_interval'  => self::hasSteps($type) ? ($d['loan_step_interval'] ?? 'annual') : 'annual',
            // a variable loan always pays at the end of the period
            'loan_payment_timing' => $type === 'variable' ? 'end' : ($d['loan_payment_timing'] ?? 'end'),
            'loan_rate_changes'   => $changes ?: null,
        ];
    }

    /** The cleaned values for a loan that is not used (payment is not by loan): all back to the defaults. */
    public static function none(): array
    {
        return [
            'loan_schedule_type' => 'normal', 'loan_grace_months' => 0, 'loan_step_pct' => null,
            'loan_step_interval' => 'annual', 'loan_payment_timing' => 'end', 'loan_rate_changes' => null,
        ];
    }

    /**
     * What LoanEngine::generate() needs. $terms holds the stored/typed values
     * (percentages as the user typed them); a rate change is the FULL new rate the bank charges
     * from that month, so it goes to the engine as the corridor rate with no margin.
     */
    public static function engineParams(array $terms, float $principal, Carbon $disbursement): array
    {
        $type = $terms['loan_schedule_type'] ?? 'normal';

        return [
            'principal'            => $principal,
            'annual_rate'          => (float) ($terms['loan_annual_rate'] ?? 0) / 100,
            'term_months'          => (int) ($terms['loan_term_months'] ?? 0),
            'disbursement_date'    => $disbursement->format('Y-m-d'),
            'payment_timing'       => $type === 'variable' ? 'end' : ($terms['loan_payment_timing'] ?? 'end'),
            'installment_interval' => $terms['loan_installment_interval'] ?? 'monthly',
            'schedule_type'        => $type,
            'grace_months'         => self::hasGrace($type) ? (int) ($terms['loan_grace_months'] ?? 0) : 0,
            'step_pct'             => self::hasSteps($type) ? (float) ($terms['loan_step_pct'] ?? 0) / 100 : 0.0,
            'step_interval'        => self::hasSteps($type) ? ($terms['loan_step_interval'] ?? 'annual') : 'annual',
            'corridor_changes'     => self::corridorChanges($terms['loan_rate_changes'] ?? []),
        ];
    }

    /** Each rate change as the engine reads it: the full new rate (a decimal) from the first day of its month, no margin. */
    private static function corridorChanges(array $changes): array
    {
        $out = [];
        foreach ($changes as $c) {
            if (empty($c['month']) || !isset($c['rate']) || $c['rate'] === '') {
                continue;   // a row that is not filled in is left out
            }
            $out[] = ['date' => $c['month'] . '-01', 'corridor_rate' => (float) $c['rate'] / 100, 'margin' => 0.0];
        }
        usort($out, fn ($a, $b) => strcmp($a['date'], $b['date']));

        return $out;
    }
}
