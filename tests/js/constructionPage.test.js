// ══════════════════════════════════════════════════════════════════
//  constructionPage.test.js — the Construction screen.
//  Worked example: a compound with Phase 1 (Tower 10,000 m², Villas 3,000 m²) and Phase 2
//  (Mall 5,000 m²). Activities: Structure, Masonry. The study starts in 01/2026.
//  We click and type like a person and check what is sent and what is asked from the server.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);
vi.mock('axios', () => ({ default: { post: vi.fn(), get: vi.fn() } }));

import axios from 'axios';
import { saved, openPage, resetRecorders, flushPromises } from './_pageHelpers.js';
import ConstructionEdit from '@/Pages/Projects/Construction/Edit.vue';

beforeEach(() => { resetRecorders(); axios.post.mockReset(); axios.post.mockResolvedValue({ data: null }); });
const mounted = [];
afterEach(() => { vi.useRealTimers(); mounted.splice(0).forEach((w) => w.unmount()); });

const stubs = { ProjectNav: true };
const project = { id: 5, name: 'Nile', currency: 'EGP', start_month: '2026-01', duration_months: 60, setup_type: 'compound' };
const inventory = [
    { id: 7, name: 'Phase 1', land_sqm: 20000, properties: [{ id: 4, name: 'Tower', count: 1, bua: 10000, sellable: 8000, units: 100 }, { id: 5, name: 'Villas', count: 10, bua: 3000, sellable: 2500, units: 10 }] },
    { id: 8, name: 'Phase 2', land_sqm: 10000, properties: [{ id: 6, name: 'Mall', count: 1, bua: 5000, sellable: 4000, units: 20 }] },
];
const activities = [{ id: 1, name: 'Structure' }, { id: 2, name: 'Masonry' }];
const factors = [{ id: 3, name: 'Cement' }, { id: 4, name: 'Steel' }];
const defaults = { scope: 'phase', cost_mode: 'per_m2', rate: 0, contingency_percent: 5, inflation_percent: 0, start_month: 0, duration_months: 12, curve: 's_curve', down_percent: 20, balance_rows: [{ percent: 40, days: 30 }, { percent: 40, days: 60 }], retention_percent: 0, retention_release_months: 12, adjust_prices: false, adjust_weights: [] };
const plan = (o = {}) => ({ id: 11, construction_activity_id: 2, sub_activity: 'Mas-Sub-1', scope: 'phase', compound_land_id: 7, building_id: null, allocation_base: 'bua', manual_split: {}, ...defaults, rate: 15000, ...o });
const planResult = (o = {}) => ({ bua: 13000, units: 110, base: 195000000, cost_per_sqm: 16000, totals: { base: 195000000, contingency: 9750000, inflation: 0, adjustment: 0, total: 204750000, retention: 0 }, ...o });
const result = (o = {}) => ({
    plans: [planResult()], warnings: [[]],
    phases: [{ id: 7, name: 'Phase 1', bua: 13000, total: 204750000, cost_per_sqm: 15750, properties: [{ id: 4, name: 'Tower', bua: 10000, total: 157500000, cost_per_sqm: 15750 }, { id: 5, name: 'Villas', bua: 3000, total: 47250000, cost_per_sqm: 15750 }] }, { id: 8, name: 'Phase 2', bua: 5000, total: 0, cost_per_sqm: 0, properties: [] }],
    monthly: { work: Array(14).fill(10), cash: Array(14).fill(5), held: [], released: [], adjustment: [] },
    summary: { total: 204750000, cash_total: 204750000, bua: 13000, cost_per_sqm: 15750, adjustment: 0, retention: 0, months: 14 }, ...o,
});
const props = (o = {}) => ({ project, inventory, activities, factors, plans: [plan()], defaults, result: result(), sectionStatus: {}, ...o });
const empty = () => props({ plans: [], result: result({ plans: [], warnings: [], phases: [], monthly: {}, summary: {} }) });
const open = (p = props()) => { const w = openPage(ConstructionEdit, p, { stubs }); mounted.push(w); return w; };
const save = async (w) => { await w.find('[data-test="save"]').trigger('click'); return saved[saved.length - 1]; };
const set = async (w, sel, v, i = 0) => { await w.findAll(sel)[i].setValue(v); };

describe('opening the page', () => {
    it('shows the title, the numbers and the five steps', () => {
        const w = open();
        expect(w.find('h1').text()).toBe('Construction');
        expect(w.find('[data-test="kpi-total"]').text()).toContain('204,750,000');
        expect(w.find('[data-test="kpi-sqm"]').text()).toBe('15,750');
        ['scope', 'cost', 'time', 'payment', 'adjust'].forEach((s) => expect(w.find(`[data-test="step-${s}"]`).exists()).toBe(true));
        expect(w.find('[data-test="results"]').exists()).toBe(true);
    });
    it('names each plan chip with its activity and sub-activity', () => {
        const w = open();
        expect(w.find('[data-test="plan-chip"]').text()).toContain('Masonry · Mas-Sub-1');
    });
    it('a study with no plan shows the empty state and a button to add one', async () => {
        const w = open(empty());
        expect(w.find('[data-test="empty"]').exists()).toBe(true);
        expect(w.find('[data-test="plans-bar"]').exists()).toBe(false);
        await w.find('[data-test="add-first"]').trigger('click');
        expect(w.findAll('[data-test="plan-chip"]')).toHaveLength(1);
        expect(w.find('[data-test="empty"]').exists()).toBe(false);
    });
});

describe('plans', () => {
    it('adds a plan with the company payment rows, and moves to it', async () => {
        const w = open();
        await w.find('[data-test="add-plan"]').trigger('click');
        expect(w.findAll('[data-test="plan-chip"]')).toHaveLength(2);
        expect(w.findAll('[data-test="plan-chip"]')[1].text()).toContain('New plan');
        expect(w.find('[data-test="activity"]').element.value).toBe('');
        expect(w.findAll('[data-test="pay-lines"] li')).toHaveLength(3);
    });
    it('goes back to the first plan by its chip', async () => {
        const w = open();
        await w.find('[data-test="add-plan"]').trigger('click');
        await w.findAll('[data-test="plan-chip"]')[0].trigger('click');
        expect(w.find('[data-test="sub-activity"]').element.value).toBe('Mas-Sub-1');
    });
    it('removing asks first, then removes', async () => {
        const w = open();
        await w.find('[data-test="remove-plan"]').trigger('click');
        expect(w.find('[data-test="confirm-remove"]').exists()).toBe(true);
        await w.find('[data-test="confirm-remove"]').trigger('click');
        expect(w.find('[data-test="empty"]').exists()).toBe(true);
    });
});

describe('1. what is built', () => {
    it('shows what the scope builds', () => {
        expect(open().find('[data-test="scope-numbers"]').text()).toContain('13,000 m² built');
        expect(open().find('[data-test="scope-numbers"]').text()).toContain('110 units');
    });
    it('"all phases" asks how to share the cost and "my own %" shows a table', async () => {
        const w = open();
        expect(w.find('[data-test="allocation"]').exists()).toBe(false);
        await w.find('[data-test="scope-project"]').trigger('click');
        expect(w.find('[data-test="allocation"]').exists()).toBe(true);
        expect(w.find('[data-test="phase"]').exists()).toBe(false);
        expect(w.find('[data-test="manual"]').exists()).toBe(false);
        await set(w, '[data-test="base"]', 'manual');
        expect(w.find('[data-test="manual"]').exists()).toBe(true);
    });
    it('"one property" asks for the property of the phase', async () => {
        const w = open();
        await w.find('[data-test="scope-property"]').trigger('click');
        expect(w.find('[data-test="property"]').exists()).toBe(true);
        expect(w.find('[data-test="scope-numbers"]').text()).toContain('10,000 m² built');
    });
    it('a study without phases has no phase choice', () => {
        const w = open(props({ project: { ...project, setup_type: 'single_building' }, inventory: [{ id: null, name: 'Study', properties: inventory[0].properties }], plans: [plan({ compound_land_id: null })] }));
        expect(w.find('[data-test="phase"]').exists()).toBe(false);
        expect(w.find('[data-test="scope-project"]').exists()).toBe(false);
    });
});

describe('2. cost', () => {
    it('shows rate × area = base', () => {
        expect(open().find('[data-test="base-line"]').text()).toContain('15,000 × 13,000 m² built = 195,000,000');
    });
    it('changes the sentence with the way the cost is entered', async () => {
        const w = open();
        await w.find('[data-test="mode-per_unit"]').trigger('click');
        expect(w.find('[data-test="base-line"]').text()).toContain('15,000 × 110 units = 1,650,000');
        await w.find('[data-test="mode-lump_sum"]').trigger('click');
        expect(w.find('[data-test="base-line"]').text()).toContain('One lump sum of 15,000');
    });
    it('shows what contingency adds and the total of the plan', () => {
        const t = open().find('[data-test="cost-facts"]').text();
        expect(t).toContain('Contingency adds 9,750,000');
        expect(t).toContain('This plan costs 204,750,000');
    });
});

describe('3. time', () => {
    it('shows real dates for the start and the end', async () => {
        const w = open();
        await set(w, '[data-test="start"]', 2);
        await set(w, '[data-test="duration"]', 12);
        expect(w.find('[data-test="start-date"]').text()).toBe('03/2026');
        expect(w.find('[data-test="end-date"]').text()).toContain('02/2027');
    });
    it('picks a curve', async () => {
        const w = open();
        expect(w.find('[data-test="curve-s_curve"]').attributes('aria-checked')).toBe('true');
        await w.find('[data-test="curve-back"]').trigger('click');
        expect(w.find('[data-test="curve-back"]').attributes('aria-checked')).toBe('true');
    });
});

describe('4. payment terms', () => {
    it('lists the payment rows in words', () => {
        const t = open().find('[data-test="pay-lines"]').text();
        expect(t).toContain('Down payment 20%');
        expect(t).toContain('40% — 30 days after delivery');
        expect(t).toContain('40% — 60 days after delivery');
    });
    it('opens a pop-up with the fixed down payment and the balance rates with their amounts', async () => {
        const w = open();
        expect(w.find('[data-test="pay-table"]').exists()).toBe(false);
        await w.find('[data-test="edit-payment"]').trigger('click');
        expect(w.find('[data-test="down-row"]').exists()).toBe(true);
        expect(w.findAll('[data-test="balance-row"]')).toHaveLength(2);
        expect(w.find('[data-test="down-row"]').text()).toContain('40,950,000');
        expect(w.find('[data-test="pay-total"]').text()).toContain('100%');
    });
    it('adds and removes a balance rate, and warns when the total is not 100%', async () => {
        const w = open();
        await w.find('[data-test="edit-payment"]').trigger('click');
        await w.find('[data-test="add-balance"]').trigger('click');
        expect(w.findAll('[data-test="balance-row"]')).toHaveLength(3);
        expect(w.find('[data-test="pay-modal-bad"]').exists()).toBe(false);
        await set(w, '[data-test="balance-percent"]', 10, 2);
        expect(w.find('[data-test="pay-modal-bad"]').exists()).toBe(true);
        expect(w.find('[data-test="pay-total"]').text()).toContain('110%');
        await w.findAll('[data-test="balance-row"] button')[2].trigger('click');
        expect(w.findAll('[data-test="balance-row"]')).toHaveLength(2);
        expect(w.find('[data-test="pay-modal-bad"]').exists()).toBe(false);
    });
    it('closes with Done and shows the retention line', async () => {
        const w = open();
        await w.find('[data-test="edit-payment"]').trigger('click');
        await set(w, '[data-test="retention"]', 5);
        await set(w, '[data-test="release"]', 6);
        await w.find('[data-test="pay-done"]').trigger('click');
        expect(w.find('[data-test="pay-table"]').exists()).toBe(false);
        expect(w.find('[data-test="pay-lines"]').text()).toContain('Retention 5%, released 6 months after the end');
    });
    it('blocks saving while the payment is not 100%', async () => {
        const w = open();
        await w.find('[data-test="edit-payment"]').trigger('click');
        await set(w, '[data-test="down"]', 30);
        await w.find('[data-test="pay-done"]').trigger('click');
        expect(w.find('[data-test="pay-bad"]').exists()).toBe(true);
        expect(w.find('[data-test="save"]').element.disabled).toBe(true);
    });
});

describe('5. price changes', () => {
    it('is off at the start and shows the factor rows when switched on', async () => {
        const w = open();
        expect(w.find('[data-test="weights"]').exists()).toBe(false);
        await w.find('[data-test="adjust-toggle"]').trigger('click');
        expect(w.find('[data-test="weights"]').exists()).toBe(true);
        expect(w.findAll('[data-test="factor"]')).toHaveLength(1);
        expect(w.find('[data-test="factor"]').element.value).toBe('3');
    });
    it('adds a second factor with the next unused one', async () => {
        const w = open();
        await w.find('[data-test="adjust-toggle"]').trigger('click');
        await w.find('[data-test="add-factor"]').trigger('click');
        expect(w.findAll('[data-test="factor"]')[1].element.value).toBe('4');
    });
    it('points to Settings when the company has no factor', async () => {
        const w = open(props({ factors: [] }));
        await w.find('[data-test="adjust-toggle"]').trigger('click');
        expect(w.find('[data-test="no-factors"]').exists()).toBe(true);
        expect(w.find('[data-test="no-factors"] a').attributes('href')).toBe('/projects.price-factors.index/5');
    });
});

describe('warnings', () => {
    it('shows each warning of the plan in words', () => {
        const w = open(props({ result: result({ warnings: [['no_area', 'duplicate']] }) }));
        const t = w.find('[data-test="warnings"]').text();
        expect(t).toContain('There is no built area or unit in this scope to cost.');
        expect(t).toContain('Another plan has the same activity');
    });
    it('says the prices are missing when a cost is shared by sales, and the general text for another base', () => {
        const at = (allocation_base) => open(props({ plans: [plan({ allocation_base })], result: result({ warnings: [['base_fallback']] }) })).find('[data-test="warnings"]').text();
        expect(at('sales')).toContain('There are no selling prices yet');
        expect(at('land')).toContain('The chosen sharing base has no numbers yet');
    });
    it('names the phases whose units have no price', () => {
        const w = open(props({ result: result({ warnings: [['unpriced']], plans: [{ ...result().plans?.[0], unpriced: ['Phase 2', 'Mall'] }] }) }));
        expect(w.find('[data-test="warnings"]').text()).toContain('Phase 2, Mall');
    });
    it('shows nothing when there is no warning', () => {
        expect(open().find('[data-test="warnings"]').exists()).toBe(false);
    });
});

describe('results', () => {
    it('shows phases with their properties', () => {
        const rows = open().findAll('[data-test="phase-table"] tbody tr').map((r) => r.text());
        expect(rows[0]).toContain('Phase 1');
        expect(rows[1]).toContain('Tower');
        expect(rows[1]).toContain('157,500,000');
        expect(rows[2]).toContain('Villas');
        expect(rows).toHaveLength(3); // Phase 2 has no cost yet, so it is not listed
    });
    it('opens and closes the big chart', async () => {
        const w = open();
        await w.find('[data-test="expand"]').trigger('click');
        expect(w.find('[data-test="overlay"]').exists()).toBe(true);
        await w.find('[data-test="collapse"]').trigger('click');
        expect(w.find('[data-test="overlay"]').exists()).toBe(false);
    });
});

describe('live numbers', () => {
    it('asks the server a moment after typing and shows the answer', async () => {
        vi.useFakeTimers();
        axios.post.mockResolvedValue({ data: result({ summary: { total: 999000000, cash_total: 0, bua: 13000, cost_per_sqm: 1, adjustment: 0, retention: 0, months: 14 } }) });
        const w = open();
        await set(w, '[data-test="rate"]', 20000);
        expect(axios.post).not.toHaveBeenCalled();
        await vi.advanceTimersByTimeAsync(400);
        await flushPromises();
        expect(axios.post).toHaveBeenCalledTimes(1);
        const [url, body] = axios.post.mock.calls[0];
        expect(url).toContain('projects.construction.preview');
        expect(body.plans[0].rate).toBe(20000);
        expect(w.find('[data-test="kpi-total"]').text()).toContain('999,000,000');
    });
    it('keeps the last good numbers when the server refuses', async () => {
        vi.useFakeTimers();
        axios.post.mockRejectedValue(new Error('422'));
        const w = open();
        await set(w, '[data-test="rate"]', 1);
        await vi.advanceTimersByTimeAsync(400);
        await flushPromises();
        expect(w.find('[data-test="kpi-total"]').text()).toContain('204,750,000');
    });
});

describe('saving', () => {
    it('sends every plan with numbers as numbers', async () => {
        const w = open();
        await set(w, '[data-test="rate"]', 16000);
        const s = await save(w);
        expect(s.method).toBe('put');
        expect(s.url).toContain('projects.construction.update');
        expect(s.data.plans).toHaveLength(1);
        expect(s.data.plans[0]).toMatchObject({ id: 11, construction_activity_id: 2, sub_activity: 'Mas-Sub-1', rate: 16000, down_percent: 20, compound_land_id: 7 });
        expect(s.data.plans[0].balance_rows).toEqual([{ percent: 40, days: 30 }, { percent: 40, days: 60 }]);
    });
    it('cannot save a plan with no activity', async () => {
        const w = open();
        await w.find('[data-test="add-plan"]').trigger('click');
        expect(w.find('[data-test="save"]').element.disabled).toBe(true);
        expect(w.find('[data-test="save-hint"]').exists()).toBe(true);
    });
});

describe('service & common areas', () => {
    const svcPlan = (o = {}) => plan({ id: 12, kind: 'service', service_name: 'Internal roads', construction_activity_id: null, sub_activity: '', cost_mode: 'per_m2', rate: 1500, quantity_sqm: 8000, ...o });
    const svcResult = () => result({ plans: [{ ...planResult(), kind: 'service', cost_per_sqm: null, totals: { base: 12000000, contingency: 600000, inflation: 0, adjustment: 0, total: 12600000, retention: 0 } }], summary: { total: 12600000, cash_total: 12600000, bua: 13000, cost_per_sqm: 969, adjustment: 0, retention: 0, months: 14, service_total: 12600000 } });
    const openSvc = (o = {}) => open(props({ plans: [svcPlan(o)], result: svcResult() }));

    it('chooses between building work and a service area', async () => {
        const w = open();
        expect(w.find('[data-test="kind-building"]').attributes('aria-checked')).toBe('true');
        expect(w.find('[data-test="activity"]').exists()).toBe(true);
        await w.find('[data-test="kind-service"]').trigger('click');
        expect(w.find('[data-test="kind-service"]').attributes('aria-checked')).toBe('true');
        expect(w.find('[data-test="activity"]').exists()).toBe(false);
        expect(w.find('[data-test="service-name"]').exists()).toBe(true);
    });
    it('names the chip by the service name and marks it', () => {
        const w = openSvc();
        expect(w.find('[data-test="plan-chip"]').text()).toContain('Internal roads');
        expect(w.find('[data-test="service-chip"]').exists()).toBe(true);
    });
    it('offers the company list of service names to pick from or add to', async () => {
        const w = open(props({ serviceTypes: ['Roads', 'Gates', 'Fence'] }));
        await w.find('[data-test="kind-service"]').trigger('click');
        expect(w.find('[data-test="service-kind"]').exists()).toBe(false);
        const options = w.findAll('[data-test="service-type-list"] option').map((o) => o.element.value);
        expect(options).toEqual(['Roads', 'Gates', 'Fence']);
        expect(w.find('[data-test="service-name"]').attributes('list')).toBe('service-type-list');
        expect(w.find('[data-test="service-fields"]').html()).toContain('/service-types.index');
    });
    it('a name typed by hand that is not in the list is sent as it is', async () => {
        const w = open(props({ serviceTypes: ['Roads'] }));
        await w.find('[data-test="kind-service"]').trigger('click');
        await set(w, '[data-test="service-name"]', 'Swimming pool');
        expect(w.find('[data-test="service-name"]').element.value).toBe('Swimming pool');
    });
    it('shows the area and the cost per m², and the sum in words', () => {
        const w = openSvc();
        expect(w.find('[data-test="quantity"]').element.value).toBe('8000');
        expect(w.find('[data-test="base-line"]').text()).toContain('1,500 × 8,000 m² = 12,000,000');
        expect(w.find('[data-test="cost-facts"]').text()).toContain('This item costs 12,600,000');
    });
    it('a lump sum hides the area', async () => {
        const w = openSvc();
        await w.find('[data-test="mode-lump_sum"]').trigger('click');
        expect(w.find('[data-test="quantity"]').exists()).toBe(false);
        expect(w.find('[data-test="mode-per_unit"]').exists()).toBe(false);
    });
    it('has no "one property" choice, and "all phases" asks how to share', async () => {
        const w = openSvc();
        expect(w.find('[data-test="scope-property"]').exists()).toBe(false);
        await w.find('[data-test="scope-project"]').trigger('click');
        expect(w.find('[data-test="allocation"]').exists()).toBe(true);
    });
    it('switching from "one property" building work to a service area moves to one phase', async () => {
        const w = open(props({ plans: [plan({ scope: 'property', building_id: 4 })] }));
        await w.find('[data-test="kind-service"]').trigger('click');
        expect(w.find('[data-test="scope-phase"]').attributes('aria-checked')).toBe('true');
    });
    it('needs a name before it can be saved', async () => {
        const w = openSvc({ service_name: '' });
        expect(w.find('[data-test="save"]').element.disabled).toBe(true);
        await set(w, '[data-test="service-name"]', 'Gate');
        expect(w.find('[data-test="save"]').element.disabled).toBe(false);
    });
    it('sends the name, the kind and the area when saved', async () => {
        const w = openSvc();
        const s = await save(w);
        expect(s.data.plans[0]).toMatchObject({ id: 12, kind: 'service', service_name: 'Internal roads', quantity_sqm: 8000, rate: 1500, construction_activity_id: null });
    });
    it('says how much of the total is service areas', () => {
        expect(openSvc().find('[data-test="service-line"]').text()).toContain('12,600,000');
        expect(open().find('[data-test="service-line"]').exists()).toBe(false);
    });
    it('asks for the area when it is missing', () => {
        const w = open(props({ plans: [svcPlan({ quantity_sqm: null })], result: result({ warnings: [['no_quantity']] }) }));
        expect(w.find('[data-test="warnings"]').text()).toContain('Type the area in m²');
    });
});
