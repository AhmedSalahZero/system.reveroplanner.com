// ══════════════════════════════════════════════════════════════════
//  statisticaUtils.test.js — the small calculators behind the Statistica
//  charts and tables: dates, ranges, nice axis ticks, stats, rebasing.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect } from 'vitest';
import {
    dayNumber, dayToDate, monthsBefore, rangeStart, formatValue, formatPercent, formatDate,
    niceTicks, linear, pathOf, seriesStats, lastChange, rebase, between, sparkPath,
    RANGES, SERIES_COLOURS, CATEGORY_KEYS, FREQUENCY_KEYS,
} from '@/Utils/statistica.js';

describe('dates', () => {
    it('turns a date into a day number and back', () => {
        expect(dayToDate(dayNumber('2026-03-15'))).toBe('2026-03-15');
        expect(dayNumber('2026-03-16') - dayNumber('2026-03-15')).toBe(1);
    });
    it('goes back whole months and stays inside short months', () => {
        expect(monthsBefore('2026-03-31', 1)).toBe('2026-02-28');
        expect(monthsBefore('2026-06-15', 6)).toBe('2025-12-15');
    });
    it('starts each range from the last value, "all" has no start', () => {
        expect(rangeStart('1m', '2026-06-15')).toBe('2026-05-15');
        expect(rangeStart('1y', '2026-06-15')).toBe('2025-06-15');
        expect(rangeStart('all', '2026-06-15')).toBe('');
    });
    it('offers the five ranges', () => {
        expect(RANGES.map((r) => r.key)).toEqual(['1m', '3m', '6m', '1y', 'all']);
    });
});

describe('numbers', () => {
    it('formats values and percentages', () => {
        expect(formatValue(1234.5)).toContain('1,234');
        expect(formatValue(null)).toBe('—');
        expect(formatPercent(12.345)).toContain('12.35');
        expect(formatPercent(null)).toBe('—');
    });
    it('formats a date for reading', () => {
        expect(formatDate('2026-03-15')).toContain('2026');
    });
});

describe('axis ticks', () => {
    it('gives round ticks that cover the range', () => {
        expect(niceTicks(0, 100)).toEqual([0, 25, 50, 75, 100]);
        const t = niceTicks(3, 47);
        expect(t[0]).toBeLessThanOrEqual(3);
        expect(t[t.length - 1]).toBeGreaterThanOrEqual(47);
    });
    it('copes with a flat series', () => {
        const t = niceTicks(10, 10);
        expect(t.length).toBeGreaterThan(1);
    });
    it('maps a value from one scale to another', () => {
        expect(linear(0, 10, 0, 100)(5)).toBe(50);
    });
});

describe('paths', () => {
    it('draws a line through the points', () => {
        const d = pathOf([{ x: 0, y: 10 }, { x: 5, y: 20 }]);
        expect(d.startsWith('M')).toBe(true);
        expect(d).toContain('L');
    });
    it('returns an empty path for no points', () => {
        expect(pathOf([])).toBe('');
        expect(sparkPath([])).toBe('');
    });
    it('draws a sparkline for several values', () => {
        expect(sparkPath([1, 2, 3, 2]).startsWith('M')).toBe(true);
    });
});

describe('statistics', () => {
    const entries = [
        { date: '2026-01-01', value: 100 },
        { date: '2026-02-01', value: 120 },
        { date: '2026-03-01', value: 90 },
    ];
    it('finds lowest, highest, average and total change', () => {
        const s = seriesStats(entries);
        expect(s.min).toBe(90);
        expect(s.max).toBe(120);
        expect(s.avg).toBeCloseTo(103.333, 2);
        expect(s.latest).toBe(90);
        expect(s.totalChange).toBe(-10);
        expect(s.totalChangePct).toBeCloseTo(-10, 5);
        expect(s.count).toBe(3);
    });
    it('measures the last change', () => {
        const c = lastChange(entries);
        expect(c.change).toBe(-30);
        expect(c.pct).toBeCloseTo(-25, 5);
    });
    it('has no change with fewer than 2 values', () => {
        expect(lastChange([entries[0]])).toEqual({ change: null, pct: null });
        expect(seriesStats([]).latest).toBeNull();
    });
    it('rebases so the first value is 100', () => {
        const r = rebase(entries);
        expect(r[0].value).toBe(100);
        expect(r[1].value).toBeCloseTo(120, 5);
        expect(r[2].value).toBeCloseTo(90, 5);
    });
    it('keeps only the points between two dates', () => {
        const r = between(entries, '2026-02-01', '2026-03-01');
        expect(r).toHaveLength(2);
    });
});

describe('lists', () => {
    it('has colours, categories and frequencies', () => {
        expect(SERIES_COLOURS.length).toBeGreaterThanOrEqual(8);
        expect(CATEGORY_KEYS).toContain('commodities');
        expect(FREQUENCY_KEYS).toEqual(['daily', 'weekly', 'monthly', 'quarterly']);
    });
});
