// ══════════════════════════════════════════════════════════════════
//  propertyBankPages.test.js
//
//  Settings → Property Bank: reusable property templates.
//   - list + "Add Property" pop-up (name, category buttons, plot, % )
//   - template editor: categories, floors, units, per-floor saleable
//     capacity (Allocated / Remaining / Over by), whole-building switch,
//     category → type filtering, add-on areas (garden, roof, parking …) always optional
//   - the editor IS the shared PropertyForm: same screen as a property in a study, but no Count
//   - Save Template sends a PUT
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);

import { saved, router, openPage, resetRecorders, findButton, findExact } from './_pageHelpers.js';
import BankIndex from '@/Pages/Settings/PropertyBank/Index.vue';
import BankEdit from '@/Pages/Settings/PropertyBank/Edit.vue';
import PropertyForm from '@/Components/PropertyForm.vue';

beforeEach(() => { resetRecorders(); globalThis.confirm = vi.fn(() => true); });

describe('Property Bank list', () => {
    const categories = ['residential', 'commercial', 'administrative', 'medical'];
    const templates = [
        { id: 1, name: 'Topaz Type A', categories: ['residential'], plot_area_sqm: 600, footprint_sqm: 300, floor_count: 8, unit_count: 32 },
        { id: 2, name: 'Mall Block', categories: ['commercial', 'administrative'], plot_area_sqm: 900, footprint_sqm: 450, floor_count: 3, unit_count: 12 },
    ];
    const open = (t = templates) => openPage(BankIndex, { templates: t, categories });

    it('shows each template with categories, plot, footprint, floors and units', () => {
        const w = open();
        ['Topaz Type A', 'Mall Block', 'Residential', 'Commercial', 'Administrative', '600 m²', '450 m²', '8 floors', '12 units'].forEach((x) => expect(w.text()).toContain(x));
    });

    it('shows the empty message and an Add button', () => {
        const w = open([]);
        expect(w.find('.mrp-empty').exists()).toBe(true);
        expect(findButton(w, 'Add Property')).toBeTruthy();
    });

    it('clicking a template opens it; Delete asks first and does not open it', async () => {
        const w = open();
        await w.findAll('.mrp-table-row--link')[1].trigger('click');
        expect(router.visit).toHaveBeenCalledWith('/property-bank.edit/2');
        router.visit.mockClear();
        await w.findAll('button[title="Delete"]')[0].trigger('click');
        expect(globalThis.confirm).toHaveBeenCalled();
        expect(router.delete).toHaveBeenCalledWith('/property-bank.destroy/1');
        expect(router.visit).not.toHaveBeenCalled();
    });

    it('Delete answered No deletes nothing', async () => {
        globalThis.confirm = vi.fn(() => false);
        const w = open();
        await w.findAll('button[title="Delete"]')[0].trigger('click');
        expect(router.delete).not.toHaveBeenCalled();
    });

    it('Add Property: pick categories, type name/plot → Create & Continue posts them', async () => {
        const w = open();
        await findButton(w, 'Add Property').trigger('click');
        expect(w.find('input[max="100"]').element.value).toBe('60');
        await w.find('input[type="text"]').setValue('Sky Tower');
        await findExact(w, 'Residential').trigger('click');
        await findExact(w, 'Medical').trigger('click');
        await findExact(w, 'Medical').trigger('click');            // toggled off again
        await w.find('input[step="0.01"][min="0.01"]:not([max])').setValue('800');
        await findButton(w, 'Create & Continue').trigger('click');
        expect(saved).toHaveLength(1);
        expect(saved[0]).toMatchObject({ method: 'post', url: '/property-bank.store' });
        expect(saved[0].data).toMatchObject({ name: 'Sky Tower', categories: ['residential'], plot_area_sqm: 800, permitted_construction_percent: 60 });
    });

    it('Cancel saves nothing and the next Add starts empty', async () => {
        const w = open();
        await findButton(w, 'Add Property').trigger('click');
        await w.find('input[type="text"]').setValue('Temp');
        await findButton(w, 'Cancel').trigger('click');
        expect(saved).toHaveLength(0);
        await findButton(w, 'Add Property').trigger('click');
        expect(w.find('input[type="text"]').element.value).toBe('');
    });

    it('shows server errors on the category and name', async () => {
        const w = open();
        await findButton(w, 'Add Property').trigger('click');
        w.vm.$.setupState.form.setError('categories', 'Pick at least one category.');
        await w.vm.$nextTick();
        expect(w.text()).toContain('Pick at least one category.');
    });
});

describe('Property template editor', () => {
    const props = (tpl = {}) => ({
        template: {
            id: 6, name: 'Topaz Type A', categories: ['residential', 'commercial'], plot_area_sqm: 600, permitted_construction_percent: 50, selling_structure: 'per_floor', template_unit: null,
            floors: [{ floor_type_id: 2, count: 1, construction_percent: 100, categories: ['residential', 'commercial'], saleable_conversion_mode: 'divide', saleable_conversion_value: 1.2, units: [] }],
            ...tpl,
        },
        categories: ['residential', 'commercial', 'administrative', 'medical'],
        floorTypes: [{ id: 1, name: 'Basement' }, { id: 2, name: 'Ground Floor' }, { id: 3, name: 'Repeating Floor' }, { id: 4, name: 'Roof Floor' }],
        positions: ['front', 'back', 'side', 'front_corner'],
        propertyTypesByCategory: { residential: [{ id: 1, name: 'Apartment' }, { id: 2, name: 'Duplex' }], commercial: [{ id: 3, name: 'Shop' }] },
    });
    const open = (tpl) => openPage(BankEdit, props(tpl));
    const floorHeader = (w, i = 0) => w.findAll('.mrp-card > [role="button"]')[i];

    it('opens with the saved template', () => {
        const w = open();
        expect(w.find('input[type="text"]').element.value).toBe('Topaz Type A');
        expect(w.find('input[step="0.01"][min="0.01"]:not([max])').element.value).toBe('600');
    });

    it('Save Template sends a PUT with the template and its floors', async () => {
        const w = open();
        await findButton(w, 'Save Template').trigger('click');
        expect(saved[0]).toMatchObject({ method: 'put', url: '/property-bank.update/6' });
        expect(saved[0].data).toMatchObject({ name: 'Topaz Type A', plot_area_sqm: 600, permitted_construction_percent: 50, categories: ['residential', 'commercial'] });
        expect(saved[0].data.floors[0]).toMatchObject({ floor_type_id: 2, saleable_conversion_value: 1.2 });
        expect(saved[0].data.count).toBeUndefined();            // a bank design has no Count
    });

    it('template category buttons switch categories on and off', async () => {
        const w = open();
        await findExact(w, 'Medical').trigger('click');
        await findExact(w, 'Residential').trigger('click');
        await findButton(w, 'Save Template').trigger('click');
        expect(saved[0].data.categories).toEqual(['commercial', 'medical']);
    });

    it('Add Floor adds a floor row open for editing; Remove deletes it', async () => {
        const w = open();
        await findButton(w, 'Add Floor').trigger('click');
        expect(w.findAll('button[title="Remove"]')).toHaveLength(2);
        await findButton(w, 'Save Template').trigger('click');
        expect(saved[0].data.floors[1]).toMatchObject({ floor_type_id: null, count: 1, construction_percent: 100, categories: ['residential', 'commercial'] });
        await w.findAll('button[title="Remove"]')[1].trigger('click');
        expect(w.findAll('button[title="Remove"]')).toHaveLength(1);
    });

    it('floor capacity: 600 plot × 50% × 100% ÷ 1.2 = 250 m²; a 2 × 100 m² unit leaves 50 m²', async () => {
        const w = open();
        await floorHeader(w).trigger('click');
        await findButton(w, 'Add Unit Type').trigger('click');
        await w.find('input[placeholder*="175"]').setValue('Flat');
        await w.findAll('input[type="number"][min="1"]').at(-1).setValue('2');
        await w.findAll('input[step="0.01"][min="0.01"]').at(-1).setValue('100');
        const t = w.text();
        expect(t).toContain('250 m²');
        expect(t).toContain('Allocated: 200 m²');
        expect(t).toContain('Remaining: 50 m²');
    });

    it('turns to "Over by" when the units are bigger than the floor can hold', async () => {
        const w = open();
        await floorHeader(w).trigger('click');
        await findButton(w, 'Add Unit Type').trigger('click');
        await w.findAll('input[type="number"][min="1"]').at(-1).setValue('2');
        await w.findAll('input[step="0.01"][min="0.01"]').at(-1).setValue('130');
        expect(w.text()).toContain('Over by: 10 m²');
    });

    it('units: choosing Residential shows Apartment/Duplex; changing category clears the old type', async () => {
        const w = open();
        await floorHeader(w).trigger('click');
        await findButton(w, 'Add Unit Type').trigger('click');
        const selects = () => w.findAll('select');
        const typeSelect = () => selects().find((s) => s.html().includes('Apartment') || s.html().includes('Shop'));
        expect(typeSelect().html()).toContain('Apartment');
        await typeSelect().setValue(2);
        await selects().find((s) => s.html().includes('value="commercial"') && !s.html().includes('Apartment')).setValue('commercial');
        expect(typeSelect().html()).toContain('Shop');
        expect(typeSelect().html()).not.toContain('Apartment');
        await findButton(w, 'Save Template').trigger('click');
        expect(saved[0].data.floors[0].units[0]).toMatchObject({ category: 'commercial', property_type_id: null });
    });

    it('every add-on area (garden, roof, parking, parking slots, storage, other) is offered, always optional', async () => {
        const w = open();
        await floorHeader(w).trigger('click');
        await findButton(w, 'Add Unit Type').trigger('click');
        ['Garden (m²)', 'Roof Area (m²)', 'Parking (m²)', 'Parking Slots', 'Storage (m²)', 'Other (m²)', 'Add-on areas'].forEach((x) => expect(w.text()).toContain(x));
        expect(w.find('[data-test="count"]').exists()).toBe(false);
        expect(w.text()).not.toContain('Uniqueness Price');
    });

    it('unticking a floor category moves its units to the next allowed category', async () => {
        const w = open({
            floors: [{ floor_type_id: 2, count: 1, construction_percent: 100, categories: ['residential', 'commercial'], saleable_conversion_mode: 'divide', saleable_conversion_value: 1,
                units: [{ category: 'commercial', property_type_id: 3, name: 'Shop 1', count: 1, saleable_area_sqm: 50 }] }],
        });
        await floorHeader(w).trigger('click');
        const floorCatButtons = w.findAll('button').filter((b) => ['Residential', 'Commercial'].includes(b.text().trim()));
        const commercialToggle = floorCatButtons.filter((b) => b.text().trim() === 'Commercial').at(-1);
        await commercialToggle.trigger('click');
        await findButton(w, 'Save Template').trigger('click');
        expect(saved[0].data.floors[0].categories).toEqual(['residential']);
        expect(saved[0].data.floors[0].units[0]).toMatchObject({ category: 'residential', property_type_id: null });
    });

    // ── Floors and units follow the PROPERTY's own categories ─────────
    const floorCategoryButtons = (w) => w.findAll('button.mrp-badge').map((b) => b.text().trim());
    const residentialOnly = () => ({
        categories: ['residential'],
        floors: [{ floor_type_id: 2, count: 1, construction_percent: 100, categories: ['residential'], saleable_conversion_mode: 'divide', saleable_conversion_value: 1, units: [] }],
    });

    it('a floor offers only the categories its property has (never Medical or Administrative here)', async () => {
        const w = open(); // property = Residential + Commercial
        await floorHeader(w).trigger('click');
        expect(floorCategoryButtons(w)).toEqual(['Residential', 'Commercial']);
    });

    it('a Residential-only property offers only Residential on its floors', async () => {
        const w = open(residentialOnly());
        await floorHeader(w).trigger('click');
        expect(floorCategoryButtons(w)).toEqual(['Residential']);
    });

    it('a new floor starts with all of the property\'s categories, and only those', async () => {
        const w = open(residentialOnly());
        await findButton(w, 'Add Floor').trigger('click');
        await findButton(w, 'Save Template').trigger('click');
        expect(saved[0].data.floors[1].categories).toEqual(['residential']);
    });

    it('unticking a property category also removes it from its floors and units', async () => {
        const w = open({
            floors: [{ floor_type_id: 2, count: 1, construction_percent: 100, categories: ['residential', 'commercial'], saleable_conversion_mode: 'divide', saleable_conversion_value: 1,
                units: [{ category: 'commercial', property_type_id: 3, name: 'Shop 1', count: 1, saleable_area_sqm: 50 }] }],
        });
        await findExact(w, 'Commercial').trigger('click'); // the property-level button
        await findButton(w, 'Save Template').trigger('click');
        expect(saved[0].data.categories).toEqual(['residential']);
        expect(saved[0].data.floors[0].categories).toEqual(['residential']);
        expect(saved[0].data.floors[0].units[0]).toMatchObject({ category: 'residential', property_type_id: null });
    });

    it('a property always keeps at least one category', async () => {
        const w = open(residentialOnly());
        await findExact(w, 'Residential').trigger('click');
        await findButton(w, 'Save Template').trigger('click');
        expect(saved[0].data.categories).toEqual(['residential']);
    });

    it('a floor always keeps at least one category', async () => {
        const w = open(residentialOnly());
        await floorHeader(w).trigger('click');
        await w.findAll('button.mrp-badge')[0].trigger('click');
        await findButton(w, 'Save Template').trigger('click');
        expect(saved[0].data.floors[0].categories).toEqual(['residential']);
    });

    it('an older template with a stray floor category is tidied when opened', async () => {
        const w = open({
            categories: ['residential'],
            floors: [{ floor_type_id: 2, count: 1, construction_percent: 100, categories: ['residential', 'medical'], saleable_conversion_mode: 'divide', saleable_conversion_value: 1,
                units: [{ category: 'medical', property_type_id: null, name: 'Clinic', count: 1, saleable_area_sqm: 50 }] }],
        });
        await findButton(w, 'Save Template').trigger('click');
        expect(saved[0].data.floors[0].categories).toEqual(['residential']);
        expect(saved[0].data.floors[0].units[0].category).toBe('residential');
    });

    it('the whole-building unit only offers the property\'s categories', async () => {
        const w = open({ selling_structure: 'whole_building', template_unit: { category: 'residential', property_type_id: 1, name: 'Villa', count: 1, saleable_area_sqm: 200 } });
        const unitCategorySelect = w.findAll('select').find((sel) => sel.findAll('option').some((o) => o.element.value === 'residential'));
        expect(unitCategorySelect.findAll('option').map((o) => o.element.value)).toEqual(['residential', 'commercial']);
    });

    it('tells the user that floors and units only use the property\'s categories', () => {
        expect(open().text()).toContain('Floors and units can only use the categories you pick here.');
    });

    it('Whole Building switch shows the template-unit card and Recalculate fills 250 m²', async () => {
        const w = open();
        await w.find('input[type="radio"][value="whole_building"]').setValue(true);
        expect(w.text()).toContain('Recalculate from floor totals');
        await findButton(w, 'Recalculate from floor totals').trigger('click');
        await findButton(w, 'Save Template').trigger('click');
        expect(saved[0].data.selling_structure).toBe('whole_building');
        expect(saved[0].data.template_unit.saleable_area_sqm).toBe(250);
    });

    it('shows server errors for the unit name in whole-building mode', async () => {
        const w = open({ selling_structure: 'whole_building' });
        w.findComponent(PropertyForm).vm.$.setupState.form.setError('template_unit.name', 'Give the unit a name.');
        await w.vm.$nextTick();
        expect(w.text()).toContain('Give the unit a name.');
    });
});
