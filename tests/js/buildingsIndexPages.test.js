// ══════════════════════════════════════════════════════════════════
//  buildingsIndexPages.test.js
//
//  The Buildings list for a normal study (Buildings/Index) and for one
//  land of a compound (CompoundBuildings/Index). For both we check:
//   - the Land Use permit box: Permitted BUA / Used / Remaining per use (red when over)
//   - "Add Building" opens the pop-up, live area previews update, and
//     "Create & Continue" posts the right values to the right address
//   - there is no Building Type box any more (Stage 5)
//   - Delete asks first; clicking a building opens its structure page
//   - a single-building study cannot get a second building
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);
vi.mock('axios', () => ({ default: { post: vi.fn(), get: vi.fn() } }));

import axios from 'axios';
import { saved, router, openPage, resetRecorders, findButton, flushPromises } from './_pageHelpers.js';
import BuildingsIndex from '@/Pages/Projects/Buildings/Index.vue';
import CompoundBuildingsIndex from '@/Pages/Projects/CompoundBuildings/Index.vue';

const stubs = { ProjectNav: true };
const b = (o = {}) => ({ id: 1, name: 'Tower A', count: 1, plot_area_sqm: 500, total_plot_area_sqm: 500, footprint_sqm: 300, total_footprint_sqm: 300, unit_count: 40, ...o });

const PERMIT = {
    residential: { permit: 5000, used: 3200, left: 1800, over: false },
    commercial: { permit: null, used: 400, left: null, over: false },
    administrative: { permit: null, used: 0, left: null, over: false },
    medical: { permit: null, used: 0, left: null, over: false },
};

const SCREENS = [
    {
        label: 'Buildings (study)', page: BuildingsIndex,
        props: (o = {}) => ({ project: { id: 5, currency: 'EGP', setup_type: 'multi_building', project_types: ['residential', 'commercial'] }, permit: PERMIT, buildings: [b(), b({ id: 2, name: 'Villa Row', count: 6 })], sectionStatus: {}, ...o }),
        storeUrl: '/projects.buildings.store/5', editUrl: '/projects.buildings.edit?0=5&1=2', deleteUrl: '/projects.buildings.destroy?0=5&1=1',
    },
    {
        label: 'Compound buildings (one land)', page: CompoundBuildingsIndex,
        props: (o = {}) => ({ project: { id: 5, currency: 'EGP', setup_type: 'compound', project_types: ['residential', 'commercial'] }, land: { id: 8, name: 'North Parcel', land_area_sqm: 2000 }, permit: PERMIT, buildings: [b(), b({ id: 2, name: 'Villa Row', count: 6 })], sectionStatus: {}, ...o }),
        storeUrl: '/projects.compound-lands.buildings.store?0=5&1=8', editUrl: '/projects.compound-lands.buildings.edit?0=5&1=8&2=2', deleteUrl: '/projects.compound-lands.buildings.destroy?0=5&1=8&2=1',
    },
];

beforeEach(() => { resetRecorders(); axios.post.mockReset(); globalThis.confirm = vi.fn(() => true); });

describe.each(SCREENS)('$label', ({ page, props, storeUrl, editUrl, deleteUrl }) => {
    it('lists each building', () => {
        const w = openPage(page, props(), { stubs });
        ['Tower A', 'Villa Row', '× 6', '40 units'].forEach((x) => expect(w.text()).toContain(x));
    });

    it('shows the permit box by use: Permitted / Used / Remaining, and no limit when no permit is entered', () => {
        const w = openPage(page, props(), { stubs });
        const res = w.find('[data-test="permit-residential"]').text();
        expect(res).toContain('Permitted 5,000 m²');
        expect(res).toContain('Used 3,200 m²');
        expect(res).toContain('Remaining: 1,800 m²');
        const com = w.find('[data-test="permit-commercial"]').text();
        expect(com).toContain('Used 400 m²');
        expect(com).toContain('no limit');
        expect(w.find('[data-test="permit-medical"]').exists()).toBe(false);   // nothing used, no permit: not shown
        expect(w.text()).not.toContain('Allocated to Properties');
    });

    it('shows a use that is over its permit as "Over by"', () => {
        const w = openPage(page, props({ permit: { ...PERMIT, residential: { permit: 5000, used: 5600, left: -600, over: true } } }), { stubs });
        expect(w.find('[data-test="permit-residential"]').text()).toContain('Over by: 600 m²');
    });

    it('shows the empty message and an Add Building button', () => {
        const w = openPage(page, props({ buildings: [] }), { stubs });
        expect(w.find('.mrp-empty').exists()).toBe(true);
        expect(findButton(w, 'Add Property')).toBeTruthy();
    });

    it('clicking a building opens its structure page', async () => {
        const w = openPage(page, props(), { stubs });
        await w.findAll('.mrp-table-row--link')[1].trigger('click');
        expect(router.visit).toHaveBeenCalledWith(editUrl);
    });

    it('Delete asks first and deletes that building without opening it', async () => {
        const w = openPage(page, props(), { stubs });
        await w.findAll('button[title="Delete"]')[0].trigger('click');
        expect(globalThis.confirm).toHaveBeenCalled();
        expect(router.delete).toHaveBeenCalledWith(deleteUrl);
        expect(router.visit).not.toHaveBeenCalled();
    });

    it('Delete answered No deletes nothing', async () => {
        globalThis.confirm = vi.fn(() => false);
        const w = openPage(page, props(), { stubs });
        await w.findAll('button[title="Delete"]')[0].trigger('click');
        expect(router.delete).not.toHaveBeenCalled();
    });

    it('Add Building starts with Count 1 and 60% permitted construction', async () => {
        const w = openPage(page, props(), { stubs });
        await findButton(w, 'Add Property').trigger('click');
        expect(w.find('input[type="number"][min="1"]').element.value).toBe('1');
        expect(w.find('input[max="100"]').element.value).toBe('60');
    });

    it('live previews: plot 500 × 4 buildings at 60% = 2,000 plot / 300 each / 1,200 construction', async () => {
        const w = openPage(page, props(), { stubs });
        await findButton(w, 'Add Property').trigger('click');
        await w.find('input[step="0.01"][min="0.01"]:not([max])').setValue('500');
        await w.find('input[type="number"][min="1"]').setValue('4');
        const txt = w.text();
        expect(txt).toContain('2,000 m²');
        expect(txt).toContain('300 m²');
        expect(txt).toContain('1,200 m²');
    });

    it('Create & Continue posts the building to the right address', async () => {
        const w = openPage(page, props(), { stubs });
        await findButton(w, 'Add Property').trigger('click');
        await w.find('input[type="text"]').setValue('Villa Type B');
        await w.find('input[step="0.01"][min="0.01"]:not([max])').setValue('350');
        await w.find('input[type="number"][min="1"]').setValue('10');
        await findButton(w, 'Create & Continue').trigger('click');
        expect(saved).toHaveLength(1);
        expect(saved[0].method).toBe('post');
        expect(saved[0].url).toBe(storeUrl);
        expect(saved[0].data).toMatchObject({ name: 'Villa Type B', categories: ['residential'], plot_area_sqm: 350, count: 10, permitted_construction_percent: 60 });
    });

    it('Cancel saves nothing; opening again starts from defaults', async () => {
        const w = openPage(page, props(), { stubs });
        await findButton(w, 'Add Property').trigger('click');
        await w.find('input[type="text"]').setValue('Draft name');
        await findButton(w, 'Cancel').trigger('click');
        expect(saved).toHaveLength(0);
        await findButton(w, 'Add Property').trigger('click');
        expect(w.find('input[type="text"]').element.value).toBe('');
    });

    it('Add Property asks for the uses: one is chosen, more can be added, the last one stays', async () => {
        const w = openPage(page, props(), { stubs });
        await findButton(w, 'Add Property').trigger('click');
        expect(w.find('[data-test="add-use-residential"]').attributes('aria-pressed')).toBe('true');
        expect(w.find('[data-test="add-use-medical"]').exists()).toBe(false);   // only the study's own uses
        await w.find('[data-test="add-use-commercial"]').trigger('click');
        await w.find('[data-test="add-use-residential"]').trigger('click');
        await w.find('[data-test="add-use-commercial"]').trigger('click');       // would leave none
        await w.find('input[type="text"]').setValue('Mixed Tower');
        await w.find('input[step="0.01"][min="0.01"]:not([max])').setValue('500');
        await findButton(w, 'Create & Continue').trigger('click');
        expect(saved[0].data.categories).toEqual(['commercial']);
    });

    it('shows a server error under the plot area box', async () => {
        const w = openPage(page, props(), { stubs });
        await findButton(w, 'Add Property').trigger('click');
        w.vm.$.setupState.form.setError('plot_area_sqm', 'Plot is larger than the remaining land.');
        await w.vm.$nextTick();
        expect(w.text()).toContain('Plot is larger than the remaining land.');
    });

    it('there is no Building Type box or link in the Add Property window', async () => {
        const w = openPage(page, props(), { stubs });
        await findButton(w, 'Add Property').trigger('click');
        expect(w.text()).not.toContain('Building Type');
        expect(w.find('select').exists()).toBe(false);
    });
});

describe('Buildings (study) — single building rule', () => {
    const single = (n) => ({
        project: { id: 5, currency: 'EGP', setup_type: 'single_building', project_types: ['residential'] }, permit: PERMIT,
        buildings: n ? [b()] : [], sectionStatus: {},
    });

    it('once the one building exists there is no Add Building button', () => {
        const w = openPage(BuildingsIndex, single(1), { stubs });
        expect(findButton(w, 'Add Property')).toBeFalsy();
    });

    it('before it exists the Add Building button is there', () => {
        expect(findButton(openPage(BuildingsIndex, single(0), { stubs }), 'Add Property')).toBeTruthy();
    });
});

describe('Properties: the way on', () => {
    const phased = (o = {}) => ({ project: { id: 5, currency: 'EGP', setup_type: 'compound' }, land: { id: 8, name: 'Phase 1', land_area_sqm: 2000 }, permit: PERMIT, buildings: [], sectionStatus: {}, phases: [{ id: 8, name: 'Phase 1' }, { id: 9, name: 'Phase 2' }], nextPhaseId: 9, ...o });
    it('a single building study goes on to Land Cost', () => {
        const w = openPage(BuildingsIndex, { project: { id: 5, currency: 'EGP', setup_type: 'multi_building', project_types: ['residential'] }, permit: PERMIT, buildings: [], sectionStatus: {} }, { stubs });
        expect(w.find('[data-test="next"]').attributes('href')).toBe('/projects.land-cost.edit/5');
        expect(w.find('[data-test="next"]').text()).toContain('Land Cost');
    });
    it('a phase goes on to the next phase\'s properties', () => {
        const w = openPage(CompoundBuildingsIndex, phased(), { stubs });
        expect(w.find('[data-test="next"]').attributes('href')).toBe('/projects.compound-lands.buildings.index?0=5&1=9');
        expect(w.find('[data-test="next"]').text()).toContain('next phase');
    });
    it('the last phase goes on to Land Cost', () => {
        const w = openPage(CompoundBuildingsIndex, phased({ nextPhaseId: null }), { stubs });
        expect(w.find('[data-test="next"]').attributes('href')).toBe('/projects.land-cost.edit/5');
    });
    it('shows a switcher between the phases with the open one marked', () => {
        const w = openPage(CompoundBuildingsIndex, phased(), { stubs });
        const links = w.findAll('[data-test="phase-link"]');
        expect(links.map((l) => l.text())).toEqual(['Phase 1', 'Phase 2']);
        expect(links[0].classes()).toContain('mrp-btn--primary');
        expect(links[1].attributes('href')).toBe('/projects.compound-lands.buildings.index?0=5&1=9');
    });
    it('shows no switcher when there is only one phase', () => {
        const w = openPage(CompoundBuildingsIndex, phased({ phases: [{ id: 8, name: 'Phase 1' }], nextPhaseId: null }), { stubs });
        expect(w.find('[data-test="phase-switcher"]').exists()).toBe(false);
    });
});

describe('Properties rows on a phone', () => {
    it.each([
        ['study', BuildingsIndex, { project: { id: 5, currency: 'EGP', setup_type: 'multi_building', project_types: ['residential', 'commercial'] }, permit: PERMIT, buildings: [b()], sectionStatus: {} }],
        ['phase', CompoundBuildingsIndex, { project: { id: 5, currency: 'EGP', setup_type: 'compound' }, land: { id: 8, name: 'P', land_area_sqm: 2000 }, permit: PERMIT, buildings: [b()], sectionStatus: {} }],
    ])('%s row can wrap and keeps its three actions together', (_n, page, props) => {
        const w = openPage(page, props, { stubs });
        expect(w.find('[data-test="property-row"]').attributes('style')).toContain('flex-wrap: wrap');
        const actions = w.find('[data-test="property-actions"]');
        expect(actions.find('[data-test="save-to-bank"]').exists()).toBe(true);
        expect(actions.find('button[title="Delete"]').exists()).toBe(true);
    });
});
