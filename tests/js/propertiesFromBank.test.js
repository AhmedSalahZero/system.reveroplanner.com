// ══════════════════════════════════════════════════════════════════
//  propertiesFromBank.test.js
//
//  Stage 4: properties inside a project. The Add-from-Property-Bank pop-up, the
//  Save-to-Property-Bank button, the renamed "Properties" wording, and
//  the Service & Common Areas page using the properties' real areas.
//  There is no plot-vs-land advice any more: the limit is the building area
//  (BUA) of each use against the Land Use permit, checked on the server when it is saved
//  (the refusal appears in the pop-up).
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);

import { saved, router, openPage, resetRecorders } from './_pageHelpers.js';
import BuildingsIndex from '@/Pages/Projects/Buildings/Index.vue';
import CompoundBuildingsIndex from '@/Pages/Projects/CompoundBuildings/Index.vue';
import LandUseEdit from '@/Pages/Projects/LandUse/Edit.vue';
import { getStudySteps } from '@/Utils/studySteps';
import { useAuthStore } from '@/stores/useAuthStore';

beforeEach(() => { resetRecorders(); });

const villa = { id: 3, name: 'Villa Super', categories: ['residential'], plot_area_sqm: 500, footprint_sqm: 300, unit_count: 1 };

const project = { id: 5, name: 'Palm', setup_type: 'multi_building', project_types: ['residential'] };
const stubs = { ProjectNav: true };
const base = {
    project, permit: {}, buildings: [], sectionStatus: {},
    bankTemplates: [villa],
};
const withBuilding = { ...base, buildings: [{ id: 9, name: 'Villa A', plot_area_sqm: 500, count: 2, total_plot_area_sqm: 1000, footprint_sqm: 300, total_footprint_sqm: 600, floor_count: 2, unit_count: 4 }] };

describe('Properties list (study)', () => {
    it('uses the word Properties and offers Add from Property Bank', () => {
        const w = openPage(BuildingsIndex, base, { stubs });
        expect(w.text()).toContain('Properties');
        expect(w.find('[data-test="open-bank"]').exists()).toBe(true);
    });
    it('the pop-up posts the chosen design with its copies, and shows no plot-vs-land warning', async () => {
        const w = openPage(BuildingsIndex, base, { stubs });
        await w.find('[data-test="open-bank"]').trigger('click');
        expect(w.find('[data-test="bank-add"]').attributes('disabled')).toBeDefined();
        await w.find('[data-test="bank-select"]').setValue(3);
        await w.find('[data-test="bank-count"]').setValue(10);
        expect(w.find('[data-test="fit-box"]').exists()).toBe(false);
        await w.find('[data-test="bank-add"]').trigger('click');
        expect(saved[0].method).toBe('post');
        expect(saved[0].url).toContain('projects.buildings.from-bank');
        expect(saved[0].data).toEqual({ property_bank_id: 3, count: 10 });
    });
    it('a refusal for going over the permit is shown inside the pop-up', async () => {
        const w = openPage(BuildingsIndex, base, { stubs });
        await w.find('[data-test="open-bank"]').trigger('click');
        const picker = w.findComponent({ name: 'BankPicker' });
        picker.vm.$.setupState.form.setError('permit', 'Residential: 5,600 m² built, 5,000 m² permitted.');
        await w.vm.$nextTick();
        expect(w.find('[data-test="permit-error"]').text()).toContain('5,600 m² built');
    });
    it('an empty bank points to the Property Bank instead of a dead end', async () => {
        const w = openPage(BuildingsIndex, { ...base, bankTemplates: [] }, { stubs });
        await w.find('[data-test="open-bank"]').trigger('click');
        expect(w.find('[data-test="bank-empty"]').exists()).toBe(true);
    });
    it('Save to Property Bank posts for that property', async () => {
        const w = openPage(BuildingsIndex, withBuilding, { stubs });
        await w.find('[data-test="save-to-bank"]').trigger('click');
        expect(router.post).toHaveBeenCalled();
        expect(String(router.post.mock.calls[0][0])).toContain('projects.buildings.to-bank');
    });
});

describe('Properties list (phase)', () => {
    const land = { id: 4, name: 'Phase 1', land_area_sqm: 60000 };
    it('posts to the phase address', async () => {
        const w = openPage(CompoundBuildingsIndex, { ...base, project: { ...project, setup_type: 'compound' }, land }, { stubs });
        await w.find('[data-test="open-bank"]').trigger('click');
        await w.find('[data-test="bank-select"]').setValue(3);
        await w.find('[data-test="bank-add"]').trigger('click');
        expect(saved[0].url).toContain('projects.compound-lands.buildings.from-bank');
    });
});

describe('study steps wording', () => {
    it('the step is now called Properties', () => {
        expect(getStudySteps({}).find((s) => s.key === 'buildings').label).toBe('Properties');
    });
});

describe('Land Use & Permits shares the service land by the properties real areas', () => {
    const project2 = { id: 8, name: 'T', currency: 'EGP', setup_type: 'single_building' };
    const rows = [
        { category: 'residential', land_share_percent: 60, construction_percent: 50, max_floors: 4, count_basements: false, count_roofs: false, planned_bua: 1, planned_sellable: 1 },
        { category: 'commercial', land_share_percent: 30, construction_percent: 50, max_floors: 4, count_basements: false, count_roofs: false, planned_bua: null, planned_sellable: null },
        { category: 'service', land_share_percent: 10, construction_percent: null, max_floors: null, count_basements: false, count_roofs: false, planned_bua: null, planned_sellable: null },
    ];
    const props = {
        project: project2, landArea: 100000, phases: [], phaseId: null, rows, suggested: ['residential', 'commercial'], allowed: ['residential', 'commercial', 'service'],
        defaultBasis: 'sellable_area', fromProperties: { residential: { bua: 120000, sellable: 90000 } }, sectionStatus: {},
    };
    it('shows the property figure with a label, and a box only for the activity without properties', () => {
        const w = openPage(LandUseEdit, props, { stubs });
        expect(w.findAll('[data-test="from-properties"]')).toHaveLength(1);
        expect(w.findAll('[data-test="measure-row"]')).toHaveLength(2);
    });
    it('shows no label for an activity without properties', () => {
        const w = openPage(LandUseEdit, { ...props, fromProperties: {} }, { stubs });
        expect(w.find('[data-test="from-properties"]').exists()).toBe(false);
    });
    it('works in Arabic', () => {
        useAuthStore().locale = 'ar';
        const w = openPage(LandUseEdit, props, { stubs });
        expect(w.text()).toContain('من عقاراتك');
        useAuthStore().locale = 'en';
    });
});
