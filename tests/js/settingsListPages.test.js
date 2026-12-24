// ══════════════════════════════════════════════════════════════════
//  settingsListPages.test.js
//
//  Settings screens with a bit more than a single name box:
//    Property Types (grouped by category), Costs & Expenses (cost
//    centres).
//  Each screen is opened, and its Add / Edit / Delete / Save / Cancel
//  buttons are really clicked. We check the request each click sends.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);

import { saved, router, openPage, resetRecorders, findButton } from './_pageHelpers.js';
import PropertyTypes from '@/Pages/Settings/PropertyTypes/Index.vue';
import CostsExpenses from '@/Pages/Settings/CostsExpenses/Index.vue';

beforeEach(() => { resetRecorders(); globalThis.confirm = vi.fn(() => true); });

describe('Property Types screen', () => {
    const props = {
        categories: ['residential', 'commercial'],
        typesByCategory: { residential: [{ id: 1, name: 'Apartment' }, { id: 2, name: 'Duplex' }], commercial: [{ id: 3, name: 'Shop' }] },
    };

    it('shows every type under its category', () => {
        const w = openPage(PropertyTypes, props);
        ['Apartment', 'Duplex', 'Shop', 'Residential', 'Commercial'].forEach((x) => expect(w.text()).toContain(x));
    });

    it('Add Type in a category → Save posts the name and the category', async () => {
        const w = openPage(PropertyTypes, props);
        await w.findAll('button.mrp-link-btn')[1].trigger('click');          // commercial
        await w.find('input.mrp-input').setValue('Mall');
        await findButton(w, 'Save').trigger('click');
        expect(saved).toHaveLength(1);
        expect(saved[0]).toMatchObject({ method: 'post', url: '/property-types.store' });
        expect(saved[0].data).toMatchObject({ name: 'Mall', category: 'commercial' });
    });

    it('Rename fills in the saved name and Save sends a PUT', async () => {
        const w = openPage(PropertyTypes, props);
        await w.findAll('button[title="Rename"]')[1].trigger('click');       // Duplex
        expect(w.find('input.mrp-input').element.value).toBe('Duplex');
        await w.find('input.mrp-input').setValue('Duplex Villa');
        await findButton(w, 'Save').trigger('click');
        expect(saved[0]).toMatchObject({ method: 'put', url: '/property-types.update/2' });
        expect(saved[0].data.name).toBe('Duplex Villa');
        expect(saved[0].data.category).toBe('residential');
    });

    it('Delete asks, then deletes through the router', async () => {
        const w = openPage(PropertyTypes, props);
        await w.findAll('button[title="Delete"]')[2].trigger('click');       // Shop
        expect(globalThis.confirm).toHaveBeenCalled();
        expect(router.delete).toHaveBeenCalledWith('/property-types.destroy/3');
    });

    it('Delete answered "No" deletes nothing', async () => {
        globalThis.confirm = vi.fn(() => false);
        const w = openPage(PropertyTypes, props);
        await w.findAll('button[title="Delete"]')[0].trigger('click');
        expect(router.delete).not.toHaveBeenCalled();
    });
});

describe('Costs & Expenses screen', () => {
    const props = {
        costCenters: [
            { value: 'marketing', label: 'Marketing', items: [{ id: 5, name: 'Ads' }, { id: 6, name: 'Phones' }] },
            { value: 'admin', label: 'Administration', items: [] },
        ],
    };

    it('shows items and the "no items" note for an empty cost centre', () => {
        const w = openPage(CostsExpenses, props);
        expect(w.text()).toContain('Ads');
        expect(w.text()).toContain('No items yet under this cost center.');
    });

    it('Add item under a cost centre → Save posts name and cost centre', async () => {
        const w = openPage(CostsExpenses, props);
        await w.findAll('button.mrp-link-btn')[1].trigger('click');          // Administration
        await w.find('input.mrp-input').setValue('Stationery');
        await findButton(w, 'Save').trigger('click');
        expect(saved[0]).toMatchObject({ method: 'post', url: '/expense-items.store' });
        expect(saved[0].data).toMatchObject({ name: 'Stationery', cost_center: 'admin' });
    });

    it('Edit fills in the saved values and Save sends a PUT', async () => {
        const w = openPage(CostsExpenses, props);
        await w.findAll('button[title="Edit"]')[1].trigger('click');         // Phones
        expect(w.find('input.mrp-input').element.value).toBe('Phones');
        await w.find('input.mrp-input').setValue('Mobile phones');
        await findButton(w, 'Save').trigger('click');
        expect(saved[0]).toMatchObject({ method: 'put', url: '/expense-items.update/6' });
        expect(saved[0].data).toMatchObject({ name: 'Mobile phones', cost_center: 'marketing' });
    });

    it('has no Employee Expense tick any more — not in the form and not in the list', async () => {
        const w = openPage(CostsExpenses, props);
        expect(w.text()).not.toContain('Employee Expense');
        await w.findAll('button.mrp-link-btn')[1].trigger('click');
        expect(w.find('input[type="checkbox"]').exists()).toBe(false);
        expect(w.text()).not.toContain('Employee Expense');
    });

    it('Delete asks, then sends a DELETE', async () => {
        const w = openPage(CostsExpenses, props);
        await w.findAll('button[title="Delete"]')[0].trigger('click');
        expect(saved[0]).toMatchObject({ method: 'delete', url: '/expense-items.destroy/5' });
    });
});
