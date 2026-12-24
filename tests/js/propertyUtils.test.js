// ══════════════════════════════════════════════════════════════════
//  propertyUtils.test.js
//
//  The rules and arithmetic of the ONE property form (Utils/property.js),
//  plus the PermitBox. Worked example: plot 600 m² x 50% = 300 m² footprint;
//  a floor of 100% x 1 = 300 m² built; ÷ 1.2 = 250 m² saleable.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);

import { openPage } from './_pageHelpers.js';
import PermitBox from '@/Components/PermitBox.vue';
import {
    blankUnit, blankFloor, normaliseProperty, syncToPropertyUses, toggleUse, toggleFloorUse, typeOptionsFor,
    footprintOf, floorBua, floorSaleable, unitSaleable, floorUnitsTotal, floorUnitCount, floorRemaining, floorOver,
} from '@/Utils/property';

const prop = () => normaliseProperty({
    name: 'Tower', categories: ['residential', 'commercial'], plot_area_sqm: 600, permitted_construction_percent: 50,
    floors: [{ floor_type_id: 1, count: 1, construction_percent: 100, saleable_conversion_value: 1.2, categories: ['residential', 'commercial'], units: [{ name: 'Flat', category: 'commercial', count: 2, saleable_area_sqm: 100, property_type_id: 21 }] }],
}, ['residential']);

describe('uses', () => {
    it('a property always keeps one use; floors and units follow it', () => {
        const f = prop();
        toggleUse(f, 'commercial');
        expect(f.categories).toEqual(['residential']);
        expect(f.floors[0].categories).toEqual(['residential']);
        expect(f.floors[0].units[0]).toMatchObject({ category: 'residential', property_type_id: null });   // the Type goes with the old use
        toggleUse(f, 'residential');
        expect(f.categories).toEqual(['residential']);
    });
    it('a floor keeps at least one use and the unit moves to what is left', () => {
        const f = prop();
        toggleFloorUse(f.floors[0], 'commercial');
        expect(f.floors[0].categories).toEqual(['residential']);
        expect(f.floors[0].units[0].category).toBe('residential');
        toggleFloorUse(f.floors[0], 'residential');
        expect(f.floors[0].categories).toEqual(['residential']);
    });
    it('a floor never holds a use the property lacks (tidied when opened)', () => {
        const f = normaliseProperty({ categories: ['residential'], floors: [{ categories: ['residential', 'medical'], units: [] }] });
        syncToPropertyUses(f);
        expect(f.floors[0].categories).toEqual(['residential']);
    });
    it('new floors start with all of the property\'s uses; a property with none gets the first allowed', () => {
        expect(blankFloor(['residential', 'commercial']).categories).toEqual(['residential', 'commercial']);
        expect(normaliseProperty({}, ['commercial', 'medical']).categories).toEqual(['commercial']);
    });
    it('whole-building unit follows the property uses too', () => {
        const f = normaliseProperty({ categories: ['commercial'], whole_unit: { category: 'medical', property_type_id: 5 } });
        syncToPropertyUses(f);
        expect(f.whole_unit).toMatchObject({ category: 'commercial', property_type_id: null });
    });
});

describe('types', () => {
    it('offers only the Types of the unit\'s own use', () => {
        const by = { residential: [{ id: 1 }], commercial: [{ id: 2 }] };
        expect(typeOptionsFor(by, 'commercial')).toEqual([{ id: 2 }]);
        expect(typeOptionsFor(by, 'medical')).toEqual([]);
        expect(typeOptionsFor(undefined, 'medical')).toEqual([]);
    });
    it('a blank unit has Position empty and every add-on area empty', () => {
        expect(blankUnit(['commercial'])).toMatchObject({ category: 'commercial', property_type_id: null, position: null, roof_sqm: null, parking_slot_count: null, count: 1 });
    });
});

describe('arithmetic', () => {
    it('footprint 600 x 50% = 300; floor built 300; saleable 250; units 200 leave 50', () => {
        const f = prop();
        const fp = footprintOf(f);
        expect(fp).toBe(300);
        expect(floorBua(fp, f.floors[0])).toBe(300);
        expect(floorSaleable(fp, f.floors[0])).toBe(250);
        expect(unitSaleable(f.floors[0].units[0])).toBe(200);
        expect(floorUnitsTotal(f.floors[0])).toBe(200);
        expect(floorUnitCount(f.floors[0])).toBe(2);
        expect(floorRemaining(fp, f.floors[0])).toBe(50);
        expect(floorOver(fp, f.floors[0])).toBe(false);
    });
    it('markup mode adds a %; a zero divisor gives 0; a missing plot gives no footprint', () => {
        const f = prop();
        f.floors[0].saleable_conversion_mode = 'markup';
        f.floors[0].saleable_conversion_value = 10;
        expect(floorSaleable(300, f.floors[0])).toBe(330);
        f.floors[0].saleable_conversion_mode = 'divide';
        f.floors[0].saleable_conversion_value = 0;
        expect(floorSaleable(300, f.floors[0])).toBe(0);
        expect(footprintOf({ plot_area_sqm: null, permitted_construction_percent: 50 })).toBe(0);
    });
    it('units bigger than the floor are over; a tiny rounding gap is not', () => {
        const f = prop();
        f.floors[0].units[0].saleable_area_sqm = 150;
        expect(floorOver(300, f.floors[0])).toBe(true);
        f.floors[0].units[0].saleable_area_sqm = 125;
        expect(floorOver(300, f.floors[0])).toBe(false);
    });
});

describe('PermitBox', () => {
    const permit = {
        residential: { permit: 5000, used: 3200, left: 1800, over: false },
        commercial: { permit: null, used: 0, left: null, over: false },
        medical: { permit: 100, used: 150, left: -50, over: true },
    };
    it('shows permitted / used / remaining, "Over by" in red, and hides a use with nothing at all', () => {
        const w = openPage(PermitBox, { permit });
        expect(w.find('[data-test="permit-residential"]').text()).toContain('Remaining: 1,800 m²');
        expect(w.find('[data-test="permit-medical"]').text()).toContain('Over by: 50 m²');
        expect(w.find('[data-test="permit-medical"] .mrp-num').attributes('style')).toContain('danger');
        expect(w.find('[data-test="permit-commercial"]').exists()).toBe(false);
    });
    it('shows nothing when there is nothing to show', () => {
        expect(openPage(PermitBox, { permit: {} }).find('[data-test="permit-box"]').exists()).toBe(false);
    });
});
