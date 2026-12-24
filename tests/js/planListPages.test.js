// ══════════════════════════════════════════════════════════════════
//  planListPages.test.js — the lists of the Sales Plan and the Rent Plan, and the schedule / collections tables.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);

import { openPage, resetRecorders, router } from './_pageHelpers.js';
import SalesIndex from '@/Pages/Projects/SalesPlan/Index.vue';
import SalesSchedule from '@/Pages/Projects/SalesPlan/Schedule.vue';
import SalesCollections from '@/Pages/Projects/SalesPlan/Collections.vue';
import RentIndex from '@/Pages/Projects/RentPlan/Index.vue';
import RentSchedule from '@/Pages/Projects/RentPlan/Schedule.vue';
import RentCollections from '@/Pages/Projects/RentPlan/Collections.vue';

const mounted = [];
beforeEach(() => resetRecorders());
afterEach(() => mounted.splice(0).forEach((w) => w.unmount()));

const project = { id: 5, name: 'Nile', currency: 'EGP', start_month: '2026-01', duration_months: 60, setup_type: 'compound' };
const open = (page, props) => { const w = openPage(page, { project, sectionStatus: {}, ...props }, { stubs: { ProjectNav: true } }); mounted.push(w); return w; };
const phases = [{ id: 7, name: 'Phase 1' }, { id: 8, name: 'Phase 2' }];
const plan = (o = {}) => ({ id: 1, name: 'Launch', phase_id: 7, phase_name: 'Phase 1', units: 120, value: 360000000, collected: 388800000, first_sale: 2, last_sale: 19, payment_plan: 'Std', ...o });
const plans = [plan(), plan({ id: 2, name: 'Villas', phase_id: 8, phase_name: 'Phase 2', units: 40, value: 200000000, collected: 216000000 })];

describe('sales plan list', () => {
    it('shows one line per plan with totals', () => {
        const w = open(SalesIndex, { phases, plans });
        expect(w.findAll('[data-test="plan-row"]')).toHaveLength(2);
        expect(w.find('[data-test="kpi-units"]').text()).toBe('160');
        expect(w.find('[data-test="kpi-value"]').text()).toBe('560,000,000');
        expect(w.find('[data-test="kpi-collected"]').text()).toBe('604,800,000');
        expect(w.findAll('[data-test="plan-row"]')[0].text()).toContain('03/2026');
    });
    it('leads to the form, the schedule and the collections', () => {
        const w = open(SalesIndex, { phases, plans });
        const href = (s) => w.find(s).attributes('href');
        expect(href('[data-test="edit-row"]')).toBe('/projects.sales-plan.edit?project=5&phase=7&plan=1');
        expect(w.find('[data-test="copy-row"]').exists()).toBe(false);
        expect(href('[data-test="row-schedule"]')).toBe('/projects.sales-plan.schedule?project=5&scope=plan-1');
        expect(href('[data-test="row-collections"]')).toBe('/projects.sales-plan.collections?project=5&scope=plan-1');
        expect(href('[data-test="add-plan"]')).toBe('/projects.sales-plan.edit?project=5&new=1&phase=7');
        expect(href('[data-test="go-schedule"]')).toContain('projects.sales-plan.schedule');
        expect(href('[data-test="go-collections"]')).toContain('projects.sales-plan.collections');
    });
    it('searches and filters by phase', async () => {
        const w = open(SalesIndex, { phases, plans });
        await w.find('[data-test="search"]').setValue('vill');
        expect(w.findAll('[data-test="plan-row"]')).toHaveLength(1);
        await w.find('[data-test="search"]').setValue('');
        await w.find('[data-test="filter-phase"]').setValue(7);
        expect(w.find('[data-test="list-total"]').text()).toBe('360,000,000');
    });
    it('asks in a box that names the plan and its phase, and deletes only after yes', async () => {
        const w = open(SalesIndex, { phases, plans });
        const buttons = w.findAll('[data-test="delete-row"]');
        expect(buttons.map((x) => x.element.disabled)).toEqual([false, false]);
        await buttons[1].trigger('click');
        const box = w.find('[data-test="confirm-box"]');
        expect(box.text()).toContain('Villas');
        expect(box.text()).toContain('Phase 2');
        expect(box.text()).toContain('only sales plan here');
        await w.find('[data-test="cancel-delete"]').trigger('click');
        expect(w.find('[data-test="confirm-box"]').exists()).toBe(false);
        expect(router.delete).not.toHaveBeenCalled();
        await buttons[0].trigger('click');
        await w.find('[data-test="confirm-delete"]').trigger('click');
        expect(router.delete.mock.calls[0][0]).toBe('/projects.sales-plan.destroy?0=5&1=1');
    });
    it('says when nothing is saved', () => {
        expect(open(SalesIndex, { phases, plans: [] }).find('[data-test="empty"]').exists()).toBe(true);
    });
});

describe('rent plan list', () => {
    const rent = (o = {}) => ({ id: 3, name: 'Rent plan 1', phase_id: 7, phase_name: 'Phase 1', units: 40, yearly_rent: 9600000, first_rent: 36, fully_leased: 47, collection: 'quarterly', increase: 7, ...o });
    const list = [rent(), rent({ id: 4, name: 'Shops', units: 10, yearly_rent: 1200000, first_rent: 48 })];
    it('shows one line per rent plan, also two of the same phase, with totals', () => {
        const w = open(RentIndex, { phases, plans: list });
        const rows = w.findAll('[data-test="plan-row"]');
        expect(rows).toHaveLength(2);
        ['Rent plan 1', 'Phase 1', '9,600,000', '01/2029', 'Quarterly in advance', '7%'].forEach((x) => expect(rows[0].text()).toContain(x));
        expect(w.find('[data-test="kpi-units"]').text()).toBe('50');
        expect(w.find('[data-test="kpi-rent"]').text()).toBe('10,800,000');
        expect(w.find('[data-test="kpi-first"]').text()).toBe('01/2029');
    });
    it('adds a plan to the phase chosen, and each line has its own edit, schedule and collections', async () => {
        const w = open(RentIndex, { phases, plans: list });
        const href = (sel) => w.find(sel).attributes('href');
        expect(href('[data-test="add-plan"]')).toBe('/projects.rent-plan.edit?project=5&new=1&phase=7');
        await w.find('[data-test="add-phase"]').setValue(8);
        expect(href('[data-test="add-plan"]')).toBe('/projects.rent-plan.edit?project=5&new=1&phase=8');
        expect(href('[data-test="edit-row"]')).toBe('/projects.rent-plan.edit?project=5&phase=7&plan=3');
        expect(href('[data-test="row-schedule"]')).toBe('/projects.rent-plan.schedule?project=5&scope=plan-3');
        expect(href('[data-test="row-collections"]')).toBe('/projects.rent-plan.collections?project=5&scope=plan-3');
    });
    it('deletes a plan only after yes', async () => {
        const w = open(RentIndex, { phases, plans: list });
        await w.findAll('[data-test="delete-row"]')[1].trigger('click');
        expect(w.find('[data-test="confirm-box"]').text()).toContain('Shops');
        expect(router.delete).not.toHaveBeenCalled();
        await w.find('[data-test="confirm-delete"]').trigger('click');
        expect(router.delete.mock.calls[0][0]).toBe('/projects.rent-plan.destroy?0=5&1=4');
    });
    it('says when nothing is saved, and still offers to add', () => {
        const w = open(RentIndex, { phases, plans: [] });
        expect(w.find('[data-test="empty"]').exists()).toBe(true);
        expect(w.find('[data-test="add-plan"]').exists()).toBe(true);
    });
});

const table = (columns, o = {}) => ({
    columns, rows: [{ period: '2026', values: Object.fromEntries(columns.map((c, i) => [c, 1000 * (i + 1)])) }],
    total: Object.fromEntries(columns.map((c, i) => [c, c.endsWith('leased') ? null : 1000 * (i + 1)])),
    scopes: [{ value: 'all', label: null }, { value: 'phase-7', label: 'Phase 1' }], scope: 'all', view: 'yearly', ...o,
});

describe.each([
    ['sales schedule', SalesSchedule, 'sales-plan', 'schedule', ['units', 'area', 'value'], 'Units sold'],
    ['sales collections', SalesCollections, 'sales-plan', 'collections', ['down', 'installments', 'delivery', 'maintenance', 'collected'], 'Down payments'],
    ['rent schedule', RentSchedule, 'rent-plan', 'schedule', ['units_leased', 'area_leased', 'earned'], 'Rent earned'],
    ['rent collections', RentCollections, 'rent-plan', 'collections', ['received', 'deposit_in', 'deposit_out', 'net'], 'Insurance paid back'],
])('the %s table', (_, page, base, report, columns, heading) => {
    it('shows the columns, the rows and the total', () => {
        const w = open(page, { table: table(columns) });
        expect(w.find('[data-test="period-table"] thead').text()).toContain(heading);
        expect(w.findAll('[data-test="period-row"]')).toHaveLength(1);
        expect(w.find('[data-test="period-total"]').text()).toContain((1000 * columns.length).toLocaleString('en-US'));
        expect(w.find('[data-test="back"]').attributes('href')).toContain(`projects.${base}.index`);
        expect(w.find('[data-test="excel"]').attributes('href')).toContain(`projects.${base}.excel?project=5&report=${report}&scope=all&view=yearly&lang=en`);
    });
    it('asks the server again when the scope or the view changes', async () => {
        const w = open(page, { table: table(columns) });
        await w.find('[data-test="view-monthly"]').trigger('click');
        await w.find('[data-test="scope"]').setValue('phase-7');
        expect(router.get.mock.calls[0].slice(0, 2)).toEqual([`/projects.${base}.${report}/5`, { scope: 'all', view: 'monthly' }]);
        expect(router.get.mock.calls[1][1]).toEqual({ scope: 'phase-7', view: 'yearly' });
    });
    it('says when there is nothing to show', () => {
        expect(open(page, { table: table(columns, { rows: [] }) }).find('[data-test="nothing"]').exists()).toBe(true);
    });
});
