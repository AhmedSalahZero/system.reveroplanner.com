// ══════════════════════════════════════════════════════════════════
//  constructionUtils.test.js — the small helpers of the Construction page.
//  Worked example: a tower of 10,000 m² built (100 flats) and villas of 3,000 m² (10 villas)
//  in one phase; the study starts in 01/2026.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect } from 'vitest';
import {
    planForm, newPlan, payload, paymentTotal, weightsTotal, manualTotal, scopeNumbers, baseCost,
    planName, paymentLines, yearly, curveWeights, curvePath,
} from '@/Utils/construction';

const inventory = [
    { id: 7, name: 'Phase 1', properties: [{ id: 4, name: 'Tower', bua: 10000, units: 100 }, { id: 5, name: 'Villas', bua: 3000, units: 10 }] },
    { id: 8, name: 'Phase 2', properties: [{ id: 6, name: 'Mall', bua: 5000, units: 20 }] },
];
const defaults = { scope: 'phase', cost_mode: 'per_m2', rate: 0, contingency_percent: 5, inflation_percent: 0, start_month: 0, duration_months: 12, curve: 's_curve', down_percent: 20, balance_rows: [{ percent: 40, days: 30 }, { percent: 40, days: 60 }], retention_percent: 0, retention_release_months: 12, adjust_prices: false };
const t = (s, p = {}) => Object.entries(p).reduce((a, [k, v]) => a.replace(`:${k}`, v), s);

describe('planForm / newPlan / payload', () => {
    it('a new plan has the company payment rows and the first phase', () => {
        const p = newPlan(defaults, inventory);
        expect(p.compound_land_id).toBe(7);
        expect(p.down_percent).toBe(20);
        expect(p.balance_rows).toEqual([{ percent: 40, days: 30 }, { percent: 40, days: 60 }]);
        expect(p.construction_activity_id).toBe('');
    });
    it('a new plan of a study without phases uses the phase with no id', () => {
        expect(newPlan(defaults, [{ id: null, name: 'x', properties: [] }]).compound_land_id).toBe(null);
    });
    it('copies a saved plan without sharing its rows', () => {
        const saved = { id: 3, construction_activity_id: 2, balance_rows: [{ percent: 80, days: 30 }], manual_split: { 7: 60 } };
        const f = planForm(saved);
        f.balance_rows[0].percent = 1;
        expect(saved.balance_rows[0].percent).toBe(80);
        expect(f.id).toBe(3);
    });
    it('sends numbers as numbers and clears what the scope does not use', () => {
        const p = planForm({ ...defaults, construction_activity_id: '2', scope: 'phase', compound_land_id: 7, building_id: 4, rate: '1500', manual_split: { 7: '50' } });
        const out = payload(p);
        expect(out.construction_activity_id).toBe(2);
        expect(out.rate).toBe(1500);
        expect(out.building_id).toBe(null);
        expect(out.manual_split).toEqual({});
        expect(payload({ ...p, scope: 'project' }).compound_land_id).toBe(null);
        expect(payload({ ...p, scope: 'property', building_id: 4 }).building_id).toBe(4);
    });
    it('drops price rows without a factor, and all of them when adjustment is off', () => {
        const p = planForm({ ...defaults, adjust_prices: true, adjust_weights: [{ factor_id: 3, weight: '20' }, { factor_id: '', weight: 5 }] });
        expect(payload(p).adjust_weights).toEqual([{ factor_id: 3, weight: 20 }]);
        expect(payload({ ...p, adjust_prices: false }).adjust_weights).toEqual([]);
    });
    it('an empty or zero duration is sent as it is, so the server refuses it instead of saving one month', () => {
        expect(payload(planForm({ ...defaults, duration_months: 0 })).duration_months).toBe(0);
        expect(payload({ ...planForm(defaults), duration_months: '' }).duration_months).toBeNull();
        expect(payload({ ...planForm(defaults), duration_months: 14 }).duration_months).toBe(14);
    });
});

describe('totals', () => {
    it('payment rows total down + balance', () => {
        expect(paymentTotal(planForm(defaults))).toBe(100);
        expect(paymentTotal(planForm({ ...defaults, down_percent: 10 }))).toBe(90);
    });
    it('weights and manual split totals', () => {
        expect(weightsTotal(planForm({ adjust_weights: [{ factor_id: 1, weight: 30 }, { factor_id: 2, weight: 25 }] }))).toBe(55);
        expect(manualTotal(planForm({ manual_split: { 7: 60, 8: 40 } }))).toBe(100);
    });
});

describe('what a plan builds and costs', () => {
    it('all phases, one phase and one property', () => {
        expect(scopeNumbers({ scope: 'project' }, inventory)).toEqual({ bua: 18000, units: 130, properties: 3 });
        expect(scopeNumbers({ scope: 'phase', compound_land_id: 7 }, inventory)).toEqual({ bua: 13000, units: 110, properties: 2 });
        expect(scopeNumbers({ scope: 'property', compound_land_id: 7, building_id: 5 }, inventory)).toEqual({ bua: 3000, units: 10, properties: 1 });
    });
    it('per m², lump sum and per unit', () => {
        const base = { scope: 'phase', compound_land_id: 7, rate: 15000 };
        expect(baseCost({ ...base, cost_mode: 'per_m2' }, inventory)).toBe(195000000);
        expect(baseCost({ ...base, cost_mode: 'lump_sum' }, inventory)).toBe(15000);
        expect(baseCost({ ...base, cost_mode: 'per_unit' }, inventory)).toBe(1650000);
    });
});

describe('words', () => {
    const acts = [{ id: 2, name: 'Masonry' }];
    it('names a plan by its activity and sub-activity', () => {
        expect(planName({ construction_activity_id: 2, sub_activity: '' }, acts)).toBe('Masonry');
        expect(planName({ construction_activity_id: 2, sub_activity: 'Mas-Sub-1' }, acts)).toBe('Masonry · Mas-Sub-1');
        expect(planName({ construction_activity_id: '' }, acts, 'New plan')).toBe('New plan');
    });
    it('describes each payment row', () => {
        const lines = paymentLines(planForm({ ...defaults, retention_percent: 5 }), t).map((l) => l.text);
        expect(lines).toEqual(['Down payment 20%', '40% — 30 days after delivery', '40% — 60 days after delivery', 'Retention 5%, released 12 months after the end']);
    });
    it('leaves out a down payment of zero and no retention', () => {
        expect(paymentLines(planForm({ ...defaults, down_percent: 0, balance_rows: [{ percent: 100, days: 0 }] }), t)).toHaveLength(1);
    });
});

describe('yearly bars', () => {
    it('adds months into calendar years from the study start', () => {
        const monthly = { work: Array(14).fill(10), cash: Array(14).fill(5) };
        const rows = yearly(monthly, '2026-01');
        expect(rows).toEqual([{ year: 2026, sales: 120, collections: 60 }, { year: 2027, sales: 20, collections: 10 }]);
    });
    it('an empty plan gives no bars', () => {
        expect(yearly({}, '2026-01')).toEqual([]);
    });
});

describe('curve pictures', () => {
    it('every curve sums to 1; front peaks early and back late', () => {
        ['s_curve', 'even', 'front', 'back'].forEach((c) => expect(curveWeights(c).reduce((a, b) => a + b, 0)).toBeCloseTo(1, 6));
        const w = curveWeights('front'); const b = curveWeights('back');
        expect(w.indexOf(Math.max(...w))).toBeLessThan(12);
        expect(b.indexOf(Math.max(...b))).toBeGreaterThan(11);
        expect(curvePath('even').startsWith('M')).toBe(true);
    });
});

describe('service & common areas', () => {
    const svc = (o = {}) => planForm({ ...defaults, kind: 'service', service_name: 'Internal roads', cost_mode: 'per_m2', rate: 1500, quantity_sqm: 8000, scope: 'phase', compound_land_id: 7, ...o });

    it('is named by what the user typed', () => {
        expect(planName(svc(), [])).toBe('Internal roads');
        expect(planName(svc({ service_name: '  ' }), [], 'New plan')).toBe('New plan');
    });
    it('costs its own area times the rate, or one lump sum, whatever the phase builds', () => {
        expect(baseCost(svc(), inventory)).toBe(12000000);
        expect(baseCost(svc({ cost_mode: 'lump_sum', rate: 5000000 }), inventory)).toBe(5000000);
        expect(baseCost(svc({ quantity_sqm: null }), inventory)).toBe(0);
    });
    it('is sent with its name and area, and no activity', () => {
        const out = payload(svc({ service_name: ' Gate ', construction_activity_id: 2 }));
        expect(out).toMatchObject({ kind: 'service', service_name: 'Gate', quantity_sqm: 8000, construction_activity_id: null });
    });
    it('a lump sum sends no area', () => {
        expect(payload(svc({ cost_mode: 'lump_sum' })).quantity_sqm).toBe(null);
    });
    it('a building plan sends no service fields', () => {
        const out = payload(planForm({ ...defaults, construction_activity_id: '2', service_name: 'x', quantity_sqm: 5 }));
        expect(out).toMatchObject({ kind: 'building', service_name: '', quantity_sqm: null, construction_activity_id: 2 });
    });
    it('a new plan is building work', () => {
        expect(newPlan({ ...defaults, kind: 'service' }, inventory).kind).toBe('building');
    });
});
