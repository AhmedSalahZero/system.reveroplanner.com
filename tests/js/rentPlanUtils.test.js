// ══════════════════════════════════════════════════════════════════
//  rentPlanUtils.test.js — the small helpers behind the Rent Plan page.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect } from 'vitest';
import {
    SPREADS, COLLECTIONS, PLAN_DEFAULTS, rowsFor, planForm, phaseForm, phasePayload, isTyped, unitsRented, unitRent, rentSource, leaseMonths,
} from '@/Utils/rentPlan';

const inventory = { unit_types: [{ key: 'a', for_rent: 12, saleable_area_sqm: 100 }, { key: 'b', for_rent: 4, saleable_area_sqm: 50 }] };

describe('the choices', () => {
    it('offers four ways to lease the units and two ways to collect the rent', () => {
        expect(SPREADS.map((s) => s.key)).toEqual(['s_curve', 'even', 'front', 'back']);
        expect(COLLECTIONS.map((c) => c.key)).toEqual(['monthly', 'quarterly']);
    });

    it('every choice has a name and a plain hint', () => {
        [...SPREADS, ...COLLECTIONS].forEach((c) => { expect(c.label).toBeTruthy(); expect(c.hint).toBeTruthy(); });
    });

    it('starts with the same values as the server', () => {
        expect(PLAN_DEFAULTS).toEqual({
            rent_start_after: 3, leasing_period_months: 12, rent_duration_months: null, spread: 's_curve', collection: 'monthly',
            lease_years: 1, insurance_months: 2, rent_increase_percent: 0, unit_rows: [],
        });
    });
});

describe('the rows', () => {
    it('makes one empty row for every unit type', () => {
        expect(rowsFor(inventory)).toEqual([
            { key: 'a', units_for_rent: null, rent_per_unit: null, rent_per_sqm: null },
            { key: 'b', units_for_rent: null, rent_per_unit: null, rent_per_sqm: null },
        ]);
    });

    it('keeps what was typed and drops rows of unit types that are gone', () => {
        const rows = rowsFor(inventory, [{ key: 'b', units_for_rent: 2, rent_per_unit: 900 }, { key: 'gone', rent_per_unit: 1 }]);
        expect(rows).toHaveLength(2);
        expect(rows[1]).toMatchObject({ key: 'b', units_for_rent: 2, rent_per_unit: 900, rent_per_sqm: null });
    });

    it('a plan form is the defaults, the saved values and the rows', () => {
        const f = planForm({ lease_years: 3 }, inventory);
        expect(f.lease_years).toBe(3);
        expect(f.collection).toBe('monthly');
        expect(f.unit_rows).toHaveLength(2);
    });

    it('a phase form carries the phase id', () => {
        const f = phaseForm({ id: 7, inventory, plan: { spread: 'even' } });
        expect(f.phase_id).toBe(7);
        expect(f.plan.spread).toBe('even');
    });

    it('the payload is a copy, so typing never changes what was sent', () => {
        const f = phaseForm({ id: null, inventory, plan: {} });
        const p = phasePayload(f);
        p.plan.unit_rows[0].rent_per_unit = 5;
        expect(f.plan.unit_rows[0].rent_per_unit).toBeNull();
        expect(p.phase_id).toBeNull();
    });
});

describe('the numbers', () => {
    it('knows what counts as typed', () => {
        expect(isTyped(0)).toBe(true);
        expect(isTyped('5')).toBe(true);
        [null, undefined, '', 'abc'].forEach((v) => expect(isTyped(v)).toBe(false));
    });

    it('rents all that are left when nothing is typed, else the number typed but never more than are left', () => {
        const t = inventory.unit_types[0];
        expect(unitsRented(t, { units_for_rent: null })).toBe(12);
        expect(unitsRented(t, {})).toBe(12);
        expect(unitsRented(t, { units_for_rent: 5 })).toBe(5);
        expect(unitsRented(t, { units_for_rent: 0 })).toBe(0);
        expect(unitsRented(t, { units_for_rent: 99 })).toBe(12);
    });

    it('the rent of one unit is the rent per unit, else the rent per m² × the area, else 0', () => {
        const t = inventory.unit_types[0];
        expect(unitRent(t, { rent_per_unit: 8000, rent_per_sqm: 50 })).toBe(8000);
        expect(unitRent(t, { rent_per_sqm: 50 })).toBe(5000);
        expect(unitRent(t, { rent_per_unit: 0, rent_per_sqm: 50 })).toBe(5000);
        expect(unitRent(t, {})).toBe(0);
        expect(unitRent(t, { rent_per_sqm: -3 })).toBe(0);
    });

    it('says which rent counts', () => {
        expect(rentSource({ rent_per_unit: 8000, rent_per_sqm: 50 })).toBe('unit');
        expect(rentSource({ rent_per_sqm: 50 })).toBe('sqm');
        expect(rentSource({})).toBe('none');
        expect(rentSource(undefined)).toBe('none');
    });

    it('a lease of N years is 12 × N months, and at least a year', () => {
        expect(leaseMonths(3)).toBe(36);
        expect(leaseMonths(0)).toBe(12);
        expect(leaseMonths('')).toBe(12);
    });
});
