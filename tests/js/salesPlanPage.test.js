// ══════════════════════════════════════════════════════════════════
//  salesPlanPage.test.js — the Sales Plan screen.
//
//  Worked example: a property "Tower" with 24 flats of 120 m² (4 of them handed
//  to the landowner, so 20 free) priced 10,000 per m² by a Price Card, and 12
//  flats of 90 m² with NO Price Card. The study starts in 01/2026.
//  We click and type like a person, then check the request that is sent and the
//  live numbers asked from the server (axios is replaced by a stand-in).
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);
vi.mock('axios', () => ({ default: { post: vi.fn(), get: vi.fn() } }));

import axios from 'axios';
import { saved, openPage, resetRecorders, flushPromises } from './_pageHelpers.js';
import SalesPlanEdit from '@/Pages/Projects/SalesPlan/Edit.vue';
import SalesBars from '@/Components/SalesBars.vue';
import { useAuthStore } from '@/stores/useAuthStore';

beforeEach(() => { resetRecorders(); axios.post.mockReset(); axios.post.mockResolvedValue({ data: null }); });
const mounted = [];
// Each page is removed after its test, so a timer of one test can never fire in the next.
afterEach(() => { vi.useRealTimers(); mounted.splice(0).forEach((w) => w.unmount()); });

const stubs = { ProjectNav: true };
const project = { id: 5, name: 'Palm', currency: 'EGP', start_month: '2026-01', duration_months: 60, setup_type: 'single_building' };
const compound = { ...project, setup_type: 'compound' };

const type = (o) => ({
    building_id: 3, building_name: 'Tower', floor_type_id: null, floor_type_name: null, project_type: 'residential', frozen: 0,
    has_card: true, addon_pct: {}, addon_sqm: {}, unique_units: 0, unique_pct: 0, ...o,
});
const inventory = () => ({
    unit_types: [
        type({ key: 'k120', unit_name: 'Flat 120', saleable_area_sqm: 120, total: 24, frozen: 4, free: 20, price_per_sqm: 10000 }),
        type({ key: 'k90', unit_name: 'Flat 90', saleable_area_sqm: 90, total: 12, free: 12, has_card: false, price_per_sqm: null }),
    ],
    properties: [{ building_id: 3, building_name: 'Tower', free_units: 32, frozen_units: 4, free_area_sqm: 3480, avg_price_per_sqm: 10000 }],
    uses: [{ category: 'residential', free_units: 32, frozen_units: 4, free_area_sqm: 3480, avg_price_per_sqm: 10000 }],
});
const defaults = () => ({
    id: null, name: 'Sales plan 1', categories: null, building_ids: null,
    pricing_mode: 'unit', launch_mode: 'date', launch_progress_percent: 30, launch_wait_months: 0, phase_start_month: 0,
    sales_start_after: 0, sales_period_months: 36, spread: 's_curve', yearly_percents: [], sell_through_percent: 100,
    price_rise_percent: 0, price_rise_every_months: 12, installment_plan_id: null, agent_percent: 0, agent_base: 'sales',
    agent_pay: 'monthly', unit_rows: [], property_rows: [], use_rows: [],
});
const summary = (o = {}) => ({
    counts: { units_sale: 32, units_rent: 0, units_frozen: 4, area_sale: 3480, area_rent: 0, value_today: 24000000, avg_price_per_sqm: 10000 },
    rows: { k120: { for_sale: 20, for_rent: 0, price_per_sqm: 10000, value: 24000000 } },
    totals: { sales_today: 24000000, sales_booked: 26000000, collected: 26000000, collected_in_study: 26000000, collected_after: 0, agent: 0 },
    yearly: [{ year: 2026, sales: 10000000, collections: 5000000 }, { year: 2027, sales: 16000000, collections: 21000000 }],
    launch_pending: false, sales_start: 0, sales_end: 35, last_cash_month: 40, plan_totals: [], ...o,
});
// What the server shows ONE sales plan: the unit types, properties and uses it covers (free = what the other plans left).
const viewOf = (inv) => ({ unit_types: inv.unit_types.map((t) => ({ ...t, free_all: t.free })), properties: inv.properties, uses: inv.uses });
const totalOf = (sm, rent = {}) => ({ ...sm, counts: { ...sm.counts, ...rent } });
// What the server answers to a preview: the plans of the phase and the total of them.
const answer = (...sms) => ({ plans: sms.map((sm) => ({ view: viewOf(inventory()), ...sm })), total: totalOf(sms[0]) });
// A phase as the page gets it. `plan` and `summary` describe its FIRST sales plan; `plans` / `summaries` give several.
const phase = (o = {}) => {
    const { plan, summary: sm, plans: many, summaries: sums, ...rest } = o;
    const inv = rest.inventory || inventory();
    const plansList = many || [{ ...defaults(), ...(plan || {}) }];
    const sumList = (sums || (many ? many.map(() => summary()) : [sm || summary()])).map((x) => ({ view: viewOf(inv), ...x }));
    return { id: null, name: 'Palm', saved: false, inventory: inv, plans: plansList, summary: { plans: sumList, total: totalOf(sumList[0]) }, ...rest };
};
const plans = [
    { id: 4, name: 'Standard 5 years', has_delivery: true, delivery_pct: 10, delivery_start_month: 36 },
    { id: 9, name: 'Cash', has_delivery: false, delivery_pct: 0, delivery_start_month: 0 },
];
const props = (o = {}) => ({ project, phases: [phase()], installmentPlans: plans, sectionStatus: {}, ...o });
const phasedProps = (o = {}) => props({
    project: compound,
    phases: [
        phase({ id: 8, name: 'Phase 1' }),
        phase({ id: 9, name: 'Phase 2', inventory: { unit_types: [type({ key: 'v', building_id: 11, building_name: 'Ruby', unit_name: 'Villa', saleable_area_sqm: 300, total: 10, free: 10, price_per_sqm: 20000 })], properties: [{ building_id: 11, building_name: 'Ruby', free_units: 10, frozen_units: 0, free_area_sqm: 3000, avg_price_per_sqm: 20000 }], uses: [{ category: 'residential', free_units: 10, frozen_units: 0, free_area_sqm: 3000, avg_price_per_sqm: 20000 }] }, summary: summary({ counts: { units_sale: 10, units_rent: 0, units_frozen: 0, area_sale: 3000, area_rent: 0, value_today: 60000000, avg_price_per_sqm: 20000 } }) }),
    ],
    ...o,
});
const open = (p = props()) => { const w = openPage(SalesPlanEdit, p, { stubs }); mounted.push(w); return w; };
const save = async (w) => { await w.find('[data-test="save"]').trigger('click'); return saved[saved.length - 1]; };
const type$ = async (w, sel, v, i = 0) => { await w.findAll(sel)[i].setValue(v); };

describe('opening the page', () => {
    it('has the five steps in order, the summary and the results', () => {
        const w = open();
        expect(w.find('[data-test="card-scope"]').exists()).toBe(true);
        expect(w.find('[data-test="card-launch"]').exists()).toBe(true);
        expect(w.find('[data-test="card-pricing"]').exists()).toBe(true);
        expect(w.find('[data-test="card-pace"]').exists()).toBe(true);
        expect(w.find('[data-test="card-cash"]').exists()).toBe(true);
        expect(w.find('[data-test="chart-card"]').exists()).toBe(true);
        expect(w.find('[data-test="facts"]').exists()).toBe(true);
        expect(w.find('h1').text()).toBe('Sales Plan');
    });
    it('shows the headline numbers of the server', () => {
        const w = open();
        expect(w.find('[data-test="kpi-today"]').text()).toBe('24,000,000');
        expect(w.find('[data-test="kpi-booked"]').text()).toBe('26,000,000');
        expect(w.find('[data-test="kpi-units"]').text()).toContain('32');
        expect(w.find('[data-test="kpi-units-sub"]').text()).toContain('4 handed to the landowner');
        expect(w.find('[data-test="kpi-avg"]').text()).toBe('10,000');
    });
    it('a study without phases names no phase', () => {
        expect(open().find('[data-test="phase-name"]').exists()).toBe(false);
    });
    it('starts with "on a date", the S-curve, 36 months, 100% sold and by unit', () => {
        const w = open();
        expect(w.find('[data-test="launch-date"]').attributes('aria-checked')).toBe('true');
        expect(w.find('[data-test="launch-construction"]').attributes('aria-checked')).toBe('false');
        expect(w.find('[data-test="construction-box"]').exists()).toBe(false);
        expect(w.find('[data-test="spread-s_curve"]').attributes('aria-checked')).toBe('true');
        expect(w.find('[data-test="period"]').element.value).toBe('36');
        expect(w.find('[data-test="sell-through"]').element.value).toBe('100');
        expect(w.find('[data-test="mode-unit"]').attributes('aria-checked')).toBe('true');
        expect(w.find('[data-test="table-unit"]').exists()).toBe(true);
    });
    it('shows the timeline with real dates', () => {
        const w = open();
        const dates = w.findAll('.sp-timeline__date').map((d) => d.text());
        expect(dates).toEqual(['01/2026', '01/2026', '12/2028', '05/2029']);
    });
});

describe('1. how sales start', () => {
    it('shows the date of every month typed (mm/yyyy), counted from the study start', async () => {
        const w = open();
        await type$(w, '[data-test="phase-start"]', 2);
        await type$(w, '[data-test="sales-after"]', 24);
        expect(w.find('[data-test="phase-start-date"]').text()).toBe('03/2026');
        expect(w.find('[data-test="sales-start-date"]').text()).toBe('03/2028');
    });
    it('"by construction progress" asks for the % and the wait, and explains the next step', async () => {
        const w = open();
        await w.find('[data-test="launch-construction"]').trigger('click');
        expect(w.find('[data-test="launch-construction"]').attributes('aria-checked')).toBe('true');
        expect(w.find('[data-test="construction-box"]').exists()).toBe(true);
        expect(w.find('[data-test="launch-percent"]').element.value).toBe('30');
        expect(w.find('[data-test="launch-wait"]').element.value).toBe('0');
        const notice = w.find('[data-test="construction-notice"]').text();
        expect(notice).toContain('reaches 30%');
        expect(notice).toContain('Create a construction plan');
        expect(w.find('[data-test="to-construction"]').attributes('href')).toBe('/projects.construction.edit/5');
        await type$(w, '[data-test="launch-percent"]', 40);
        expect(w.find('[data-test="construction-notice"]').text()).toContain('reaches 40%');
    });
    it('going back to "on a date" hides the construction box but keeps what was typed', async () => {
        const w = open();
        await w.find('[data-test="launch-construction"]').trigger('click');
        await type$(w, '[data-test="launch-percent"]', 35);
        await w.find('[data-test="launch-date"]').trigger('click');
        expect(w.find('[data-test="construction-box"]').exists()).toBe(false);
        await w.find('[data-test="launch-construction"]').trigger('click');
        expect(w.find('[data-test="launch-percent"]').element.value).toBe('35');
    });
    it('once the server found the construction month, that month is the start of sales', async () => {
        const w = open(props({ phases: [phase({ plan: { ...defaults(), launch_mode: 'construction' }, summary: summary({ launch_pending: false, sales_start: 14 }) })] }));
        expect(w.find('[data-test="sales-start-date"]').text()).toBe('03/2027');
    });
    it('when a construction plan reaches the %, the page says when and sales start then', () => {
        const w = open(props({ phases: [phase({ plan: { ...defaults(), launch_mode: 'construction', launch_wait_months: 2 }, summary: summary({ launch_pending: false, construction_month: 12, sales_start: 14 }) })] }));
        w.vm.$.setupState.summaries[0].construction_linked = true;
        return w.vm.$nextTick().then(() => {
            expect(w.find('[data-test="construction-reached"]').text()).toContain('01/2027');
            expect(w.find('[data-test="construction-reached"]').text()).toContain('03/2027');
            expect(w.find('[data-test="sales-after"]').element.disabled).toBe(true);
        });
    });
    it('when the construction plans never reach the %, it says so and offers Construction', async () => {
        const w = open(props({ phases: [phase({ plan: { ...defaults(), launch_mode: 'construction' }, summary: summary({ launch_pending: true, sales_start: 0 }) })] }));
        w.vm.$.setupState.summaries[0].construction_linked = true;
        await w.vm.$nextTick();
        expect(w.find('[data-test="construction-never"]').exists()).toBe(true);
        expect(w.find('[data-test="to-construction"]').text()).toContain('Open Construction');
        expect(w.find('[data-test="sales-after"]').element.disabled).toBe(false);
    });
    it('sends the choice, the % and the wait when saved', async () => {
        const w = open();
        await w.find('[data-test="launch-construction"]').trigger('click');
        await type$(w, '[data-test="launch-percent"]', 30);
        await type$(w, '[data-test="launch-wait"]', 2);
        const s = await save(w);
        expect(s.method).toBe('put');
        expect(s.url).toBe('/projects.sales-plan.update/5');
        expect(s.data.phases[0].plans[0].launch_mode).toBe('construction');
        expect(s.data.phases[0].plans[0].launch_progress_percent).toBe(30);
        expect(s.data.phases[0].plans[0].launch_wait_months).toBe(2);
    });
});

describe('2. what is for sale and at what price', () => {
    it('lists each unit type with its free units and the Price Card price', () => {
        const w = open();
        const rows = w.findAll('[data-test="unit-row"]');
        expect(rows).toHaveLength(2);
        expect(rows[0].text()).toContain('Flat 120');
        expect(rows[0].text()).toContain('4 handed to the landowner');
        expect(w.findAll('[data-test="unit-free"]').map((c) => c.text())).toEqual(['20', '12']);
        expect(w.findAll('[data-test="unit-sale"]')[0].attributes('placeholder')).toBe('20');
        expect(w.findAll('[data-test="unit-price"]')[0].attributes('placeholder')).toBe('10,000');
        expect(rows[0].text()).toContain('from the Price Card');
        expect(rows[1].text()).toContain('no Price Card');
        expect(w.findAll('[data-test="unit-value"]')[0].text()).toBe('24,000,000');
    });
    it('warns about what has no price and points to the Price Cards', () => {
        const w = open();
        expect(w.find('[data-test="missing-price"]').exists()).toBe(true);
        expect(w.find('[data-test="missing-price"] a').attributes('href')).toBe('/projects.price-cards.index/5');
    });
    it('no warning once the missing price is typed', async () => {
        const w = open();
        await type$(w, '[data-test="unit-price"]', 8000, 1);
        expect(w.find('[data-test="missing-price"]').exists()).toBe(false);
    });
    it('no warning for a unit type that is not for sale at all', async () => {
        const w = open();
        await type$(w, '[data-test="unit-sale"]', 0, 1);
        expect(w.find('[data-test="missing-price"]').exists()).toBe(false);
    });
    it('shows what is available to this plan and says when other plans hold the rest', () => {
        const view = viewOf(inventory());
        view.unit_types[0] = { ...view.unit_types[0], free: 12, free_all: 20 };
        const w = open(props({ phases: [phase({ summary: { ...summary(), view } })] }));
        expect(w.findAll('[data-test="unit-free"]').map((c) => c.text())).toEqual(['12', '12']);
        expect(w.findAll('[data-test="unit-shared"]')).toHaveLength(1);
        expect(w.find('[data-test="unit-shared"]').text()).toContain('of 20 free');
    });
    it('a unit type with no free units cannot be typed into', () => {
        const inv = inventory();
        inv.unit_types[0].free = 0;
        inv.unit_types[0].frozen = 24;
        const w = open(props({ phases: [phase({ inventory: inv })] }));
        expect(w.findAll('[data-test="unit-sale"]')[0].attributes('disabled')).toBeDefined();
    });
    it('a payment plan can be chosen for one unit type only', async () => {
        const w = open();
        await w.findAll('[data-test="unit-plan"]')[0].setValue(9);
        const s = await save(w);
        expect(s.data.phases[0].plans[0].unit_rows[0].installment_plan_id).toBe(9);
        expect(s.data.phases[0].plans[0].unit_rows[1].installment_plan_id).toBe(null);
    });
    it('says that frozen units are not for sale or rent', () => {
        expect(open().find('[data-test="frozen-note"]').text()).toContain('4 units were handed to the landowner');
    });
    it('explains what to do when the phase has no properties', () => {
        const empty = { unit_types: [], properties: [], uses: [] };
        const w = open(props({ phases: [phase({ inventory: empty })] }));
        expect(w.find('[data-test="no-units"]').exists()).toBe(true);
        expect(w.find('[data-test="no-units"] a').attributes('href')).toBe('/projects.properties/5');
        expect(w.find('[data-test="table-unit"]').exists()).toBe(false);
    });
});

describe('the three pricing modes', () => {
    it('by property: one row with the area and the % for sale', async () => {
        const w = open();
        await w.find('[data-test="mode-property"]').trigger('click');
        expect(w.find('[data-test="mode-property"]').attributes('aria-checked')).toBe('true');
        expect(w.find('[data-test="table-unit"]').exists()).toBe(false);
        expect(w.findAll('[data-test="property-row"]')).toHaveLength(1);
        expect(w.find('[data-test="property-area"]').text()).toBe('3,480');
        await type$(w, '[data-test="property-percent"]', 70);
        expect(w.find('[data-test="approx-note"]').exists()).toBe(true);
    });
    it('by area: one row per use, with its own price and % for sale', async () => {
        const w = open();
        await w.find('[data-test="mode-area"]').trigger('click');
        expect(w.findAll('[data-test="area-row"]')).toHaveLength(1);
        expect(w.find('[data-test="area-row"]').text()).toContain('Residential');
        await type$(w, '[data-test="area-percent"]', 70);
        await type$(w, '[data-test="area-price"]', 11000);
        const s = await save(w);
        expect(s.data.phases[0].plans[0].pricing_mode).toBe('area');
        expect(s.data.phases[0].plans[0].use_rows[0]).toEqual({ category: 'residential', sale_percent: 70, price_per_sqm: 11000, installment_plan_id: null });
    });
    it('switching mode keeps what was typed in the other modes', async () => {
        const w = open();
        await type$(w, '[data-test="unit-sale"]', 15);
        await w.find('[data-test="mode-property"]').trigger('click');
        await type$(w, '[data-test="property-percent"]', 60);
        await w.find('[data-test="mode-unit"]').trigger('click');
        expect(w.findAll('[data-test="unit-sale"]')[0].element.value).toBe('15');
        await w.find('[data-test="mode-property"]').trigger('click');
        expect(w.find('[data-test="property-percent"]').element.value).toBe('60');
        const s = await save(w);
        expect(s.data.phases[0].plans[0].unit_rows[0].units_for_sale).toBe(15);
        expect(s.data.phases[0].plans[0].property_rows[0].sale_percent).toBe(60);
    });
    it('only the unit mode lacks the "approximate" note', () => {
        expect(open().find('[data-test="approx-note"]').exists()).toBe(false);
    });
});

describe('price rise', () => {
    it('says what the typed prices become when sales start', async () => {
        const w = open();
        await type$(w, '[data-test="rise-percent"]', 10);
        await type$(w, '[data-test="sales-after"]', 24);
        expect(w.find('[data-test="rise-explain"]').text()).toContain('01/2028');
        expect(w.find('[data-test="rise-explain"]').text()).toContain('×1.21');
        expect(w.find('[data-test="kpi-booked-sub"]').text()).toContain('×1.21');
    });
    it('the rise is every 3, 6 or 12 months', async () => {
        const w = open();
        const options = w.findAll('[data-test="rise-every"] option').map((o) => o.text());
        expect(options).toEqual(['3 months', '6 months', '12 months']);
        await w.find('[data-test="rise-every"]').setValue(6);
        const s = await save(w);
        expect(s.data.phases[0].plans[0].price_rise_every_months).toBe(6);
    });
    it('no rise = ×1', () => {
        expect(open().find('[data-test="kpi-booked-sub"]').text()).toContain('×1');
    });
});

describe('3. how fast it sells', () => {
    it('shows the selling period as dates', async () => {
        const w = open();
        await type$(w, '[data-test="sales-after"]', 6);
        expect(w.find('[data-test="period-dates"]').text()).toContain('07/2026');
    });
    it('offers the five spreads and explains the chosen one', async () => {
        const w = open();
        for (const k of ['s_curve', 'even', 'front', 'back', 'yearly']) expect(w.find(`[data-test="spread-${k}"]`).exists()).toBe(true);
        expect(w.find('[data-test="spread-hint"]').text()).toContain('Slow start');
        await w.find('[data-test="spread-front"]').trigger('click');
        expect(w.find('[data-test="spread-front"]').attributes('aria-checked')).toBe('true');
        expect(w.find('[data-test="spread-s_curve"]').attributes('aria-checked')).toBe('false');
        expect(w.find('[data-test="spread-hint"]').text()).toContain('first months');
    });
    it('% per year: one box per year, split evenly to 100%, and the total is checked', async () => {
        const w = open();
        expect(w.find('[data-test="yearly-box"]').exists()).toBe(false);
        await w.find('[data-test="spread-yearly"]').trigger('click');
        const boxes = w.findAll('[data-test="yearly-input"]');
        expect(boxes).toHaveLength(3);
        expect(boxes.map((b) => b.element.value)).toEqual(['33.33', '33.33', '33.34']);
        expect(w.find('[data-test="yearly-status"]').text()).toContain('Adds up to 100%');
        await boxes[0].setValue(50);
        expect(w.find('[data-test="yearly-status"]').text()).toContain('Now 116.67%');
        expect(w.find('[data-test="save"]').attributes('disabled')).toBeDefined();
        await w.find('[data-test="yearly-even"]').trigger('click');
        expect(w.find('[data-test="yearly-status"]').text()).toContain('Adds up to 100%');
        expect(w.find('[data-test="save"]').attributes('disabled')).toBeUndefined();
    });
    it('the number of years follows the selling period and keeps what was typed', async () => {
        const w = open();
        await w.find('[data-test="spread-yearly"]').trigger('click');
        await w.findAll('[data-test="yearly-input"]')[0].setValue(60);
        await type$(w, '[data-test="period"]', 48);
        expect(w.findAll('[data-test="yearly-input"]')).toHaveLength(4);
        expect(w.findAll('[data-test="yearly-input"]')[0].element.value).toBe('60');
        await type$(w, '[data-test="period"]', 24);
        expect(w.findAll('[data-test="yearly-input"]')).toHaveLength(2);
    });
    it('sends the sell-through and the spread', async () => {
        const w = open();
        await type$(w, '[data-test="sell-through"]', 80);
        await w.find('[data-test="spread-even"]').trigger('click');
        const s = await save(w);
        expect(s.data.phases[0].plans[0].sell_through_percent).toBe(80);
        expect(s.data.phases[0].plans[0].spread).toBe('even');
    });
});

describe('4. payment plan and agent', () => {
    it('lists the company payment plans and shows the delivery payment of the chosen one', async () => {
        const w = open();
        const opts = w.findAll('[data-test="phase-plan"] option').map((o) => o.text());
        expect(opts).toEqual(['No plan — paid in full when sold', 'Standard 5 years', 'Cash']);
        expect(w.find('[data-test="plan-hint"]').exists()).toBe(false);
        await w.find('[data-test="phase-plan"]').setValue(4);
        expect(w.find('[data-test="plan-hint"]').text()).toContain('Delivery payment: 10% after 36 months');
        await w.find('[data-test="phase-plan"]').setValue(9);
        expect(w.find('[data-test="plan-hint"]').text()).toContain('no delivery payment');
    });
    it('tells the user when there are no plans yet and where to make one', () => {
        const w = open(props({ installmentPlans: [] }));
        expect(w.find('[data-test="no-plans"]').exists()).toBe(true);
        expect(w.find('[data-test="no-plans"] a').attributes('href')).toBe('/installment-plans.index');
    });
    it('warns when a plan does not collect 100%', () => {
        const w = open(props({ phases: [phase({ summary: summary({ plan_totals: [{ plan_id: 4, label: 'Standard 5 years', percent: 90, value: 1 }] }) })] }));
        expect(w.find('[data-test="plan-warning"]').text()).toContain('collects 90% of the price');
    });
    it('no warning when the plan collects 100%', () => {
        const w = open(props({ phases: [phase({ summary: summary({ plan_totals: [{ plan_id: 4, label: 'Standard 5 years', percent: 100, value: 1 }] }) })] }));
        expect(w.find('[data-test="plan-warning"]').exists()).toBe(false);
    });
    it('the agent: % , calculated on sales or cash, paid monthly or each quarter', async () => {
        const w = open();
        expect(w.find('[data-test="agent-base-sales"]').attributes('aria-checked')).toBe('true');
        expect(w.find('[data-test="agent-pay-monthly"]').attributes('aria-checked')).toBe('true');
        expect(w.find('[data-test="agent-base-cash"]').text()).toBe('Cash collected');
        expect(w.find('[data-test="agent-pay-quarterly"]').text()).toBe('At the end of each quarter');
        await type$(w, '[data-test="agent-percent"]', 2.5);
        await w.find('[data-test="agent-base-cash"]').trigger('click');
        await w.find('[data-test="agent-pay-quarterly"]').trigger('click');
        expect(w.find('[data-test="agent-base-cash"]').attributes('aria-checked')).toBe('true');
        expect(w.find('[data-test="agent-base-sales"]').attributes('aria-checked')).toBe('false');
        const s = await save(w);
        expect(s.data.phases[0].plans[0].agent_percent).toBe(2.5);
        expect(s.data.phases[0].plans[0].agent_base).toBe('cash');
        expect(s.data.phases[0].plans[0].agent_pay).toBe('quarterly');
    });
    it('the payment plan is set in the pricing step, right above the table that uses it; the agent has its own step', () => {
        const w = open();
        expect(w.find('[data-test="card-pricing"] [data-test="panel-customers"] [data-test="phase-plan"]').exists()).toBe(true);
        expect(w.find('[data-test="card-cash"] [data-test="panel-agent"] [data-test="agent-percent"]').exists()).toBe(true);
        const html = w.html();
        expect(html.indexOf('data-test="panel-customers"')).toBeLessThan(html.indexOf('data-test="table-unit"'));
    });
    it('every drop-down has the full input look so its border shows', () => {
        const w = open();
        for (const sel of w.findAll('select')) {
            expect(sel.classes()).toContain('mrp-input');
        }
    });
    it('a row shows the real plan of this sales plan instead of “same as the phase”', async () => {
        const w = open();
        expect(w.find('[data-test="unit-plan"] option').text()).toBe('Default: none (paid in full when sold)');
        await w.find('[data-test="phase-plan"]').setValue(4);
        expect(w.find('[data-test="unit-plan"] option').text()).toBe('Default: Standard 5 years');
    });
    it('shows the total commission only when there is one', () => {
        expect(open().find('[data-test="agent-total"]').exists()).toBe(false);
        const w = open(props({ phases: [phase({ plan: { ...defaults(), agent_percent: 2 }, summary: summary({ totals: { ...summary().totals, agent: 520000 } }) })] }));
        expect(w.find('[data-test="agent-total"]').text()).toContain('520,000');
        expect(w.find('[data-test="fact-agent"]').text()).toContain('520,000');
    });
});

describe('the side', () => {
    it('draws one pair of bars per year', () => {
        const w = open();
        expect(w.findAll('[data-test="sales-bars-year"]')).toHaveLength(2);
        expect(w.text()).toContain('2027');
    });
    it('tells the cash that arrives after the study ends', () => {
        const w = open(props({ phases: [phase({ summary: summary({ totals: { ...summary().totals, collected_after: 3000000 } }) })] }));
        expect(w.find('[data-test="fact-after"]').text()).toContain('3,000,000');
        expect(open().find('[data-test="fact-after"]').exists()).toBe(false);
    });
    it('the bars show an empty message when nothing sells', () => {
        const w = openPage(SalesBars, { years: [], currency: 'EGP' });
        expect(w.find('[data-test="sales-bars-empty"]').exists()).toBe(true);
        const full = openPage(SalesBars, { years: [{ year: 2026, sales: 10, collections: 5 }], currency: 'EGP' });
        expect(full.find('[data-test="sales-bars-empty"]').exists()).toBe(false);
        expect(full.find('.sb__bar--sales').attributes('style')).toContain('height: 100%');
        expect(full.find('.sb__bar--cash').attributes('style')).toContain('height: 50%');
    });
});

describe('phases', () => {
    it('shows only the phase the list asked for, with its name and no tabs', async () => {
        const w = open(phasedProps({ open: { phase: 9 } }));
        await flushPromises();
        expect(w.find('[data-test="phase-name"]').text()).toContain('Phase 2');
        expect(w.find('[data-test="phase-tabs"]').exists()).toBe(false);
        expect(w.find('[data-test="unit-row"]').text()).toContain('Villa');
        expect(w.find('[data-test="kpi-avg"]').text()).toBe('20,000');
    });
    it('saves that phase only, so other phases are not touched', async () => {
        const w = open(phasedProps({ open: { phase: 9 } }));
        await flushPromises();
        await type$(w, '[data-test="sales-after"]', 12);
        const s = await save(w);
        expect(s.data.phases.map((p) => p.phase_id)).toEqual([9]);
        expect(s.data.phases[0].plans[0].sales_start_after).toBe(12);
    });
});

describe('live numbers from the server', () => {
    it('asks the server a moment after typing, with the whole phase', async () => {
        vi.useFakeTimers();
        axios.post.mockResolvedValue({ data: answer(summary({ totals: { ...summary().totals, sales_today: 99000000 } })) });
        const w = open();
        await type$(w, '[data-test="sell-through"]', 90);
        expect(axios.post).not.toHaveBeenCalled();
        await vi.advanceTimersByTimeAsync(400);
        await flushPromises();
        expect(axios.post).toHaveBeenCalledTimes(1);
        const [url, body] = axios.post.mock.calls[0];
        expect(url).toBe('/projects.sales-plan.preview/5');
        expect(body.phase.plans[0].sell_through_percent).toBe(90);
        expect(body.phase.plans[0].unit_rows).toHaveLength(2);
        expect(w.find('[data-test="kpi-today"]').text()).toBe('99,000,000');
    });
    it('waits until the typing stops (one question, not one per key)', async () => {
        vi.useFakeTimers();
        axios.post.mockResolvedValue({ data: answer(summary()) });
        const w = open();
        await type$(w, '[data-test="sell-through"]', 91);
        await vi.advanceTimersByTimeAsync(200);
        await type$(w, '[data-test="sell-through"]', 92);
        await vi.advanceTimersByTimeAsync(200);
        await type$(w, '[data-test="sell-through"]', 93);
        await vi.advanceTimersByTimeAsync(400);
        expect(axios.post).toHaveBeenCalledTimes(1);
        expect(axios.post.mock.calls[0][1].phase.plans[0].sell_through_percent).toBe(93);
    });
    it('keeps the last good numbers when the server refuses a half-typed value', async () => {
        vi.useFakeTimers();
        axios.post.mockRejectedValue({ response: { status: 422 } });
        const w = open();
        await type$(w, '[data-test="sell-through"]', 90);
        await vi.advanceTimersByTimeAsync(400);
        await flushPromises();
        expect(w.find('[data-test="kpi-today"]').text()).toBe('24,000,000');
    });
    it('asks nothing when nothing was typed', async () => {
        vi.useFakeTimers();
        open();
        await vi.advanceTimersByTimeAsync(1000);
        expect(axios.post).not.toHaveBeenCalled();
    });
});

describe('saving', () => {
    it('sends every setting of every sales plan of the phase', async () => {
        const w = open();
        const s = await save(w);
        expect(s.data.phases).toHaveLength(1);
        expect(Object.keys(s.data.phases[0]).sort()).toEqual(['phase_id', 'plans', 'version']);
        expect(Object.keys(s.data.phases[0].plans[0]).sort()).toEqual([
            'agent_base', 'agent_pay', 'agent_percent', 'building_ids', 'categories', 'id', 'installment_plan_id', 'launch_mode', 'launch_progress_percent',
            'launch_wait_months', 'name', 'phase_start_month', 'price_rise_every_months', 'price_rise_percent', 'pricing_mode', 'property_rows',
            'sales_period_months', 'sales_start_after', 'sell_through_percent', 'spread', 'unit_rows', 'use_rows', 'yearly_percents',
        ]);
        expect(s.data.phases[0].phase_id).toBe(null);
    });
    it('sends empty boxes as null so the Price Card price is used', async () => {
        const w = open();
        const s = await save(w);
        expect(s.data.phases[0].plans[0].unit_rows[0]).toEqual({ key: 'k120', units_for_sale: null, price_per_sqm: null, installment_plan_id: null });
    });
    it('shows a message from the server next to the box that is wrong', async () => {
        const w = open();
        await w.find('[data-test="save"]').trigger('click');
        const form = w.vm.$.setupState.form;
        form.errors['phases.0.plans.0.unit_rows.0.units_for_sale'] = 'Not more than the 20 units that are free.';
        form.errors['phases.0.plans.0.sales_period_months'] = 'Too long';
        await w.vm.$nextTick();
        expect(w.text()).toContain('Not more than the 20 units that are free.');
        expect(w.text()).toContain('Too long');
    });
});

// ── Several sales plans in one phase ─────────────────────────────
const twoPlans = (o = {}) => {
    const inv = inventory();
    inv.uses.push({ category: 'commercial', free_units: 5, frozen_units: 0, free_area_sqm: 450, avg_price_per_sqm: 20000 });
    const ph = phase({
        inventory: inv,
        plans: [{ ...defaults(), id: 1, name: 'Early birds' }, { ...defaults(), id: 2, name: 'Shops later', categories: ['commercial'], sales_start_after: 12 }],
        summaries: [
            summary(),
            summary({ counts: { units_sale: 10, units_rent: 0, units_frozen: 4, area_sale: 900, area_rent: 0, value_today: 9000000, avg_price_per_sqm: 10000 }, totals: { ...summary().totals, sales_today: 9000000 }, sales_start: 12, sales_end: 47 }),
        ],
    });
    ph.summary.total = summary({ counts: { units_sale: 42, units_rent: 5, units_frozen: 4, area_sale: 4380, area_rent: 450, value_today: 33000000, avg_price_per_sqm: 10000 }, totals: { ...summary().totals, sales_today: 33000000 }, sales_start: 0, sales_end: 47 });
    return props({ phases: [ph], ...o });
};

describe('one sales plan on the form', () => {
    const opened = async (extra) => { const w = open({ ...twoPlans(), open: extra }); await flushPromises(); return w; };

    it('shows only the plan that was asked for: no cards, no Add, no Remove', async () => {
        const w = await opened({ plan: 2 });
        expect(w.find('[data-test="plan-name"]').element.value).toBe('Shops later');
        expect(w.find('[data-test="sales-after"]').element.value).toBe('12');
        expect(w.find('[data-test="kpi-today"]').text()).toBe('9,000,000');
        ['plan-chip', 'plan-add', 'plan-remove', 'phase-strip', 'plans-overview', 'results-plan'].forEach((x) => expect(w.find(`[data-test="${x}"]`).exists()).toBe(false));
    });
    it('says how many units are in no plan, kept for rent', () => {
        expect(open(twoPlans()).find('[data-test="unassigned-note"]').text()).toContain('5 units (450 m²) are in no sales plan');
        expect(open(props({ phases: [phase()] })).find('[data-test="unassigned-note"]').exists()).toBe(false);
    });
    it('saving sends the other plans of the phase along unchanged', async () => {
        const w = await opened({ plan: 2 });
        await type$(w, '[data-test="plan-name"]', 'Launch event');
        const s = await save(w);
        expect(s.data.phases[0].plans.map((p) => p.name)).toEqual(['Early birds', 'Launch event']);
        expect(s.data.phases[0].plans.map((p) => p.id)).toEqual([1, 2]);
    });
    it('an error in a plan that is not shown is still said', async () => {
        const w = await opened({ plan: 2 });
        w.vm.$.setupState.form.errors['phases.0.plans.0.yearly_percents'] = 'must be 100';
        await w.vm.$nextTick();
        expect(w.find('[data-test="other-error"]').text()).toContain('must be 100');
    });
    it('a new plan of a saved phase sells nothing yet and is saved after the others', async () => {
        const w = open({ ...props({ phases: [phase({ saved: true })] }), open: { new: 1 } });
        await flushPromises();
        expect(w.find('[data-test="plan-name"]').element.value).toBe('Sales plan 2');
        expect(w.find('[data-test="scope-category-residential"]').attributes('aria-pressed')).toBe('false');
        expect(axios.post.mock.calls[0][1].phase.plans).toHaveLength(2);
        const s = await save(w);
        expect(s.data.phases[0].plans.map((p) => p.id)).toEqual([null, null]);
        expect(s.data.phases[0].plans[1].categories).toEqual([]);
    });
    it('a new plan takes a number no plan of the study has', async () => {
        const w = open({ ...props({ phases: [phase({ saved: true, plans: [{ ...phase().plans[0], id: 1, name: 'Sales plan 1' }] })] }), open: { new: 1 }, planNames: ['Sales plan 1', 'Sales plan 2', 'Sales plan 3'] });
        await flushPromises();
        expect(w.find('[data-test="plan-name"]').element.value).toBe('Sales plan 4');
    });
});

describe('1. what does a sales plan sell', () => {
    it('shows every category and property with its units; everything is ticked at first', () => {
        const w = open();
        expect(w.find('[data-test="scope-category-residential"]').attributes('aria-pressed')).toBe('true');
        expect(w.find('[data-test="scope-category-residential"]').text()).toContain('Residential');
        expect(w.find('[data-test="scope-category-residential"]').text()).toContain('32 units');
        expect(w.find('[data-test="scope-building-3"]').text()).toContain('Tower');
        expect(w.find('[data-test="scope-summary"]').text()).toContain('2 unit types');
        expect(w.find('[data-test="scope-summary"]').text()).toContain('32 units available');
    });
    it('unticking a category sends the new scope to the server at once', async () => {
        const inv = inventory();
        inv.uses.push({ category: 'commercial', free_units: 5, frozen_units: 0, free_area_sqm: 500, avg_price_per_sqm: 20000 });
        const w = open(props({ phases: [phase({ inventory: inv })] }));
        await w.find('[data-test="scope-category-commercial"]').trigger('click');
        expect(w.find('[data-test="scope-category-commercial"]').attributes('aria-pressed')).toBe('false');
        await flushPromises();
        expect(axios.post.mock.calls[0][1].phase.plans[0].categories).toEqual(['residential']);
        await w.find('[data-test="scope-category-commercial"]').trigger('click');
        const s = await save(w);
        expect(s.data.phases[0].plans[0].categories).toBe(null);
    });
    it('unticking a property is saved as the list of the others', async () => {
        const inv = inventory();
        inv.properties.push({ building_id: 4, building_name: 'Ruby', free_units: 5, frozen_units: 0, free_area_sqm: 500, avg_price_per_sqm: 20000 });
        const w = open(props({ phases: [phase({ inventory: inv })] }));
        await w.find('[data-test="scope-building-3"]').trigger('click');
        const s = await save(w);
        expect(s.data.phases[0].plans[0].building_ids).toEqual([4]);
    });
    it('warns, and hides the tables, when nothing is selected', () => {
        const emptyView = { unit_types: [], properties: [], uses: [] };
        const w = open(props({ phases: [phase({ summary: { ...summary(), view: emptyView } })] }));
        expect(w.find('[data-test="scope-empty"]').exists()).toBe(true);
        expect(w.find('[data-test="table-unit"]').exists()).toBe(false);
        expect(w.find('[data-test="scope-summary"]').exists()).toBe(false);
    });
    it('the tables show only the unit types the plan covers', () => {
        const view = viewOf(inventory());
        view.unit_types = [view.unit_types[0]];
        const w = open(props({ phases: [phase({ summary: { ...summary(), view } })] }));
        expect(w.findAll('[data-test="unit-row"]')).toHaveLength(1);
        expect(w.find('[data-test="unit-row"]').text()).toContain('Flat 120');
    });
    it('typing in a row of a plan that shows a part still saves every row of the phase', async () => {
        const view = viewOf(inventory());
        view.unit_types = [view.unit_types[1]];
        const w = open(props({ phases: [phase({ summary: { ...summary(), view } })] }));
        await type$(w, '[data-test="unit-sale"]', 7);
        const s = await save(w);
        expect(s.data.phases[0].plans[0].unit_rows).toHaveLength(2);
        expect(s.data.phases[0].plans[0].unit_rows[1].units_for_sale).toBe(7);
        expect(s.data.phases[0].plans[0].unit_rows[0].units_for_sale).toBe(null);
    });
    it('shows a cross-plan error next to the units box it belongs to', async () => {
        const w = open();
        w.vm.$.setupState.form.errors['phases.0.plans.0.unit_rows.0.units_for_sale'] = 'Not more than the 8 units that are left for this plan.';
        await w.vm.$nextTick();
        expect(w.find('[data-test="unit-row"]').text()).toContain('left for this plan');
    });
});

describe('the price colours', () => {
    it('the Price Card price is green, with its caption', () => {
        const w = open();
        const box = w.findAll('[data-test="unit-price"]')[0];
        expect(box.classes()).toContain('sp-price--card');
        expect(box.classes()).not.toContain('sp-price--typed');
        expect(w.findAll('[data-test="unit-src"]')[0].text()).toBe('from the Price Card');
        expect(w.findAll('[data-test="unit-src"]')[0].classes()).toContain('sp-src--card');
    });
    it('typing a price turns it blue and says so, with a way back to the Price Card price', async () => {
        const w = open();
        await type$(w, '[data-test="unit-price"]', 9500);
        const box = w.findAll('[data-test="unit-price"]')[0];
        expect(box.classes()).toContain('sp-price--typed');
        expect(box.classes()).not.toContain('sp-price--card');
        expect(w.findAll('[data-test="unit-src"]')[0].text()).toContain('typed by you');
        await w.find('[data-test="unit-reset"]').trigger('click');
        expect(w.findAll('[data-test="unit-price"]')[0].classes()).toContain('sp-price--card');
        expect(w.findAll('[data-test="unit-price"]')[0].element.value).toBe('');
        const s = await save(w);
        expect(s.data.phases[0].plans[0].unit_rows[0].price_per_sqm).toBe(null);
    });
    it('no Price Card and nothing typed: amber, "no Price Card"; typed: blue without a way back', async () => {
        const w = open();
        const box = w.findAll('[data-test="unit-price"]')[1];
        expect(box.classes()).toContain('sp-price--none');
        expect(w.findAll('[data-test="unit-src"]')[1].text()).toBe('no Price Card');
        await type$(w, '[data-test="unit-price"]', 8000, 1);
        expect(w.findAll('[data-test="unit-price"]')[1].classes()).toContain('sp-price--typed');
        expect(w.findAll('[data-test="unit-src"]')[1].text()).toBe('typed by you');
        expect(w.findAll('[data-test="unit-reset"]')).toHaveLength(0);
    });
    it('explains the colours in a legend above the table', () => {
        const w = open();
        expect(w.find('[data-test="price-legend"]').text()).toContain('Green: the price from the Price Card');
        expect(w.find('[data-test="price-legend"]').text()).toContain('Blue: a price you typed');
    });
    it('the same colours in the by-property and by-area tables', async () => {
        const w = open();
        await w.find('[data-test="mode-property"]').trigger('click');
        expect(w.find('[data-test="property-price"]').classes()).toContain('sp-price--card');
        expect(w.find('[data-test="property-src"]').text()).toBe('average of its Price Cards');
        await type$(w, '[data-test="property-price"]', 12000);
        expect(w.find('[data-test="property-price"]').classes()).toContain('sp-price--typed');
        await w.find('[data-test="mode-area"]').trigger('click');
        expect(w.find('[data-test="area-price"]').classes()).toContain('sp-price--card');
        await type$(w, '[data-test="area-price"]', 13000);
        expect(w.find('[data-test="area-price"]').classes()).toContain('sp-price--typed');
    });
});

describe('each plan has its own mode and payment plan', () => {
    it('the pricing mode and payment plan of one plan do not change the other', async () => {
        const w = open(twoPlans());
        await w.find('[data-test="mode-area"]').trigger('click');
        await w.find('[data-test="phase-plan"]').setValue(4);
        const s = await save(w);
        expect(s.data.phases[0].plans.map((p) => p.pricing_mode)).toEqual(['area', 'unit']);
        expect(s.data.phases[0].plans.map((p) => p.installment_plan_id)).toEqual([4, null]);
    });
});

describe('the server and the other plans', () => {
    it('asks the server for the whole phase, not for one plan', async () => {
        vi.useFakeTimers();
        axios.post.mockResolvedValue({ data: null });
        const w = open(twoPlans());
        await type$(w, '[data-test="sell-through"]', 70);
        await vi.advanceTimersByTimeAsync(400);
        const body = axios.post.mock.calls[0][1];
        expect(body.phase.phase_id).toBe(null);
        expect(body.phase.plans).toHaveLength(2);
        expect(body.phase.plans[0].sell_through_percent).toBe(70);
        expect(body.phase.plans[1].sell_through_percent).toBe(100);
        expect(w.exists()).toBe(true);
    });
    it('the numbers the server sends back replace what is shown, for the plan on the form', async () => {
        const second = summary({ counts: { units_sale: 1, units_rent: 0, units_frozen: 0, area_sale: 100, area_rent: 0, value_today: 1111111, avg_price_per_sqm: 11111 } });
        axios.post.mockResolvedValue({ data: answer(summary(), second) });
        const w = open({ ...twoPlans(), open: { plan: 2 } });
        await flushPromises();
        vi.useFakeTimers();
        await type$(w, '[data-test="sell-through"]', 70);
        await vi.advanceTimersByTimeAsync(400);
        await flushPromises();
        expect(w.find('[data-test="kpi-avg"]').text()).toBe('11,111');
    });
});

describe('in Arabic', () => {
    it('shows Arabic text and keeps working', async () => {
        useAuthStore().locale = 'ar';
        const w = open();
        expect(w.find('h1').text()).toBe('خطة المبيعات');
        expect(w.find('[data-test="mode-unit"]').text()).toContain('حسب الوحدة');
        expect(w.find('[data-test="spread-hint"]').text()).toContain('بداية بطيئة');
        await w.find('[data-test="launch-construction"]').trigger('click');
        expect(w.find('[data-test="construction-notice"]').text()).toContain('30%');
    });
});

describe('the results at the end of the page', () => {
    it('come after the four steps and the chart can be expanded and closed', async () => {
        const w = open();
        const html = w.html();
        expect(html.indexOf('data-test="card-cash"')).toBeLessThan(html.indexOf('data-test="results"'));
        expect(w.find('[data-test="chart-modal"]').exists()).toBe(false);
        await w.find('[data-test="chart-expand"]').trigger('click');
        expect(w.find('[data-test="chart-modal"]').exists()).toBe(true);
        expect(w.find('[data-test="chart-modal"] [data-test="sales-bars"]').classes()).toContain('sb--xl');
        await w.find('[data-test="chart-close"]').trigger('click');
        expect(w.find('[data-test="chart-modal"]').exists()).toBe(false);
    });
    it('the Escape key closes the big chart', async () => {
        const w = open();
        await w.find('[data-test="chart-expand"]').trigger('click');
        window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
        await flushPromises();
        expect(w.find('[data-test="chart-modal"]').exists()).toBe(false);
    });
});
