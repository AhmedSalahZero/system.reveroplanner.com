// ══════════════════════════════════════════════════════════════════
//  landCostPage.test.js — the Land Cost screen.
//
//  Three optional cards: cash (amount + payment terms), units handed to the
//  landowner (phase → property → unit type → count) and a share of sales.
//  Worked example: a property "Tower" with 24 flats of 120 m² and 12 flats of
//  90 m²; land of 10,000 m² bought for 15,000,000 (1,500 per m²).
//  We click and type like a person, then check the request that is sent.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);

import { saved, openPage, resetRecorders, findButton } from './_pageHelpers.js';
import LandCostEdit from '@/Pages/Projects/LandCost/Edit.vue';
import { useAuthStore } from '@/stores/useAuthStore';

beforeEach(() => { resetRecorders(); });

const stubs = { ProjectNav: true, PaymentTermsPicker: true };
const single = { id: 5, name: 'Palm', currency: 'EGP', start_month: '2026-01', setup_type: 'single_building', land_mode: null };
const compound = { ...single, setup_type: 'compound', land_mode: 'per_phase' };
const whole = { ...compound, land_mode: 'whole' };

const opt = (o) => ({ phase_id: null, phase_name: null, floor_type_id: null, floor_type_name: null, project_type: 'residential', frozen: 0, ...o });
const options = [
    opt({ key: 'k120', building_id: 3, building_name: 'Tower', unit_name: 'Flat 120', saleable_area_sqm: 120, total: 24, free: 24 }),
    opt({ key: 'k90', building_id: 3, building_name: 'Tower', unit_name: 'Flat 90', saleable_area_sqm: 90, total: 12, free: 12 }),
];
const phasedOptions = [
    opt({ key: 'studio', phase_id: 8, phase_name: 'Phase 1', building_id: 10, building_name: 'Topaz', unit_name: 'Studio', saleable_area_sqm: 60, total: 400, free: 400 }),
    opt({ key: 'villa', phase_id: 9, phase_name: 'Phase 2', building_id: 11, building_name: 'Ruby', unit_name: 'Villa', saleable_area_sqm: 300, total: 10, free: 10 }),
];
const land = (o = {}) => ({
    key: 'project', name: null, land_area_sqm: 10000, total_land_cost: 0, land_purchase_month_offset: 0, payment_mode: 'cash',
    cash_month_offset: 0, installment_plan_id: null, installment_start_month_offset: null, loan_down_payment_percent: null,
    loan_annual_rate: null, loan_term_months: null, loan_installment_interval: 'monthly', loan_disbursement_month_offset: null, customized_rows: [], ...o,
});
const phases = [
    { id: 8, name: 'Phase 1', land_area_sqm: 60000, land_share_percent: 60, total_land_cost: 0 },
    { id: 9, name: 'Phase 2', land_area_sqm: 40000, land_share_percent: 40, total_land_cost: 0 },
];
const props = (o = {}) => ({
    project: single, flags: { cash: true, units: false, sales: false }, lands: [land()], phases: [], unitOptions: options,
    swaps: [], shares: [], installmentPlans: [], sectionStatus: {}, ...o,
});
const phasedProps = (o = {}) => props({
    project: compound, phases, unitOptions: phasedOptions,
    lands: [land({ key: 'phase-8', name: 'Phase 1', land_area_sqm: 60000 }), land({ key: 'phase-9', name: 'Phase 2', land_area_sqm: 40000 })], ...o,
});
const money = (w, i = 0) => w.findAll('input[inputmode="decimal"]')[i];
const save = async (w) => { await w.find('[data-test="save"]').trigger('click'); return saved[saved.length - 1]; };

describe('opening the page', () => {
    it('has the three cards, cash open and the other two folded away', () => {
        const w = openPage(LandCostEdit, props(), { stubs });
        expect(w.find('[data-test="card-cash"]').exists()).toBe(true);
        expect(w.find('[data-test="card-units"]').exists()).toBe(true);
        expect(w.find('[data-test="card-sales"]').exists()).toBe(true);
        expect(w.find('[data-test="land-block"]').exists()).toBe(true);
        expect(w.find('[data-test="swap-table"]').exists()).toBe(false);
        expect(w.find('[data-test="add-swap"]').exists()).toBe(false);
        expect(w.find('[data-test="add-share"]').exists()).toBe(false);
        expect(w.find('[data-test="switch-cash"]').attributes('aria-checked')).toBe('true');
        expect(w.find('[data-test="switch-units"]').attributes('aria-checked')).toBe('false');
        expect(w.find('[data-test="switch-sales"]').attributes('aria-checked')).toBe('false');
    });
    it('shows the land area and the formula of the land cost', () => {
        const w = openPage(LandCostEdit, props(), { stubs });
        expect(w.find('[data-test="land-area"]').text()).toBe('10,000 m²');
        expect(w.find('[data-test="formula"]').text()).toBe('Cash + construction cost of the units + share of sales');
    });
    it('explains in plain words how the units are costed, when asked', async () => {
        const w = openPage(LandCostEdit, props(), { stubs });
        expect(w.find('[data-test="help"]').exists()).toBe(false);
        await w.find('[data-test="help-toggle"]').trigger('click');
        expect(w.find('[data-test="help"]').text()).toContain('what it costs to build those units');
        await w.find('[data-test="help-toggle"]').trigger('click');
        expect(w.find('[data-test="help"]').exists()).toBe(false);
    });
    it('a part switched on at the server opens switched on', () => {
        const w = openPage(LandCostEdit, props({ flags: { cash: false, units: true, sales: true } }), { stubs });
        expect(w.find('[data-test="switch-cash"]').attributes('aria-checked')).toBe('false');
        expect(w.find('[data-test="land-block"]').exists()).toBe(false);
        expect(w.find('[data-test="add-swap"]').exists()).toBe(true);
        expect(w.find('[data-test="add-share"]').exists()).toBe(true);
    });
});

describe('the switches', () => {
    it('each switch opens and folds its own card', async () => {
        const w = openPage(LandCostEdit, props(), { stubs });
        await w.find('[data-test="switch-units"]').trigger('click');
        expect(w.find('[data-test="add-swap"]').exists()).toBe(true);
        expect(w.find('[data-test="add-share"]').exists()).toBe(false);
        await w.find('[data-test="switch-sales"]').trigger('click');
        expect(w.find('[data-test="add-share"]').exists()).toBe(true);
        await w.find('[data-test="switch-cash"]').trigger('click');
        expect(w.find('[data-test="land-block"]').exists()).toBe(false);
        await w.find('[data-test="switch-units"]').trigger('click');
        expect(w.find('[data-test="add-swap"]').exists()).toBe(false);
    });
    it('the flags are sent on save', async () => {
        const w = openPage(LandCostEdit, props(), { stubs });
        await w.find('[data-test="switch-units"]').trigger('click');
        await w.find('[data-test="switch-cash"]').trigger('click');
        const req = await save(w);
        expect(req.data).toMatchObject({ pay_cash: false, pay_units: true, pay_sales: false });
    });
});

describe('cash', () => {
    it('typing the cost shows it in the summary with the cost per m²', async () => {
        const w = openPage(LandCostEdit, props(), { stubs });
        await money(w).setValue('15,000,000');
        await money(w).trigger('blur');
        expect(w.find('[data-test="kpi-cash"]').text()).toBe('15,000,000');
        expect(w.find('[data-test="summary"]').text()).toContain('1,500 per m²');
    });
    it('shows the month the purchase offset points to (start Jan 2026 + 3 = 04/2026)', async () => {
        const w = openPage(LandCostEdit, props(), { stubs });
        await w.find('input[type="number"][min="0"]').setValue('3');
        expect(w.find('[data-test="land-block"]').text()).toContain('04/2026');
    });
    it('Save sends the cost and the terms of the land, and goes to the expenses', async () => {
        const w = openPage(LandCostEdit, props(), { stubs });
        await money(w).setValue('15,000,000');
        await money(w).trigger('blur');
        const req = await save(w);
        expect(req).toMatchObject({ method: 'put', url: '/projects.land-cost.update/5' });
        expect(req.data.pay_cash).toBe(true);
        expect(req.data.lands).toHaveLength(1);
        expect(req.data.lands[0]).toMatchObject({ key: 'project', total_land_cost: 15000000, payment_mode: 'cash', land_purchase_month_offset: 0 });
        expect(req.data.swaps).toEqual([]);
        expect(req.data.shares).toEqual([]);
    });
    it('the Save button leads on to the Governmental & Setup Expenses', () => {
        const w = openPage(LandCostEdit, props(), { stubs });
        expect(w.find('[data-test="save"]').text()).toBe('Save and Next: Governmental & Setup Expenses');
    });
    it('cash switched off shows a dash in the summary', async () => {
        const w = openPage(LandCostEdit, props({ lands: [land({ total_land_cost: 9000000 })] }), { stubs });
        expect(w.find('[data-test="kpi-cash"]').text()).toBe('9,000,000');
        await w.find('[data-test="switch-cash"]').trigger('click');
        expect(w.find('[data-test="kpi-cash"]').text()).toBe('—');
    });
    it('a study without land says so and points to Land & Setup', () => {
        const w = openPage(LandCostEdit, props({ lands: [] }), { stubs });
        expect(w.find('[data-test="no-land"]').text()).toContain('no land yet');
        expect(w.find('[data-test="no-land"] a').attributes('href')).toBe('/projects.land.edit/5');
        const c = openPage(LandCostEdit, phasedProps({ lands: [] }), { stubs });
        expect(c.find('[data-test="no-land"] a').attributes('href')).toBe('/projects.compound-lands.index/5');
    });
    it('shows a server error under the cost', async () => {
        const w = openPage(LandCostEdit, props(), { stubs });
        w.vm.$.setupState.form.setError('lands.0.total_land_cost', 'The cost is needed.');
        await w.vm.$nextTick();
        expect(w.text()).toContain('The cost is needed.');
    });
    it('a land per phase shows one block for each phase, with its name', () => {
        const w = openPage(LandCostEdit, phasedProps(), { stubs });
        const blocks = w.findAll('[data-test="land-block"]');
        expect(blocks).toHaveLength(2);
        expect(blocks[0].text()).toContain('Phase 1');
        expect(blocks[1].text()).toContain('Phase 2');
        expect(blocks[1].find('[data-test="land-area"]').text()).toBe('40,000 m²');
    });
    it('each phase land is saved with its own key', async () => {
        const w = openPage(LandCostEdit, phasedProps(), { stubs });
        await money(w, 0).setValue('300,000,000'); await money(w, 0).trigger('blur');
        await money(w, 1).setValue('200,000,000'); await money(w, 1).trigger('blur');
        const req = await save(w);
        expect(req.data.lands.map((l) => [l.key, l.total_land_cost])).toEqual([['phase-8', 300000000], ['phase-9', 200000000]]);
        expect(w.find('[data-test="kpi-cash"]').text()).toBe('500,000,000');
    });
    it('one whole land: one block, and a table of what each phase carries (same cost per m²)', async () => {
        const w = openPage(LandCostEdit, phasedProps({ project: whole, lands: [land({ land_area_sqm: 100000 })] }), { stubs });
        expect(w.findAll('[data-test="land-block"]')).toHaveLength(1);
        await money(w).setValue('500,000,000'); await money(w).trigger('blur');
        const rows = w.findAll('[data-test="phase-split-row"]');
        expect(rows).toHaveLength(2);
        expect(rows[0].text()).toContain('60%');
        expect(rows[0].text()).toContain('300,000,000');
        expect(rows[1].text()).toContain('200,000,000');
        expect(w.find('[data-test="phase-split"]').text()).toContain('5,000 per m²');
        expect(w.find('[data-test="kpi-cash"]').text()).toBe('500,000,000');
    });
});

describe('units handed to the landowner', () => {
    const open = (o = {}) => openPage(LandCostEdit, props({ flags: { cash: true, units: true, sales: false }, ...o }), { stubs });
    const pick = async (row, buildingId, key, units) => {
        await row.find('[data-test="swap-property"]').setValue(buildingId);
        await row.find('[data-test="swap-unit"]').setValue(key);
        await row.find('[data-test="swap-count"]').setValue(units);
    };

    it('starts with no rows and a plain message', () => {
        const w = open();
        expect(w.find('[data-test="no-swaps"]').text()).toBe('No units handed over yet.');
        expect(w.find('[data-test="kpi-units"]').text()).toBe('0 units');
    });
    it('Add units adds a row; a study without phases has no phase box', async () => {
        const w = open();
        await w.find('[data-test="add-swap"]').trigger('click');
        const row = w.find('[data-test="swap-row"]');
        expect(row.exists()).toBe(true);
        expect(row.find('[data-test="swap-phase"]').exists()).toBe(false);
        expect(w.find('[data-test="swap-unit"]').attributes('disabled')).toBeDefined();
    });
    it('the unit type is chosen after the property, and tells its area and how many exist', async () => {
        const w = open();
        await w.find('[data-test="add-swap"]').trigger('click');
        const row = w.find('[data-test="swap-row"]');
        await row.find('[data-test="swap-property"]').setValue(3);
        expect(row.find('[data-test="swap-unit"]').attributes('disabled')).toBeUndefined();
        expect(row.findAll('[data-test="swap-unit"] option').map((o) => o.text())).toEqual(['Choose a unit type', 'Flat 120 · 120 m²', 'Flat 90 · 90 m²']);
        await row.find('[data-test="swap-unit"]').setValue('k120');
        expect(row.find('[data-test="swap-free"]').text()).toBe('up to 24');
    });
    it('the summary and the row follow what is typed (10 flats of 120 m² = 1,200 m²)', async () => {
        const w = open();
        await w.find('[data-test="add-swap"]').trigger('click');
        await pick(w.find('[data-test="swap-row"]'), 3, 'k120', 10);
        expect(w.find('[data-test="swap-area"]').text()).toBe('1,200');
        expect(w.find('[data-test="kpi-units"]').text()).toBe('10 units');
        expect(w.find('[data-test="summary"]').text()).toContain('1,200 m²');
        expect(w.find('[data-test="swap-total"]').text()).toContain('10');
        expect(w.find('[data-test="swap-total"]').text()).toContain('1,200');
    });
    it('two rows of one type share its units: the second may only take what is left', async () => {
        const w = open();
        await w.find('[data-test="add-swap"]').trigger('click');
        await w.find('[data-test="add-swap"]').trigger('click');
        const rows = w.findAll('[data-test="swap-row"]');
        await pick(rows[0], 3, 'k120', 20);
        await pick(rows[1], 3, 'k120', 2);
        expect(rows[1].find('[data-test="swap-free"]').text()).toBe('up to 4');
        expect(rows[0].find('[data-test="swap-free"]').text()).toBe('up to 22');
        expect(w.find('[data-test="kpi-units"]').text()).toBe('22 units');
    });
    it('choosing another property clears the unit type (it belongs to the old property)', async () => {
        const two = [...options, opt({ key: 'kvilla', building_id: 4, building_name: 'Villa block', unit_name: 'Villa', saleable_area_sqm: 300, total: 6, free: 6 })];
        const w = open({ unitOptions: two });
        await w.find('[data-test="add-swap"]').trigger('click');
        const row = w.find('[data-test="swap-row"]');
        await pick(row, 3, 'k120', 5);
        expect(w.find('[data-test="kpi-units"]').text()).toBe('5 units');
        await row.find('[data-test="swap-property"]').setValue(4);
        expect(row.find('[data-test="swap-unit"]').element.value).not.toBe('k120');
        expect(w.find('[data-test="kpi-units"]').text()).toBe('0 units');
        expect(row.findAll('[data-test="swap-unit"] option').map((o) => o.text())).toEqual(['Choose a unit type', 'Villa · 300 m²']);
    });
    it('the trash button removes the row and the summary follows', async () => {
        const w = open();
        await w.find('[data-test="add-swap"]').trigger('click');
        await pick(w.find('[data-test="swap-row"]'), 3, 'k90', 4);
        expect(w.find('[data-test="kpi-units"]').text()).toBe('4 units');
        await w.find('[data-test="swap-remove"]').trigger('click');
        expect(w.find('[data-test="swap-row"]').exists()).toBe(false);
        expect(w.find('[data-test="kpi-units"]').text()).toBe('0 units');
    });
    it('opens with the saved rows already chosen', () => {
        const w = open({ swaps: [{ phase_id: null, building_id: 3, unit_name: 'Flat 120', floor_type_id: null, project_type: 'residential', saleable_area_sqm: 120, units: 10 }] });
        expect(w.findAll('[data-test="swap-row"]')).toHaveLength(1);
        expect(w.find('[data-test="swap-unit"]').element.value).toBe('k120');
        expect(w.find('[data-test="swap-count"]').element.value).toBe('10');
        expect(w.find('[data-test="kpi-units"]').text()).toBe('10 units');
    });
    it('Save sends the property, unit type and count taken from the unit type chosen', async () => {
        const w = open();
        await w.find('[data-test="add-swap"]').trigger('click');
        await pick(w.find('[data-test="swap-row"]'), 3, 'k120', 10);
        const req = await save(w);
        expect(req.data.pay_units).toBe(true);
        expect(req.data.swaps).toEqual([{
            phase_id: null, building_id: 3, unit_name: 'Flat 120', floor_type_id: null, project_type: 'residential', saleable_area_sqm: 120, units: 10,
        }]);
    });
    it('a half-filled row is not sent', async () => {
        const w = open();
        await w.find('[data-test="add-swap"]').trigger('click');
        await w.find('[data-test="add-swap"]').trigger('click');
        await pick(w.findAll('[data-test="swap-row"]')[0], 3, 'k90', 3);
        await w.findAll('[data-test="swap-row"]')[1].find('[data-test="swap-property"]').setValue(3);
        const req = await save(w);
        expect(req.data.swaps).toHaveLength(1);
        expect(req.data.swaps[0].unit_name).toBe('Flat 90');
    });
    it('a study with no properties says so and points to Properties', () => {
        const w = open({ unitOptions: [] });
        expect(w.find('[data-test="no-properties"]').text()).toContain('no properties yet');
        expect(w.find('[data-test="no-properties"] a').attributes('href')).toBe('/projects.properties/5');
        expect(w.find('[data-test="add-swap"]').exists()).toBe(false);
    });
    it('shows a server error on the count and on the unit type', async () => {
        const w = open({ swaps: [{ phase_id: null, building_id: 3, unit_name: 'Flat 120', floor_type_id: null, project_type: 'residential', saleable_area_sqm: 120, units: 10 }] });
        w.vm.$.setupState.form.setError('swaps.0.units', 'You cannot hand over more units than the property has (24).');
        w.vm.$.setupState.form.setError('swaps.0.unit_name', 'This unit type is not in the chosen property any more.');
        await w.vm.$nextTick();
        expect(w.text()).toContain('more units than the property has (24)');
        expect(w.text()).toContain('not in the chosen property any more');
    });
    it('says that the cost of these units is their construction cost', () => {
        const w = open();
        expect(w.find('[data-test="card-units"]').text()).toContain('construction cost');
    });
});

describe('units in a study with phases', () => {
    const open = (o = {}) => openPage(LandCostEdit, phasedProps({ flags: { cash: true, units: true, sales: false }, ...o }), { stubs });

    it('a new row starts at the first phase and offers only the properties of that phase', async () => {
        const w = open();
        await w.find('[data-test="add-swap"]').trigger('click');
        const row = w.find('[data-test="swap-row"]');
        expect(row.find('[data-test="swap-phase"]').element.value).toBe('8');
        expect(row.findAll('[data-test="swap-property"] option').map((o) => o.text())).toEqual(['Choose a property', 'Topaz']);
    });
    it('choosing another phase changes the properties and clears the choices', async () => {
        const w = open();
        await w.find('[data-test="add-swap"]').trigger('click');
        const row = w.find('[data-test="swap-row"]');
        await row.find('[data-test="swap-property"]').setValue(10);
        await row.find('[data-test="swap-unit"]').setValue('studio');
        await row.find('[data-test="swap-phase"]').setValue(9);
        expect(row.findAll('[data-test="swap-property"] option').map((o) => o.text())).toEqual(['Choose a property', 'Ruby']);
        expect(row.find('[data-test="swap-unit"]').attributes('disabled')).toBeDefined();
        expect(w.find('[data-test="kpi-units"]').text()).toBe('0 units');
    });
    it('Save sends the phase of the chosen unit type', async () => {
        const w = open();
        await w.find('[data-test="add-swap"]').trigger('click');
        const row = w.find('[data-test="swap-row"]');
        await row.find('[data-test="swap-property"]').setValue(10);
        await row.find('[data-test="swap-unit"]').setValue('studio');
        await row.find('[data-test="swap-count"]').setValue(50);
        const req = await save(w);
        expect(req.data.swaps).toEqual([{
            phase_id: 8, building_id: 10, unit_name: 'Studio', floor_type_id: null, project_type: 'residential', saleable_area_sqm: 60, units: 50,
        }]);
        expect(w.find('[data-test="kpi-units"]').text()).toBe('50 units');
    });
});

describe('share of sales', () => {
    const open = (o = {}) => openPage(LandCostEdit, props({ flags: { cash: true, units: false, sales: true }, ...o }), { stubs });

    it('starts with no rows', () => {
        const w = open();
        expect(w.find('[data-test="no-shares"]').exists()).toBe(true);
        expect(w.find('[data-test="kpi-sales"]').text()).toBe('0%');
    });
    it('a study without phases has a single list of percentages', async () => {
        const w = open();
        await w.find('[data-test="add-share"]').trigger('click');
        const row = w.find('[data-test="share-row"]');
        expect(row.find('[data-test="share-phase"]').exists()).toBe(false);
        await row.find('[data-test="share-percent"]').setValue(30);
        expect(w.find('[data-test="kpi-sales"]').text()).toBe('30%');
        expect(w.find('[data-test="shares-status"]').text()).toContain('Within 100%');
    });
    it('Save sends the shares of the whole study with no phase', async () => {
        const w = open();
        await w.find('[data-test="add-share"]').trigger('click');
        await w.find('[data-test="share-percent"]').setValue(12.5);
        const req = await save(w);
        expect(req.data.pay_sales).toBe(true);
        expect(req.data.shares).toEqual([{ phase_id: null, percent: 12.5 }]);
    });
    it('a row with no percentage is not sent', async () => {
        const w = open();
        await w.find('[data-test="add-share"]').trigger('click');
        const req = await save(w);
        expect(req.data.shares).toEqual([]);
    });
    it('the trash button removes the row', async () => {
        const w = open({ shares: [{ phase_id: null, percent: 20 }] });
        expect(w.find('[data-test="kpi-sales"]').text()).toBe('20%');
        await w.find('[data-test="share-remove"]').trigger('click');
        expect(w.find('[data-test="share-row"]').exists()).toBe(false);
        expect(w.find('[data-test="kpi-sales"]').text()).toBe('0%');
    });
    it('more than 100% warns and does not allow saving', async () => {
        const w = open({ shares: [{ phase_id: null, percent: 60 }] });
        await w.find('[data-test="add-share"]').trigger('click');
        await w.findAll('[data-test="share-percent"]')[1].setValue(50);
        expect(w.find('[data-test="shares-status"]').text()).toContain('more than 100%');
        expect(w.find('[data-test="save"]').attributes('disabled')).toBeDefined();
        await w.findAll('[data-test="share-percent"]')[1].setValue(40);
        expect(w.find('[data-test="save"]').attributes('disabled')).toBeUndefined();
    });
    it('shows a server error about the shares', async () => {
        const w = open({ shares: [{ phase_id: null, percent: 20 }] });
        w.vm.$.setupState.form.setError('shares', 'The shares for all phases add up to more than 100%.');
        await w.vm.$nextTick();
        expect(w.text()).toContain('add up to more than 100%');
    });
});

describe('share of sales in a study with phases', () => {
    const open = (o = {}) => openPage(LandCostEdit, phasedProps({ flags: { cash: true, units: false, sales: true }, ...o }), { stubs });

    it('each row says which phase it applies to, with "All phases" as the first choice', async () => {
        const w = open();
        await w.find('[data-test="add-share"]').trigger('click');
        expect(w.findAll('[data-test="share-phase"] option').map((o) => o.text())).toEqual(['All phases', 'Phase 1', 'Phase 2']);
    });
    it('a phase share and an all-phases share add up for that phase', async () => {
        const w = open({ shares: [{ phase_id: 8, percent: 25 }, { phase_id: null, percent: 5 }] });
        const list = w.find('[data-test="shares-per-phase"]').text();
        expect(list).toContain('Phase 1: 30%');
        expect(list).toContain('Phase 2: 5%');
        expect(w.find('[data-test="kpi-sales"]').text()).toBe('30%');
    });
    it('a phase over 100% is refused on screen', async () => {
        const w = open({ shares: [{ phase_id: null, percent: 60 }, { phase_id: 9, percent: 50 }] });
        expect(w.find('[data-test="shares-status"]').text()).toContain('more than 100%');
        expect(w.find('[data-test="save"]').attributes('disabled')).toBeDefined();
    });
    it('Save sends the phase of each row (empty means all phases)', async () => {
        const w = open({ shares: [{ phase_id: 9, percent: 15 }, { phase_id: null, percent: 5 }] });
        const req = await save(w);
        expect(req.data.shares).toEqual([{ phase_id: 9, percent: 15 }, { phase_id: null, percent: 5 }]);
    });
});

describe('all three together', () => {
    it('the summary shows every part and Save sends them all', async () => {
        const w = openPage(LandCostEdit, props({
            flags: { cash: true, units: true, sales: true }, lands: [land({ total_land_cost: 8000000 })],
            swaps: [{ phase_id: null, building_id: 3, unit_name: 'Flat 90', floor_type_id: null, project_type: 'residential', saleable_area_sqm: 90, units: 12 }],
            shares: [{ phase_id: null, percent: 10 }],
        }), { stubs });
        expect(w.find('[data-test="kpi-cash"]').text()).toBe('8,000,000');
        expect(w.find('[data-test="kpi-units"]').text()).toBe('12 units');
        expect(w.find('[data-test="kpi-sales"]').text()).toBe('10%');
        const req = await save(w);
        expect(req.data).toMatchObject({ pay_cash: true, pay_units: true, pay_sales: true });
        expect(req.data.lands[0].total_land_cost).toBe(8000000);
        expect(req.data.swaps).toHaveLength(1);
        expect(req.data.shares).toEqual([{ phase_id: null, percent: 10 }]);
    });
    it('the Save button says Saving… and is disabled while sending', async () => {
        const w = openPage(LandCostEdit, props(), { stubs });
        w.vm.$.setupState.form.processing = true;
        await w.vm.$nextTick();
        expect(findButton(w, 'Saving').attributes('disabled')).toBeDefined();
    });
});

describe('Arabic', () => {
    it('shows the page in Arabic', () => {
        useAuthStore().locale = 'ar';
        const w = openPage(LandCostEdit, props({ flags: { cash: true, units: true, sales: true } }), { stubs });
        expect(w.text()).toContain('تكلفة الأرض');
        expect(w.text()).toContain('دفع جزء من الأرض نقداً');
        expect(w.text()).toContain('دفع جزء من الأرض بوحدات');
        expect(w.text()).toContain('دفع جزء من الأرض كنسبة من المبيعات');
        expect(w.text()).not.toMatch(/Pay part of the land|Add units/);
    });
});
