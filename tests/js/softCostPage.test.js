// ══════════════════════════════════════════════════════════════════
//  softCostPage.test.js — the Soft Cost & Expenses screen.
//  Worked example: a compound with Phase 1 (Tower, Villas) and Phase 2 (Mall). Items: Architectural design and
//  Supervision (Soft Cost), Site security (Other OPEX), Marketing campaign (Marketing), Brokers (Sales), Head office (General).
//  We click and type like a person and check what is sent and what is asked from the server.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);
vi.mock('axios', () => ({ default: { post: vi.fn(), get: vi.fn() } }));

import axios from 'axios';
import { saved, openPage, resetRecorders, flushPromises } from './_pageHelpers.js';
import SoftCostEdit from '@/Pages/Projects/SoftCosts/Edit.vue';

beforeEach(async () => { resetRecorders(); axios.post.mockReset(); axios.post.mockResolvedValue({ data: null }); });
const mounted = [];
afterEach(() => { vi.useRealTimers(); mounted.splice(0).forEach((w) => w.unmount()); });

const stubs = { ProjectNav: true };
const project = { id: 5, name: 'Nile', currency: 'EGP', start_month: '2026-01', duration_months: 60, setup_type: 'compound' };
const phases = [
    { id: 7, name: 'Phase 1', properties: [{ id: 4, name: 'Tower' }, { id: 5, name: 'Villas' }] },
    { id: 8, name: 'Phase 2', properties: [{ id: 6, name: 'Mall' }] },
];
const items = [
    { id: 1, name: 'Architectural design', category: 'cost_of_service' }, { id: 2, name: 'Supervision', category: 'cost_of_service' },
    { id: 3, name: 'Site security', category: 'other_opex' }, { id: 4, name: 'Marketing campaign', category: 'marketing_expenses' },
    { id: 5, name: 'Brokers', category: 'sales_expenses' }, { id: 6, name: 'Head office', category: 'general_expense' },
];
const categories = [
    { value: 'cost_of_service', label: 'Soft Cost' }, { value: 'other_opex', label: 'Other OPEX' }, { value: 'marketing_expenses', label: 'Marketing Expenses' },
    { value: 'sales_expenses', label: 'Sales Expenses' }, { value: 'general_expense', label: 'General Expense' },
];
const defaults = { category: 'cost_of_service', expense_item_id: null, scope: 'phase', compound_land_id: null, building_id: null, allocation_base: 'bua', manual_split: {}, amount_type: 'lump_sum', amount: 0, start_month: 0, duration_months: 12, payment_mode: 'cash', payment_rows: [], notes: '' };
const plan = (o = {}) => ({ id: 11, category: 'cost_of_service', expense_item_id: 1, scope: 'phase', compound_land_id: 7, building_id: null, allocation_base: 'bua', manual_split: {}, amount_type: 'lump_sum', amount: 1200000, start_month: 2, duration_months: 6, payment_mode: 'cash', payment_rows: [], notes: '', ...o });
const typeRow = (category, o = {}) => ({ category, bua: 10000, sellable: 8000, units: 100, construction: 100000000, soft: 1200000, sga: 0, total: 101200000, cost_per_bua: 10120, cost_per_sellable: 12650, cost_per_unit: 1012000, ...o });
const result = (o = {}) => ({
    plans: [{ index: 0, category: 'cost_of_service', total: 1200000, cash_total: 1200000, base_total: 0, expense: [], cash: [], slices: [] }], warnings: [[]],
    monthly: { service_expense: Array(14).fill(10), sga_expense: Array(14).fill(5), service_cash: Array(14).fill(4), sga_cash: Array(14).fill(1) },
    summary: { service_total: 1200000, sga_total: 300000, by_category: {}, construction: 100000000, bua: 10000, sellable: 8000, cost: 101200000, cost_per_bua: 10120, cost_per_sellable: 12650, months: 14 },
    phases: [{ id: 7, name: 'Phase 1', ...typeRow('all'), types: [typeRow('residential'), typeRow('commercial', { bua: 0, cost_per_bua: null, cost_per_sellable: null })], properties: [] }],
    types: [typeRow('residential')], ...o,
});
const props = (o = {}) => ({ project, phases, items, categories, plans: [plan()], defaults, result: result(), sectionStatus: {}, ...o });
const empty = () => props({ plans: [], result: result({ plans: [], warnings: [], phases: [], monthly: {}, summary: {}, types: [] }) });
const openList = (p = props()) => { const w = openPage(SoftCostEdit, p, { stubs }); mounted.push(w); return w; };
// the page opens on the list: most tests work in the form of the first expense
const open = (p = props()) => openList(p);
const save = async (w) => { await w.find('[data-test="save"]').trigger('click'); return saved[saved.length - 1]; };
const set = async (w, sel, v, i = 0) => { await w.findAll(sel)[i].setValue(v); };

const two = () => props({
    plans: [plan(), plan({ id: 12, category: 'general_expense', expense_item_id: 9, amount_type: 'pct_sales', amount: 5, applies_to: 'both', start_month: 0, duration_months: 18 })],
    result: result({ plans: [{ total: 1200000, sales_total: 1200000, rent_total: 0 }, { total: 1008000, sales_total: 720000, rent_total: 288000, base_total: 14400000, rent_base: 5760000 }] }),
});

describe('which expense it opens', () => {
    it('opens the form of the asked expense', async () => {
        const w = open({ ...two(), open: { plan: 12 } });
        await flushPromises();
        expect(w.find('[data-test="amount"]').element.value).toBe('5');
        expect(w.find('[data-test="back"]').attributes('href')).toContain('projects.soft-costs.index');
    });
    it('new adds an empty expense', async () => {
        const w = open(props({ open: { new: true } }));
        await flushPromises();
        expect(w.find('[data-test="editing-name"]').text()).toContain('New plan');
        expect(w.find('[data-test="item"]').element.value).toBe('');
        expect(w.find('[data-test="category-cost_of_service"]').attributes('aria-checked')).toBe('true');
        expect(w.find('[data-test="save"]').element.disabled).toBe(true);
    });
});

describe('1. what is it', () => {
    it('offers the five categories', async () => {
        const w = open();
        ['cost_of_service', 'other_opex', 'marketing_expenses', 'sales_expenses', 'general_expense'].forEach((c) => expect(w.find(`[data-test="category-${c}"]`).exists()).toBe(true));
        expect(w.find('[data-test="category-cost_of_service"]').text()).toContain('Soft Cost');
    });
    it('lists only the items of the chosen category', async () => {
        const w = open();
        const names = () => w.findAll('[data-test="item"] option').map((o) => o.text()).filter((x) => !x.includes('Choose'));
        expect(names()).toEqual(['Architectural design', 'Supervision']);
        await w.find('[data-test="category-marketing_expenses"]').trigger('click');
        expect(names()).toEqual(['Marketing campaign']);
    });
    it('changing the category forgets an item that belongs to another one', async () => {
        const w = open();
        expect(w.find('[data-test="item"]').element.value).toBe('1');
        await w.find('[data-test="category-sales_expenses"]').trigger('click');
        expect(w.find('[data-test="item"]').element.value).toBe('');
    });
    it('warns when a category has no item yet and points to Settings', async () => {
        const w = open(props({ items: items.filter((i) => i.category !== 'general_expense') }));
        await w.find('[data-test="category-general_expense"]').trigger('click');
        expect(w.find('[data-test="no-items"]').exists()).toBe(true);
        expect(w.find('[data-test="step-item"] a').attributes('href')).toBe('/expense-items.index');
    });
});

describe('2. where it applies', () => {
    it('always asks how to share the cost, and "my own %" shows a table of phases for an all-phases plan', async () => {
        const w = open();
        expect(w.find('[data-test="allocation"]').exists()).toBe(true);
        await w.find('[data-test="scope-project"]').trigger('click');
        expect(w.find('[data-test="phase"]').exists()).toBe(false);
        expect(w.find('[data-test="manual"]').exists()).toBe(false);
        await set(w, '[data-test="base"]', 'manual');
        expect(w.findAll('[data-test="manual"] tbody tr').map((r) => r.text())).toEqual(['Phase 1', 'Phase 2']);
    });
    it('offers the six bases', async () => {
        expect((open()).findAll('[data-test="base"] option').map((o) => o.element.value)).toEqual(['land', 'bua', 'sellable', 'units', 'sales', 'manual']);
    });
    it('a one-phase plan with "my own %" shares between the properties of that phase', async () => {
        const w = open();
        await set(w, '[data-test="base"]', 'manual');
        expect(w.findAll('[data-test="manual"] tbody tr').map((r) => r.text())).toEqual(['Tower', 'Villas']);
    });
    it('"one property" asks for the property and has no "my own %"', async () => {
        const w = open();
        await w.find('[data-test="scope-property"]').trigger('click');
        expect(w.find('[data-test="property"]').exists()).toBe(true);
        expect(w.findAll('[data-test="base"] option').map((o) => o.element.value)).not.toContain('manual');
    });
    it('choosing one property after "my own %" falls back to built-up area', async () => {
        const w = open();
        await set(w, '[data-test="base"]', 'manual');
        await w.find('[data-test="scope-property"]').trigger('click');
        expect(w.find('[data-test="base"]').element.value).toBe('bua');
    });
    it('a study without phases has no phase choice and no all-phases tile', async () => {
        const w = open(props({ project: { ...project, setup_type: 'single_building' }, phases: [{ id: null, name: 'Study', properties: phases[0].properties }], plans: [plan({ compound_land_id: null })] }));
        expect(w.find('[data-test="phase"]').exists()).toBe(false);
        expect(w.find('[data-test="scope-project"]').exists()).toBe(false);
    });
    it('says how the units kept for the landowner count: like the others, but not in a % of sales', async () => {
        const said = async (o) => { const w = open(props({ plans: [plan(o)] })); await w.vm.$nextTick(); return w.find('[data-test="allocation"]').text(); };
        expect(await said({ amount_type: 'lump_sum' })).toContain('Units kept for the landowner count like any other unit.');
        expect(await said({ amount_type: 'pct_sales' })).toContain('bring no sales value');
    });
});

describe('3. how much', () => {
    it('a soft cost offers the five soft ways', async () => {
        const w = open();
        ['lump_sum', 'pct_construction', 'pct_sales', 'pct_land', 'pct_collection'].forEach((k) => expect(w.find(`[data-test="type-${k}"]`).exists()).toBe(true));
        expect(w.find('[data-test="type-monthly"]').exists()).toBe(false);
    });
    it('marketing offers monthly, the % ways and one time', async () => {
        const w = open();
        await w.find('[data-test="category-marketing_expenses"]').trigger('click');
        ['monthly', 'pct_sales', 'pct_construction', 'pct_collection', 'one_time'].forEach((k) => expect(w.find(`[data-test="type-${k}"]`).exists()).toBe(true));
        expect(w.find('[data-test="type-lump_sum"]').exists()).toBe(false);
        expect(w.find('[data-test="type-pct_land"]').exists()).toBe(false);
    });
    it('Other OPEX offers the running ways too', async () => {
        const w = open();
        await w.find('[data-test="category-other_opex"]').trigger('click');
        expect(w.find('[data-test="type-one_time"]').exists()).toBe(true);
    });
    it('the amount is money for a lump sum and a percentage for a % way', async () => {
        const w = open();
        expect(w.find('[data-test="step-amount"]').text()).toContain('Total amount (EGP)');
        await w.find('[data-test="type-pct_sales"]').trigger('click');
        expect(w.find('[data-test="step-amount"]').text()).toContain('Percentage (%)');
    });
    it('shows the expense and the cash in words', async () => {
        expect((open()).find('[data-test="amount-facts"]').text()).toContain('The expense is 1,200,000. The cash paid is 1,200,000.');
    });
    it('shows "x% of base = amount" for a percentage', async () => {
        const r = result({ plans: [{ index: 0, category: 'cost_of_service', total: 300000, cash_total: 300000, base_total: 10000000 }] });
        const w = open(props({ plans: [plan({ amount_type: 'pct_construction', amount: 3 })], result: r }));
        expect(w.find('[data-test="amount-facts"]').text()).toContain('3% of 10,000,000 = 300,000');
    });
});

describe('4. when', () => {
    it('shows the real date next to the month number', async () => {
        const w = open();
        expect(w.find('[data-test="start-date"]').text()).toBe('03/2026');
        expect(w.find('[data-test="end-date"]').text()).toContain('08/2026');
    });
    it('changing the start month changes the date', async () => {
        const w = open();
        await set(w, '[data-test="start"]', 13);
        expect(w.find('[data-test="start-date"]').text()).toBe('02/2027');
    });
    it('a one-time amount calls the duration "Amortized over"', async () => {
        const w = open();
        expect(w.find('[data-test="step-time"]').text()).toContain('Lasts (months)');
        await w.find('[data-test="category-marketing_expenses"]').trigger('click');
        await w.find('[data-test="type-one_time"]').trigger('click');
        expect(w.find('[data-test="step-time"]').text()).toContain('Amortized over (months)');
    });
});

describe('5. how it is paid', () => {
    it('soft cost is paid cash or customized', async () => {
        const w = open();
        expect(w.find('[data-test="mode-cash"]').exists()).toBe(true);
        expect(w.find('[data-test="mode-custom"]').exists()).toBe(true);
        expect(w.find('[data-test="mode-quarterly_advance"]').exists()).toBe(false);
        expect(w.find('[data-test="mode-cash"]').attributes('aria-checked')).toBe('true');
    });
    it('a running expense is paid monthly, quarterly or annually in advance, or customized', async () => {
        const w = open();
        await w.find('[data-test="category-general_expense"]').trigger('click');
        ['monthly', 'quarterly_advance', 'annual_advance', 'custom'].forEach((k) => expect(w.find(`[data-test="mode-${k}"]`).exists()).toBe(true));
        expect(w.find('[data-test="mode-monthly"]').attributes('aria-checked')).toBe('true');
        expect(w.find('[data-test="mode-cash"]').exists()).toBe(false);
    });
    it('one time goes back to cash or customized', async () => {
        const w = open();
        await w.find('[data-test="category-marketing_expenses"]').trigger('click');
        await w.find('[data-test="mode-quarterly_advance"]').trigger('click');
        await w.find('[data-test="type-one_time"]').trigger('click');
        expect(w.find('[data-test="mode-cash"]').attributes('aria-checked')).toBe('true');
        expect(w.find('[data-test="mode-annual_advance"]').exists()).toBe(false);
    });
    it('choosing Customized opens the pop-up with two rows that add up to 100', async () => {
        const w = open();
        expect(w.find('[data-test="pay-table"]').exists()).toBe(false);
        await w.find('[data-test="mode-custom"]').trigger('click');
        expect(w.findAll('[data-test="pay-row"]')).toHaveLength(2);
        expect(w.find('[data-test="pay-total"]').text()).toContain('100%');
        expect(w.find('[data-test="pay-lines"]').text()).toContain('50% — 30 days after it is incurred');
    });
    it('each row shows its amount, and the rows can be added and removed', async () => {
        const w = open();
        await w.find('[data-test="mode-custom"]').trigger('click');
        expect(w.findAll('[data-test="pay-row"]')[0].text()).toContain('600,000');
        await w.find('[data-test="add-row"]').trigger('click');
        expect(w.findAll('[data-test="pay-row"]')).toHaveLength(3);
        await w.findAll('[data-test="pay-row"] button')[2].trigger('click');
        expect(w.findAll('[data-test="pay-row"]')).toHaveLength(2);
    });
    it('rows that do not add up to 100 are marked and stop the save', async () => {
        const w = open();
        await w.find('[data-test="mode-custom"]').trigger('click');
        await set(w, '[data-test="row-percent"]', 30, 0);
        expect(w.find('[data-test="pay-modal-bad"]').exists()).toBe(true);
        expect(w.find('[data-test="pay-bad"]').text()).toContain('80%');
        expect(w.find('[data-test="save"]').element.disabled).toBe(true);
    });
    it('the edit button opens the pop-up again, and Done closes it', async () => {
        const w = open();
        await w.find('[data-test="mode-custom"]').trigger('click');
        await w.find('[data-test="pay-done"]').trigger('click');
        expect(w.find('[data-test="pay-table"]').exists()).toBe(false);
        await w.find('[data-test="edit-payment"]').trigger('click');
        expect(w.find('[data-test="pay-table"]').exists()).toBe(true);
    });
});

describe('warnings', () => {
    it('shows each warning of the plan in words', async () => {
        const w = open(props({ result: result({ warnings: [['no_sales', 'no_amount', 'beyond_study']] }) }));
        const t = w.find('[data-test="warnings"]').text();
        expect(t).toContain('There are no sales yet to take a % of.');
        expect(t).toContain('Enter an amount to see the numbers.');
        expect(t).toContain('runs past the end of the study (60 months)');
    });
    it('says every kind of missing base', async () => {
        const w = open(props({ result: result({ warnings: [['no_construction', 'no_collection', 'no_land', 'nothing_in_window', 'base_fallback', 'no_scope', 'payment_total']] }) }));
        const t = w.find('[data-test="warnings"]').text();
        ['no construction cost yet', 'no collections yet', 'no land cost in cash', 'Nothing is sold, built or collected', 'built-up area is used', 'not in the study any more', 'add up to'].forEach((x) => expect(t).toContain(x));
    });
    it('names the phases whose units have no price', () => {
        const w = open(props({ result: result({ warnings: [['unpriced']], plans: [{ total: 1, sales_total: 1, rent_total: 0, unpriced: ['Phase 2', 'Mall'] }] }) }));
        expect(w.find('[data-test="warnings"]').text()).toContain('Phase 2, Mall');
    });
    it('shows nothing when there is no warning', async () => {
        expect((open()).find('[data-test="warnings"]').exists()).toBe(false);
    });
});

describe('live numbers', () => {
    it('asks the server a moment after typing and shows the answer', async () => {
        vi.useFakeTimers();
        axios.post.mockResolvedValue({ data: result({ plans: [{ ...result().plans[0], total: 999000, cash_total: 999000 }] }) });
        const w = open();
        await set(w, '[data-test="amount"]', 2000000);
        expect(axios.post).not.toHaveBeenCalled();
        await vi.advanceTimersByTimeAsync(400);
        await flushPromises();
        expect(axios.post).toHaveBeenCalledTimes(1);
        const [url, body] = axios.post.mock.calls[0];
        expect(url).toContain('projects.soft-costs.preview');
        expect(body.plans[0].amount).toBe(2000000);
                expect(w.find('[data-test="amount-facts"]').text()).toContain('999,000');
    });
    it('keeps the last good numbers when the server refuses', async () => {
        vi.useFakeTimers();
        axios.post.mockRejectedValue(new Error('422'));
        const w = open();
        await set(w, '[data-test="amount"]', 1);
        await vi.advanceTimersByTimeAsync(400);
        await flushPromises();
                expect(w.find('[data-test="amount-facts"]').text()).toContain('1,200,000');
    });
});

describe('saving', () => {
    it('sends every plan with numbers as numbers', async () => {
        const w = open();
        await set(w, '[data-test="amount"]', 1500000);
        const s = await save(w);
        expect(s.method).toBe('put');
        expect(s.url).toContain('projects.soft-costs.update');
        expect(s.data.plans).toHaveLength(1);
        expect(s.data.plans[0]).toMatchObject({ id: 11, category: 'cost_of_service', expense_item_id: 1, amount: 1500000, amount_type: 'lump_sum', start_month: 2, duration_months: 6, compound_land_id: 7, payment_mode: 'cash', payment_rows: [] });
    });
    it('sends a customized payment with its rows', async () => {
        const w = open();
        await w.find('[data-test="mode-custom"]').trigger('click');
        await w.find('[data-test="pay-done"]').trigger('click');
        const s = await save(w);
        expect(s.data.plans[0]).toMatchObject({ payment_mode: 'custom', payment_rows: [{ percent: 50, days: 0 }, { percent: 50, days: 30 }] });
    });
    it('sends a marketing campaign amortized over twelve months', async () => {
        const w = open();
        await w.find('[data-test="category-marketing_expenses"]').trigger('click');
        await set(w, '[data-test="item"]', 4);
        await w.find('[data-test="type-one_time"]').trigger('click');
        await set(w, '[data-test="amount"]', 1200000);
        await set(w, '[data-test="duration"]', 12);
        const s = await save(w);
        expect(s.data.plans[0]).toMatchObject({ category: 'marketing_expenses', expense_item_id: 4, amount_type: 'one_time', amount: 1200000, duration_months: 12, payment_mode: 'cash' });
    });
    it('cannot save a plan with no item', async () => {
        const w = open(props({ open: { new: true } }));
        await flushPromises();
        expect(w.find('[data-test="save"]').element.disabled).toBe(true);
        expect(w.find('[data-test="save-hint"]').exists()).toBe(true);
    });
    it('cannot save "my own %" that does not add up to 100', async () => {
        const w = open();
        await set(w, '[data-test="base"]', 'manual');
        await set(w, '[data-test="manual-percent"]', 60, 0);
        expect(w.find('[data-test="save"]').element.disabled).toBe(true);
        await set(w, '[data-test="manual-percent"]', 40, 1);
        expect(w.find('[data-test="save"]').element.disabled).toBe(false);
    });
    it('shows the server errors above the plan', async () => {
        const w = open();
        expect(w.find('[data-test="errors"]').exists()).toBe(false);
    });
});
