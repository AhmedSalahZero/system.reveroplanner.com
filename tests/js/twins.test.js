// ══════════════════════════════════════════════════════════════════
//  Some numbers are worked out twice: by the server, and by the page while the user types. Both copies get the same
//  inputs (tests/Fixtures/twins) and have to give the same answer, which was worked out outside the application.
//  tests/Unit/TwinsTest.php is the other half.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);

import { openPage } from './_pageHelpers.js';
import { groupSeries } from '@/Utils/funding';
import { rowTotal } from '@/Utils/financeFormat';
import { weightsOf, priceFactor } from '@/Utils/salesPlan';
import { curveWeights, baseCost } from '@/Utils/construction';
import { unitRent, unitsRented } from '@/Utils/rentPlan';
import { footprintOf, floorBua, floorSaleable } from '@/Utils/property';
import { permitFor } from '@/Utils/landUse';
import { splitBetween } from '@/Utils/landSplit';
import { sellMonths, sellYears, evenSales, unitCount, saleableTotal, builtArea, constructionCost, unitsTotal } from '@/Utils/quickStudy';
import PriceCard from '@/Pages/Projects/PriceCards/Form.vue';

const cases = (file, list) => JSON.parse(readFileSync(resolve(__dirname, `../Fixtures/twins/${file}.json`), 'utf8'))[list];
const near = (got, want, name, delta = 0.001) => {
    const [a, b] = [[got].flat(), [want].flat()];
    expect(a.length, name).toBe(b.length);
    a.forEach((v, i) => expect(Math.abs(v - b[i]), `${name}: ${v} instead of ${b[i]}`).toBeLessThanOrEqual(delta));
};

describe('the page works out what the server works out', () => {
    it('months grouped in periods', () => cases('periods', 'group').forEach((c, i) => {
        const values = c.values ?? Array.from({ length: c.months }, (_, m) => ((m * 7) % 13) * 1000);
        const g = groupSeries(c.start, values, c.view, c.how);
        expect(g.map((p) => p.label)).toEqual(c.labels);
        near(g.map((p) => p.value), c.out, `case ${i}`);
        near(rowTotal(values, c.how), c.total, `case ${i}, total`);
    }));
    it('the pace and the price of the sales', () => {
        cases('sales', 'weights').forEach((c) => near(weightsOf(c.spread, c.period, c.yearly), c.out, `${c.spread} ${c.period}`, 1e-9));
        cases('sales', 'factor').forEach((c, i) => near(priceFactor(c.month, c.rise, c.every), c.out, `case ${i}`, 1e-9));
    });
    it('the pace and the cost of the construction', () => {
        cases('construction', 'curve').forEach((c) => near(curveWeights(c.curve, c.months), c.out, `${c.curve} ${c.months}`, 1e-9));
        cases('construction', 'cost').forEach((c, i) => near(
            baseCost({ kind: 'building', scope: 'phase', compound_land_id: 1, cost_mode: c.mode, rate: c.rate }, [{ id: 1, properties: [{ id: 1, bua: c.bua, units: c.units }] }]), c.out, `case ${i}`, 0.0051));
    });
    it('the rent of the units', () => cases('rent', 'unit').forEach((c, i) => {
        const type = { for_rent: c.free, saleable_area_sqm: c.area };
        const row = { units_for_rent: c.units, rent_per_unit: c.per_unit, rent_per_sqm: c.per_sqm };
        near([unitsRented(type, row), unitRent(type, row), unitsRented(type, row) * unitRent(type, row)], [c.out.units, c.out.rent, c.out.monthly], `case ${i}`, 0.0051);
    }));
    it('the areas of a floor', () => cases('areas', 'floor').forEach((c, i) => {
        const foot = footprintOf({ plot_area_sqm: c.plot, permitted_construction_percent: c.percent });
        const row = { construction_percent: c.build, count: c.count, saleable_conversion_mode: c.mode, saleable_conversion_value: c.value };
        near([foot, floorBua(foot, row), floorSaleable(foot, row)], [c.out.footprint, c.out.bua, c.out.saleable], `case ${i}`);
    }));
    // The page rounds the land and the footprint on the way, the server only the result: up to 0.1 m² apart (the page shows whole m²).
    it('the permitted area', () => cases('areas', 'permit').forEach((c, i) => {
        near(permitFor(c.land, { land_share_percent: c.share, construction_percent: c.percent, max_floors: c.floors }).permitBua, c.out, `case ${i}`, 0.1);
    }));
    it('the land shared between the phases', () => cases('areas', 'split').forEach((c, i) => {
        splitBetween({ land_area_sqm: c.area, total_land_cost: c.cost }, c.shares).forEach((s, k) => near([s.area, s.cost], c.out[k], `case ${i}, phase ${k}`));
    }));
    it('land that is not shared in full yet: every phase has its own percent', () => {
        expect(splitBetween({ land_area_sqm: 1000, total_land_cost: null }, [30, 20])).toEqual([{ area: 300, cost: null }, { area: 200, cost: null }]);
        expect(splitBetween({ land_area_sqm: 1000 }, [60, ''])).toEqual([{ area: 600, cost: null }, { area: null, cost: null }]);
        expect(splitBetween({ land_area_sqm: 1000 }, [])).toEqual([]);
    });
    it('the Quick Study', () => {
        cases('quick-study', 'even').forEach((c, i) => {
            const q = { years: c.years, sales_start: c.start };
            expect([sellMonths(q), sellYears(q)]).toEqual([c.out.months, c.out.years]);
            near(evenSales(c.start, c.years), c.out.sales, `case ${i}`);
        });
        cases('quick-study', 'numbers').forEach((c, i) => {
            const none = { area: 0, unit_size: 100, built: 0, eff: 85, rate: 0 };
            const q = { uses: Object.fromEntries(['res', 'com', 'adm', 'med'].map((k) => { const u = c.uses[k] ?? none; return [k, { area: u.area, unit_size: u.unit_size, cons: u }]; })) };
            Object.entries(c.out.units).forEach(([k, n]) => expect(unitCount(q, k)).toBe(n));
            near([saleableTotal(q), builtArea(q), constructionCost(q)], [c.out.saleable, c.out.built, c.out.cost], `case ${i}`, 0.006);
            expect(unitsTotal(q)).toBe(Object.values(c.out.units).reduce((a, b) => a + b, 0));
        });
    });
    it('the price cards', async () => {
        const w = openPage(PriceCard, {
            project: { id: 1, name: 'P', currency: 'EGP', corporate_tax_rate: 0 }, signature: { unit_name: 'Flat', saleable_area_sqm: 100, project_type: 'residential' },
            priceCard: { id: 1, pricing_method: 'cost_plus', tax_adjust_margin: true },
        }, { stubs: { ProjectNav: true } });
        for (const [i, c] of cases('price-card', 'card').entries()) {       // the two methods and both tax rates, on one open page
            await w.setProps({ project: { id: 1, name: 'P', currency: 'EGP', corporate_tax_rate: c.tax } });
            Object.assign(w.vm.form, { construction_cost_per_sqm: c.cost, marketing_percent: c.marketing, sales_percent: c.sales, admin_percent: c.admin, markup_percent: c.markup, margin_percent: c.margin });
            w.vm.form.pricing_method = 'cost_plus';
            near([w.vm.costPlus.totalCost, w.vm.standardPricePerSqm], [c.out.total, c.out.cost_plus], `case ${i}`, 0.0101);      // half a piaster
            w.vm.form.pricing_method = 'margin_on_price';
            near(w.vm.standardPricePerSqm, c.out.margin_on_price, `case ${i}, margin`, 0.0101);
        }
    });
});
