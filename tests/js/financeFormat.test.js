// ══════════════════════════════════════════════════════════════════
//  financeFormat.test.js — how money is shown in the financial statements.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect } from 'vitest';
import { formatAmount, pickUnit, resolveUnit, maxAbs, compact, rowTotal, niceScale, unitWord } from '@/Utils/financeFormat';

describe('formatAmount — accounting style', () => {
    it('shows a negative in brackets and a positive plain', () => {
        expect(formatAmount(1234567)).toEqual({ text: '1,234,567', tone: 'pos' });
        expect(formatAmount(-1234567)).toEqual({ text: '(1,234,567)', tone: 'neg' });
    });

    it('shows zero as a quiet dash and never as -0', () => {
        expect(formatAmount(0)).toEqual({ text: '–', tone: 'zero' });
        expect(formatAmount(-0)).toEqual({ text: '–', tone: 'zero' });
        expect(formatAmount(-0.001)).toEqual({ text: '–', tone: 'zero' });
        expect(formatAmount(null).text).toBe('–');
    });

    it('divides by the unit: thousands without decimals, millions with one', () => {
        expect(formatAmount(52698693, 1000).text).toBe('52,699');
        expect(formatAmount(-1546494171, 1e6).text).toBe('(1,546.5)');
        expect(formatAmount(2500000000, 1e6).text).toBe('2,500.0');
    });

    it('does not show a tiny amount as a signed zero', () => {
        expect(formatAmount(-200, 1000)).toEqual({ text: '0', tone: 'zero' });
    });
});

describe('the unit', () => {
    it('picks millions from a billion, thousands from ten million, else full', () => {
        expect(pickUnit(8896784850)).toBe(1e6);
        expect(pickUnit(52698693)).toBe(1e3);
        expect(pickUnit(9999999)).toBe(1);
        expect(pickUnit(0)).toBe(1);
    });

    it('follows the choice, or picks when it is auto or unknown', () => {
        expect(resolveUnit('1', 8e9)).toBe(1);
        expect(resolveUnit('1000', 8e9)).toBe(1000);
        expect(resolveUnit('1000000', 10)).toBe(1e6);
        expect(resolveUnit('auto', 8e9)).toBe(1e6);
        expect(resolveUnit('nonsense', 8e9)).toBe(1e6);
        expect(resolveUnit(undefined, 20e6)).toBe(1e3);
    });

    it('finds the biggest number in the rows, totals included', () => {
        expect(maxAbs([{ values: [1, -5000] }, { values: [3], total: -90000 }])).toBe(90000);
        expect(maxAbs([])).toBe(0);
    });

    it('names the unit', () => {
        expect(unitWord(1e6)).toBe('in millions');
        expect(unitWord(1e3)).toBe('in thousands');
        expect(unitWord(1)).toBe('');
    });
});

describe('totals, axis and short numbers', () => {
    it('adds flows, takes the last balance, takes the first opening balance', () => {
        expect(rowTotal([1, 2, 3], 'sum')).toBe(6);
        expect(rowTotal([1, 2, 3], 'end')).toBe(3);
        expect(rowTotal([1, 2, 3], 'start')).toBe(1);
        expect(rowTotal([], 'sum')).toBe(0);
    });

    it('shortens numbers for the chart axis', () => {
        expect(compact(1500000000)).toBe('1.5B');
        expect(compact(-320000000)).toBe('-320M');
        expect(compact(45000)).toBe('45K');
        expect(compact(950)).toBe('950');
    });

    it('makes round axis steps that include zero', () => {
        const s = niceScale(-780, 1790);
        expect(s.min).toBeLessThanOrEqual(-780);
        expect(s.max).toBeGreaterThanOrEqual(1790);
        expect(s.ticks).toContain(0);
        expect(niceScale(0, 0).ticks).toEqual([0, 1]);
    });
});
