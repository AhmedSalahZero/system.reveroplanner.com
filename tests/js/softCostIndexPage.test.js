// ══════════════════════════════════════════════════════════════════
//  softCostIndexPage.test.js — the list of Soft Cost & Expenses.
//  Worked example: a compound with Phase 1 (Tower, Villas) and Phase 2 (Mall). Items: Architectural design and
//  Supervision (Soft Cost), Site security (Other OPEX), Marketing campaign (Marketing), Brokers (Sales), Head office (General).
//  We click and type like a person and check what is sent and what is asked from the server.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);

import { openPage, resetRecorders, router } from './_pageHelpers.js';
import SoftCostIndex from '@/Pages/Projects/SoftCosts/Index.vue';

beforeEach(() => { resetRecorders(); });
const mounted = [];
afterEach(() => { mounted.splice(0).forEach((w) => w.unmount()); });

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
const openIndex = (p = props()) => { const w = openPage(SoftCostIndex, p, { stubs }); mounted.push(w); return w; };
const set = async (w, sel, v) => { await w.find(sel).setValue(v); };
const rowsOf = (w) => w.findAll('[data-test="plan-row"]');
const two = () => props({
    plans: [plan(), plan({ id: 12, category: 'general_expense', expense_item_id: 9, amount_type: 'pct_sales', amount: 5, applies_to: 'both', start_month: 0, duration_months: 18 })],
    result: result({ plans: [{ total: 1200000, sales_total: 1200000, rent_total: 0 }, { total: 1008000, sales_total: 720000, rent_total: 288000, base_total: 14400000, rent_base: 5760000 }] }),
});

describe('the list', () => {
    it('shows the title, the boxes and one line for each expense, without the form', () => {
        const w = openIndex();
        expect(w.find('h1').text()).toBe('Soft Cost & Expenses');
        expect(w.find('[data-test="kpi-service"]').text()).toContain('1,200,000');
        expect(w.find('[data-test="kpi-sga"]').text()).toBe('300,000');
        expect(w.find('[data-test="kpi-total"]').text()).toBe('1,500,000');
        expect(rowsOf(w)).toHaveLength(1);
        expect(rowsOf(w)[0].text()).toContain('Architectural design');
        expect(w.find('[data-test="step-item"]').exists()).toBe(false);
    });
    it('says what a % is charged on, and splits the total into sales and rent', () => {
        const w = openIndex(two());
        const row = rowsOf(w)[1].text();
        ['% of sales / rent', 'on sales and on rent', '1 to 18', 'Rent: from 1, while it lasts', 'Sales 720,000 · Rent 288,000'].forEach((x) => expect(row).toContain(x));
        expect(w.find('[data-test="list-total"]').text()).toBe('2,208,000');
    });
    it('searches by name and filters by category and by who it belongs to', async () => {
        const w = openIndex(two());
        await set(w, '[data-test="search"]', 'archi');
        expect(rowsOf(w)).toHaveLength(1);
        await set(w, '[data-test="search"]', '');
        await set(w, '[data-test="filter-category"]', 'general_expense');
        expect(w.find('[data-test="list-total"]').text()).toBe('1,008,000');
        await set(w, '[data-test="filter-belongs"]', 'sold');
        expect(w.find('[data-test="no-match"]').exists()).toBe(true);
    });
    it('add and edit lead to the form page; there is no copy', () => {
        const w = openIndex();
        const href = (sel) => w.find(sel).attributes('href');
        expect(href('[data-test="add-plan"]')).toBe('/projects.soft-costs.edit?project=5&new=1');
        expect(href('[data-test="edit-row"]')).toBe('/projects.soft-costs.edit?project=5&plan=11');
        expect(w.find('[data-test="copy-row"]').exists()).toBe(false);
    });
    it('Delete asks first, then deletes that expense only', async () => {
        const w = openIndex(two());
        await w.findAll('[data-test="delete-row"]')[1].trigger('click');
        expect(router.delete).not.toHaveBeenCalled();
        await w.find('[data-test="confirm-delete"]').trigger('click');
        expect(router.delete).toHaveBeenCalledTimes(1);
        expect(router.delete.mock.calls[0][0]).toBe('/projects.soft-costs.destroy?0=5&1=12');
    });
    it('a study with no expense shows the empty state and a button to add one', () => {
        const w = openIndex(empty());
        expect(w.find('[data-test="empty"]').exists()).toBe(true);
        expect(w.find('[data-test="add-first"]').attributes('href')).toContain('new=1');
    });
});

describe('results', () => {
    it('shows each phase with its uses, and the cost per built and saleable m²', () => {
        const rows = openIndex().findAll('[data-test="type-table"] tbody tr').map((r) => r.text());
        expect(rows[0]).toContain('Phase 1');
        expect(rows[1]).toContain('Residential');
        expect(rows[1]).toContain('10,120');
        expect(rows[1]).toContain('12,650');
        expect(rows[2]).toContain('Commercial');
        expect(rows[2]).toContain('—');
    });
    it('shows the all-phases rows only when there is more than one phase', () => {
        expect(openIndex().find('[data-test="all-row"]').exists()).toBe(false);
        const phasesTwo = result({ phases: [result().phases[0], { ...result().phases[0], id: 8, name: 'Phase 2' }] });
        const w = openIndex(props({ result: phasesTwo }));
        expect(w.find('[data-test="all-row"]').text()).toContain('All phases');
        expect(w.findAll('[data-test="all-type-row"]')).toHaveLength(1);
    });
    it('opens and closes the big chart', async () => {
        const w = openIndex();
        await w.find('[data-test="expand"]').trigger('click');
        expect(w.find('[data-test="overlay"]').exists()).toBe(true);
        await w.find('[data-test="collapse"]').trigger('click');
        expect(w.find('[data-test="overlay"]').exists()).toBe(false);
    });
});

