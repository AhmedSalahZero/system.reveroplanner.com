// ══════════════════════════════════════════════════════════════════
//  projectsIndexAndFormPages.test.js
//
//  Feasibility-study list (Projects/Index) and the Study Info form
//  (Projects/Form, used for both New and Edit).
//   - list: year groups open/close, rows open the study, the Copy and
//     Delete buttons ask first and then send the right request
//   - form: Create Project posts, Save Changes puts, the end month is
//     calculated, the Country → State → City lists load and reset
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);
vi.mock('axios', () => ({
    default: {
        get: vi.fn(async (url) => {
            if (url.includes('countries.states')) return { data: { states: [{ id: 11, name_en: 'Cairo Gov.' }, { id: 12, name_en: 'Giza Gov.' }] } };
            if (url.includes('states.cities')) return { data: { cities: [{ id: 21, name_en: 'New Cairo' }] } };
            return { data: {} };
        }),
    },
}));

import axios from 'axios';
import { saved, router, openPage, resetRecorders, findButton, flushPromises } from './_pageHelpers.js';
import ProjectsIndex from '@/Pages/Projects/Index.vue';
import ProjectForm from '@/Pages/Projects/Form.vue';

beforeEach(() => { resetRecorders(); axios.get.mockClear(); globalThis.confirm = vi.fn(() => true); });

const plan = (o = {}) => ({
    id: 1, name: 'Sheraton Plus', currency: 'EGP', project_types: ['residential'], setup_type: 'compound',
    start_month: '2026-01', end_month: '2027-06', status: 'draft', created_at: '01 Jan 2026', creator_name: 'Admin', is_modified_plan: false, ...o,
});

describe('Feasibility studies list', () => {
    const groups = [
        { year: 2026, in_progress: 1, plans: [plan(), plan({ id: 2, name: 'Copy of Sheraton', status: 'in_progress', is_modified_plan: true })] },
        { year: 2025, in_progress: 0, plans: [plan({ id: 3, name: 'Old Study', status: 'completed', start_month: null })] },
    ];

    it('shows year groups, plan names, status, type and period', () => {
        const w = openPage(ProjectsIndex, { yearGroups: groups });
        ['2026', '2025', 'Sheraton Plus', 'Old Study', 'Draft', 'In Progress', 'Completed', 'Residential', 'Compound', 'Modified'].forEach((x) => expect(w.text()).toContain(x));
        expect(w.text()).toContain('2026-01 → 2027-06');
        expect(w.text()).toContain('—');
    });

    it('shows the empty message with a New Study button', () => {
        const w = openPage(ProjectsIndex, { yearGroups: [] });
        expect(w.find('.mrp-empty').exists()).toBe(true);
        expect(w.findAll('a').some((a) => a.attributes('href') === '/projects.create')).toBe(true);
    });

    it('clicking a year heading hides, then shows, its plans', async () => {
        const w = openPage(ProjectsIndex, { yearGroups: groups });
        const head = w.findAll('.mrp-card > button')[1];                   // 2025
        expect(w.text()).toContain('Old Study');
        await head.trigger('click');
        expect(w.text()).not.toContain('Old Study');
        await head.trigger('click');
        expect(w.text()).toContain('Old Study');
    });

    it('clicking a plan row opens that study', async () => {
        const w = openPage(ProjectsIndex, { yearGroups: groups });
        await w.findAll('tbody tr')[1].trigger('click');
        expect(router.visit).toHaveBeenCalledWith('/projects.edit/2');
    });

    it('Copy asks first, then posts to projects.duplicate and does NOT open the row', async () => {
        const w = openPage(ProjectsIndex, { yearGroups: groups });
        await w.findAll('button[title="Create Modified Plan"]')[0].trigger('click');
        expect(globalThis.confirm).toHaveBeenCalled();
        expect(router.post).toHaveBeenCalledWith('/projects.duplicate/1');
        expect(router.visit).not.toHaveBeenCalled();
    });

    it('Delete opens the pop-up naming the study; Cancel deletes nothing, Yes deletes', async () => {
        const w = openPage(ProjectsIndex, { yearGroups: groups });
        await w.findAll('button[title="Delete"]')[2].trigger('click');
        expect(router.delete).not.toHaveBeenCalled();
        expect(w.find('[data-test="confirm-box"]').text()).toContain('cannot be undone');
        await w.find('[data-test="cancel-delete"]').trigger('click');
        expect(w.find('[data-test="confirm-box"]').exists()).toBe(false);
        expect(router.delete).not.toHaveBeenCalled();
        await w.findAll('button[title="Delete"]')[2].trigger('click');
        await w.find('[data-test="confirm-delete"]').trigger('click');
        expect(router.delete).toHaveBeenCalledTimes(1);
        expect(router.delete.mock.calls[0][0]).toBe('/projects.destroy/3');
    });
});

describe('Study Info form — new study', () => {
    const props = { project: null, countries: [{ id: 1, name_en: 'Egypt' }], company: { id: 1, tax_type: 'corporate_income_tax' }, sectionStatus: {} };
    const open = () => openPage(ProjectForm, props, { stubs: { ProjectNav: true } });

    it('Create Project posts the typed values to projects.store', async () => {
        const w = open();
        await w.find('input.mrp-input[type="text"]').setValue('Palm Heights');
        await w.find('input[type="month"]').setValue('2026-01');
        await w.find('input[type="checkbox"]').setValue(true);              // first project type = Residential
        await w.find('input[type="number"][min="0.1"]').setValue('2');
        await findButton(w, 'Create Project').trigger('click');
        expect(saved).toHaveLength(1);
        expect(saved[0]).toMatchObject({ method: 'post', url: '/projects.store' });
        expect(saved[0].data).toMatchObject({
            name: 'Palm Heights', currency: 'EGP', setup_type: 'single_building', start_month: '2026-01', duration_years: 2,
        });
        expect(saved[0].data.project_types).toEqual(['residential']);
    });

    it('calculates the end month from start + duration (1.5 years from Jan 2026 = June 2027)', async () => {
        const w = open();
        expect(w.text()).not.toContain('June 2027');
        await w.find('input[type="month"]').setValue('2026-01');
        expect(w.text()).toContain('June 2027');
        await w.find('input[type="number"][min="0.1"]').setValue('1');
        expect(w.text()).toContain('December 2026');
    });

    it('says why a duration is refused', async () => {
        const w = open();
        expect(w.find('[data-test="duration-error"]').exists()).toBe(false);
        w.vm.form.errors = { duration_years: 'A study can last 50 years at most.' };
        await w.vm.$nextTick();
        expect(w.find('[data-test="duration-error"]').text()).toBe('A study can last 50 years at most.');
    });

    it('state and city lists stay disabled until the parent is chosen', async () => {
        const w = open();
        const selects = w.findAll('select');
        const [, country, state, city] = selects;
        expect(state.attributes('disabled')).toBeDefined();
        expect(city.attributes('disabled')).toBeDefined();
        await country.setValue(1);
        await flushPromises();
        expect(axios.get).toHaveBeenCalledWith('/countries.states/1');
        expect(w.findAll('select')[2].attributes('disabled')).toBeUndefined();
        expect(w.text()).toContain('Giza Gov.');
        await w.findAll('select')[2].setValue(11);
        await flushPromises();
        expect(axios.get).toHaveBeenCalledWith('/states.cities/11');
        expect(w.text()).toContain('New Cairo');
    });

    it('changing the country clears the chosen state and city', async () => {
        const w = open();
        await w.findAll('select')[1].setValue(1);
        await flushPromises();
        await w.findAll('select')[2].setValue(11);
        await flushPromises();
        await w.findAll('select')[3].setValue(21);
        await w.findAll('select')[1].setValue(null);
        await flushPromises();
        await findButton(w, 'Create Project').trigger('click');
        expect(saved[0].data.state_id).toBeNull();
        expect(saved[0].data.city_id).toBeNull();
    });

    it('labels the tax box Zakat % for a Zakat company, Corporate Tax % otherwise', () => {
        expect(open().text()).toContain('Corporate Tax %');
        const z = openPage(ProjectForm, { ...props, company: { id: 1, tax_type: 'zakat' } }, { stubs: { ProjectNav: true } });
        expect(z.text()).toContain('Zakat %');
    });

    it('shows validation messages from the server', async () => {
        const w = open();
        w.vm.$.setupState.form.setError('name', 'The name field is required.');
        w.vm.$.setupState.form.setError('start_month', 'Pick a start month.');
        await w.vm.$nextTick();
        expect(w.text()).toContain('The name field is required.');
        expect(w.text()).toContain('Pick a start month.');
    });

    it('does not show the study navigation strip on a brand-new study', () => {
        expect(open().findComponent({ name: 'ProjectNav' }).exists()).toBe(false);
    });
});

describe('Study Info form — edit', () => {
    const project = {
        id: 44, name: 'Palm Heights', currency: 'USD', country_id: 1, state_id: 11, city_id: 21, location: 'Fifth Settlement',
        project_types: ['commercial', 'medical'], setup_type: 'compound', start_month: '2026-03', duration_years: 3,
        corporate_tax_rate: 22.5, salary_tax_rate: 20, social_insurance_rate: 12,
        state: { id: 11, name: 'Cairo Gov.' }, city: { id: 21, name: 'New Cairo' },
    };
    const props = { project, countries: [{ id: 1, name_en: 'Egypt' }], company: { id: 1, tax_type: 'corporate_income_tax' }, sectionStatus: {} };

    it('opens with the saved values', async () => {
        const w = openPage(ProjectForm, props, { stubs: { ProjectNav: true } });
        await flushPromises();
        expect(w.find('input.mrp-input[type="text"]').element.value).toBe('Palm Heights');
        expect(w.find('input[type="month"]').element.value).toBe('2026-03');
        expect(w.text()).toContain('February 2029');
        expect(w.findComponent({ name: 'ProjectNav' }).exists()).toBe(true);
    });

    it('loads the saved country\'s states without wiping the saved state and city', async () => {
        const w = openPage(ProjectForm, props, { stubs: { ProjectNav: true } });
        await flushPromises();
        await findButton(w, 'Save and Next').trigger('click');
        expect(saved[0].data.state_id).toBe(11);
        expect(saved[0].data.city_id).toBe(21);
    });

    it('Save and Next sends a PUT to that study with the edited rates', async () => {
        const w = openPage(ProjectForm, props, { stubs: { ProjectNav: true } });
        await flushPromises();
        const rates = w.findAll('input[type="number"][step="0.01"]');
        await rates[0].setValue('25');
        await findButton(w, 'Save and Next').trigger('click');
        expect(saved).toHaveLength(1);
        expect(saved[0]).toMatchObject({ method: 'put', url: '/projects.update/44' });
        expect(saved[0].data).toMatchObject({ corporate_tax_rate: 25, salary_tax_rate: 20, currency: 'USD', project_types: ['commercial', 'medical'] });
    });
});
