// ══════════════════════════════════════════════════════════════════
//  landModePages.test.js
//
//  Projects with phases: "How is the land bought?" and the split of ONE
//  whole land between phases. Worked example: 100,000 m²; phase 1 = 60% =
//  60,000 m². (What the land costs is the Land Cost step — landCostPage.test.js.)
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);

import { saved, router, openPage, resetRecorders, findButton } from './_pageHelpers.js';
import CompoundLandsIndex from '@/Pages/Projects/CompoundLands/Index.vue';
import CompoundLandEdit from '@/Pages/Projects/CompoundLands/Edit.vue';
import { splitFor, costPerSqm, phaseShareStatus } from '@/Utils/landSplit';
import { useAuthStore } from '@/stores/useAuthStore';

beforeEach(() => { resetRecorders(); });

const project = { id: 5, name: 'Compound', currency: 'EGP', setup_type: 'compound', land_mode: 'whole', start_month: '2026-01' };
const lands = [
    { id: 8, name: 'Phase 1', land_share_percent: 60, land_area_sqm: 60000 },
    { id: 9, name: 'Phase 2', land_share_percent: 40, land_area_sqm: 40000 },
];
const whole = { land_area_sqm: 100000 };
const wholeWithCost = { land_area_sqm: 100000, total_land_cost: 500000000 };
const stubs = { ProjectNav: true, SettingsModal: true };
const props = (o = {}) => ({ project, lands, wholeLand: whole, modeLock: null, totalArea: 100000, sectionStatus: {}, ...o });

describe('split arithmetic', () => {
    it('worked example: 60% of 100,000 m² for 500,000,000', () => {
        expect(splitFor(wholeWithCost, 60)).toEqual({ area: 60000, cost: 300000000 });
        expect(splitFor(wholeWithCost, 40)).toEqual({ area: 40000, cost: 200000000 });
        expect(costPerSqm(wholeWithCost)).toBe(5000);
    });
    it('every phase has the same cost per m²', () => {
        const a = splitFor(wholeWithCost, 37.5);
        expect(a.cost / a.area).toBe(5000);
    });
    it('empty numbers give null, not zero', () => {
        expect(splitFor({}, 60)).toEqual({ area: null, cost: null });
        expect(splitFor(wholeWithCost, '')).toEqual({ area: null, cost: null });
        expect(costPerSqm({ land_area_sqm: 0, total_land_cost: 5 })).toBeNull();
    });
    it('phase shares: ok / short / over', () => {
        expect(phaseShareStatus([{ share: 60 }, { share: 40 }]).state).toBe('ok');
        expect(phaseShareStatus([{ share: 60 }]).diff).toBe(40);
        expect(phaseShareStatus([{ share: 80 }, { share: 40 }]).state).toBe('over');
    });
});

describe('Land & Setup for a project with phases', () => {
    it('offers the two ways to buy the land and marks the chosen one', () => {
        const w = openPage(CompoundLandsIndex, props(), { stubs });
        expect(w.find('[data-test="mode-whole"]').attributes('aria-checked')).toBe('true');
        expect(w.find('[data-test="mode-per-phase"]').attributes('aria-checked')).toBe('false');
    });
    it('choosing the other way sends the change', async () => {
        const w = openPage(CompoundLandsIndex, props(), { stubs });
        await w.find('[data-test="mode-per-phase"]').trigger('click');
        expect(router.put).toHaveBeenCalledWith('/projects.compound-lands.mode/5', { land_mode: 'per_phase' }, expect.anything());
    });
    it('when locked, the choice cannot be changed and the reason is told in plain words', async () => {
        const w = openPage(CompoundLandsIndex, props({ modeLock: 'land_use' }), { stubs });
        expect(w.find('[data-test="mode-lock"]').text()).toContain('Land Use & Permits');
        expect(w.find('[data-test="mode-per-phase"]').attributes('disabled')).toBeDefined();
        await w.find('[data-test="mode-per-phase"]').trigger('click');
        expect(router.put).not.toHaveBeenCalled();
    });
    it('the shares lock says to set the shares to 0%', () => {
        const w = openPage(CompoundLandsIndex, props({ modeLock: 'shares' }), { stubs });
        expect(w.find('[data-test="mode-lock"]').text()).toContain('0%');
    });
    it('after a phase is deleted the share table shows only the phases left, with their new shares', async () => {
        const w = openPage(CompoundLandsIndex, props(), { stubs });
        await w.setProps({ lands: [{ ...lands[0], land_share_percent: 100, land_area_sqm: 100000 }] });
        expect(w.findAll('[data-test="split-row"]')).toHaveLength(1);
        expect(w.find('[data-test="split-row"] input').element.value).toBe('100');
    });
    it('each-phase mode shows no whole-land boxes', () => {
        const w = openPage(CompoundLandsIndex, props({ project: { ...project, land_mode: 'per_phase' }, wholeLand: null }), { stubs });
        expect(w.find('[data-test="whole-land"]').exists()).toBe(false);
        expect(w.find('[data-test="split-card"]').exists()).toBe(false);
    });
    it('has no cost box: the land cost is set in Land Cost', () => {
        const w = openPage(CompoundLandsIndex, props(), { stubs });
        expect(w.find('[data-test="whole-land"] input[inputmode="decimal"]').exists()).toBe(false);
        expect(w.find('[data-test="per-sqm"]').exists()).toBe(false);
        expect(w.text()).not.toContain('Total Land Cost');
    });
    it('Save whole land sends the area only', async () => {
        const w = openPage(CompoundLandsIndex, props(), { stubs });
        await w.find('[data-test="save-whole"]').trigger('click');
        expect(saved[0].method).toBe('put');
        expect(saved[0].url).toBe('/projects.compound-lands.whole/5');
        expect(saved[0].data).toEqual({ land_area_sqm: 100000 });
    });
    it('the split shows each phase with its live area', async () => {
        const w = openPage(CompoundLandsIndex, props(), { stubs });
        const rows = w.findAll('[data-test="split-row"]');
        expect(rows).toHaveLength(2);
        expect(rows[0].find('[data-test="split-area"]').text()).toContain('60,000');
        expect(rows[0].find('[data-test="split-cost"]').exists()).toBe(false);
        await rows[0].find('input').setValue('50');
        expect(rows[0].find('[data-test="split-area"]').text()).toContain('50,000');
        expect(w.find('[data-test="split-status"]').text()).toContain('10%');
    });
    it('three equal phases: the last one takes what is left of the land', async () => {
        const three = [8, 9, 10].map((id, i) => ({ id, name: `Phase ${i + 1}`, land_share_percent: 33.333, land_area_sqm: 0 }));
        const w = openPage(CompoundLandsIndex, props({ lands: three }), { stubs });
        expect(w.findAll('[data-test="split-area"]').map((c) => c.text().replace(/[^\d,.]/g, ''))).toEqual(['33,333', '33,333', '33,334']);
        expect(w.find('[data-test="split-total"]').text()).toContain('100,000');
    });
    it('says when the shares are exactly 100%, and warns when they are not', async () => {
        const w = openPage(CompoundLandsIndex, props(), { stubs });
        expect(w.find('[data-test="split-status"]').text()).toContain('100%');
        await w.findAll('[data-test="split-row"]')[0].find('input').setValue('80');
        expect(w.find('[data-test="split-status"]').text()).toContain('120%');
    });
    it('Save shares sends the id and share of every phase', async () => {
        const w = openPage(CompoundLandsIndex, props(), { stubs });
        await w.find('[data-test="save-split"]').trigger('click');
        expect(saved[0].url).toBe('/projects.compound-lands.split/5');
        expect(saved[0].data).toEqual({ shares: [{ id: 8, share: 60 }, { id: 9, share: 40 }] });
    });
    it('the split card appears only once the whole land is saved', () => {
        const w = openPage(CompoundLandsIndex, props({ wholeLand: null }), { stubs });
        expect(w.find('[data-test="split-card"]').exists()).toBe(false);
    });
    it('the total land area box shows the whole land area', () => {
        const w = openPage(CompoundLandsIndex, props(), { stubs });
        expect(w.find('[data-test="total-area"]').text()).toBe('100,000');
    });
    it('the chosen option card keeps its description readable (inherits the white text)', () => {
        const w = openPage(CompoundLandsIndex, props(), { stubs });
        const desc = w.find('[data-test="mode-whole"] span');
        expect(desc.attributes('style')).toContain('color: inherit');
    });
    it('phases are called phases, and carry no payment badge, in whole-land mode', () => {
        const w = openPage(CompoundLandsIndex, props(), { stubs });
        expect(w.text()).toContain('+ Add Phase');
        expect(w.text()).not.toContain('+ Add Land');
        expect(w.findAll('.mrp-badge--info')).toHaveLength(0);
        const own = openPage(CompoundLandsIndex, props({ project: { ...project, land_mode: 'per_phase' }, wholeLand: null }), { stubs });
        expect(own.text()).toContain('+ Add Land');
        expect(own.findAll('.mrp-badge--info')).toHaveLength(0);
    });
    it('phase rows show their share', () => {
        const w = openPage(CompoundLandsIndex, props(), { stubs });
        expect(w.text()).toContain('60% ·');
    });
    it('works in Arabic', () => {
        useAuthStore().locale = 'ar';
        const w = openPage(CompoundLandsIndex, props(), { stubs });
        expect(w.text()).toContain('كيف يتم شراء الأرض؟');
        expect(w.text()).not.toMatch(/Share of the land per phase|The whole land/);
    });
});

describe('a phase page in whole-land mode', () => {
    const land = { id: 8, name: 'Phase 1', land_share_percent: 60, land_area_sqm: 60000 };
    const editProps = (mode) => ({ project: { ...project, land_mode: mode }, land, sectionStatus: {} });
    it('explains the share instead of asking for the area', () => {
        const w = openPage(CompoundLandEdit, editProps('whole'), { stubs: { ProjectNav: true } });
        expect(w.find('[data-test="whole-notice"]').text()).toContain('60%');
        expect(w.find('input[placeholder="1000"]').exists()).toBe(false);
    });
    it('each-phase mode keeps the name and area boxes — and never a cost or payment terms', () => {
        const w = openPage(CompoundLandEdit, editProps('per_phase'), { stubs: { ProjectNav: true } });
        expect(w.find('[data-test="whole-notice"]').exists()).toBe(false);
        expect(w.find('input[placeholder="1000"]').exists()).toBe(true);
        expect(w.text()).not.toContain('Land Payment Terms');
    });
});

describe('Land & Setup list: shares table, land tile and where a phase leads', () => {
    it('the shares are a table with a row per phase, a total row, and the 100% badge apart from the Save button', () => {
        const w = openPage(CompoundLandsIndex, props(), { stubs });
        const card = w.find('[data-test="split-card"]');
        expect(card.findAll('thead th').map((th) => th.text())[0]).toBe('Phase');
        expect(card.findAll('tbody tr')).toHaveLength(2);
        expect(card.find('[data-test="split-total"]').text()).toContain('100%');
        expect(card.find('[data-test="split-total"]').text()).toContain('100,000');
        const footer = card.find('[data-test="split-status"]').element.parentElement;
        expect(footer.contains(card.find('[data-test="save-split"]').element)).toBe(true);
        expect(card.find('[data-test="split-status"]').element.contains(card.find('[data-test="save-split"]').element)).toBe(false);
    });
    it('the total row follows what is typed', async () => {
        const w = openPage(CompoundLandsIndex, props(), { stubs });
        await w.findAll('[data-test="split-row"]')[0].find('input').setValue('50');
        expect(w.find('[data-test="split-total"]').text()).toContain('90%');
        expect(w.find('[data-test="split-total"]').text()).toContain('90,000');
    });
    it('with one land split between phases the tile says so; with a land per phase it shows the number', () => {
        const w = openPage(CompoundLandsIndex, props(), { stubs });
        expect(w.find('[data-test="land-count"]').text()).toBe('1 land, split into 2 phases');
        const own = openPage(CompoundLandsIndex, props({ project: { ...project, land_mode: 'per_phase' }, wholeLand: null }), { stubs });
        expect(own.find('[data-test="land-count"]').text()).toBe('2');
    });
    it('there are no cost or expense tiles on this page any more', () => {
        const w = openPage(CompoundLandsIndex, props(), { stubs });
        expect(w.findAll('.mrp-kpi-row-4 .mrp-card')).toHaveLength(2);
        expect(w.text()).not.toContain('Governmental & setup expenses');
        expect(w.text()).not.toContain('Total land-stage cost');
    });
    it('whole-land mode: clicking a phase goes straight to its Land Use & Permits', async () => {
        const w = openPage(CompoundLandsIndex, props(), { stubs });
        await w.findAll('[data-test="phase-row"]')[0].trigger('click');
        expect(router.visit).toHaveBeenCalledWith('/projects.land-use.edit?project=5&phase=8');
    });
    it('land-per-phase mode: clicking a land opens its land page', async () => {
        const w = openPage(CompoundLandsIndex, props({ project: { ...project, land_mode: 'per_phase' }, wholeLand: null }), { stubs });
        await w.findAll('[data-test="phase-row"]')[0].trigger('click');
        expect(router.visit).toHaveBeenCalledWith('/projects.compound-lands.edit?0=5&1=8');
    });
});

describe('the phase page leads to Land Use & Permits, not to Buildings', () => {
    const land = { id: 8, name: 'Phase 1', land_share_percent: 60, land_area_sqm: 60000 };
    const editProps = (mode) => ({ project: { ...project, land_mode: mode }, land, sectionStatus: {} });
    const st = { ProjectNav: true };
    it('has no Manage Buildings button and no expenses section', () => {
        for (const mode of ['whole', 'per_phase']) {
            const w = openPage(CompoundLandEdit, editProps(mode), { stubs: st });
            expect(w.text()).not.toContain('Manage Buildings');
            expect(w.text()).not.toContain('Governmental & Setup Expenses');
        }
    });
    it('whole-land mode: a Next: Land Use & Permits link for this phase', () => {
        const w = openPage(CompoundLandEdit, editProps('whole'), { stubs: st });
        expect(w.find('[data-test="next-land-use"]').attributes('href')).toBe('/projects.land-use.edit?project=5&phase=8');
    });
    it('land-per-phase mode: Save and Next saves the name and area', async () => {
        const w = openPage(CompoundLandEdit, editProps('per_phase'), { stubs: st });
        await w.find('[data-test="save-next"]').trigger('click');
        expect(saved[0]).toMatchObject({ method: 'put', url: '/projects.compound-lands.update?0=5&1=8' });
        expect(saved[0].data).toEqual({ name: 'Phase 1', land_area_sqm: 60000 });
    });
});

describe('Land & Setup list: the way on', () => {
    it('has a Next link to Land Use & Permits of the first phase', () => {
        const w = openPage(CompoundLandsIndex, props(), { stubs });
        const next = w.find('[data-test="next-land-use"]');
        expect(next.text()).toContain('Land Use & Permits');
        expect(next.attributes('href')).toBe(`/projects.land-use.edit?project=5&phase=${lands[0].id}`);
    });
    it('has no Next link before there is a phase', () => {
        const w = openPage(CompoundLandsIndex, props({ wholeLand: null, lands: [] }), { stubs });
        expect(w.find('[data-test="next-land-use"]').exists()).toBe(false);
    });
});
