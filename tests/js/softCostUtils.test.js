// ══════════════════════════════════════════════════════════════════
//  softCostUtils.test.js — the small helpers of the Soft Cost & Expenses page (no Vue, no server).
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect } from 'vitest';
import {
    SERVICE_CATEGORIES, SOFT_TYPES, RUNNING_TYPES, BASES, isSoft, isService, isPercent, amountTypes, paymentModes, normalise, chooseCategory,
    planForm, newPlan, payload, rowsTotal, manualTotal, paymentOk, manualTargets, planName, paymentLines, yearly,
} from '@/Utils/softCosts';

const defaults = { category: 'cost_of_service', expense_item_id: null, scope: 'phase', allocation_base: 'bua', amount_type: 'lump_sum', amount: 0, start_month: 0, duration_months: 12, payment_mode: 'cash', payment_rows: [] };
const items = [
    { id: 1, name: 'Architectural design', category: 'cost_of_service' },
    { id: 2, name: 'Marketing campaign', category: 'marketing_expenses' },
];
const phases = [
    { id: 7, name: 'Phase 1', properties: [{ id: 4, name: 'Tower' }, { id: 5, name: 'Villas' }] },
    { id: 8, name: 'Phase 2', properties: [{ id: 6, name: 'Mall' }] },
];

describe('the choices of each category', () => {
    it('soft cost has the five soft ways to enter the amount', () => {
        expect(amountTypes('cost_of_service').map((t) => t.key)).toEqual(['lump_sum', 'pct_construction', 'pct_sales', 'pct_land', 'pct_collection']);
        expect(SOFT_TYPES).toHaveLength(5);
    });
    it('every other category has monthly, % of sales, % of construction, % of collection and one time', () => {
        ['other_opex', 'marketing_expenses', 'sales_expenses', 'general_expense'].forEach((c) => {
            expect(amountTypes(c).map((t) => t.key)).toEqual(['monthly', 'pct_sales', 'pct_construction', 'pct_collection', 'one_time']);
        });
        expect(RUNNING_TYPES).toHaveLength(5);
    });
    it('soft cost and one-time amounts are paid cash or customized', () => {
        expect(paymentModes('cost_of_service', 'lump_sum').map((m) => m.key)).toEqual(['cash', 'custom']);
        expect(paymentModes('marketing_expenses', 'one_time').map((m) => m.key)).toEqual(['cash', 'custom']);
    });
    it('running expenses are paid monthly, quarterly or annually in advance, or customized', () => {
        expect(paymentModes('general_expense', 'monthly').map((m) => m.key)).toEqual(['monthly', 'quarterly_advance', 'annual_advance', 'custom']);
        expect(paymentModes('sales_expenses', 'pct_sales').map((m) => m.key)).toEqual(['monthly', 'quarterly_advance', 'annual_advance', 'custom']);
    });
    it('knows which categories join the cost of the buildings', () => {
        expect(SERVICE_CATEGORIES).toEqual(['cost_of_service', 'other_opex']);
        expect(isService('other_opex')).toBe(true);
        expect(isService('marketing_expenses')).toBe(false);
        expect(isSoft('cost_of_service')).toBe(true);
        expect(isSoft('other_opex')).toBe(false);
    });
    it('knows which ways are a percentage', () => {
        expect(isPercent('pct_sales')).toBe(true);
        expect(isPercent('lump_sum')).toBe(false);
        expect(isPercent('one_time')).toBe(false);
    });
    it('offers the six bases to share a cost', () => {
        expect(BASES.map((b) => b.key)).toEqual(['land', 'bua', 'sellable', 'units', 'sales', 'manual']);
    });
});

describe('keeping a plan valid when the user changes his mind', () => {
    it('a new plan is a soft cost on the first phase, paid cash', () => {
        const p = newPlan(defaults, phases);
        expect(p).toMatchObject({ category: 'cost_of_service', scope: 'phase', compound_land_id: 7, amount_type: 'lump_sum', payment_mode: 'cash', expense_item_id: '' });
    });
    it('switching to Marketing drops the soft cost item and picks a running amount type and payment', () => {
        const p = planForm({ ...defaults, expense_item_id: 1 });
        chooseCategory(p, 'marketing_expenses', items);
        expect(p.category).toBe('marketing_expenses');
        expect(p.expense_item_id).toBe('');
        expect(p.amount_type).toBe('monthly');
        expect(p.payment_mode).toBe('monthly');
    });
    it('keeps the item when it belongs to the new category', () => {
        const p = planForm({ ...defaults, category: 'marketing_expenses', amount_type: 'monthly', payment_mode: 'monthly', expense_item_id: 2 });
        chooseCategory(p, 'marketing_expenses', items);
        expect(p.expense_item_id).toBe(2);
    });
    it('a way that both families have (% of sales) is kept when going back to Soft Cost', () => {
        const p = planForm({ ...defaults, category: 'general_expense', amount_type: 'pct_sales', payment_mode: 'annual_advance' });
        chooseCategory(p, 'cost_of_service', items);
        expect(p.amount_type).toBe('pct_sales');
        expect(p.payment_mode).toBe('cash');
    });
    it('going back to Soft Cost makes the type and payment soft ones again', () => {
        const p = planForm({ ...defaults, category: 'general_expense', amount_type: 'monthly', payment_mode: 'annual_advance' });
        chooseCategory(p, 'cost_of_service', items);
        expect(p.amount_type).toBe('lump_sum');
        expect(p.payment_mode).toBe('cash');
    });
    it('one time can only be paid cash or customized, so a monthly payment becomes cash', () => {
        const p = planForm({ ...defaults, category: 'marketing_expenses', amount_type: 'monthly', payment_mode: 'quarterly_advance' });
        p.amount_type = 'one_time';
        normalise(p);
        expect(p.payment_mode).toBe('cash');
    });
    it('a customized payment starts with two rows that add up to 100', () => {
        const p = planForm({ ...defaults, payment_mode: 'custom' });
        normalise(p);
        expect(p.payment_rows).toEqual([{ percent: 50, days: 0 }, { percent: 50, days: 30 }]);
        expect(paymentOk(p)).toBe(true);
    });
});

describe('what is sent to the server', () => {
    it('sends numbers as numbers and empty things as null', () => {
        const p = planForm({ ...defaults, expense_item_id: '3', amount: '120000', start_month: '2', duration_months: '0' });
        const out = payload(p);
        expect(out).toMatchObject({ expense_item_id: 3, amount: 120000, start_month: 2, duration_months: 0, building_id: null });
        expect(payload({ ...p, duration_months: '' }).duration_months).toBeNull();
        expect(payload(planForm(defaults)).expense_item_id).toBeNull();
    });
    it('an all-phases plan has no phase and keeps the percentages only for "my own %"', () => {
        const p = planForm({ ...defaults, scope: 'project', compound_land_id: 7, allocation_base: 'manual', manual_split: { 7: '60', 8: 40 } });
        expect(payload(p)).toMatchObject({ compound_land_id: null, manual_split: { 7: 60, 8: 40 } });
        p.allocation_base = 'bua';
        expect(payload(p).manual_split).toEqual({});
    });
    it('a property plan keeps its property and a phase plan does not', () => {
        expect(payload(planForm({ ...defaults, scope: 'property', building_id: 4 })).building_id).toBe(4);
        expect(payload(planForm({ ...defaults, scope: 'phase', building_id: 4 })).building_id).toBeNull();
    });
    it('keeps payment rows only when the payment is customized', () => {
        const rows = [{ percent: '50', days: '0' }, { percent: 50, days: '30.4' }];
        expect(payload(planForm({ ...defaults, payment_mode: 'custom', payment_rows: rows })).payment_rows).toEqual([{ percent: 50, days: 0 }, { percent: 50, days: 30 }]);
        expect(payload(planForm({ ...defaults, payment_mode: 'cash', payment_rows: rows })).payment_rows).toEqual([]);
    });
});

describe('checks', () => {
    it('adds up the payment rows and the own percentages', () => {
        const p = planForm({ ...defaults, payment_mode: 'custom', payment_rows: [{ percent: 30, days: 0 }, { percent: 60, days: 30 }], manual_split: { 7: 70, 8: 30 } });
        expect(rowsTotal(p)).toBe(90);
        expect(paymentOk(p)).toBe(false);
        expect(manualTotal(p)).toBe(100);
        p.payment_rows[1].percent = 70;
        expect(paymentOk(p)).toBe(true);
    });
    it('a plan that is not customized has no rows to check', () => {
        expect(paymentOk(planForm({ ...defaults, payment_mode: 'cash' }))).toBe(true);
    });
    it('lists the phases of an all-phases plan and the properties of a one-phase plan to share between', () => {
        expect(manualTargets(planForm({ ...defaults, scope: 'project' }), phases)).toEqual([{ key: '7', name: 'Phase 1' }, { key: '8', name: 'Phase 2' }]);
        expect(manualTargets(planForm({ ...defaults, scope: 'phase', compound_land_id: 7 }), phases)).toEqual([{ key: '4', name: 'Tower' }, { key: '5', name: 'Villas' }]);
        expect(manualTargets(planForm({ ...defaults, scope: 'property' }), phases)).toEqual([]);
    });
});

describe('words', () => {
    it('names a plan by its item', () => {
        expect(planName({ expense_item_id: 1 }, items)).toBe('Architectural design');
        expect(planName({ expense_item_id: '' }, items, 'New plan')).toBe('New plan');
    });
    it('says each customized payment row in words', () => {
        const t = (s, v) => s.replace(':p', v.p).replace(':d', v.d);
        const p = planForm({ ...defaults, payment_mode: 'custom', payment_rows: [{ percent: 50, days: 0 }, { percent: 50, days: 30 }] });
        expect(paymentLines(p, t).map((l) => l.text)).toEqual(['50% — 0 days after it is incurred', '50% — 30 days after it is incurred']);
        expect(paymentLines(planForm(defaults), t)).toEqual([]);
    });
});

describe('the yearly bars', () => {
    it('adds the expense and the cash of both groups by calendar year', () => {
        const monthly = { service_expense: Array(14).fill(10), sga_expense: Array(14).fill(5), service_cash: Array(14).fill(4), sga_cash: Array(14).fill(1) };
        const rows = yearly(monthly, '2026-11');
        expect(rows.map((r) => r.year)).toEqual([2026, 2027]);
        expect(rows[0]).toMatchObject({ sales: 30, collections: 10 });   // Nov + Dec 2026
        expect(rows[1]).toMatchObject({ sales: 180, collections: 60 });  // 12 months of 2027
    });
    it('is empty when nothing is planned', () => {
        expect(yearly({}, '2026-01')).toEqual([]);
    });
});
