// ══════════════════════════════════════════════════════════════════
//  landPages.test.js
//
//  Land & Setup screens — the land AREA only (what the land costs and how it
//  is paid is the Land Cost step: see landCostPage.test.js):
//   - Single/multi-building land form (Projects/Land/Edit)
//   - Compound lands list with the "Add Land" pop-up (CompoundLands/Index)
//   - One compound land's edit form (CompoundLands/Edit)
//  We type amounts, click Save and check the request that is sent.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);

import { saved, router, openPage, resetRecorders, findButton } from './_pageHelpers.js';
import LandEdit from '@/Pages/Projects/Land/Edit.vue';
import CompoundLandEdit from '@/Pages/Projects/CompoundLands/Edit.vue';
import CompoundLandsIndex from '@/Pages/Projects/CompoundLands/Index.vue';

beforeEach(() => { resetRecorders(); globalThis.confirm = vi.fn(() => true); });

const project = { id: 5, name: 'Palm', currency: 'EGP', start_month: '2026-01', setup_type: 'single_building' };
const stubs = { ProjectNav: true };
const common = { project, sectionStatus: {} };

describe.each([
    ['Land & Setup form (single/multi building)', LandEdit, { ...common, land: null }, 'projects.land.update/5', 'Save and Next'],
    ['Compound land edit form', CompoundLandEdit, { ...common, land: { id: 8, name: 'North Parcel', land_area_sqm: 1000 } }, 'projects.compound-lands.update?0=5&1=8', null],
])('%s', (label, page, props, url, saveText) => {
    const saveButton = (w) => findButton(w, saveText ?? 'Save');

    it('Save sends a PUT with the area only — no cost and no payment terms', async () => {
        const w = openPage(page, props, { stubs });
        await w.find('input[type="number"][step="0.01"]').setValue('2500');
        await saveButton(w).trigger('click');
        expect(saved).toHaveLength(1);
        expect(saved[0].method).toBe('put');
        expect(saved[0].url).toContain('/projects.');
        expect(saved[0].data.land_area_sqm).toBe(2500);
        expect(saved[0].data.total_land_cost).toBeUndefined();
        expect(saved[0].data.payment_mode).toBeUndefined();
        expect(saved[0].data.land_purchase_month_offset).toBeUndefined();
    });

    it('has no money box and no payment terms, and says where the cost is set', () => {
        const w = openPage(page, props, { stubs });
        expect(w.findAll('input[inputmode="decimal"]')).toHaveLength(0);
        expect(w.text()).not.toContain('Payment Terms');
        expect(w.text()).not.toContain('Total Land Cost');
        expect(w.text()).toContain('Land Cost');
    });

    it('shows a server error under the area', async () => {
        const w = openPage(page, props, { stubs });
        w.vm.$.setupState.form.setError('land_area_sqm', 'The land space must be more than zero.');
        await w.vm.$nextTick();
        expect(w.text()).toContain('The land space must be more than zero.');
    });

    it('the Save button is disabled and says Saving… while sending', async () => {
        const w = openPage(page, props, { stubs });
        w.vm.$.setupState.form.processing = true;
        await w.vm.$nextTick();
        expect(findButton(w, 'Saving').attributes('disabled')).toBeDefined();
    });
});

describe('Land & Setup form with a saved land', () => {
    const land = { land_area_sqm: 800 };

    it('opens with the saved area', () => {
        const w = openPage(LandEdit, { ...common, land }, { stubs });
        expect(w.find('input[type="number"][step="0.01"]').element.value).toBe('800');
        expect(w.find('[data-test="cost-later"]').exists()).toBe(true);
    });

    it('Save sends the area to the land page', async () => {
        const w = openPage(LandEdit, { ...common, land }, { stubs });
        await findButton(w, 'Save and Next').trigger('click');
        expect(saved[0]).toMatchObject({ method: 'put', url: '/projects.land.update/5' });
        expect(saved[0].data).toEqual({ land_area_sqm: 800 });
    });
});

describe('Compound land edit form', () => {
    it('sends the name and the area', async () => {
        const w = openPage(CompoundLandEdit, { ...common, project: { ...project, setup_type: 'compound', land_mode: 'per_phase' }, land: { id: 8, name: 'North Parcel', land_area_sqm: 1000 } }, { stubs });
        await w.find('input[type="text"]').setValue('North');
        await w.find('input[type="number"][step="0.01"]').setValue('1100');
        await findButton(w, 'Save and Next').trigger('click');
        expect(saved[0]).toMatchObject({ method: 'put', url: '/projects.compound-lands.update?0=5&1=8' });
        expect(saved[0].data).toEqual({ name: 'North', land_area_sqm: 1100 });
    });

    it('with one whole land the phase only shows its share and has no boxes', () => {
        const w = openPage(CompoundLandEdit, { ...common, project: { ...project, setup_type: 'compound', land_mode: 'whole' }, land: { id: 8, name: 'Phase 1', land_share_percent: 60, land_area_sqm: 60000 } }, { stubs });
        expect(w.find('[data-test="whole-notice"]').text()).toContain('60%');
        expect(w.find('[data-test="whole-notice"]').text()).toContain('60,000');
        expect(w.find('input[type="number"]').exists()).toBe(false);
        expect(w.find('[data-test="next-land-use"]').exists()).toBe(true);
    });
});

describe('Compound lands list', () => {
    const lands = [
        { id: 1, name: 'North Parcel', land_share_percent: null, land_area_sqm: 1000 },
        { id: 2, name: 'South Parcel', land_share_percent: null, land_area_sqm: 2000 },
    ];
    const props = { project: { ...project, setup_type: 'compound', land_mode: 'per_phase' }, lands, wholeLand: null, modeLock: null, totalArea: 3000, sectionStatus: {} };

    it('shows each land with its area and the total area, and no cost', () => {
        const w = openPage(CompoundLandsIndex, props, { stubs });
        ['North Parcel', 'South Parcel', '1,000 m²', '2,000 m²'].forEach((x) => expect(w.text()).toContain(x));
        expect(w.find('[data-test="total-area"]').text()).toBe('3,000');
        expect(w.text()).not.toContain('Total Land Cost');
        expect(w.text()).not.toContain('EGP');
    });

    it('shows the empty message with an Add Land button', () => {
        const w = openPage(CompoundLandsIndex, { ...props, lands: [], totalArea: 0 }, { stubs });
        expect(w.text()).toContain('No lands yet');
        expect(findButton(w, 'Add Land')).toBeTruthy();
    });

    it('clicking a land opens its edit page', async () => {
        const w = openPage(CompoundLandsIndex, props, { stubs });
        await w.findAll('[data-test="phase-row"]')[1].trigger('click');
        expect(router.visit).toHaveBeenCalledWith('/projects.compound-lands.edit?0=5&1=2');
    });

    it('Add Land → fill the pop-up → Save posts the name and the area only', async () => {
        const w = openPage(CompoundLandsIndex, props, { stubs });
        await findButton(w, 'Add Land').trigger('click');
        await w.find('input[type="text"].mrp-input').setValue('East Parcel');
        await w.find('input[type="number"]').setValue('1500');
        await findButton(w, 'Create & Continue').trigger('click');
        expect(saved).toHaveLength(1);
        expect(saved[0]).toMatchObject({ method: 'post', url: '/projects.compound-lands.store/5' });
        expect(saved[0].data).toEqual({ name: 'East Parcel', land_area_sqm: 1500 });
    });

    it('Cancel in the pop-up saves nothing', async () => {
        const w = openPage(CompoundLandsIndex, props, { stubs });
        await findButton(w, 'Add Land').trigger('click');
        await findButton(w, 'Cancel').trigger('click');
        expect(saved).toHaveLength(0);
    });

    it('Delete asks first, deletes that land and does not open it', async () => {
        const w = openPage(CompoundLandsIndex, props, { stubs });
        await w.findAll('button[title="Delete"]')[0].trigger('click');
        expect(globalThis.confirm).toHaveBeenCalled();
        expect(router.delete).toHaveBeenCalledTimes(1);
        expect(router.visit).not.toHaveBeenCalled();
    });

    it('Delete answered No deletes nothing', async () => {
        globalThis.confirm = vi.fn(() => false);
        const w = openPage(CompoundLandsIndex, props, { stubs });
        await w.findAll('button[title="Delete"]')[0].trigger('click');
        expect(router.delete).not.toHaveBeenCalled();
    });
});
