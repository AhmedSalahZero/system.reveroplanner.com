// ══════════════════════════════════════════════════════════════════
//  salesPlanUtils.test.js — the small helpers of the Sales Plan page.
//
//  The money numbers come from the server; these helpers only format, draw
//  the little curves and prepare what is typed. The same known values as the
//  PHP tests are used so the two sides never disagree:
//    even over 4 months = 25% each · front-loaded over 2 = 70% / 30%
//    back-loaded over 2 = 30% / 70% · 60% / 40% over 18 months = 5% a month,
//    then 6.67% a month · prices +10% every 12 months → ×1.21 after 24 months.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect } from 'vitest';
import ar from '@/lang/ar';
import {
    MODES, SPREADS, RISE_EVERY, USE_LABELS, fmt, compact, dateOf, ymOf, yearOf, typedSalesStart,
    weightsOf, curvePoints, yearsIn, evenYearly, yearlyTotal, fitYearly,
    unitRowsFor, propertyRowsFor, useRowsFor, phaseForm, planForm, newPlanForm, phasePayload, toggleScope, inScope, isTyped,
    payloadOf, forSaleOf, priceOf, salePercentOf, priceFactor,
} from '@/Utils/salesPlan';

describe('numbers and dates', () => {
    it('formats with thousands separators and no stray decimals', () => {
        expect(fmt(1234567)).toBe('1,234,567');
        expect(fmt(1234.5, 2)).toBe('1,234.5');
        expect(fmt(0)).toBe('0');
        expect(fmt(undefined)).toBe('—');
        expect(fmt('abc')).toBe('—');
    });
    it('writes big numbers short', () => {
        expect(compact(1250000)).toBe('1.25M');
        expect(compact(340000)).toBe('340K');
        expect(compact(2000000000)).toBe('2B');
        expect(compact(950)).toBe('950');
        expect(compact(null)).toBe('0');
    });
    it('turns a month number into mm/yyyy from the study start', () => {
        expect(dateOf('2026-01', 0)).toBe('01/2026');
        expect(dateOf('2026-01', 24)).toBe('01/2028');
        expect(dateOf('2026-11', 3)).toBe('02/2027');
        expect(dateOf('2026-01', '')).toBe('—');
        expect(dateOf('2026-01', null)).toBe('—');
    });
    it('gives the year and the yyyy-mm of a month', () => {
        expect(ymOf('2026-11', 3)).toBe('2027-02');
        expect(yearOf('2026-11', 3)).toBe(2027);
        expect(yearOf('2026-01', 11)).toBe(2026);
    });
    it('sales start = phase start + months after it', () => {
        expect(typedSalesStart({ phase_start_month: 6, sales_start_after: 18 })).toBe(24);
        expect(typedSalesStart({ phase_start_month: '', sales_start_after: 3 })).toBe(3);
    });
});

describe('the shape of a spread', () => {
    it('even is the same every month', () => {
        const w = weightsOf('even', 4);
        expect(w).toEqual([0.25, 0.25, 0.25, 0.25]);
    });
    it('front-loaded 70/30 and back-loaded 30/70 over two months', () => {
        expect(weightsOf('front', 2)[0]).toBeCloseTo(0.7, 10);
        expect(weightsOf('front', 2)[1]).toBeCloseTo(0.3, 10);
        expect(weightsOf('back', 2)[0]).toBeCloseTo(0.3, 10);
        expect(weightsOf('back', 2)[1]).toBeCloseTo(0.7, 10);
    });
    it('the S-curve starts slow, peaks in the middle and adds up to 1', () => {
        const w = weightsOf('s_curve', 36);
        expect(w.reduce((a, b) => a + b, 0)).toBeCloseTo(1, 10);
        expect(w[0]).toBeLessThan(w[18]);
        expect(w[35]).toBeLessThan(w[18]);
        expect(w[0]).toBeCloseTo(0.004215377559367, 9);   // same as the server
    });
    it('% per year: 60% / 40% over 18 months', () => {
        const w = weightsOf('yearly', 18, [60, 40]);
        expect(w[0]).toBeCloseTo(0.05, 10);
        expect(w[11]).toBeCloseTo(0.05, 10);
        expect(w[12]).toBeCloseTo(0.4 / 6, 10);
        expect(w.reduce((a, b) => a + b, 0)).toBeCloseTo(1, 10);
    });
    it('no period gives no weights, and an empty yearly list falls back to even', () => {
        expect(weightsOf('even', 0)).toEqual([]);
        expect(weightsOf('yearly', 3, [0, 0])).toEqual([1 / 3, 1 / 3, 1 / 3]);
    });
    it('draws a line of points for every spread', () => {
        for (const s of SPREADS) {
            const pts = curvePoints(s.key, 36, s.key === 'yearly' ? [50, 30, 20] : [], 64, 28);
            expect(pts.split(' ').length).toBeGreaterThan(5);
        }
        expect(curvePoints('even', 36, [], 64, 28)).not.toBe(curvePoints('front', 36, [], 64, 28));
    });
});

describe('the % per year list', () => {
    it('one year per started 12 months', () => {
        expect(yearsIn(36)).toBe(3);
        expect(yearsIn(37)).toBe(4);
        expect(yearsIn(1)).toBe(1);
        expect(yearsIn(0)).toBe(1);
    });
    it('splits 100% evenly and the rounding goes to the last year', () => {
        expect(evenYearly(2)).toEqual([50, 50]);
        const three = evenYearly(3);
        expect(three).toEqual([33.33, 33.33, 33.34]);
        expect(yearlyTotal(three)).toBe(100);
        expect(yearlyTotal(evenYearly(7))).toBe(100);
    });
    it('keeps what was typed when the period changes', () => {
        expect(fitYearly([60, 40], 3)).toEqual([60, 40, 0]);
        expect(fitYearly([60, 30, 10], 2)).toEqual([60, 30]);
        expect(fitYearly([60, 40], 2)).toEqual([60, 40]);
        expect(fitYearly([], 2)).toEqual([50, 50]);
    });
});

describe('prices', () => {
    it('prices rise in steps: +10% every 12 months → ×1.21 after 24 months', () => {
        expect(priceFactor(24, 10, 12)).toBeCloseTo(1.21, 10);
        expect(priceFactor(11, 10, 12)).toBe(1);
        expect(priceFactor(30, 6, 6)).toBeCloseTo(1.06 ** 5, 10);
        expect(priceFactor(24, 0, 12)).toBe(1);
        expect(priceFactor(24, 10, 0)).toBe(1);
    });
    it('the typed price wins over the Price Card, and a blank box uses the card', () => {
        expect(priceOf(10000, { price_per_sqm: 12000 })).toBe(12000);
        expect(priceOf(10000, { price_per_sqm: null })).toBe(10000);
        expect(priceOf(10000, { price_per_sqm: '' })).toBe(10000);
        expect(priceOf(null, { price_per_sqm: null })).toBe(null);
    });
});

describe('units for sale and for rent', () => {
    const type = { free: 20 };
    it('a blank box means all the free units are for sale', () => {
        expect(forSaleOf(type, { units_for_sale: null })).toEqual({ sale: 20, rent: 0 });
        expect(forSaleOf(type, { units_for_sale: '' })).toEqual({ sale: 20, rent: 0 });
    });
    it('the rest is for rent, and never more than are free', () => {
        expect(forSaleOf(type, { units_for_sale: 15 })).toEqual({ sale: 15, rent: 5 });
        expect(forSaleOf(type, { units_for_sale: 99 })).toEqual({ sale: 20, rent: 0 });
        expect(forSaleOf(type, { units_for_sale: -3 })).toEqual({ sale: 0, rent: 20 });
        expect(forSaleOf(type, { units_for_sale: 0 })).toEqual({ sale: 0, rent: 20 });
    });
    it('a property or use: blank = 100% for sale, kept between 0 and 100', () => {
        expect(salePercentOf({ sale_percent: null })).toBe(100);
        expect(salePercentOf({ sale_percent: 70 })).toBe(70);
        expect(salePercentOf({ sale_percent: 150 })).toBe(100);
        expect(salePercentOf({ sale_percent: -5 })).toBe(0);
    });
});

const inventory = {
    unit_types: [{ key: 'a', free: 10 }, { key: 'b', free: 5 }],
    properties: [{ building_id: 3 }, { building_id: 4 }],
    uses: [{ category: 'residential' }, { category: 'commercial' }],
};

describe('rows typed per thing', () => {
    it('one row per thing that exists, keeping what was saved for it', () => {
        const rows = unitRowsFor(inventory, [{ key: 'b', units_for_sale: 2, price_per_sqm: 9000, installment_plan_id: 7 }, { key: 'gone', units_for_sale: 1 }]);
        expect(rows.map((r) => r.key)).toEqual(['a', 'b']);
        expect(rows[0]).toEqual({ key: 'a', units_for_sale: null, price_per_sqm: null, installment_plan_id: null });
        expect(rows[1].units_for_sale).toBe(2);
        expect(rows[1].installment_plan_id).toBe(7);
        expect(propertyRowsFor(inventory, [{ building_id: 4, sale_percent: 60 }]).map((r) => r.sale_percent)).toEqual([null, 60]);
        expect(useRowsFor(inventory, [{ category: 'commercial', price_per_sqm: 20000 }]).map((r) => r.price_per_sqm)).toEqual([null, 20000]);
    });
    it('builds the form of a phase from what the server sent', () => {
        const f = phaseForm({ id: 8, inventory, plans: [{ id: 5, name: 'Early', pricing_mode: 'area', yearly_percents: [50, 50], unit_rows: [], property_rows: [], use_rows: [{ category: 'residential', sale_percent: 80 }] }] });
        expect(f.phase_id).toBe(8);
        expect(f.plans).toHaveLength(1);
        const p = f.plans[0];
        expect(p.id).toBe(5);
        expect(p.name).toBe('Early');
        expect(p.pricing_mode).toBe('area');
        expect(p.unit_rows).toHaveLength(2);
        expect(p.use_rows[0].sale_percent).toBe(80);
        expect(p.use_rows[1].sale_percent).toBe(null);
    });
    it('a phase that was never saved gets one default plan that sells everything', () => {
        const f = phaseForm({ id: null, inventory, plans: [] });
        expect(f.plans).toHaveLength(1);
        expect(f.plans[0].categories).toBe(null);
        expect(f.plans[0].building_ids).toBe(null);
        expect(f.plans[0].id).toBe(null);
        expect(f.plans[0].name).toBe('Sales plan 1');
    });
    it('keeps the saved scope of a plan, with property ids as numbers', () => {
        const p = planForm({ categories: ['commercial'], building_ids: ['3'] }, inventory);
        expect(p.categories).toEqual(['commercial']);
        expect(p.building_ids).toEqual([3]);
    });
    it('a NEW plan starts selling nothing, so it never takes units from the others', () => {
        const p = newPlanForm(inventory, 2);
        expect(p.name).toBe('Sales plan 2');
        expect(p.categories).toEqual([]);
        expect(p.building_ids).toBe(null);
        expect(p.unit_rows).toHaveLength(2);
        expect(newPlanForm(inventory, 3, 'Phase B shops').name).toBe('Phase B shops');
    });
    it('ticking a category or property: null = everything, and a full list goes back to null', () => {
        const all = ['residential', 'commercial', 'medical'];
        expect(toggleScope(null, all, 'commercial')).toEqual(['residential', 'medical']);
        expect(toggleScope(['residential', 'medical'], all, 'commercial')).toBe(null);
        expect(toggleScope([], all, 'medical')).toEqual(['medical']);
        expect(toggleScope(['residential', 'medical'], all, 'medical')).toEqual(['residential']);
        expect(toggleScope(['medical', 'residential'], all, 'commercial')).toBe(null);
        expect(toggleScope([3], [3, 4], 4)).toBe(null);
    });
    it('inScope: null means everything, a list means only those', () => {
        expect(inScope(null, 'x')).toBe(true);
        expect(inScope(undefined, 'x')).toBe(true);
        expect(inScope([], 'x')).toBe(false);
        expect(inScope(['x'], 'x')).toBe(true);
        expect(inScope([3], 4)).toBe(false);
    });
    it('isTyped tells a typed price (green → blue) from an empty box', () => {
        expect(isTyped(null)).toBe(false);
        expect(isTyped('')).toBe(false);
        expect(isTyped(undefined)).toBe(false);
        expect(isTyped(0)).toBe(true);
        expect(isTyped('9500')).toBe(true);
        expect(isTyped(11000)).toBe(true);
    });
    it('sends numbers as numbers and empty boxes as null', () => {
        const form = {
            id: 12, name: '  Shops  ', categories: ['commercial'], building_ids: ['3', 4], pricing_mode: 'unit', launch_mode: 'date', launch_progress_percent: '30', launch_wait_months: '2',
            phase_start_month: 3, sales_start_after: '6', sales_period_months: 36, spread: 's_curve', yearly_percents: ['50', '50'],
            sell_through_percent: '90', price_rise_percent: '', price_rise_every_months: '6', installment_plan_id: '', agent_percent: 2,
            agent_base: 'sales', agent_pay: 'monthly',
            unit_rows: [{ key: 'a', units_for_sale: '8', price_per_sqm: '', installment_plan_id: 4 }],
            property_rows: [{ building_id: 3, sale_percent: '', price_per_sqm: '11000', installment_plan_id: null }],
            use_rows: [{ category: 'residential', sale_percent: 70, price_per_sqm: null, installment_plan_id: null }],
        };
        const p = payloadOf(form);
        expect(p.launch_progress_percent).toBe(30);
        expect(p.launch_wait_months).toBe(2);
        expect(p.sales_start_after).toBe(6);
        expect(p.yearly_percents).toEqual([50, 50]);
        expect(p.price_rise_percent).toBe(0);
        expect(p.price_rise_every_months).toBe(6);
        expect(p.installment_plan_id).toBe(null);
        expect(p.unit_rows).toEqual([{ key: 'a', units_for_sale: 8, price_per_sqm: null, installment_plan_id: 4 }]);
        expect(p.property_rows).toEqual([{ building_id: 3, sale_percent: null, price_per_sqm: 11000, installment_plan_id: null }]);
        expect(p.use_rows[0].sale_percent).toBe(70);
        expect(p.id).toBe(12);
        expect(p.name).toBe('Shops');
        expect(p.categories).toEqual(['commercial']);
        expect(p.building_ids).toEqual([3, 4]);
    });
    it('an empty name is sent as a default name, an everything-scope as null', () => {
        const p = payloadOf({ ...planForm({ name: '   ' }, inventory) });
        expect(p.name).toBe('Sales plan');
        expect(p.categories).toBe(null);
        expect(p.building_ids).toBe(null);
        expect(p.id).toBe(null);
    });
    it('a phase is sent as its id and all its plans', () => {
        const f = phaseForm({ id: 8, inventory, plans: [{ id: 1, name: 'A' }, { id: 2, name: 'B', categories: [] }] });
        const p = phasePayload(f);
        expect(p.phase_id).toBe(8);
        expect(p.plans.map((x) => x.name)).toEqual(['A', 'B']);
        expect(p.plans[1].categories).toEqual([]);
        expect(phasePayload({ phase_id: undefined, plans: [] })).toEqual({ phase_id: null, plans: [] });
    });
});

describe('the lists on the page are translated', () => {
    it('every label and hint of a mode, a spread and a use is in the Arabic dictionary', () => {
        const texts = [
            ...MODES.flatMap((m) => [m.label, m.hint]),
            ...SPREADS.flatMap((s) => [s.label, s.hint]),
            ...Object.values(USE_LABELS),
        ];
        expect(texts.filter((x) => !(x in ar))).toEqual([]);
        expect(RISE_EVERY).toEqual([3, 6, 12]);
    });
});
