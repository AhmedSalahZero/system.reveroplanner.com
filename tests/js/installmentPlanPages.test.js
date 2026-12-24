// ══════════════════════════════════════════════════════════════════
//  installmentPlanPages.test.js
//
//  Settings → Installment Plans: the list, New Plan, Edit Plan, the plan
//  form (running total) and the schedule preview.
//   - list: rows, 100% green / not-100% amber badge, Delete asks first
//   - form: total collected = signing + reservation + (% × count) of every
//     row, with "Fully specified / Over 100% / Under 100%" states
//   - Add / Remove installment row, optional Annual / Delivery / Maintenance
//   - Preview Schedule posts to the server and shows rows or the error
//   - Create Plan posts, Save Changes puts
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);
vi.mock('axios', () => ({ default: { post: vi.fn(), get: vi.fn() } }));

import axios from 'axios';
import { saved, router, openPage, resetRecorders, findButton, flushPromises } from './_pageHelpers.js';
import PlansIndex from '@/Pages/Settings/InstallmentPlans/Index.vue';
import PlanCreate from '@/Pages/Settings/InstallmentPlans/Create.vue';
import PlanEdit from '@/Pages/Settings/InstallmentPlans/Edit.vue';
import SchedulePreview from '@/Pages/Settings/InstallmentPlans/SchedulePreview.vue';

beforeEach(() => { resetRecorders(); axios.post.mockReset(); axios.post.mockResolvedValue({ data: { success: true, rows: [] } }); globalThis.confirm = vi.fn(() => true); });

const trash = (w) => w.findAll('button.mrp-btn--ghost');
const numBox = (w, placeholder = '0') => w.findAll(`input[type="number"][placeholder="${placeholder}"]`);

describe('Installment plans list', () => {
    const plans = [
        { id: 1, name: '5-Year Standard', description: 'Default', summary: { event_count: 62, total_pct: 100, duration_months: 60 } },
        { id: 2, name: 'Broken plan', description: null, summary: { event_count: 3, total_pct: 90, duration_months: 12 } },
    ];

    it('lists plans with events, total % and duration', () => {
        const w = openPage(PlansIndex, { plans });
        ['5-Year Standard', 'Default', '62 events', '100%', '90%', '60 mo'].forEach((x) => expect(w.text()).toContain(x));
    });

    it('a plan at 100% gets the green badge, any other total the amber one', () => {
        const w = openPage(PlansIndex, { plans });
        const badges = w.findAll('td.mrp-table-num .mrp-badge').filter((b) => b.text().includes('%'));
        expect(badges[0].classes()).toContain('mrp-badge--success');
        expect(badges[1].classes()).toContain('mrp-badge--warning');
    });

    it('shows the empty message and a New Plan link', () => {
        const w = openPage(PlansIndex, { plans: [] });
        expect(w.find('.mrp-empty').exists()).toBe(true);
        expect(w.findAll('a').some((a) => a.attributes('href') === '/installment-plans.create')).toBe(true);
    });

    it('clicking a row opens the plan', async () => {
        const w = openPage(PlansIndex, { plans });
        await w.findAll('tbody tr')[0].trigger('click');
        expect(router.visit).toHaveBeenCalledWith('/installment-plans.edit/1');
    });

    it('Delete asks first, deletes that plan, and does not open the row', async () => {
        const w = openPage(PlansIndex, { plans });
        await findButton(w, 'Delete').trigger('click');
        expect(router.delete).toHaveBeenCalledWith('/installment-plans.destroy/1');
        expect(router.visit).not.toHaveBeenCalled();
    });

    it('Delete answered No deletes nothing', async () => {
        globalThis.confirm = vi.fn(() => false);
        const w = openPage(PlansIndex, { plans });
        await findButton(w, 'Delete').trigger('click');
        expect(router.delete).not.toHaveBeenCalled();
    });
});

describe('New installment plan', () => {
    it('starts at 0% "Under 100%" with one empty installment row', () => {
        const w = openPage(PlanCreate);
        expect(w.text()).toContain('0%');
        expect(w.text()).toContain('Under 100%');
        expect(trash(w)).toHaveLength(1);
    });

    it('adds up: signing + reservation + (% × count) of each row, plus the optional parts', async () => {
        const w = openPage(PlanCreate);
        const pctBoxes = () => w.findAll('input[type="number"][step="0.01"]');
        const minBoxes = () => w.findAll('input[type="number"][min="0"]');
        await pctBoxes()[0].setValue('10');          // signing 10
        await pctBoxes()[1].setValue('5');           // reservation 5
        await w.find('[data-test="row-total"]').setValue('60');   // 60% of the price over...
        await w.find('[data-test="row-count"]').setValue('60');   // ...60 installments
        expect(w.text()).toContain('75%');
        await w.findAll('input[type="checkbox"]')[0].setValue(true);   // annual
        await pctBoxes()[3].setValue('5');
        await minBoxes()[5].setValue('2');           // 5 × 2 = 10
        expect(w.text()).toContain('85%');
        await w.findAll('input[type="checkbox"]')[1].setValue(true);   // delivery
        await pctBoxes()[4].setValue('15');
        await minBoxes()[7].setValue('1');           // 15 × 1
        expect(w.text()).toContain('100%');
        expect(w.text()).toContain('Fully specified');
        expect(w.find('.mrp-plan-total--ok').exists()).toBe(true);
    });

    it('the user types "% of all installments"; the app divides it by the count: 60% over 24 = 2.5% each', async () => {
        const w = openPage(PlanCreate);
        await w.find('[data-test="row-total"]').setValue('60');
        expect(w.find('[data-test="row-each"]').exists()).toBe(false);          // no count yet, nothing to divide by
        await w.find('[data-test="row-count"]').setValue('24');
        expect(w.find('[data-test="row-each"]').text()).toContain('2.5% per installment');
        expect(w.text()).toContain('60%');                                      // the running total still reads 60%
        await findButton(w, 'Create Plan').trigger('click');
        expect(saved[0].data.installment_rows[0]).toMatchObject({ pct: 2.5, count: 24 });
    });

    it('changing the count keeps the total and re-divides; 100% over 3 still adds back to 100%', async () => {
        const w = openPage(PlanCreate);
        await w.find('[data-test="row-total"]').setValue('100');
        await w.find('[data-test="row-count"]').setValue('3');
        expect(w.find('[data-test="row-each"]').text()).toContain('33.3333% per installment');
        expect(w.text()).toContain('Fully specified');
        await w.find('[data-test="row-count"]').setValue('4');
        expect(w.find('[data-test="row-each"]').text()).toContain('25% per installment');
        expect(w.text()).toContain('Fully specified');
    });

    it('an empty or zero count never divides by zero', async () => {
        const w = openPage(PlanCreate);
        await w.find('[data-test="row-total"]').setValue('50');
        await w.find('[data-test="row-count"]').setValue('0');
        expect(w.find('[data-test="row-each"]').exists()).toBe(false);
        await findButton(w, 'Create Plan').trigger('click');
        expect(saved[0].data.installment_rows[0].pct).toBeNull();
    });

    it('over 100% shows the red "Over 100%" state', async () => {
        const w = openPage(PlanCreate);
        await numBox(w).find((i) => !i.attributes('min')).setValue('120');
        expect(w.text()).toContain('Over 100%');
        expect(w.find('.mrp-plan-total--over').exists()).toBe(true);
    });

    it('Add Installment Row adds a row and Remove takes it away', async () => {
        const w = openPage(PlanCreate);
        await findButton(w, 'Add Installment Row').trigger('click');
        expect(trash(w)).toHaveLength(2);
        await trash(w)[0].trigger('click');
        expect(trash(w)).toHaveLength(1);
    });

    it('Annual, Delivery and Maintenance boxes appear only when ticked', async () => {
        const w = openPage(PlanCreate);
        const before = w.findAll('input[type="number"]').length;
        const boxes = w.findAll('input[type="checkbox"]');
        expect(boxes).toHaveLength(3);
        for (const b of boxes) await b.setValue(true);
        expect(w.findAll('input[type="number"]').length).toBeGreaterThan(before + 8);
    });

    it('Create Plan posts the whole plan to installment-plans.store', async () => {
        const w = openPage(PlanCreate);
        await w.find('input[type="text"]').setValue('My Plan');
        await w.find('textarea').setValue('For test');
        await findButton(w, 'Create Plan').trigger('click');
        expect(saved).toHaveLength(1);
        expect(saved[0]).toMatchObject({ method: 'post', url: '/installment-plans.store' });
        expect(saved[0].data).toMatchObject({ name: 'My Plan', description: 'For test', has_annual: false, annual_start_month: 12 });
        expect(saved[0].data.installment_rows).toHaveLength(1);
    });

    it('Preview Schedule posts the typed plan and shows the returned rows', async () => {
        axios.post.mockResolvedValue({ data: { success: true, rows: [{ due_type: 'signing', month: 0, amount: 10 }, { due_type: 'installment', month: 1, amount: 1.5 }] } });
        const w = openPage(PlanCreate);
        await w.find('input[type="text"]').setValue('P');
        await findButton(w, 'Preview Schedule').trigger('click');
        await flushPromises();
        expect(axios.post).toHaveBeenCalledWith('/installment-plans.preview', expect.objectContaining({ name: 'P' }));
        expect(w.text()).toContain('Signing');
        expect(w.text()).toContain('10.00%');
        expect(w.text()).toContain('Month 1');
        expect(w.text()).toContain('1.50%');
    });

    it('Preview shows the server\'s validation errors in a red box', async () => {
        axios.post.mockRejectedValue({ response: { data: { errors: { name: ['The name is required.'], installment_rows: ['Add at least one row.'] } } } });
        const w = openPage(PlanCreate);
        await findButton(w, 'Preview Schedule').trigger('click');
        await flushPromises();
        expect(w.find('.mrp-alert--danger').text()).toContain('The name is required. | Add at least one row.');
    });

    it('Preview shows a failure message when the server says success: false', async () => {
        axios.post.mockResolvedValue({ data: { success: false, error: 'Plan does not add up.' } });
        const w = openPage(PlanCreate);
        await findButton(w, 'Preview Schedule').trigger('click');
        await flushPromises();
        expect(w.text()).toContain('Plan does not add up.');
    });

    it('before any preview it says "No preview yet"', () => {
        expect(openPage(PlanCreate).text()).toContain('No preview yet');
    });
});

describe('Edit installment plan', () => {
    const plan = {
        id: 4, name: 'Gold', description: null, signing_pct: 10, signing_month: 0, reservation_pct: 0, reservation_month: 0,
        installment_rows: [{ pct: 1.5, count: 60, start_month: 1, interval: 'monthly' }],
        has_annual: false, annual_pct: null, annual_start_month: null, annual_count: null,
        has_delivery: true, delivery_pct: 0, delivery_start_month: 60, delivery_count: 1, delivery_interval: null,
        has_maintenance: false, maintenance_pct: null, maintenance_start_month: null, maintenance_count: null, maintenance_interval: null,
    };

    it('opens with the saved plan and runs a preview automatically', async () => {
        axios.post.mockResolvedValue({ data: { success: true, rows: [{ due_type: 'delivery', month: 60, amount: 0 }] } });
        const w = openPage(PlanEdit, { plan });
        await flushPromises();
        expect(w.find('input[type="text"]').element.value).toBe('Gold');
        expect(axios.post).toHaveBeenCalledTimes(1);
        expect(w.text()).toContain('Delivery');
        expect(w.text()).toContain('100%');                               // 10 + 1.5 × 60
        expect(w.text()).toContain('Fully specified');
    });

    it('an older plan opens showing its total: 1.5% per installment x 60 = 90% of all installments', async () => {
        const w = openPage(PlanEdit, { plan });
        await flushPromises();
        expect(w.find('[data-test="row-total"]').element.value).toBe('90');
        expect(w.find('[data-test="row-each"]').text()).toContain('1.5% per installment');
        await w.find('[data-test="row-total"]').setValue('60');           // changing the total re-divides over the same 60
        expect(w.find('[data-test="row-each"]').text()).toContain('1% per installment');
        await findButton(w, 'Save Changes').trigger('click');
        expect(saved[0].data.installment_rows[0]).toMatchObject({ pct: 1, count: 60 });
    });

    it('Save Changes sends a PUT to that plan', async () => {
        const w = openPage(PlanEdit, { plan });
        await findButton(w, 'Save Changes').trigger('click');
        expect(saved[0]).toMatchObject({ method: 'put', url: '/installment-plans.update/4' });
        expect(saved[0].data).toMatchObject({ name: 'Gold', signing_pct: 10, has_delivery: true });
        expect(saved[0].data.installment_rows[0]).toMatchObject({ pct: 1.5, count: 60 });
    });

    it('changing the name is what gets saved', async () => {
        const w = openPage(PlanEdit, { plan });
        await w.find('input[type="text"]').setValue('Platinum');
        await findButton(w, 'Save Changes').trigger('click');
        expect(saved[0].data.name).toBe('Platinum');
    });

    it('a plan with no rows still gets one empty row to fill in', () => {
        const w = openPage(PlanEdit, { plan: { ...plan, installment_rows: [] } });
        expect(trash(w)).toHaveLength(1);
    });
});

describe('Schedule preview component', () => {
    it('shows "No payment rows yet" for an empty list', () => {
        expect(openPage(SchedulePreview, { rows: [] }).text()).toContain('No payment rows yet');
    });
    it('shows a spinner-free error before rows', () => {
        const w = openPage(SchedulePreview, { rows: [{ due_type: 'annual', month: 12, amount: 5 }], error: 'Boom' });
        expect(w.text()).toContain('Boom');
        expect(w.text()).not.toContain('Annual');
    });
    it('formats amounts with two decimals', () => {
        const w = openPage(SchedulePreview, { rows: [{ due_type: 'maintenance', month: 3, amount: 2 }] });
        expect(w.text()).toContain('2.00%');
        expect(w.text()).toContain('Maintenance');
    });
});
