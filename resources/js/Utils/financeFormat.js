/**
 * Utils/financeFormat.js
 *
 * How money is SHOWN in the financial statements (Funding, Project Cash Flow, and the statements to come).
 * Nothing is worked out here: the numbers come from the server; this only decides how they look.
 *
 *   accounting style   a negative is (1,234) not -1,234; a zero is a quiet dash; never "-0"
 *   units              Full / Thousands / Millions, so a billion-pound project still fits on the screen.
 *                      "Auto" picks the unit from the biggest number shown.
 */

import { keepSign } from '@/Utils/bidi';
export const UNITS = [
    { key: 'auto', label: 'Auto' },
    { key: '1', label: 'Full' },
    { key: '1000', label: 'Thousands' },
    { key: '1000000', label: 'Millions' },
];

/** The unit that keeps the biggest number readable: millions from 1 billion, thousands from 10 million. */
export function pickUnit(maxAbs) {
    const m = Math.abs(Number(maxAbs) || 0);
    if (m >= 1e9) return 1e6;
    if (m >= 1e7) return 1e3;
    return 1;
}

/** The unit actually used: the one the user chose, or the automatic one. */
export function resolveUnit(choice, maxAbs) {
    if (choice === undefined || choice === null || choice === 'auto') return pickUnit(maxAbs);
    const n = Number(choice);
    return n === 1 || n === 1000 || n === 1000000 ? n : pickUnit(maxAbs);
}

/** The biggest absolute number in a list of rows [{values: []}]. */
export function maxAbs(rows) {
    let m = 0;
    for (const r of rows || []) {
        for (const v of r.values || []) {
            const a = Math.abs(Number(v) || 0);
            if (a > m) m = a;
        }
        if (r.total !== undefined && r.total !== null) m = Math.max(m, Math.abs(Number(r.total) || 0));
    }
    return m;
}

export function unitWord(unit) {
    return unit >= 1e6 ? 'in millions' : unit >= 1e3 ? 'in thousands' : '';
}

/**
 * One amount as the statement shows it.
 * @return {{text: string, tone: 'pos'|'neg'|'zero'}}
 */
export function formatAmount(value, unit = 1) {
    const n = Number(value) || 0;
    if (Math.abs(n) < 0.005) return { text: '–', tone: 'zero' };
    const digits = unit >= 1e6 ? 1 : 0;
    const x = n / unit;
    const rounded = Number(Math.abs(x).toFixed(digits));
    const text = rounded.toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: digits });
    if (rounded === 0) return { text, tone: 'zero' };
    return x < 0 ? { text: '(' + text + ')', tone: 'neg' } : { text, tone: 'pos' };
}

/** A short number for chart axes: 1.5B, 320M, 45K. */
export function compact(value) {
    const n = Number(value) || 0;
    const a = Math.abs(n);
    const sign = n < 0 ? '-' : '';
    const f = (x) => String(Number(x.toFixed(1)));
    if (a >= 1e9) return keepSign(sign + f(a / 1e9) + 'B');
    if (a >= 1e6) return keepSign(sign + f(a / 1e6) + 'M');
    if (a >= 1e3) return keepSign(sign + f(a / 1e3) + 'K');
    return keepSign(sign + f(a));
}

/** The total column of a row: flows add up, balances take the last value, an opening balance the first. */
export function rowTotal(values, how = 'sum') {
    const v = (values || []).map((x) => Number(x) || 0);
    if (!v.length) return 0;
    if (how === 'end') return v[v.length - 1];
    if (how === 'start') return v[0];
    return v.reduce((a, b) => a + b, 0);
}

/** About 4 round axis steps covering [min, max] (always including zero). */
export function niceScale(min, max, steps = 4) {
    const lo = Math.min(0, min);
    const hi = Math.max(0, max);
    if (lo === 0 && hi === 0) return { min: 0, max: 1, ticks: [0, 1] };
    const raw = (hi - lo) / steps;
    const pow = Math.pow(10, Math.floor(Math.log10(raw)));
    const f = raw / pow;
    const step = (f <= 1 ? 1 : f <= 2 ? 2 : f <= 5 ? 5 : 10) * pow;
    const a = Math.floor(lo / step) * step;
    const b = Math.ceil(hi / step) * step;
    const ticks = [];
    for (let t = a; t <= b + step / 2; t += step) ticks.push(Math.round(t * 1e6) / 1e6);
    return { min: a, max: b, ticks };
}

/** The owners paid nothing in and their total never went below zero, so there is no money whose return can be dated. */
export const nothingToGetBack = (k) => (k?.discounted_payback ?? null) === null && Math.abs(Number(k?.equity_put_in) || 0) < 0.5 && Number(k?.npv) >= 0;
