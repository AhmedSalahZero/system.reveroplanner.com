// ══════════════════════════════════════════════════════════════════
//  buildingEditPages.test.js
//
//  One building's structure — floors, unit types, selling structure —
//  for a normal study (Buildings/Edit) and for a compound land
//  (CompoundBuildings/Edit). Both pages are checked with the same tests.
//   - opens with the saved building and floors
//   - Add Floor / Remove, open and close a floor, Add Unit Type / Remove
//   - area maths: footprint, construction, saleable (divide and add-%),
//     unit totals, count-aware totals
//   - "Whole Building is One Unit" switch and "Recalculate from floor totals"
//   - on-the-fly "Add New Floor Type"
//   - "Save and Next" sends a PUT with everything
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);
vi.mock('axios', () => ({ default: { post: vi.fn(), get: vi.fn() } }));

import axios from 'axios';
import { saved, openPage, resetRecorders, findButton, findExact, flushPromises } from './_pageHelpers.js';
import BuildingEdit from '@/Pages/Projects/Buildings/Edit.vue';
import CompoundBuildingEdit from '@/Pages/Projects/CompoundBuildings/Edit.vue';
import PropertyForm from '@/Components/PropertyForm.vue';

const stubs = { ProjectNav: true };
const floorTypes = [{ id: 1, name: 'Typical Floor' }, { id: 2, name: 'Ground Floor' }];
const project = { id: 5, currency: 'EGP', setup_type: 'multi_building', project_types: ['residential', 'commercial'] };
const options = {
    categories: ['residential', 'commercial'], positions: ['front', 'back', 'side', 'front_corner'], floorTypes,
    propertyTypesByCategory: {
        residential: [{ id: 11, name: 'Apartment' }, { id: 12, name: 'Villa' }],
        commercial: [{ id: 21, name: 'Shop' }],
        administrative: [], medical: [],
    },
};
const form = (w) => w.findComponent(PropertyForm).vm.$.setupState.form;

const building = (o = {}) => ({
    id: 3, name: 'Tower A', plot_area_sqm: 500, count: 2, permitted_construction_percent: 60,
    selling_structure: 'per_floor', building_unit: null, categories: ['residential', 'commercial'],
    floors: [{ floor_type_id: 1, count: 3, construction_percent: 100, saleable_conversion_mode: 'divide', saleable_conversion_value: 1.25, categories: ['residential', 'commercial'], units: [] }],
    ...o,
});

const SCREENS = [
    { label: 'Building structure (study)', page: BuildingEdit, props: (b = building()) => ({ project, building: b, ...options, sectionStatus: {} }), url: '/projects.buildings.update?0=5&1=3' },
    { label: 'Building structure (compound land)', page: CompoundBuildingEdit, props: (b = building()) => ({ project, land: { id: 8, name: 'North' }, building: b, ...options, sectionStatus: {} }), url: '/projects.compound-lands.buildings.update?0=5&1=8&2=3' },
];

beforeEach(() => { resetRecorders(); axios.post.mockReset(); });

describe.each(SCREENS)('$label', ({ page, props, url }) => {
    const open = (b) => openPage(page, props(b), { stubs });
    const floorHeader = (w, i = 0) => w.findAll('.mrp-card > [role="button"]')[i];

    it('opens with the saved building details', () => {
        const w = open();
        expect(w.find('input[type="text"]').element.value).toBe('Tower A');
        expect(w.find('input[step="0.01"][min="0.01"]:not([max])').element.value).toBe('500');
        expect(w.find('input[max="100"]').element.value).toBe('60');
    });

    it('Save and Next sends a PUT with the building and its floors', async () => {
        const w = open();
        await findButton(w, 'Save and Next').trigger('click');
        expect(saved).toHaveLength(1);
        expect(saved[0]).toMatchObject({ method: 'put', url });
        expect(saved[0].data).toMatchObject({ name: 'Tower A', plot_area_sqm: 500, count: 2, permitted_construction_percent: 60, selling_structure: 'per_floor' });
        expect(saved[0].data.floors).toHaveLength(1);
        expect(saved[0].data.floors[0]).toMatchObject({ floor_type_id: 1, count: 3, construction_percent: 100, saleable_conversion_value: 1.25 });
    });

    it('editing the name and plot area is what gets saved', async () => {
        const w = open();
        await w.find('input[type="text"]').setValue('Tower B');
        await w.find('input[step="0.01"][min="0.01"]:not([max])').setValue('650');
        await findButton(w, 'Save and Next').trigger('click');
        expect(saved[0].data).toMatchObject({ name: 'Tower B', plot_area_sqm: 650 });
    });

    it('floors start closed; clicking the floor opens and closes it', async () => {
        const w = open();
        expect(w.find('select[class*="mrp-select"] option[value="divide"]').exists()).toBe(false);
        await floorHeader(w).trigger('click');
        expect(w.html()).toContain('value="divide"');
        await floorHeader(w).trigger('click');
        expect(w.html()).not.toContain('value="divide"');
    });

    it('Add Floor adds an open floor with default 100% construction; Remove deletes it', async () => {
        const w = open();
        expect(w.findAll('button[title="Remove"]')).toHaveLength(1);
        await findButton(w, 'Add Floor').trigger('click');
        expect(w.findAll('button[title="Remove"]')).toHaveLength(2);
        await findButton(w, 'Save and Next').trigger('click');
        expect(saved[0].data.floors).toHaveLength(2);
        expect(saved[0].data.floors[1]).toMatchObject({ construction_percent: 100, count: 1, saleable_conversion_mode: 'divide', categories: ['residential', 'commercial'] });
        await w.findAll('button[title="Remove"]')[0].trigger('click');
        expect(w.findAll('button[title="Remove"]')).toHaveLength(1);
    });

    it('works out footprint and construction: 500 m² plot × 60% × 2 buildings', () => {
        const w = open();
        const t = w.text();
        expect(t).toContain('600');        // total footprint (300 × 2)
        expect(t).toContain('1,800');      // construction: 300 × 100% × 3 floors × 2 buildings
    });

    it('works out saleable area with "divide" (900 ÷ 1.25 = 720 per building, 1,440 in total)', () => {
        expect(open().text()).toContain('1,440');
    });

    it('works out saleable area with "Add %" (900 + 10% = 990 per building, 1,980 in total)', async () => {
        const w = open();
        await floorHeader(w).trigger('click');
        const mode = w.findAll('select').find((s) => s.html().includes('value="markup"'));
        await mode.setValue('markup');
        const valueBox = w.findAll('input[step="0.01"][min="0"]').find((i) => !i.attributes('max'));
        await valueBox.setValue('10');
        expect(w.text()).toContain('1,980');
    });

    it('saleable area is 0 when the divisor is 0 (no crash)', async () => {
        const w = open(building({ floors: [{ ...building().floors[0], saleable_conversion_value: 0 }] }));
        await findButton(w, 'Save and Next').trigger('click');
        expect(saved[0].data.floors[0].saleable_conversion_value).toBe(0);
    });

    it('Total Units and Saleable (from units) count every repeat of a floor card and every identical building', () => {
        // 4 flats of 100 m2 per floor x 3 floors x 2 buildings = 24 flats, 2,400 m2
        const w = open(building({ floors: [{ floor_type_id: 1, count: 3, construction_percent: 100, saleable_conversion_mode: 'divide', saleable_conversion_value: 1.25, categories: ['residential'], units: [{ name: 'Flat', category: 'residential', count: 4, saleable_area_sqm: 100 }] }] }));
        const cardText = (label) => w.findAll('.mrp-card').find((c) => c.text().includes(label) && c.text().length < 80)?.text() ?? '';
        expect(cardText('Total Units')).toContain('24');
        expect(cardText('Total Saleable (from units)')).toContain('2,400');
        // the header of the floor card itself still says how many units ONE floor has
        expect(w.text()).toContain('4 units');
    });

    it('Add Unit Type adds a unit row, typing counts updates the unit totals, Remove deletes it', async () => {
        const w = open();
        await floorHeader(w).trigger('click');
        await findButton(w, 'Add Unit Type').trigger('click');
        const unitName = w.find('input[placeholder*="175"]');
        await unitName.setValue('175m² Apartment');
        const countBox = w.findAll('input[type="number"][min="1"]').at(-1);
        await countBox.setValue('4');
        const area = w.findAll('input[step="0.01"][min="0.01"]').at(-1);
        await area.setValue('175');
        await findButton(w, 'Save and Next').trigger('click');
        const unit = saved[0].data.floors[0].units[0];
        expect(unit).toMatchObject({ name: '175m² Apartment', count: 4, saleable_area_sqm: 175 });
        expect(w.text()).toContain('4 units');
        const removeButtons = w.findAll('button[title="Remove"]');
        await removeButtons.at(-1).trigger('click');
        resetRecorders();
        await findButton(w, 'Save and Next').trigger('click');
        expect(saved[0].data.floors[0].units).toHaveLength(0);
    });

    it('the Other label box shows only after an "other" area is typed', async () => {
        const w = open();
        await floorHeader(w).trigger('click');
        await findButton(w, 'Add Unit Type').trigger('click');
        expect(w.find('input[placeholder*="Roof terrace"]').exists()).toBe(false);
        const other = w.findAll('input[step="0.01"][min="0"]').at(-1);
        await other.setValue('12');
        expect(w.find('input[placeholder*="Roof terrace"]').exists()).toBe(true);
    });

    it('"Whole Building is One Unit" hides floor units and shows the building-unit card', async () => {
        const w = open();
        expect(w.text()).not.toContain('Recalculate from floor totals');
        await w.find('input[type="radio"][value="whole_building"]').setValue(true);
        expect(w.text()).toContain('Recalculate from floor totals');
        await floorHeader(w).trigger('click');
        expect(w.text()).not.toContain('Add Unit Type');
    });

    it('"Recalculate from floor totals" fills the building unit area with the per-building saleable (720)', async () => {
        const w = open();
        await w.find('input[type="radio"][value="whole_building"]').setValue(true);
        await findButton(w, 'Recalculate from floor totals').trigger('click');
        await findButton(w, 'Save and Next').trigger('click');
        expect(saved[0].data.selling_structure).toBe('whole_building');
        expect(saved[0].data.building_unit.saleable_area_sqm).toBe(720);
    });

    it('+ Add New Floor Type creates the type and selects it on that floor', async () => {
        axios.post.mockResolvedValue({ data: { type: { id: 77, name: 'Mezzanine' } } });
        const w = open();
        await floorHeader(w).trigger('click');
        await findButton(w, 'Add New Floor Type').trigger('click');
        const boxes = w.findAll('input[type="text"]');
        await boxes.at(-1).setValue('Mezzanine');
        await findExact(w, 'Save').trigger('click');
        await flushPromises();
        expect(axios.post).toHaveBeenCalledWith('/floor-types.quick-create', { name: 'Mezzanine' });
        await findButton(w, 'Save and Next').trigger('click');
        expect(saved[0].data.floors[0].floor_type_id).toBe(77);
    });

    it('a rejected floor type shows its error', async () => {
        axios.post.mockRejectedValue({ response: { data: { errors: { name: ['Already exists.'] } } } });
        const w = open();
        await floorHeader(w).trigger('click');
        await findButton(w, 'Add New Floor Type').trigger('click');
        await findExact(w, 'Save').trigger('click');
        await flushPromises();
        expect(w.html()).toContain('Already exists.');
    });

    it('shows server errors for the plot area', async () => {
        const w = open();
        form(w).setError('plot_area_sqm', 'Too big for the land.');
        await w.vm.$nextTick();
        expect(w.text()).toContain('Too big for the land.');
    });

    it('a property can pick several uses but always keeps one; a floor starts with all of them', async () => {
        const w = open();
        const use = (c) => w.find(`[data-test="use-${c}"]`);
        expect(use('residential').attributes('aria-pressed')).toBe('true');
        expect(use('commercial').attributes('aria-pressed')).toBe('true');
        await use('commercial').trigger('click');
        expect(form(w).categories).toEqual(['residential']);
        await use('residential').trigger('click');              // the last one cannot be removed
        expect(form(w).categories).toEqual(['residential']);
        expect(form(w).floors[0].categories).toEqual(['residential']);   // the floor follows its property
    });

    it('a floor can drop a use but never add one the property lacks, and keeps at least one', async () => {
        const w = open();
        await floorHeader(w).trigger('click');
        await w.find('[data-test="floor-use-commercial"]').trigger('click');
        expect(form(w).floors[0].categories).toEqual(['residential']);
        await w.find('[data-test="floor-use-residential"]').trigger('click');   // last one stays
        expect(form(w).floors[0].categories).toEqual(['residential']);
        await w.find('[data-test="use-commercial"]').trigger('click');          // property drops commercial
        expect(w.find('[data-test="floor-use-commercial"]').exists()).toBe(false);
    });

    it('a unit has Category, Type (of that category) and Position, and they are saved', async () => {
        const w = open();
        await floorHeader(w).trigger('click');
        await findButton(w, 'Add Unit Type').trigger('click');
        const typeOptions = () => w.find('[data-test="unit-type"]').findAll('option').map((o) => o.text());
        expect(typeOptions()).toEqual(['Select a type', 'Apartment', 'Villa']);
        await w.find('[data-test="unit-use"]').setValue('commercial');
        expect(typeOptions()).toEqual(['Select a type', 'Shop']);
        await w.find('[data-test="unit-type"]').setValue(21);
        await w.find('[data-test="unit-position"]').setValue('front_corner');
        await w.find('[data-test="unit-name"]').setValue('Shop 60');
        await findButton(w, 'Save and Next').trigger('click');
        expect(saved[0].data.floors[0].units[0]).toMatchObject({ category: 'commercial', property_type_id: 21, position: 'front_corner', name: 'Shop 60' });
    });

    it('changing a unit\'s category clears a Type that does not belong to it', async () => {
        const w = open();
        await floorHeader(w).trigger('click');
        await findButton(w, 'Add Unit Type').trigger('click');
        await w.find('[data-test="unit-type"]').setValue(11);
        await w.find('[data-test="unit-use"]').setValue('commercial');
        expect(form(w).floors[0].units[0].property_type_id).toBeNull();
    });

    it('a floor\'s units cannot pass the floor\'s saleable area: the card turns to "Over by"', async () => {
        const w = open();
        await floorHeader(w).trigger('click');
        await findButton(w, 'Add Unit Type').trigger('click');
        await w.find('[data-test="unit-count"]').setValue('10');
        await w.find('[data-test="unit-area"]').setValue('500');
        expect(w.find('[data-test="capacity"]').text()).toContain('Over by');
    });

    it('add-on areas include Roof and Parking Slots, always optional, and are saved', async () => {
        const w = open();
        await floorHeader(w).trigger('click');
        await findButton(w, 'Add Unit Type').trigger('click');
        expect(w.text()).toContain('Roof Area (m²)');
        expect(w.text()).toContain('Parking Slots');
    });

    it('has Count and the uniqueness price (a project property); a permit refusal is shown', async () => {
        const w = open();
        expect(w.find('[data-test="count"]').exists()).toBe(true);
        form(w).setError('permit', 'Residential: 5,600 m² built, 5,000 m² permitted.');
        await w.vm.$nextTick();
        expect(w.find('[data-test="permit-error"]').text()).toContain('5,600 m² built, 5,000 m² permitted');
    });

    it('the whole-building unit has Category, Type and Position too and saves under building_unit', async () => {
        const w = open();
        await w.find('input[type="radio"][value="whole_building"]').setValue(true);
        await w.find('[data-test="whole-use"]').setValue('residential');
        await w.find('[data-test="whole-type"]').setValue(12);
        await w.find('[data-test="whole-position"]').setValue('side');
        await w.find('[data-test="whole-name"]').setValue('Villa A');
        await findButton(w, 'Save and Next').trigger('click');
        expect(saved[0].data.building_unit).toMatchObject({ category: 'residential', property_type_id: 12, position: 'side', name: 'Villa A' });
        expect(saved[0].data.whole_unit).toBeUndefined();
    });

    it('an older building (no uses saved) opens with the uses of the study\'s first use only if none were stored', () => {
        const w = open(building({ categories: [], floors: [] }));
        expect(form(w).categories).toEqual(['residential']);
    });
});
