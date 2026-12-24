// ══════════════════════════════════════════════════════════════════
//  priceCardPages.test.js
//
//  Price Cards: the list of unit types that need a price, and the
//  price-card form with its three pricing methods.
//  The price maths is checked against figures worked out by hand:
//    Cost-Plus:        cost 8,000 + 2% + 3% + 1% = 8,480; + 25% markup = 10,600
//    Margin-on-Price:  8,000 ÷ (1 − (2+3+1+20)%) = 10,810.81
//    …tax adjusted:    margin 20% ÷ (1 − 22.5%) = 25.8065% → 11,731.32
//    Add-on 5% of 10,600 = 530;   Unique +7% = 11,342;   Market 13,000 = +22.64%
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);

import { saved, router, openPage, resetRecorders, findButton } from './_pageHelpers.js';
import PriceCardsIndex from '@/Pages/Projects/PriceCards/Index.vue';
import PriceCardForm from '@/Pages/Projects/PriceCards/Form.vue';

const stubs = { ProjectNav: true };
beforeEach(() => { resetRecorders(); globalThis.confirm = vi.fn(() => true); });

describe('Price Cards list', () => {
    const project = { id: 5, currency: 'EGP' };
    const groups = [
        { unit_name: '175m² Apartment', floor_type_id: 1, floor_type_name: 'Typical Floor', project_type: 'residential', saleable_area_sqm: 175, selling_structure: 'per_floor', building_count: 2, total_units: 40, price_card_id: 9, standard_price_per_sqm: 10600 },
        { unit_name: 'Shop', floor_type_id: 2, floor_type_name: null, project_type: 'commercial', saleable_area_sqm: 60, selling_structure: 'whole_building', building_count: 1, total_units: 10, price_card_id: null },
    ];

    it('shows counts: unit types, priced, not priced, total units', () => {
        const w = openPage(PriceCardsIndex, { project, groups, sectionStatus: {} }, { stubs });
        const nums = w.findAll('.mrp-kpi-row-4 .mrp-num').map((n) => n.text());
        expect(nums).toEqual(['2', '1', '1', '50']);
    });

    it('shows the price of priced groups and "Not priced yet" for the others', () => {
        const w = openPage(PriceCardsIndex, { project, groups, sectionStatus: {} }, { stubs });
        expect(w.text()).toContain('10,600 EGP/m²');
        expect(w.text()).toContain('Not priced yet');
        expect(w.text()).toContain('Whole Building');
    });

    it('shows the empty message when there is nothing to price', () => {
        const w = openPage(PriceCardsIndex, { project, groups: [], sectionStatus: {} }, { stubs });
        expect(w.text()).toContain('No unit types found yet');
    });

    it('a priced group opens its price card for editing', async () => {
        const w = openPage(PriceCardsIndex, { project, groups, sectionStatus: {} }, { stubs });
        await w.findAll('.mrp-table-row--link')[0].trigger('click');
        expect(router.visit).toHaveBeenCalledWith('/projects.price-cards.edit?0=5&1=9');
    });

    it('an unpriced group opens a new price card carrying its details', async () => {
        const w = openPage(PriceCardsIndex, { project, groups, sectionStatus: {} }, { stubs });
        await w.findAll('.mrp-table-row--link')[1].trigger('click');
        const url = router.visit.mock.calls[0][0];
        expect(url).toContain('/projects.price-cards.create');
        expect(url).toContain('unit_name=Shop');
        expect(url).toContain('project_type=commercial');
        expect(url).toContain('saleable_area_sqm=60');
    });
});

describe('Price Card form', () => {
    const project = { id: 5, currency: 'EGP', corporate_tax_rate: 22.5 };
    const signature = { unit_name: '175m² Apartment', floor_type_id: 1, floor_type_name: 'Typical Floor', project_type: 'residential', saleable_area_sqm: 175, selling_structure: 'per_floor' };
    const open = (extra = {}) => openPage(PriceCardForm, { project, signature, priceCard: null, coverage: { building_count: 2, total_units: 40 }, sectionStatus: {}, ...extra }, { stubs });
    const money = (w, i) => w.findAll('input[inputmode="decimal"]')[i];
    const pct = (w) => w.findAll('input[type="number"][max="100"]');
    const method = (w, v) => w.find(`input[type="radio"][value="${v}"]`).setValue(true);

    async function fillCostPlus(w) {
        await money(w, 0).setValue('8000');
        const [mkt, sales, admin] = pct(w);
        await mkt.setValue('2'); await sales.setValue('3'); await admin.setValue('1');
        await w.find('input[type="number"][step="0.01"][min="0"]:not([max])').setValue('25');
    }

    it('starts as Cost-Plus', () => {
        expect(open().find('input[type="radio"][value="cost_plus"]').element.checked).toBe(true);
    });

    it('Cost-Plus works out 8,480 total cost and a 10,600 standard price', async () => {
        const w = open();
        await fillCostPlus(w);
        expect(w.text()).toContain('8,480');
        expect(w.text()).toContain('2,120');
        expect(w.text()).toContain('10,600');
    });

    it('Margin-on-Price works out 10,810.81', async () => {
        const w = open();
        await method(w, 'margin_on_price');
        await money(w, 0).setValue('8000');
        const [mkt, sales, admin, margin] = pct(w);
        await mkt.setValue('2'); await sales.setValue('3'); await admin.setValue('1'); await margin.setValue('20');
        expect(w.text()).toContain('10,810.81');
    });

    it('Margin-on-Price with "adjust for tax" at 22.5% tax gives 11,731.32', async () => {
        const w = open();
        await method(w, 'margin_on_price');
        await money(w, 0).setValue('8000');
        const [mkt, sales, admin, margin] = pct(w);
        await mkt.setValue('2'); await sales.setValue('3'); await admin.setValue('1'); await margin.setValue('20');
        await w.find('input[type="checkbox"]').setValue(true);
        expect(w.text()).toContain('25.8065');
        expect(w.text()).toContain('11,731.32');
    });

    it('Margin-on-Price shows 0 instead of a crazy number when the percentages reach 100%', async () => {
        const w = open();
        await method(w, 'margin_on_price');
        await money(w, 0).setValue('8000');
        const [mkt, sales, admin, margin] = pct(w);
        await mkt.setValue('30'); await sales.setValue('30'); await admin.setValue('20'); await margin.setValue('20');
        await findButton(w, 'Save Price Card').trigger('click');
        expect(w.find('.mrp-num[style*="font-weight: 700"]').text()).toBe('0');
    });

    it('Direct pricing uses the typed price and hides the cost boxes', async () => {
        const w = open();
        await method(w, 'direct');
        expect(w.text()).toContain('Direct Price');
        await money(w, 0).setValue('12000');
        await findButton(w, 'Save Price Card').trigger('click');
        expect(saved[0].data.pricing_method).toBe('direct');
        expect(saved[0].data.manual_price_per_sqm).toBe(12000);
    });

    it('add-ons are a % of the standard price (5% of 10,600 = 530)', async () => {
        const w = open();
        await fillCostPlus(w);
        const garden = w.findAll('input[type="number"][max="100"]').at(-4);
        await garden.setValue('5');
        expect(w.text()).toContain('→ 530/m²');
    });

    it('unique price previews standard + 7% = 11,342', async () => {
        const w = open();
        await fillCostPlus(w);
        await w.find('input[placeholder="7"]').setValue('7');
        expect(w.text()).toContain('11,342 EGP');
    });

    it('market comparison shows the variance (13,000 vs 10,600 = +22.64%)', async () => {
        const w = open();
        expect(w.text()).toContain('—');
        await fillCostPlus(w);
        await money(w, 1).setValue('13000');
        expect(w.text()).toContain('+22.64%');
        await money(w, 1).setValue('9000');
        expect(w.text()).toContain('-15.09%');
    });

    it('Save Price Card posts the unit signature and the typed figures', async () => {
        const w = open();
        await fillCostPlus(w);
        await findButton(w, 'Save Price Card').trigger('click');
        expect(saved).toHaveLength(1);
        expect(saved[0]).toMatchObject({ method: 'post', url: '/projects.price-cards.store/5' });
        expect(saved[0].data).toMatchObject({
            unit_name: '175m² Apartment', floor_type_id: 1, project_type: 'residential', saleable_area_sqm: 175,
            pricing_method: 'cost_plus', construction_cost_per_sqm: 8000, marketing_percent: 2, sales_percent: 3, admin_percent: 1, markup_percent: 25,
        });
    });

    it('a saved card opens with its values; Save sends a PUT; Delete asks first', async () => {
        const priceCard = { id: 9, pricing_method: 'margin_on_price', construction_cost_per_sqm: 7000, marketing_percent: 2, sales_percent: 2, admin_percent: 1, margin_percent: 15, tax_adjust_margin: false };
        const w = open({ priceCard });
        expect(w.find('input[type="radio"][value="margin_on_price"]').element.checked).toBe(true);
        expect(money(w, 0).element.value).toBe('7,000');
        await findButton(w, 'Save Price Card').trigger('click');
        expect(saved[0]).toMatchObject({ method: 'put', url: '/projects.price-cards.update?0=5&1=9' });
        await findButton(w, 'Delete').trigger('click');
        expect(globalThis.confirm).toHaveBeenCalled();
        expect(router.delete).toHaveBeenCalledWith('/projects.price-cards.destroy?0=5&1=9');
    });

    it('a new card has no Delete button', () => {
        expect(findButton(open(), 'Delete')).toBeFalsy();
    });

    it('Delete answered No deletes nothing', async () => {
        globalThis.confirm = vi.fn(() => false);
        const w = open({ priceCard: { id: 9, pricing_method: 'direct', manual_price_per_sqm: 5000 } });
        await findButton(w, 'Delete').trigger('click');
        expect(router.delete).not.toHaveBeenCalled();
    });

    it('shows server errors under the cost box', async () => {
        const w = open();
        w.vm.$.setupState.form.setError('construction_cost_per_sqm', 'Enter the construction cost.');
        await w.vm.$nextTick();
        expect(w.text()).toContain('Enter the construction cost.');
    });
});
