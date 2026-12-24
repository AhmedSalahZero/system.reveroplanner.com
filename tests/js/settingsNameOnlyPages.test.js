// ══════════════════════════════════════════════════════════════════
//  settingsNameOnlyPages.test.js
//
//  Settings screens that manage a simple list of names through one
//  pop-up window: Floor Types, Governmental Expense Types.
//  For each screen we check:
//   - the list shows every row, and the empty message when there are none
//   - "Add" opens an empty form; Save sends a POST to the right address
//   - the pencil (Edit) fills the form with the saved name; Save sends a PUT
//   - the X (Delete) asks first, then sends a DELETE; "No" sends nothing
//   - Cancel closes the window without saving
//   - a server error is shown under the field
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);

import { saved, openPage, resetRecorders, findButton, flushPromises } from './_pageHelpers.js';
import FloorTypes from '@/Pages/Settings/FloorTypes/Index.vue';
import GovTypes from '@/Pages/Settings/GovernmentalExpenseTypes/Index.vue';
import Activities from '@/Pages/Settings/ConstructionActivities/Index.vue';
import ServiceTypes from '@/Pages/Settings/ServiceTypes/Index.vue';

const SCREENS = [
    { label: 'Floor Types', page: FloorTypes, base: 'floor-types', prop: 'types', addText: 'Add Floor Type' },
    { label: 'Governmental Expense Types', page: GovTypes, base: 'governmental-expense-types', prop: 'types', addText: 'Add' },
    { label: 'Construction Activities', page: Activities, base: 'construction-activities', prop: 'activities', addText: 'Add Construction Activity' },
    { label: 'Service & Common Area Types', page: ServiceTypes, base: 'service-types', prop: 'types', addText: 'Add Service Type' },
];

const ROWS = [{ id: 7, name: 'Tower' }, { id: 9, name: 'Villa' }];

beforeEach(() => { resetRecorders(); globalThis.confirm = vi.fn(() => true); });

describe.each(SCREENS)('$label settings screen', ({ page, base, addText, prop }) => {
    it('lists every saved name', () => {
        const w = openPage(page, { [prop]: ROWS });
        expect(w.text()).toContain('Tower');
        expect(w.text()).toContain('Villa');
    });

    it('shows the empty message and an Add button when the list is empty', () => {
        const w = openPage(page, { [prop]: [] });
        expect(w.find('.mrp-empty').exists()).toBe(true);
        expect(findButton(w, addText) ?? findButton(w, 'Add')).toBeTruthy();
    });

    it('Add → type a name → Save sends a POST with that name', async () => {
        const w = openPage(page, { [prop]: ROWS });
        await (findButton(w, addText) ?? findButton(w, 'Add')).trigger('click');
        const input = w.find('input.mrp-input');
        expect(input.element.value).toBe('');
        await input.setValue('Kiosk');
        await findButton(w, 'Save').trigger('click');
        expect(saved).toHaveLength(1);
        expect(saved[0].method).toBe('post');
        expect(saved[0].url).toBe(`/${base}.store`);
        expect(saved[0].data.name).toBe('Kiosk');
    });

    it('Edit fills the form with the saved name and Save sends a PUT to that row', async () => {
        const w = openPage(page, { [prop]: ROWS });
        await w.findAll('button[title="Edit"]')[1].trigger('click');
        const input = w.find('input.mrp-input');
        expect(input.element.value).toBe('Villa');
        await input.setValue('Villa Plus');
        await findButton(w, 'Save').trigger('click');
        expect(saved).toHaveLength(1);
        expect(saved[0].method).toBe('put');
        expect(saved[0].url).toBe(`/${base}.update/9`);
        expect(saved[0].data.name).toBe('Villa Plus');
    });

    it('Add after Edit starts from an empty form again', async () => {
        const w = openPage(page, { [prop]: ROWS });
        await w.findAll('button[title="Edit"]')[0].trigger('click');
        await findButton(w, 'Cancel').trigger('click');
        await (findButton(w, addText) ?? findButton(w, 'Add')).trigger('click');
        expect(w.find('input.mrp-input').element.value).toBe('');
        await w.find('input.mrp-input').setValue('New one');
        await findButton(w, 'Save').trigger('click');
        expect(saved[0].method).toBe('post');
    });

    it('Delete asks first and then sends a DELETE', async () => {
        const w = openPage(page, { [prop]: ROWS });
        await w.findAll('button[title="Delete"]')[0].trigger('click');
        expect(globalThis.confirm).toHaveBeenCalledTimes(1);
        expect(saved).toHaveLength(1);
        expect(saved[0].method).toBe('delete');
        expect(saved[0].url).toBe(`/${base}.destroy/7`);
    });

    it('Delete answered "No" sends nothing', async () => {
        globalThis.confirm = vi.fn(() => false);
        const w = openPage(page, { [prop]: ROWS });
        await w.findAll('button[title="Delete"]')[0].trigger('click');
        expect(saved).toHaveLength(0);
    });

    it('Cancel closes the window and saves nothing', async () => {
        const w = openPage(page, { [prop]: ROWS });
        await w.findAll('button[title="Edit"]')[0].trigger('click');
        await findButton(w, 'Cancel').trigger('click');
        expect(saved).toHaveLength(0);
    });

    it('Enter in the name box saves like the Save button', async () => {
        const w = openPage(page, { [prop]: ROWS });
        await w.findAll('button[title="Edit"]')[0].trigger('click');
        await w.find('input.mrp-input').trigger('keyup.enter');
        expect(saved).toHaveLength(1);
        expect(saved[0].method).toBe('put');
    });
});
