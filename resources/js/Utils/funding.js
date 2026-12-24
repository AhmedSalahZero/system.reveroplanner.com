/**
 * Utils/funding.js
 *
 * Small helpers of the Funding page — kept out of the page so each can be tested alone.
 * The money numbers are NOT worked out here: they come from the server (FundingEngine).
 * What lives here:
 *
 *   • the Monthly / Quarterly / Annually switch every report uses: months counted from the
 *     study start are grouped into calendar months, calendar quarters or calendar years
 *   • what is sent to the server when the user types or saves
 */
import { addMonthsToYYYYMM } from '@/Utils/dateOffset';
import { ensureLoanDefaults } from '@/Utils/loanTypes';

export const VIEWS = [
    { key: 'monthly', label: 'Monthly' },
    { key: 'quarterly', label: 'Quarterly' },
    { key: 'annual', label: 'Annually' },
];

/** "YYYY-MM" of month number m (0 = the first month of the study). */
const ymOf = (startMonth, m) => addMonthsToYYYYMM(startMonth, m);

/** The period a month falls in, as a key and a label: calendar month / calendar quarter / calendar year. */
export function periodOf(startMonth, m, view) {
    const ym = ymOf(startMonth, m);
    const [y, mo] = ym.split('-');
    if (view === 'annual') return { key: y, label: y };
    if (view === 'quarterly') {
        const q = Math.floor((Number(mo) - 1) / 3) + 1;
        return { key: y + '-Q' + q, label: 'Q' + q + ' ' + y };
    }
    return { key: ym, label: mo + '/' + y };
}

/**
 * The first period that holds a month after the study duration (those months are calculated so that no money is lost).
 * null when there is none.
 */
export function extraFrom(startMonth, length, studyMonths, view = 'monthly') {
    if (!studyMonths || length <= studyMonths) return null;
    const flags = Array.from({ length }, (_, m) => (m >= studyMonths ? 1 : 0));
    const i = groupSeries(startMonth, flags, view, 'sum').findIndex((p) => p.value > 0);

    return i < 0 ? null : i;
}

/**
 * Group a monthly series into periods.
 *   how = 'sum'  — flows (cash in, cash out): the periods add up
 *   how = 'end'  — balances (cash, loan): the value at the end of the period
 *   how = 'start' — the value at the start of the period (opening cash)
 *   how = 'min'  — the lowest value in the period
 * @return {{label: string, value: number}[]}
 */
export function groupSeries(startMonth, series, view = 'monthly', how = 'sum') {
    const out = [];
    const index = {};
    (series || []).forEach((v, m) => {
        const p = periodOf(startMonth, m, view);
        const x = Number(v) || 0;
        if (!(p.key in index)) {
            index[p.key] = out.length;
            out.push({ label: p.label, value: x });
        } else {
            const row = out[index[p.key]];
            if (how === 'sum') row.value += x;
            else if (how === 'end') row.value = x;
            else if (how === 'start') row.value = row.value;
            else row.value = Math.min(row.value, x);
        }
    });

    return out;
}

/** The settings as the form starts (the loan fields filled, a missing rate change list is an empty one). */
export function fundingForm(settings) {
    const f = { ...settings };
    ensureLoanDefaults(f);

    return f;
}

/** An empty term is sent as it is, so the server refuses it. Without a loan the term means nothing and must not stop the save. */
function loanMonths(form, num) {
    const term = Math.round(num(form.loan_term_months));
    if (num(form.loan_percent) <= 0) return Math.max(1, term);
    return form.loan_term_months === '' || form.loan_term_months === null || form.loan_term_months === undefined ? null : term;
}

/** What is sent to the server: numbers as numbers, and only the rate changes that are filled in. */
export function fundingPayload(form) {
    const num = (v) => (v === '' || v === null || v === undefined ? 0 : Number(v));
    const steps = ['step_up', 'step_down', 'step_up_grace', 'step_down_grace', 'step_up_grace_no_cap', 'step_down_grace_no_cap'].includes(form.loan_schedule_type);

    return {
        equity_percent: Math.round((100 - num(form.loan_percent)) * 100) / 100, loan_percent: num(form.loan_percent), cushion_percent: num(form.cushion_percent),
        equity_month_offset: Math.round(num(form.equity_month_offset)),
        loan_annual_rate: num(form.loan_annual_rate), loan_term_months: loanMonths(form, num),
        loan_installment_interval: form.loan_installment_interval || 'monthly',
        loan_disbursement_month_offset: Math.round(num(form.loan_disbursement_month_offset)),
        loan_schedule_type: form.loan_schedule_type || 'normal',
        loan_grace_months: Math.round(num(form.loan_grace_months)),
        loan_step_pct: steps ? num(form.loan_step_pct) : null,
        loan_step_interval: form.loan_step_interval || 'annual',
        loan_payment_timing: form.loan_payment_timing || 'end',
        loan_rate_changes: (form.loan_rate_changes || []).filter((c) => c.month && c.rate !== null && c.rate !== '').map((c) => ({ month: c.month, rate: Number(c.rate) })),
    };
}

/** equity % + loan % against 100: 'ok', 'under' (a gap is left) or 'over'. */
export function splitStatus(form) {
    const total = (Number(form.equity_percent) || 0) + (Number(form.loan_percent) || 0);
    if (Math.abs(total - 100) < 0.005) return 'ok';

    return total < 100 ? 'under' : 'over';
}
