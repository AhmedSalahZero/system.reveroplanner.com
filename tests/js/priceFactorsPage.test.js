// ══════════════════════════════════════════════════════════════════
//  priceFactorsPage.test.js
//
//  Study › Price Adjustment Factors (each study has its own — a base price belongs to one study):
//   - the explanation card, the empty message (with or without Statistica prices)
//   - one card per factor with its status (inside the band / adjusting / no price),
//     base price, price now and tolerance
//   - Add opens an empty form; choosing a price fills name, unit, base price and base date
//   - Save sends a POST; Edit fills the form and sends a PUT; Delete asks first
//   - a server error shows under its box; Cancel saves nothing
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);

import { saved, openPage, resetRecorders, findButton } from './_pageHelpers.js';
import PriceFactors from '@/Pages/Projects/PriceFactors/Index.vue';

const project = { id: 5, name: 'Nile', currency: 'EGP' };
const stubs = { ProjectNav: true, StatChart: { props: ['lines'], template: '<div class="chart-stub" :data-lines="lines.length"></div>' } };

const series = [
    { id: 3, name: 'Cement', unit: 'EGP/ton', color: '#3b82f6', latest_value: 1120, latest_date: '2027-02-15' },
    { id: 4, name: 'Steel', unit: 'EGP/ton', color: '#ef4444', latest_value: 30000, latest_date: '2027-02-10' },
];
const factor = (o = {}) => ({
    id: 1, name: 'Cement', unit: 'EGP/ton', statistica_series_id: 3, series_name: 'Cement', series_color: '#3b82f6',
    base_price: 1000, base_date: '2027-01-01', tolerance_percent: 5,
    points: [{ date: '2027-01-15', value: 1000 }, { date: '2027-02-15', value: 1120 }],
    price_now: 1120, change_percent: 12, status: 'adjusting', ...o,
});
const open = (factors = [factor()], s = series) => openPage(PriceFactors, { project, sectionStatus: {}, factors, series: s }, { stubs });

beforeEach(() => { resetRecorders(); globalThis.confirm = vi.fn(() => true); });

describe('Price Adjustment Factors page', () => {
    it('belongs to the study: names it and says the base prices are its own', () => {
        const w = open();
        expect(w.text()).toContain('Nile');
        expect(w.text()).toContain('Base prices belong to this study only');
    });

    it('explains how a factor works', () => {
        const w = open();
        expect(w.find('[data-test="how"]').text()).toContain('inside the band');
    });

    it('shows the empty message with an Add button when Statistica has prices', () => {
        const w = open([]);
        expect(w.find('[data-test="empty"]').exists()).toBe(true);
        expect(findButton(w, 'Add Price Factor')).toBeTruthy();
    });

    it('points to Statistica when there is no price to link yet', () => {
        const w = open([], []);
        expect(w.text()).toContain('First add the price');
        expect(w.text()).toContain('Open Statistica');
        expect(findButton(w, 'Add Price Factor')).toBeFalsy();
    });

    it('shows each factor with its numbers and a chart', () => {
        const w = open();
        const card = w.find('[data-test="factor-1"]');
        expect(card.text()).toContain('Cement');
        expect(card.text()).toContain('1,000');
        expect(card.text()).toContain('1,120');
        expect(card.text()).toContain('± 5%');
        expect(card.find('.chart-stub').attributes('data-lines')).toBe('4');   // price, base, band up, band down
    });

    it('says plainly where each factor stands', () => {
        const w = open([
            factor({ id: 1, status: 'adjusting', change_percent: 12 }),
            factor({ id: 2, name: 'Steel', status: 'inside', change_percent: 3, price_now: 1030 }),
            factor({ id: 3, name: 'Fuel', status: 'no_price', change_percent: null, price_now: null, points: [], statistica_series_id: null, series_name: null }),
        ]);
        expect(w.find('[data-test="factor-1"] [data-test="status"]').text()).toContain('+12.0% from the base price counts');
        expect(w.find('[data-test="factor-2"] [data-test="status"]').text()).toContain('Inside the band');
        expect(w.find('[data-test="factor-3"] [data-test="status"]').text()).toContain('No price typed in Statistica yet');
        expect(w.find('[data-test="factor-3"] .chart-stub').exists()).toBe(false);
    });

    it('Add opens an empty form; choosing a price fills the name, unit, base price and date', async () => {
        const w = open([]);
        await findButton(w, 'Add Price Factor').trigger('click');
        expect(w.find('[data-test="name"]').element.value).toBe('');
        await w.find('[data-test="series"]').setValue(3);
        expect(w.find('[data-test="name"]').element.value).toBe('Cement');
        expect(w.find('[data-test="base-price"]').element.value).toBe('1120');
        expect(w.find('[data-test="base-date"]').element.value).toBe('2027-02-15');
        expect(w.find('[data-test="tolerance"]').element.value).toBe('5');
    });

    it('a name the user already typed is not replaced when a price is chosen', async () => {
        const w = open([]);
        await findButton(w, 'Add Price Factor').trigger('click');
        await w.find('[data-test="name"]').setValue('My cement');
        await w.find('[data-test="series"]').setValue(3);
        expect(w.find('[data-test="name"]').element.value).toBe('My cement');
    });

    it('Save sends a POST to the factors address', async () => {
        const w = open([]);
        await findButton(w, 'Add Price Factor').trigger('click');
        await w.find('[data-test="series"]').setValue(4);
        await w.find('[data-test="tolerance"]').setValue('7.5');
        await w.find('[data-test="save"]').trigger('click');
        expect(saved).toHaveLength(1);
        expect(saved[0]).toMatchObject({ method: 'post', url: '/projects.price-factors.store/5' });
        expect(saved[0].data).toMatchObject({ name: 'Steel', statistica_series_id: 4, tolerance_percent: 7.5 });
    });

    it('Edit fills the form and Save sends a PUT to that factor', async () => {
        const w = open();
        await w.find('[data-test="factor-1"] button[title="Edit"]').trigger('click');
        expect(w.find('[data-test="name"]').element.value).toBe('Cement');
        expect(w.find('[data-test="base-price"]').element.value).toBe('1000');
        await w.find('[data-test="name"]').setValue('Cement 42.5');
        await w.find('[data-test="save"]').trigger('click');
        expect(saved[0]).toMatchObject({ method: 'put', url: '/projects.price-factors.update?0=5&1=1' });
        expect(saved[0].data.name).toBe('Cement 42.5');
    });

    it('Delete asks first and sends a DELETE only after yes', async () => {
        const w = open();
        globalThis.confirm = vi.fn(() => false);
        await w.find('[data-test="factor-1"] button[title="Delete"]').trigger('click');
        expect(saved).toHaveLength(0);
        globalThis.confirm = vi.fn(() => true);
        await w.find('[data-test="factor-1"] button[title="Delete"]').trigger('click');
        expect(saved[0]).toMatchObject({ method: 'delete', url: '/projects.price-factors.destroy?0=5&1=1' });
    });

    it('Cancel closes the window and saves nothing', async () => {
        const w = open();
        await findButton(w, 'Add Price Factor').trigger('click');
        await findButton(w, 'Cancel').trigger('click');
        expect(saved).toHaveLength(0);
    });

    it('a server error is shown under its box', async () => {
        const w = open();
        await findButton(w, 'Add Price Factor').trigger('click');
        w.vm.$.setupState.form.setError('base_price', 'The base price must be greater than 0.');
        await w.vm.$nextTick();
        expect(w.text()).toContain('The base price must be greater than 0.');
    });
});
