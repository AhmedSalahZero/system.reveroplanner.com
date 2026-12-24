// ══════════════════════════════════════════════════════════════════
//  quickStudyUtils.test.js — the small sums of the Quick Study page (they follow QuickStudyBuilder).
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect } from 'vitest';
import { evenSales, sellYears, sellMonths, usedUses, unitCount, saleableTotal, builtArea, builtAreaOf, unitsTotal, constructionCost, constructionCostOf, salesTotal, payTotal, basesFor, planParts } from '@/Utils/quickStudy';

const cons = (o = {}) => ({ built: 0, eff: 85, rate: 14000, pay: [{ p: 30, days: 0 }, { p: 40, days: 30 }, { p: 30, days: 60 }], ...o });
const use = (area, size = 100) => ({ area, unit_size: size, sales: [], cons: cons() });
const study = (o = {}) => ({
    years: 4, sales_start: 6,
    uses: { res: use(2000, 120), com: use(400, 60), adm: use(0), med: use(0) },
    ...o,
});

describe('years and months of selling', () => {
    it('sells from month 6 of a 4-year study: 42 months, 4 years of selling', () => {
        expect(sellMonths(study())).toBe(42);
        expect(sellYears(study())).toBe(4);
        expect(sellYears(study({ sales_start: 0 }))).toBe(4);
        expect(sellYears(study({ years: 1, sales_start: 11 }))).toBe(1);
    });
    it('splits 100% evenly over the selling months, the last year takes the rounding', () => {
        const s = evenSales(6, 4);
        expect(s).toHaveLength(4);
        expect(s.slice(0, 3)).toEqual([28.6, 28.6, 28.6]);
        expect(s[3]).toBe(14.2);
        expect(Math.round(s.reduce((a, b) => a + b, 0) * 10) / 10).toBe(100);
        expect(evenSales(0, 2)).toEqual([50, 50]);
        expect(evenSales(0, 1)).toEqual([100]);
    });
});

describe('areas, units and cost', () => {
    it('adds the areas of the uses that have one', () => {
        const q = study();
        expect(usedUses(q)).toEqual(['res', 'com']);
        expect(saleableTotal(q)).toBe(2400);
        expect(usedUses(study({ uses: { res: use(0), com: use(0), adm: use(0), med: use(0) } }))).toEqual(['res']);
    });
    it('counts the units from the average size, at least one per use', () => {
        const q = study();
        expect(unitCount(q, 'res')).toBe(17);
        expect(unitCount(q, 'com')).toBe(7);
        expect(unitsTotal(q)).toBe(24);
        q.uses.com.area = 10;
        expect(unitCount(q, 'com')).toBe(1);
    });
    it('built-up area is the saleable area over the efficiency, or what is typed', () => {
        const q = study();
        expect(builtArea(q)).toBeCloseTo(2400 / 0.85, 6);
        expect(constructionCost(q)).toBeCloseTo((2400 / 0.85) * 14000, 4);
        q.uses.res.cons.built = 3000;
        expect(builtAreaOf(q, 'res')).toBe(3000);
        expect(constructionCost(q)).toBeCloseTo(3000 * 14000 + (400 / 0.85) * 14000, 4);
    });
    it('every use is costed with its own efficiency and rate', () => {
        const q = study();
        q.uses.res.cons = cons({ eff: 80, rate: 10000 });
        q.uses.com.cons = cons({ eff: 100, rate: 20000 });
        expect(constructionCostOf(q, 'res')).toBeCloseTo(2000 / 0.8 * 10000, 4);
        expect(constructionCostOf(q, 'com')).toBeCloseTo(400 * 20000, 4);
        expect(constructionCost(q)).toBeCloseTo(25000000 + 8000000, 4);
    });
});

describe('totals shown as badges', () => {
    it('adds the yearly sales and the contractor payment terms', () => {
        expect(salesTotal({ sales: [28.6, 28.6, 28.6, 14.2] })).toBeCloseTo(100, 6);
        expect(salesTotal({ sales: [] })).toBe(0);
        expect(payTotal(study().uses.res.cons)).toBe(100);
    });
    it('a government or setup expense cannot be a % of sales or a monthly amount', () => {
        expect(basesFor('setup').map((b) => b.value)).not.toContain('sales_pct');
        expect(basesFor('setup').map((b) => b.value)).not.toContain('monthly');
        expect(basesFor('sales').map((b) => b.value)).toContain('sales_pct');
    });
});

describe('the terms of an installment plan', () => {
    it('lists the parts a plan has and leaves out the ones it does not', () => {
        expect(planParts(null)).toEqual([]);
        expect(planParts({ signing_pct: 100, installment_rows: [] })).toEqual([['Down payment', '100%']]);
        const p = { signing_pct: 10, reservation_pct: 2, installment_rows: [{ pct: 70, count: 24, interval: 'quarterly' }], has_annual: true, annual_pct: 10, annual_count: 2, has_delivery: true, delivery_pct: 8, has_maintenance: false, maintenance_pct: 5 };
        expect(planParts(p)).toEqual([['Down payment', '10%'], ['Reservation', '2%'], ['Instalments', '70% · 24 × quarterly'], ['Yearly payments', '10% · 2 ×'], ['On delivery', '8%']]);
    });
});
