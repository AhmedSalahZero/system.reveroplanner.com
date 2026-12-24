// ══════════════════════════════════════════════════════════════════
//  landCostUtils.test.js — the small calculations behind the Land Cost page.
//
//  Worked example: a property "Tower" holds 24 flats of 120 m² and 12 flats of
//  90 m². Handing 10 + 5 flats of 120 m² leaves 9 of them; the 15 flats are
//  1,800 m². A phase may give away at most 100% of its sales: its own share
//  plus the share that applies to all phases.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect } from 'vitest';
import {
    propertiesOf, unitTypesOf, optionOfRow, freeUnits, unitsSummary, isCompleteSwap,
    sharesStatus, highestSharePercent, cashPerSqm,
} from '@/Utils/landCost';

const opt = (o) => ({ phase_id: null, phase_name: null, floor_type_id: null, floor_type_name: null, project_type: 'residential', ...o });
const options = [
    opt({ key: 'a', building_id: 3, building_name: 'Tower', unit_name: 'Flat 120', saleable_area_sqm: 120, total: 24 }),
    opt({ key: 'b', building_id: 3, building_name: 'Tower', unit_name: 'Flat 90', saleable_area_sqm: 90, total: 12 }),
    opt({ key: 'c', building_id: 4, building_name: 'Villa block', unit_name: 'Villa', saleable_area_sqm: 300, total: 6 }),
];
const phased = [
    opt({ key: 'p1a', phase_id: 8, phase_name: 'Phase 1', building_id: 10, building_name: 'Topaz', unit_name: 'Studio', saleable_area_sqm: 60, total: 400 }),
    opt({ key: 'p2a', phase_id: 9, phase_name: 'Phase 2', building_id: 11, building_name: 'Ruby', unit_name: 'Villa', saleable_area_sqm: 300, total: 10 }),
    opt({ key: 'p2b', phase_id: 9, phase_name: 'Phase 2', building_id: 11, building_name: 'Ruby', unit_name: 'Duplex', saleable_area_sqm: 200, total: 8 }),
];

describe('properties and unit types', () => {
    it('lists each property once, in order', () => {
        expect(propertiesOf(options, null).map((p) => p.building_name)).toEqual(['Tower', 'Villa block']);
    });
    it('a phase has only its own properties', () => {
        expect(propertiesOf(phased, 8).map((p) => p.building_name)).toEqual(['Topaz']);
        expect(propertiesOf(phased, 9).map((p) => p.building_name)).toEqual(['Ruby']);
        expect(propertiesOf(phased, 77)).toEqual([]);
    });
    it('with no phase given, all properties of the study are listed', () => {
        expect(propertiesOf(phased, null)).toHaveLength(2);
        expect(propertiesOf(phased, undefined)).toHaveLength(2);
    });
    it('a property lists its own unit types', () => {
        expect(unitTypesOf(options, 3).map((o) => o.unit_name)).toEqual(['Flat 120', 'Flat 90']);
        expect(unitTypesOf(phased, 11).map((o) => o.unit_name)).toEqual(['Villa', 'Duplex']);
        expect(unitTypesOf(options, 999)).toEqual([]);
    });
    it('handles empty or missing lists', () => {
        expect(propertiesOf(undefined, null)).toEqual([]);
        expect(unitTypesOf(null, 3)).toEqual([]);
    });
});

describe('free units', () => {
    it('a row with no unit type chosen has nothing to hand over', () => {
        expect(freeUnits(options, [{ option_key: null, units: 5 }], 0)).toBe(0);
        expect(optionOfRow(options, { option_key: null })).toBeNull();
        expect(optionOfRow(options, { option_key: 'zzz' })).toBeNull();
    });
    it('a single row may take all the units of its type', () => {
        expect(freeUnits(options, [{ option_key: 'a', units: 3 }], 0)).toBe(24);
    });
    it('other rows of the same type are taken off', () => {
        const rows = [{ option_key: 'a', units: 10 }, { option_key: 'a', units: 5 }, { option_key: 'b', units: 12 }];
        expect(freeUnits(options, rows, 0)).toBe(24 - 5);
        expect(freeUnits(options, rows, 1)).toBe(24 - 10);
        expect(freeUnits(options, rows, 2)).toBe(12);
    });
    it('never goes below zero', () => {
        const rows = [{ option_key: 'b', units: 5 }, { option_key: 'b', units: 50 }];
        expect(freeUnits(options, rows, 0)).toBe(0);
    });
    it('empty or text counts are read as zero', () => {
        const rows = [{ option_key: 'a', units: '' }, { option_key: 'a', units: null }, { option_key: 'a', units: 'x' }];
        expect(freeUnits(options, rows, 0)).toBe(24);
    });
});

describe('units summary', () => {
    it('adds the units and the m² of every complete row', () => {
        const rows = [{ option_key: 'a', units: 10 }, { option_key: 'a', units: 5 }, { option_key: 'c', units: 2 }];
        expect(unitsSummary(options, rows)).toEqual({ units: 17, area: 15 * 120 + 2 * 300 });
        expect(unitsSummary(options, [{ option_key: 'a', units: 10 }, { option_key: 'a', units: 5 }])).toEqual({ units: 15, area: 1800 });
    });
    it('rows without a unit type do not count', () => {
        expect(unitsSummary(options, [{ option_key: null, units: 99 }, { option_key: 'b', units: 1 }])).toEqual({ units: 1, area: 90 });
    });
    it('nothing gives zero', () => {
        expect(unitsSummary(options, [])).toEqual({ units: 0, area: 0 });
        expect(unitsSummary(options, undefined)).toEqual({ units: 0, area: 0 });
    });
    it('a row is complete with a unit type and at least one unit', () => {
        expect(isCompleteSwap(options, { option_key: 'a', units: 1 })).toBe(true);
        expect(isCompleteSwap(options, { option_key: 'a', units: 0 })).toBe(false);
        expect(isCompleteSwap(options, { option_key: 'a', units: '' })).toBe(false);
        expect(isCompleteSwap(options, { option_key: null, units: 5 })).toBe(false);
    });
});

describe('share of sales', () => {
    const phases = [{ id: 8, name: 'Phase 1' }, { id: 9, name: 'Phase 2' }];

    it('no rows is fine', () => {
        expect(sharesStatus([], phases)).toMatchObject({ state: 'ok', all: 0 });
    });
    it('a phase share and an all-phases share are added for that phase only', () => {
        const s = sharesStatus([{ phase_id: 8, percent: 25 }, { phase_id: null, percent: 5 }], phases);
        expect(s.state).toBe('ok');
        expect(s.all).toBe(5);
        expect(s.perPhase).toEqual([{ id: 8, name: 'Phase 1', own: 25, total: 30 }, { id: 9, name: 'Phase 2', own: 0, total: 5 }]);
    });
    it('exactly 100% is allowed, more is not', () => {
        expect(sharesStatus([{ phase_id: null, percent: 60 }, { phase_id: 8, percent: 40 }], phases).state).toBe('ok');
        expect(sharesStatus([{ phase_id: null, percent: 60 }, { phase_id: 8, percent: 40.01 }], phases).state).toBe('over');
        expect(sharesStatus([{ phase_id: null, percent: 101 }], phases).state).toBe('over');
    });
    it('two rows of one phase are added together', () => {
        expect(sharesStatus([{ phase_id: 9, percent: 70 }, { phase_id: 9, percent: 40 }], phases).state).toBe('over');
    });
    it('a study without phases only has the all-phases rows', () => {
        expect(sharesStatus([{ phase_id: null, percent: 30 }], [])).toEqual({ state: 'ok', all: 30, perPhase: [] });
        expect(sharesStatus([{ phase_id: null, percent: 130 }], []).state).toBe('over');
    });
    it('empty and text percentages count as zero', () => {
        expect(sharesStatus([{ phase_id: null, percent: '' }, { phase_id: null, percent: null }, { phase_id: null, percent: 'abc' }], []).all).toBe(0);
    });
    it('the headline is the highest total of any phase', () => {
        expect(highestSharePercent([{ phase_id: 8, percent: 25 }, { phase_id: 9, percent: 10 }, { phase_id: null, percent: 5 }], phases)).toBe(30);
        expect(highestSharePercent([{ phase_id: null, percent: 12.5 }], [])).toBe(12.5);
        expect(highestSharePercent([], phases)).toBe(0);
    });
});

describe('cash per m²', () => {
    it('worked example: 15,000,000 on 10,000 m² is 1,500 per m²', () => {
        expect(cashPerSqm(15000000, 10000)).toBe(1500);
        expect(cashPerSqm('15000000', '10000')).toBe(1500);
        expect(cashPerSqm(500000000, 100000)).toBe(5000);
    });
    it('rounds to two decimals', () => {
        expect(cashPerSqm(100, 3)).toBe(33.33);
    });
    it('is empty until both numbers are known', () => {
        expect(cashPerSqm(null, 100)).toBeNull();
        expect(cashPerSqm('', 100)).toBeNull();
        expect(cashPerSqm(undefined, 100)).toBeNull();
        expect(cashPerSqm(100, 0)).toBeNull();
        expect(cashPerSqm(100, null)).toBeNull();
    });
    it('a free land (0) is 0 per m²', () => {
        expect(cashPerSqm(0, 100)).toBe(0);
    });
});
