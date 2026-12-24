// ══════════════════════════════════════════════════════════════════
//  rentPlanPage.test.js — the Rent Plan screen.
//
//  Worked example: a property "Tower" where 20 flats of 120 m² and 12 flats of 90 m² are left
//  for rent (the Sales Plan sold 4 and the landowner got 4 of the Flat 120). The study starts in
//  01/2026. We click and type like a person, then check the request that is sent and the live
//  numbers asked from the server (axios is replaced by a stand-in).
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);
vi.mock('axios', () => ({ default: { post: vi.fn(), get: vi.fn() } }));

import axios from 'axios';
import { saved, openPage, resetRecorders, flushPromises } from './_pageHelpers.js';
import RentPlanEdit from '@/Pages/Projects/RentPlan/Edit.vue';

beforeEach(() => { resetRecorders(); axios.post.mockReset(); axios.post.mockResolvedValue({ data: null }); });
const mounted = [];
afterEach(() => { vi.useRealTimers(); mounted.splice(0).forEach((w) => w.unmount()); });

const stubs = { ProjectNav: true };
const project = { id: 5, name: 'Palm', currency: 'EGP', start_month: '2026-01', duration_months: 60, setup_type: 'single_building' };
const compound = { ...project, setup_type: 'compound' };

const type = (o) => ({
    building_id: 3, building_name: 'Tower', floor_type_name: null, project_type: 'residential', total: 24, frozen: 0, sold: 0, ...o,
});
const inventory = (o = {}) => ({
    sales_saved: true,
    unit_types: [
        type({ key: 'k120', unit_name: 'Flat 120', saleable_area_sqm: 120, frozen: 4, sold: 0, for_rent: 20 }),
        type({ key: 'k90', unit_name: 'Flat 90', saleable_area_sqm: 90, total: 12, for_rent: 12 }),
    ],
    ...o,
});
const defaults = () => ({
    rent_start_after: 3, leasing_period_months: 12, spread: 's_curve', collection: 'monthly', lease_years: 1,
    insurance_months: 2, rent_increase_percent: 0, unit_rows: [],
});
const summary = (o = {}) => ({
    counts: { units_available: 32, units_rent: 32, units_without_rent: 0, units_sold: 0, units_frozen: 4, area_rent: 3480 },
    rows: { k120: { units: 20, rent_per_unit: 10000, monthly: 200000 }, k90: { units: 12, rent_per_unit: 9000, monthly: 108000 } },
    totals: { units: 32, monthly_today: 308000, yearly_today: 3696000, rent_due: 18480000, rent_cash: 18480000, deposit_in: 3080000, deposit_out: 2464000, deposit_held: 616000, last_month_rent: 308000 },
    yearly: [{ year: 2026, sales: 3080000, collections: 3080000, deposit_in: 616000, deposit_out: 0 }, { year: 2027, sales: 3696000, collections: 3696000, deposit_in: 616000, deposit_out: 616000 }],
    first_rent_month: 12, fully_leased_month: 23, rent_start: 12, starts_after_study: false, start_pending: false, construction_end: 9, construction_linked: true,
    ...o,
});
const phase = (o = {}) => {
    const { plan, ...rest } = o;
    return { id: null, name: 'Palm', saved: false, inventory: inventory(), plan: { ...defaults(), ...(plan || {}) }, summary: summary(), ...rest };
};
const props = (o = {}) => ({ project, phases: [phase()], sectionStatus: {}, ...o });
const open = (p = props()) => { const w = openPage(RentPlanEdit, p, { stubs }); mounted.push(w); return w; };
const save = async (w) => { await w.find('[data-test="save"]').trigger('click'); return saved[saved.length - 1]; };
const typeIn = async (w, sel, v, i = 0) => { await w.findAll(sel)[i].setValue(v); };

describe('opening the page', () => {
    it('has the three steps in order, the summary and the results', () => {
        const w = open();
        expect(w.find('h1').text()).toBe('Rent Plan');
        expect(w.find('[data-test="card-units"]').exists()).toBe(true);
        expect(w.find('[data-test="card-start"]').exists()).toBe(true);
        expect(w.find('[data-test="card-lease"]').exists()).toBe(true);
        expect(w.find('[data-test="chart-card"]').exists()).toBe(true);
        expect(w.find('[data-test="facts"]').exists()).toBe(true);
        expect(w.find('[data-test="years-table"]').exists()).toBe(true);
    });

    it('shows the headline numbers of the server', () => {
        const w = open();
        expect(w.find('[data-test="kpi-units"]').text()).toContain('32');
        expect(w.find('[data-test="kpi-units-sub"]').text()).toContain('of 32 this plan can take');
        expect(w.find('[data-test="kpi-units-sub"]').text()).toContain('4 to the landowner');
        expect(w.find('[data-test="kpi-monthly"]').text()).toBe('308,000');
        expect(w.find('[data-test="kpi-yearly"]').text()).toContain('3,696,000');
        expect(w.find('[data-test="kpi-rent"]').text()).toBe('18,480,000');
        expect(w.find('[data-test="kpi-deposit"]').text()).toBe('616,000');
    });

    it('a study without phases has no tabs', () => {
        expect(open().find('[data-test="phase-tabs"]').exists()).toBe(false);
    });

    it('starts with 3 months after construction, monthly in advance, a 1-year lease and 2 months of insurance', () => {
        const w = open();
        expect(w.find('[data-test="start-after"]').element.value).toBe('3');
        expect(w.find('[data-test="period"]').element.value).toBe('12');
        expect(w.find('[data-test="spread-s_curve"]').attributes('aria-checked')).toBe('true');
        expect(w.find('[data-test="collection-monthly"]').attributes('aria-checked')).toBe('true');
        expect(w.find('[data-test="collection-quarterly"]').attributes('aria-checked')).toBe('false');
        expect(w.find('[data-test="lease-years"]').element.value).toBe('1');
        expect(w.find('[data-test="insurance"]').element.value).toBe('2');
        expect(w.find('[data-test="increase"]').element.value).toBe('0');
    });

    it('lists a row for every unit type that has units left, with how many are left', () => {
        const w = open();
        const rows = w.findAll('[data-test="unit-row"]');
        expect(rows).toHaveLength(2);
        expect(rows[0].text()).toContain('Flat 120');
        expect(rows[0].text()).toContain('4 handed to the landowner');
        expect(rows[0].find('[data-test="unit-left"]').text()).toBe('20');
        expect(rows[1].find('[data-test="unit-left"]').text()).toBe('12');
    });

    it('says how many units the Sales Plan sold', () => {
        const inv = inventory();
        inv.unit_types[0].sold = 8;
        const w = open(props({ phases: [phase({ inventory: inv })] }));
        expect(w.findAll('[data-test="unit-row"]')[0].text()).toContain('8 sold');
    });

    it('shows each row\'s monthly rent from the server', () => {
        const w = open();
        const rows = w.findAll('[data-test="unit-row"]');
        expect(rows[0].find('[data-test="unit-monthly"]').text()).toBe('200,000');
        expect(rows[1].find('[data-test="unit-monthly"]').text()).toBe('108,000');
    });

    it('the rented column shows what is left as its placeholder (blank = all that are left)', () => {
        const w = open();
        const input = w.findAll('[data-test="unit-rented"]')[0];
        expect(input.element.value).toBe('');
        expect(input.attributes('placeholder')).toBe('20');
        expect(input.attributes('max')).toBe('20');
    });

    it('uses no grey "muted" text for its own labels', () => {
        const src = import.meta.glob('/resources/js/Pages/Projects/RentPlan/Edit.vue', { query: '?raw', import: 'default', eager: true });
        expect(Object.values(src)[0]).not.toContain('--mrp-text-muted');
    });
});

describe('notes and warnings', () => {
    it('tells the user when no Sales Plan is saved yet', () => {
        const w = open(props({ phases: [phase({ inventory: inventory({ sales_saved: false }) })] }));
        expect(w.find('[data-test="no-sales-note"]').exists()).toBe(true);
    });

    it('says nothing about it once the Sales Plan is saved', () => {
        expect(open().find('[data-test="no-sales-note"]').exists()).toBe(false);
    });

    it('explains when there are no units at all', () => {
        const w = open(props({ phases: [phase({ inventory: inventory({ unit_types: [] }) })] }));
        expect(w.find('[data-test="no-units"]').exists()).toBe(true);
        expect(w.find('[data-test="table-unit"]').exists()).toBe(false);
    });

    it('explains when every unit is sold or the landowner\'s', () => {
        const inv = inventory();
        inv.unit_types.forEach((t) => { t.for_rent = 0; });
        const w = open(props({ phases: [phase({ inventory: inv })] }));
        expect(w.find('[data-test="nothing-left"]').exists()).toBe(true);
        expect(w.find('[data-test="table-unit"]').exists()).toBe(false);
    });

    it('warns about rented units that have no rent', () => {
        const w = open(props({ phases: [phase({ summary: summary({ counts: { ...summary().counts, units_without_rent: 12 } }) })] }));
        expect(w.find('[data-test="missing-rent"]').text()).toContain('12 rented units have no rent yet');
    });

    it('shows no warning when every rented unit has a rent', () => {
        expect(open().find('[data-test="missing-rent"]').exists()).toBe(false);
    });

    it('warns when the rent starts after the study ends', () => {
        const w = open(props({ phases: [phase({ summary: summary({ starts_after_study: true }) })] }));
        expect(w.find('[data-test="after-study"]').exists()).toBe(true);
    });

    it('says when the construction of the phase ends and when the rent starts', () => {
        const w = open();
        expect(w.find('[data-test="construction-ends"]').text()).toBe('The construction of this phase ends in 10/2026. The rent starts 01/2027.');
        expect(w.find('[data-test="start-date"]').text()).toBe('01/2027');
    });

    it('explains when no construction plan covers the phase', () => {
        const w = open(props({ phases: [phase({ summary: summary({ construction_linked: false, start_pending: true, construction_end: null, rent_start: 3 }) })] }));
        expect(w.find('[data-test="construction-none"]').exists()).toBe(true);
        expect(w.find('[data-test="construction-ends"]').exists()).toBe(false);
        expect(w.find('[data-test="start-date"]').text()).toBe('04/2026');
    });

    it('explains when the construction never reaches 100%', () => {
        const w = open(props({ phases: [phase({ summary: summary({ start_pending: true, construction_end: null, rent_start: 3 }) })] }));
        expect(w.find('[data-test="construction-never"]').exists()).toBe(true);
    });
});

describe('what is typed', () => {
    it('shows the dates of the leasing period (mm/yyyy)', () => {
        expect(open().find('[data-test="period-dates"]').text()).toBe('01/2027 → 12/2027');
    });

    it('a rent per m² shows the rent of one unit it makes', async () => {
        const w = open();
        await typeIn(w, '[data-test="unit-rent-sqm"]', 100, 1);
        expect(w.findAll('[data-test="unit-src"]')[1].text()).toContain('9,000');
    });

    it('a row without any rent says so', () => {
        const w = open();
        expect(w.findAll('[data-test="unit-src"]')[0].text()).toBe('no rent yet');
    });

    it('a rent per unit hides that note', async () => {
        const w = open();
        await typeIn(w, '[data-test="unit-rent"]', 10000, 0);
        expect(w.findAll('[data-test="unit-row"]')[0].find('[data-test="unit-src"]').exists()).toBe(false);
    });

    it('the spread hint changes with the choice', async () => {
        const w = open();
        await w.find('[data-test="spread-even"]').trigger('click');
        expect(w.find('[data-test="spread-even"]').attributes('aria-checked')).toBe('true');
        expect(w.find('[data-test="spread-s_curve"]').attributes('aria-checked')).toBe('false');
        expect(w.find('[data-test="spread-hint"]').text()).toBe('The same number of units is leased every month.');
    });

    it('offers four spreads and no per-year list', () => {
        const w = open();
        ['s_curve', 'even', 'front', 'back'].forEach((k) => expect(w.find('[data-test="spread-' + k + '"]').exists()).toBe(true));
        expect(w.find('[data-test="spread-yearly"]').exists()).toBe(false);
    });

    it('the collection cards are radio buttons', async () => {
        const w = open();
        await w.find('[data-test="collection-quarterly"]').trigger('click');
        expect(w.find('[data-test="collection-quarterly"]').attributes('aria-checked')).toBe('true');
        expect(w.find('[data-test="collection-monthly"]').attributes('aria-checked')).toBe('false');
    });

    it('tells the lease story with the insurance of all the units', () => {
        const story = open().find('[data-test="lease-story"]').text();
        expect(story).toContain('pays the rent for 12 months');
        expect(story).toContain('The insurance of all the units together is 616,000 EGP');
    });

    it('a 3-year lease is 36 months in the story', async () => {
        const w = open();
        await typeIn(w, '[data-test="lease-years"]', 3);
        expect(w.find('[data-test="lease-story"]').text()).toContain('36 months');
    });

    it('no insurance leaves the insurance sentence out', async () => {
        const w = open();
        await typeIn(w, '[data-test="insurance"]', 0);
        expect(w.find('[data-test="lease-story"]').text()).not.toContain('insurance');
    });
});

describe('the results', () => {
    it('lists the years with rent earned, rent received and the insurance', () => {
        const rows = open().findAll('[data-test="year-row"]');
        expect(rows).toHaveLength(2);
        expect(rows[1].text()).toContain('2027');
        expect(rows[1].text()).toContain('3,696,000');
        expect(rows[1].text()).toContain('616,000');
    });

    it('says in plain words when the rent starts and the insurance that is held', () => {
        const w = open();
        expect(w.find('[data-test="fact-first"]').text()).toBe('The first rent comes in 01/2027. Everything is leased by 12/2027.');
        expect(w.find('[data-test="fact-rent"]').text()).toContain('18,480,000');
        expect(w.find('[data-test="fact-deposit"]').text()).toContain('3,080,000');
        expect(w.find('[data-test="fact-held"]').text()).toContain('616,000');
    });

    it('opens the chart big and closes it again', async () => {
        const w = open();
        expect(w.find('[data-test="chart-modal"]').exists()).toBe(false);
        await w.find('[data-test="chart-expand"]').trigger('click');
        expect(w.find('[data-test="chart-modal"]').exists()).toBe(true);
        await w.find('[data-test="chart-close"]').trigger('click');
        expect(w.find('[data-test="chart-modal"]').exists()).toBe(false);
    });
});

describe('one plan of one phase', () => {
    const one = () => props({
        project: compound, multiPhase: true,
        phases: [phase({ id: 9, name: 'Phase 2', other_plans: ['Rent plan 1'], plan: { id: 12, name: 'Shops', lease_years: 4 }, inventory: inventory({ unit_types: [type({ key: 'v', building_id: 11, building_name: 'Ruby', unit_name: 'Villa', saleable_area_sqm: 300, for_rent: 10, in_other_plans: 3 })] }) })],
    });

    it('shows the phase, the plan name and what the other plans hold', () => {
        const w = open(one());
        expect(w.find('[data-test="phase-tabs"]').exists()).toBe(false);
        expect(w.find('[data-test="phase-name"]').text()).toContain('Phase 2');
        expect(w.find('[data-test="plan-name"]').element.value).toBe('Shops');
        expect(w.find('[data-test="others-note"]').text()).toContain('Rent plan 1');
        expect(w.find('[data-test="unit-row"]').text()).toContain('3 in other rent plans');
        expect(w.find('[data-test="lease-years"]').element.value).toBe('4');
    });

    it('saves that plan, with its id and name', async () => {
        const w = open(one());
        await typeIn(w, '[data-test="plan-name"]', 'Ground floor shops');
        const s = await save(w);
        expect(s).toMatchObject({ method: 'put', url: '/projects.rent-plan.update/5' });
        expect(s.data.phases).toHaveLength(1);
        expect(s.data.phases[0].phase_id).toBe(9);
        expect(s.data.phases[0].plan).toMatchObject({ id: 12, name: 'Ground floor shops', lease_years: 4 });
    });
});

describe('saving', () => {
    it('sends the whole plan with one row for every unit type', async () => {
        const w = open();
        await typeIn(w, '[data-test="start-after"]', 6);
        await typeIn(w, '[data-test="lease-years"]', 2);
        await typeIn(w, '[data-test="insurance"]', 1.5);
        await typeIn(w, '[data-test="increase"]', 5);
        await w.find('[data-test="collection-quarterly"]').trigger('click');
        await typeIn(w, '[data-test="unit-rent"]', 10000, 0);
        await typeIn(w, '[data-test="unit-rent-sqm"]', 100, 1);
        await typeIn(w, '[data-test="unit-rented"]', 10, 0);

        const s = await save(w);

        expect(s).toMatchObject({ method: 'put', url: '/projects.rent-plan.update/5' });
        const plan = s.data.phases[0].plan;
        expect(s.data.phases[0].phase_id).toBeNull();
        expect(plan).toMatchObject({ rent_start_after: 6, lease_years: 2, insurance_months: 1.5, rent_increase_percent: 5, collection: 'quarterly', spread: 's_curve', leasing_period_months: 12 });
        expect(plan.unit_rows).toHaveLength(2);
        expect(plan.unit_rows[0]).toMatchObject({ key: 'k120', units_for_rent: 10, rent_per_unit: 10000 });
        expect(plan.unit_rows[1]).toMatchObject({ key: 'k90', units_for_rent: null, rent_per_sqm: 100 });
    });

    it('keeps what was saved before in its rows', () => {
        const w = open(props({ phases: [phase({ saved: true, plan: { unit_rows: [{ key: 'k90', units_for_rent: 5, rent_per_unit: 7000, rent_per_sqm: null }] } })] }));
        const rows = w.findAll('[data-test="unit-row"]');
        expect(rows[1].find('[data-test="unit-rented"]').element.value).toBe('5');
        expect(rows[1].find('[data-test="unit-rent"]').element.value).toBe('7000');
        expect(rows[0].find('[data-test="unit-rent"]').element.value).toBe('');
    });
});

describe('live numbers from the server', () => {
    it('asks the server a moment after typing, with the whole phase', async () => {
        vi.useFakeTimers();
        axios.post.mockResolvedValue({ data: summary({ totals: { ...summary().totals, monthly_today: 999000 } }) });
        const w = open();
        await typeIn(w, '[data-test="lease-years"]', 3);
        expect(axios.post).not.toHaveBeenCalled();
        await vi.advanceTimersByTimeAsync(400);
        await flushPromises();
        expect(axios.post).toHaveBeenCalledTimes(1);
        const [url, body] = axios.post.mock.calls[0];
        expect(url).toBe('/projects.rent-plan.preview/5');
        expect(body.phase.plan.lease_years).toBe(3);
        expect(body.phase.plan.unit_rows).toHaveLength(2);
        expect(w.find('[data-test="kpi-monthly"]').text()).toBe('999,000');
    });

    it('waits until the typing stops (one question, not one per key)', async () => {
        vi.useFakeTimers();
        axios.post.mockResolvedValue({ data: summary() });
        const w = open();
        await typeIn(w, '[data-test="insurance"]', 1);
        await vi.advanceTimersByTimeAsync(200);
        await typeIn(w, '[data-test="insurance"]', 2);
        await vi.advanceTimersByTimeAsync(200);
        await typeIn(w, '[data-test="insurance"]', 3);
        await vi.advanceTimersByTimeAsync(400);
        expect(axios.post).toHaveBeenCalledTimes(1);
        expect(axios.post.mock.calls[0][1].phase.plan.insurance_months).toBe(3);
    });

    it('keeps the last good numbers when the server refuses a half-typed value', async () => {
        vi.useFakeTimers();
        axios.post.mockRejectedValue({ response: { status: 422 } });
        const w = open();
        await typeIn(w, '[data-test="lease-years"]', 3);
        await vi.advanceTimersByTimeAsync(400);
        await flushPromises();
        expect(w.find('[data-test="kpi-monthly"]').text()).toBe('308,000');
    });

    it('asks nothing when nothing was typed', async () => {
        vi.useFakeTimers();
        open();
        await vi.advanceTimersByTimeAsync(1000);
        expect(axios.post).not.toHaveBeenCalled();
    });
});
