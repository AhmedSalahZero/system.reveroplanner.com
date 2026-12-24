// ══════════════════════════════════════════════════════════════════
//  fundingUtils.test.js — the Monthly / Quarterly / Annually grouping and the Funding form helpers.
//  Worked example: a study that starts in 11/2026 (so a year is cut in the middle).
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect } from 'vitest';
import { periodOf, groupSeries, fundingForm, fundingPayload, splitStatus } from '@/Utils/funding';

describe('periodOf', () => {
    it.each([
        [0, 'monthly', '11/2026'], [2, 'monthly', '01/2027'],
        [0, 'quarterly', 'Q4 2026'], [2, 'quarterly', 'Q1 2027'], [4, 'quarterly', 'Q1 2027'], [5, 'quarterly', 'Q2 2027'],
        [0, 'annual', '2026'], [1, 'annual', '2026'], [2, 'annual', '2027'], [14, 'annual', '2028'],
    ])('month %i by %s is %s', (m, view, label) => expect(periodOf('2026-11', m, view).label).toBe(label));
});

describe('groupSeries', () => {
    const series = [10, 20, 30, 40, 50, 60, 70];

    it('monthly keeps every month', () => expect(groupSeries('2026-11', series, 'monthly').map((r) => r.value)).toEqual(series));

    it('quarterly adds the months of each calendar quarter', () => {
        const r = groupSeries('2026-11', series, 'quarterly');
        expect(r.map((x) => x.label)).toEqual(['Q4 2026', 'Q1 2027', 'Q2 2027']);
        expect(r.map((x) => x.value)).toEqual([30, 120, 130]);
    });

    it('annually adds the months of each calendar year', () => {
        const r = groupSeries('2026-11', series, 'annual');
        expect(r.map((x) => x.label)).toEqual(['2026', '2027']);
        expect(r.map((x) => x.value)).toEqual([30, 250]);
    });

    it('a balance shows its value at the end of the period', () => {
        expect(groupSeries('2026-11', series, 'annual', 'end').map((x) => x.value)).toEqual([20, 70]);
    });

    it('the lowest value of the period can be asked for', () => {
        expect(groupSeries('2026-11', [5, -3, 8, 2], 'annual', 'min').map((x) => x.value)).toEqual([-3, 2]);
    });

    it('an empty series gives no periods', () => expect(groupSeries('2026-11', [], 'annual')).toEqual([]));
});

describe('the form', () => {
    const settings = { equity_percent: 40, loan_percent: 60, cushion_percent: 10, equity_month_offset: 0, loan_annual_rate: 18, loan_term_months: 36, loan_installment_interval: 'monthly', loan_disbursement_month_offset: 0, loan_schedule_type: 'normal', loan_grace_months: 0, loan_step_pct: null, loan_step_interval: 'annual', loan_payment_timing: 'end', loan_rate_changes: null };

    it('opens with an empty list of rate changes', () => expect(fundingForm(settings).loan_rate_changes).toEqual([]));

    it('sends numbers, drops an unfinished rate change and a step the type does not use', () => {
        const f = fundingForm({ ...settings, loan_step_pct: 5, loan_rate_changes: [{ month: '2027-06', rate: '20' }, { month: '', rate: 25 }, { month: '2028-01', rate: '' }] });
        const p = fundingPayload(f);
        expect(p.loan_step_pct).toBeNull();
        expect(p.loan_rate_changes).toEqual([{ month: '2027-06', rate: 20 }]);
        expect(p.equity_percent).toBe(40);   // always 100 minus the loan %
    });

    it('keeps the step of a step loan', () => {
        expect(fundingPayload(fundingForm({ ...settings, loan_schedule_type: 'step_up', loan_step_pct: 5 })).loan_step_pct).toBe(5);
    });

    it('an empty box counts as zero', () => expect(fundingPayload({ ...settings, cushion_percent: '' }).cushion_percent).toBe(0));

    it.each([[40, 60, 'ok'], [30, 60, 'under'], [60, 60, 'over']])('equity %i + loan %i is %s', (e, l, s) => expect(splitStatus({ equity_percent: e, loan_percent: l })).toBe(s));
});

describe('groupSeries — the value at the start of the period', () => {
    it('keeps the first value of each period', () => {
        expect(groupSeries('2026-11', [10, 20, 30, 40, 50], 'annual', 'start').map((x) => x.value)).toEqual([10, 30]);
    });
});
