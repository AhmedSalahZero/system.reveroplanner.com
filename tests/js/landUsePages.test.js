// ══════════════════════════════════════════════════════════════════
//  landUsePages.test.js
//
//  Land Use & Permits: the permit arithmetic (Utils/landUse.js), the
//  screen (Projects/LandUse/Edit), its Arabic version and its place in
//  the study steps. Worked example used throughout: 100,000 m² of land,
//  Residential 50% -> 50,000 m², 60% construction -> 30,000 m² on the
//  ground, 4 floors -> 120,000 m² of building area.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);

import { saved, router, openPage, resetRecorders, findButton } from './_pageHelpers.js';
import LandUseEdit from '@/Pages/Projects/LandUse/Edit.vue';
import { permitFor, totalShare, shareStatus, defaultRows, fmtArea, isOptionalCategory, rowsMissingPermit } from '@/Utils/landUse';
import { getStudySteps, activeStepKey } from '@/Utils/studySteps';
import { useAuthStore } from '@/stores/useAuthStore';

beforeEach(() => { resetRecorders(); });

const project = { id: 5, name: 'Palm', currency: 'EGP', start_month: '2026-01', setup_type: 'single_building' };
const stubs = { ProjectNav: true };
const row = (o = {}) => ({ category: 'residential', land_share_percent: 50, construction_percent: 60, max_floors: 4, max_bua: null, count_basements: false, count_roofs: false, ...o });
const base = { project, landArea: 100000, phases: [], phaseId: null, rows: [], suggested: ['residential', 'commercial'], sectionStatus: {} };

describe('permit arithmetic', () => {
    it('the worked example: 100,000 m² x 50% x 60% x 4 floors = 120,000 m²', () => {
        const p = permitFor(100000, row());
        expect(p.landSqm).toBe(50000);
        expect(p.footprint).toBe(30000);
        expect(p.permitBua).toBe(120000);
    });
    it('an old typed maximum BUA is ignored: BUA is always footprint x floors', () => {
        expect(permitFor(100000, row({ max_bua: 90000 })).permitBua).toBe(120000);
    });
    it('only Service & Common Areas may skip construction % and floors', () => {
        expect(isOptionalCategory('service')).toBe(true);
        expect(isOptionalCategory('residential')).toBe(false);
        const rows = [row(), row({ category: 'commercial', max_floors: null }), row({ category: 'medical', construction_percent: 0 }), row({ category: 'service', construction_percent: null, max_floors: null })];
        expect(rowsMissingPermit(rows).map((r) => r.category)).toEqual(['commercial', 'medical']);
    });
    it('missing numbers give null (not a wrong zero)', () => {
        expect(permitFor(100000, row({ land_share_percent: '' })).landSqm).toBeNull();
        expect(permitFor(100000, row({ construction_percent: null })).footprint).toBeNull();
        expect(permitFor(100000, row({ max_floors: null })).permitBua).toBeNull();
        expect(permitFor(null, row()).landSqm).toBeNull();
    });
    it('totals and status: exactly 100 is ok, less is short, more is over', () => {
        expect(totalShare([row({ land_share_percent: 60 }), row({ category: 'commercial', land_share_percent: 40 })])).toBe(100);
        expect(shareStatus([row({ land_share_percent: 60 })])).toEqual({ state: 'short', total: 60, diff: 40 });
        expect(shareStatus([row({ land_share_percent: 70 }), row({ category: 'commercial', land_share_percent: 50 })])).toEqual({ state: 'over', total: 120, diff: 20 });
        expect(shareStatus([row({ land_share_percent: 100 })]).state).toBe('ok');
    });
    it('default rows share the land equally and always add up to 100', () => {
        expect(defaultRows([]).length).toBe(0);
        expect(defaultRows(['residential', 'commercial', 'medical']).map((r) => r.land_share_percent)).toEqual([33.34, 33.33, 33.33]);
        expect(totalShare(defaultRows(['residential', 'commercial', 'medical']))).toBe(100);
        expect(defaultRows(['residential', 'bogus']).length).toBe(1);
    });
    it('formats areas with commas', () => { expect(fmtArea(120000)).toBe('120,000'); });
});

describe('Land Use & Permits screen: rules', () => {
    it('has no Maximum BUA box any more, and says how BUA is worked out', () => {
        const w = openPage(LandUseEdit, { ...base, rows: [row()] }, { stubs });
        expect(w.text()).not.toContain('Maximum BUA');
        expect(w.find('[data-test="sentence"]').text()).toContain('Over 4 floors');
    });
    it('shows a note that another activity is added in Study Info, with a link', () => {
        const w = openPage(LandUseEdit, { ...base, rows: [row()] }, { stubs });
        expect(w.find('[data-test="activity-note"]').text()).toContain('Study Info');
        expect(w.find('[data-test="activity-note"] a').attributes('href')).toBe('/projects.edit/5');
    });
    it('construction % and floors are marked required, except on Service & Common Areas', () => {
        const w = openPage(LandUseEdit, { ...base, rows: [row(), row({ category: 'service', construction_percent: null, max_floors: null })] }, { stubs });
        const rows = w.findAll('[data-test="land-use-row"]');
        expect(rows[0].text()).toMatch(/Maximum floors \*/);
        expect(rows[1].text()).not.toMatch(/Maximum floors \*/);
    });
    it('says "On 1 floor" for a single floor and "Over N floors" for more', () => {
        const one = openPage(LandUseEdit, { ...base, rows: [row({ max_floors: 1 })] }, { stubs });
        expect(one.text()).toContain('On 1 floor the permit allows');
        expect(one.text()).not.toContain('Over 1 floors');
        const six = openPage(LandUseEdit, { ...base, rows: [row({ max_floors: 6 })] }, { stubs });
        expect(six.text()).toContain('Over 6 floors the permit allows');
    });
    it('server errors for floors are shown under the box', async () => {
        const w = openPage(LandUseEdit, { ...base, rows: [row({ max_floors: null })] }, { stubs });
        w.vm.$.setupState.form.setError('rows.0.max_floors', 'Maximum floors is required.');
        await w.vm.$nextTick();
        expect(w.text()).toContain('Maximum floors is required.');
    });
});

describe('Land Use & Permits screen', () => {
    it('starts with one row per project category sharing the land equally', () => {
        const w = openPage(LandUseEdit, base, { stubs });
        expect(w.findAll('[data-test="land-use-row"]')).toHaveLength(2);
        expect(w.find('[data-test="share-status"]').text()).toContain('100%');
    });
    it('shows the plain sentence with the worked-example numbers', () => {
        const w = openPage(LandUseEdit, { ...base, rows: [row()] }, { stubs });
        const s = w.find('[data-test="sentence"]').text();
        expect(s).toContain('50,000 m²');
        expect(s).toContain('30,000 m²');
        expect(s).toContain('120,000 m²');
    });
    it('typing a new share updates the sentence and the warning at once', async () => {
        const w = openPage(LandUseEdit, { ...base, rows: [row()] }, { stubs });
        await w.find('input[step="0.01"][max="100"]').setValue('30');
        expect(w.find('[data-test="sentence"]').text()).toContain('30,000 m²');
        expect(w.find('[data-test="share-status"]').text()).toContain('70%');
    });
    it('warns when shares go over 100% but still lets you save', async () => {
        const w = openPage(LandUseEdit, { ...base, rows: [row({ land_share_percent: 80 }), row({ category: 'commercial', land_share_percent: 40 })] }, { stubs });
        expect(w.find('[data-test="share-status"]').text()).toContain('120%');
        await findButton(w, 'Save').trigger('click');
        expect(saved).toHaveLength(1);
    });
    it('offers only the chosen project types and Service & Common Areas, and Add puts in the land that is left', async () => {
        const w = openPage(LandUseEdit, { ...base, allowed: ['residential', 'commercial', 'service'], rows: [row({ land_share_percent: 70 })] }, { stubs });
        const adds = w.findAll('[data-test="add-activity"]');
        expect(adds.map((b) => b.text())).not.toContain('+ Residential');
        expect(adds.map((b) => b.text())).not.toContain('+ Administrative');
        expect(adds.map((b) => b.text())).not.toContain('+ Medical');
        expect(adds).toHaveLength(2);
        await findButton(w, 'Service & Common Areas').trigger('click');
        expect(w.findAll('[data-test="land-use-row"]')).toHaveLength(2);
        expect(w.text()).toContain('Roads, green areas');
        expect(w.find('[data-test="share-status"]').text()).toContain('100%');
    });
    it('the add buttons use a real button style, and the tick boxes are big with their label beside them', () => {
        const w = openPage(LandUseEdit, { ...base, rows: [row()] }, { stubs });
        w.findAll('[data-test="add-activity"]').forEach((b) => expect(b.classes()).toContain('mrp-btn--outline'));
        const box = w.find('input[type="checkbox"]');
        expect(box.attributes('style')).toContain('width: 20px');
        expect(box.element.closest('label').textContent).toContain('Basements count');
    });
    it('Remove takes an activity out', async () => {
        const w = openPage(LandUseEdit, { ...base, rows: [row(), row({ category: 'commercial' })] }, { stubs });
        await w.findAll('[data-test="land-use-row"]')[0].find('button').trigger('click');
        expect(w.findAll('[data-test="land-use-row"]')).toHaveLength(1);
    });
    it('Save sends a PUT with the rows, including the basement and roof switches', async () => {
        const w = openPage(LandUseEdit, { ...base, rows: [row()] }, { stubs });
        const boxes = w.findAll('input[type="checkbox"]');
        await boxes[0].setValue(true);
        await findButton(w, 'Save').trigger('click');
        expect(saved[0].method).toBe('put');
        expect(saved[0].url).toContain('projects.land-use.update');
        expect(saved[0].data.rows[0]).toMatchObject({ category: 'residential', land_share_percent: 50, count_basements: true, count_roofs: false });
    });
    it('with no land entered it says so and points to Land & Setup instead of a dead end', () => {
        const w = openPage(LandUseEdit, { ...base, landArea: null }, { stubs });
        expect(w.find('[data-test="no-land"]').exists()).toBe(true);
        expect(w.find('[data-test="land-use-row"]').exists()).toBe(false);
        expect(w.find('a[href="/projects.land.edit/5"]').exists()).toBe(true);
    });
    it('a project with phases shows phase buttons and switching asks for that phase', async () => {
        const phased = { ...base, project: { ...project, setup_type: 'compound' }, phases: [{ id: 8, name: 'Phase 1' }, { id: 9, name: 'Phase 2' }], phaseId: 8, rows: [row()] };
        const w = openPage(LandUseEdit, phased, { stubs });
        await findButton(w, 'Phase 2').trigger('click');
        expect(router.get).toHaveBeenCalledWith('/projects.land-use.edit/5', { phase: 9 }, expect.anything());
        await findButton(w, 'Save').trigger('click');
        expect(saved[0].url).toContain('phase=8');
    });
    it('works in Arabic', () => {
        useAuthStore().locale = 'ar';
        const w = openPage(LandUseEdit, { ...base, rows: [row()] }, { stubs });
        expect(w.text()).toContain('توزيع الأرض');
        expect(w.find('[data-test="sentence"]').text()).toContain('م²');
        expect(w.text()).not.toMatch(/Share of the land|Permitted construction/);
    });
});

describe('Land Use & Permits screen: sharing the service land', () => {
    const rows3 = () => [row({ land_share_percent: 60 }), row({ category: 'commercial', land_share_percent: 30 }), row({ category: 'service', land_share_percent: 10, construction_percent: null, max_floors: null })];
    const withService = (o = {}) => ({ ...base, rows: rows3(), allowed: ['residential', 'commercial', 'service'], defaultBasis: 'land_area', fromProperties: {}, ...o });
    const save = async (w) => { await findButton(w, 'Save and Next').trigger('click'); return saved[saved.length - 1]; };

    it('says how much land the service areas take and offers the four ways to share it', () => {
        const w = openPage(LandUseEdit, withService(), { stubs });
        expect(w.find('[data-test="service-sentence"]').text()).toContain('10,000');
        expect(w.find('[data-test="service-sentence"]').text()).toContain('100,000');
        expect(w.findAll('[data-test="default-basis"]')).toHaveLength(4);
    });
    it('always shows Service & Common Areas after the sold activities, even when it was saved first', () => {
        const first = [row({ category: 'service', land_share_percent: 10, construction_percent: null, max_floors: null }), row({ category: 'commercial', land_share_percent: 60 }), row({ category: 'medical', land_share_percent: 30 })];
        const w = openPage(LandUseEdit, withService({ rows: first }), { stubs });
        const titles = w.findAll('[data-test="land-use-row"]').map((c) => c.find('.mrp-form-section__title').text());
        expect(titles).toEqual(['Commercial', 'Medical', 'Service & Common Areas']);
    });
    it('removing a row after the order changed removes the right one', async () => {
        const first = [row({ category: 'service', land_share_percent: 10, construction_percent: null, max_floors: null }), row({ category: 'commercial', land_share_percent: 90 })];
        const w = openPage(LandUseEdit, withService({ rows: first }), { stubs });
        await w.findAll('[data-test="land-use-row"]')[0].find('button.mrp-link-btn').trigger('click');   // the first one on screen = Commercial
        const put = await (async () => { await findButton(w, 'Save and Next').trigger('click'); return saved[saved.length - 1]; })();
        expect(put.data.rows.map((r) => r.category)).toEqual(['service']);
    });
    it('is not shown without service land or without a sold activity', () => {
        expect(openPage(LandUseEdit, { ...base, rows: [row({ land_share_percent: 100 })] }, { stubs }).find('[data-test="service-card"]').exists()).toBe(false);
        expect(openPage(LandUseEdit, withService({ rows: [row({ category: 'service', land_share_percent: 10, construction_percent: null, max_floors: null })] }), { stubs }).find('[data-test="service-card"]').exists()).toBe(false);
    });
    it('asks for no areas when sharing by land area or equally', () => {
        const w = openPage(LandUseEdit, withService(), { stubs });
        expect(w.find('[data-test="measures"]').exists()).toBe(false);
    });
    it('asks for the planned building area of each activity when sharing by BUA', () => {
        const w = openPage(LandUseEdit, withService({ defaultBasis: 'bua' }), { stubs });
        expect(w.findAll('[data-test="measure-row"]')).toHaveLength(2);
        expect(w.find('[data-test="measures"]').text()).toContain('Planned building area');
    });
    it('asks for the sellable area when sharing by sellable area', () => {
        const w = openPage(LandUseEdit, withService({ defaultBasis: 'sellable_area' }), { stubs });
        expect(w.find('[data-test="measures"]').text()).toContain('Planned sellable area');
    });
    it('takes the area from the properties when an activity has them, and asks for the others only', () => {
        const w = openPage(LandUseEdit, withService({ defaultBasis: 'bua', fromProperties: { residential: { bua: 120000, sellable: 90000 } } }), { stubs });
        expect(w.findAll('[data-test="from-properties"]')).toHaveLength(1);
        expect(w.find('[data-test="from-properties"]').text()).toContain('120,000');
        expect(w.findAll('[data-test="measure-row"] input')).toHaveLength(1);
    });
    it('clicking a way to share changes it, and Save sends it with the rows', async () => {
        const w = openPage(LandUseEdit, withService(), { stubs });
        await w.findAll('[data-test="default-basis"]')[2].trigger('click');
        const put = await save(w);
        expect(put.url).toContain('projects.land-use.update');
        expect(put.data.default_basis).toBe('sellable_area');
        expect(put.data.rows).toHaveLength(3);
    });
    it('keeps the planned areas typed before and sends them back', async () => {
        const w = openPage(LandUseEdit, withService({ rows: [row({ planned_bua: 777 }), row({ category: 'service', land_share_percent: 10, construction_percent: null, max_floors: null })] }), { stubs });
        const put = await save(w);
        expect(put.data.rows[0].planned_bua).toBe(777);
    });
    it('works in Arabic', () => {
        useAuthStore().locale = 'ar';
        const w = openPage(LandUseEdit, withService(), { stubs });
        expect(w.text()).toContain('توزيع أرض الخدمات');
        useAuthStore().locale = 'en';
    });
});

describe('study steps', () => {
    it('Land Use & Permits comes right after Land & Setup, then Properties, Land Cost and the Expenses, and is built', () => {
        const keys = getStudySteps({}).map((s) => s.key);
        expect(keys.indexOf('land_use')).toBe(keys.indexOf('land') + 1);
        expect(keys.includes('service_areas')).toBe(false);
        expect(keys.indexOf('buildings')).toBe(keys.indexOf('land_use') + 1);
        expect(keys.indexOf('land_cost')).toBe(keys.indexOf('buildings') + 1);
        expect(keys.indexOf('setup_expenses')).toBe(keys.indexOf('land_cost') + 1);
        expect(keys.indexOf('price_cards')).toBe(keys.indexOf('setup_expenses') + 1);
        expect(getStudySteps({}).find((s) => s.key === 'land_use')).toMatchObject({ built: true, routeName: 'projects.land-use.edit' });
        expect(getStudySteps({ setup_type: 'compound' }).find((s) => s.key === 'land_use').built).toBe(true);
    });
    it('the Expenses step opens its own page', () => {
        expect(getStudySteps({}).find((s) => s.key === 'setup_expenses')).toMatchObject({ built: true, routeName: 'projects.setup-expenses.edit' });
        expect(activeStepKey((p) => p === 'projects.setup-expenses.*')).toBe('setup_expenses');
    });
    it('the open page is recognised', () => {
        expect(activeStepKey((p) => p === 'projects.land-use.*')).toBe('land_use');
    });
});

describe('Land Use: Save and Next', () => {
    it('the one button saves and says it goes on', async () => {
        const w = openPage(LandUseEdit, { ...base, rows: [row()] }, { stubs });
        expect(findButton(w, 'Save and Next')).toBeTruthy();
        await findButton(w, 'Save and Next').trigger('click');
        expect(saved[0]).toMatchObject({ method: 'put' });
    });

    it('Soft Cost & Expenses is a built step right after Construction, in the Revenue & Costs group', () => {
        const steps = getStudySteps({});
        const keys = steps.map((x) => x.key);
        expect(keys.indexOf('soft_costs')).toBe(keys.indexOf('construction') + 1);
        expect(steps.find((x) => x.key === 'soft_costs')).toMatchObject({ built: true, group: 'revenue', label: 'Soft Cost & Expenses', routeName: 'projects.soft-costs.index' });
        expect(keys).not.toContain('expenses');
        expect(activeStepKey((p) => p === 'projects.soft-costs.*')).toBe('soft_costs');
    });
});
