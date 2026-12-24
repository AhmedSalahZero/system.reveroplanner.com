// ══════════════════════════════════════════════════════════════════
//  statisticaPages.test.js — the Statistica screens:
//    Index (cards, filters, add/edit/delete a series), Show (numbers,
//    ranges, values table, add/change/delete/bulk delete, import),
//    Compare, Multivariate (forecast with influencing series) and the
//    shared StatChart.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);

import { saved, router, openPage, resetRecorders, findButton } from './_pageHelpers.js';
import Index from '@/Pages/Statistica/Index.vue';
import Show from '@/Pages/Statistica/Show.vue';
import Compare from '@/Pages/Statistica/Compare.vue';
import Multivariate from '@/Pages/Statistica/Multivariate.vue';
import StatChart from '@/Components/StatChart.vue';

beforeEach(() => { resetRecorders(); globalThis.confirm = vi.fn(() => true); });

const spark = (vals) => vals.map((v, i) => ({ date: `2026-0${i + 1}-01`, value: v }));

const SERIES = [
    { id: 1, name: 'Steel', category: 'commodities', unit: 'EGP / ton', frequency: 'monthly', color: '#1D9E75', description: null, source: null, is_active: true, entry_count: 3, latest_value: 120, latest_date: '2026-03-01', change: 20, change_pct: 20, sparkline: spark([90, 100, 120]) },
    { id: 2, name: 'USD rate', category: 'fx_rates', unit: 'EGP', frequency: 'daily', color: '#378ADD', description: null, source: null, is_active: true, entry_count: 0, latest_value: null, latest_date: null, change: null, change_pct: null, sparkline: [] },
    { id: 3, name: 'Cement', category: 'commodities', unit: '', frequency: 'weekly', color: '#D85A30', description: null, source: null, is_active: true, entry_count: 2, latest_value: 80, latest_date: '2026-02-01', change: -10, change_pct: -11.11, sparkline: spark([90, 80]) },
];

// ── Index ───────────────────────────────────────────────────────
describe('Statistica list', () => {
    it('shows one card per series with the latest value and change', () => {
        const w = openPage(Index, { series: SERIES, canEdit: true });
        expect(w.findAll('[data-test="series-card"]')).toHaveLength(3);
        expect(w.text()).toContain('Steel');
        expect(w.findAll('[data-test="latest"]')[0].text()).toContain('120');
        expect(w.findAll('[data-test="change"]')[1].text()).toContain('No change yet');
        expect(w.findAll('[data-test="spark"]')).toHaveLength(2);
    });

    it('shows the empty message and the add button when there are no series', () => {
        const w = openPage(Index, { series: [], canEdit: true });
        expect(w.find('[data-test="empty"]').exists()).toBe(true);
        expect(w.find('[data-test="series-card"]').exists()).toBe(false);
    });

    it('tells a plain user the admin has not added any, with no add button', () => {
        const w = openPage(Index, { series: [], canEdit: false });
        expect(w.text()).toContain('Your company admin has not added any series yet.');
        expect(w.find('[data-test="add-series"]').exists()).toBe(false);
    });

    it('a user without edit rights sees no pencil or delete', () => {
        const w = openPage(Index, { series: SERIES, canEdit: false });
        expect(w.find('[data-test="edit-series"]').exists()).toBe(false);
        expect(w.find('[data-test="delete-series"]').exists()).toBe(false);
    });

    it('filters by category and by search', async () => {
        const w = openPage(Index, { series: SERIES, canEdit: true });
        await w.find('[data-test="cat-fx_rates"]').trigger('click');
        expect(w.findAll('[data-test="series-card"]')).toHaveLength(1);
        await w.find('[data-test="cat-all"]').trigger('click');
        await w.find('[data-test="search"]').setValue('cem');
        expect(w.findAll('[data-test="series-card"]')).toHaveLength(1);
        await w.find('[data-test="search"]').setValue('zzz');
        expect(w.find('[data-test="none-found"]').exists()).toBe(true);
    });

    it('counts the series and how many have values', () => {
        const w = openPage(Index, { series: SERIES, canEdit: true });
        expect(w.find('[data-test="count"]').text()).toContain('3');
        expect(w.find('[data-test="count"]').text()).toContain('2');
    });

    it('links to Compare and Forecast', () => {
        const w = openPage(Index, { series: SERIES, canEdit: true });
        expect(w.find('[data-test="to-compare"]').attributes('href')).toBe('/statistica.compare');
        expect(w.find('[data-test="to-forecast"]').attributes('href')).toBe('/statistica.multivariate');
    });

    it('New series → fill → Save sends a POST', async () => {
        const w = openPage(Index, { series: SERIES, canEdit: true });
        await w.find('[data-test="add-series"]').trigger('click');
        await w.find('[data-test="f-name"]').setValue('Diesel');
        await w.find('[data-test="f-category"]').setValue('oil_energy');
        await w.find('[data-test="f-frequency"]').setValue('weekly');
        await w.find('[data-test="f-unit"]').setValue('EGP / litre');
        await w.find('[data-test="f-save"]').trigger('click');
        expect(saved).toHaveLength(1);
        expect(saved[0].method).toBe('post');
        expect(saved[0].url).toBe('/statistica.store');
        expect(saved[0].data).toMatchObject({ name: 'Diesel', category: 'oil_energy', frequency: 'weekly', unit: 'EGP / litre' });
    });

    it('the pencil fills the form and Save sends a PUT to that series', async () => {
        const w = openPage(Index, { series: SERIES, canEdit: true });
        await w.findAll('[data-test="edit-series"]')[0].trigger('click');
        expect(w.find('[data-test="f-name"]').element.value).toBe('Steel');
        await w.find('[data-test="f-name"]').setValue('Steel rebar');
        await w.find('[data-test="f-save"]').trigger('click');
        expect(saved[0].method).toBe('put');
        expect(saved[0].url).toBe('/statistica.update/1');
        expect(saved[0].data.name).toBe('Steel rebar');
    });

    it('the colour buttons change the colour sent', async () => {
        const w = openPage(Index, { series: SERIES, canEdit: true });
        await w.find('[data-test="add-series"]').trigger('click');
        const buttons = w.findAll('[data-test="f-colour"]');
        await buttons[3].trigger('click');
        await w.find('[data-test="f-name"]').setValue('X');
        await w.find('[data-test="f-save"]').trigger('click');
        expect(saved[0].data.color).toBe(buttons[3].attributes('aria-label'));
    });

    it('delete asks first, then sends a DELETE; "No" sends nothing', async () => {
        const w = openPage(Index, { series: SERIES, canEdit: true });
        globalThis.confirm = vi.fn(() => false);
        await w.findAll('[data-test="delete-series"]')[0].trigger('click');
        expect(saved).toHaveLength(0);
        globalThis.confirm = vi.fn(() => true);
        await w.findAll('[data-test="delete-series"]')[0].trigger('click');
        expect(saved).toHaveLength(1);
        expect(saved[0].method).toBe('delete');
        expect(saved[0].url).toBe('/statistica.destroy/1');
    });
});

// ── Show ────────────────────────────────────────────────────────
const ONE = { id: 1, name: 'Steel', category: 'commodities', unit: 'EGP / ton', frequency: 'monthly', color: '#1D9E75', description: null, source: 'CAPMAS', is_active: true };
const ENTRIES = [
    { id: 11, entry_date: '2026-01-01', value: 100, notes: null, created_by_name: 'Amal' },
    { id: 12, entry_date: '2026-02-01', value: 110, notes: 'Mill increase', created_by_name: 'Amal' },
    { id: 13, entry_date: '2026-03-01', value: 99, notes: null, created_by_name: null },
    { id: 14, entry_date: '2026-04-01', value: 120, notes: null, created_by_name: null },
];
const FORECAST = [
    { date: '2026-05-01', value: 125, upper: 135, lower: 115 },
    { date: '2026-06-01', value: 130, upper: 142, lower: 118 },
];
const GROWTH = {
    pop: [{ date: '2026-02-01', change: 10, pct: 10 }, { date: '2026-03-01', change: -11, pct: -10 }, { date: '2026-04-01', change: 21, pct: 21.21 }],
    yoy: [],
};
const showProps = (extra = {}) => ({
    series: ONE, entries: ENTRIES, forecast: FORECAST, growth: GROWTH,
    filters: { start_date: '', end_date: '', mode: 'all' },
    bounds: { first: '2026-01-01', last: '2026-04-01', count: 4 },
    canEdit: true, ...extra,
});

describe('Statistica series page', () => {
    it('shows the name, latest value and the values table newest first', () => {
        const w = openPage(Show, showProps());
        expect(w.text()).toContain('Steel');
        const rows = w.findAll('[data-test="entry-row"]');
        expect(rows).toHaveLength(4);
        expect(rows[0].text()).toContain('120');
        expect(rows[3].text()).toContain('100');
    });

    it('draws the chart with the forecast and the toggle hides the forecast', async () => {
        const w = openPage(Show, showProps());
        expect(w.find('[data-test="chart"]').exists()).toBe(true);
        expect(w.find('[data-test="chart-forecast"]').exists()).toBe(true);
        await w.find('[data-test="toggle-forecast"]').trigger('click');
        expect(w.find('[data-test="chart-forecast"]').exists()).toBe(false);
    });

    it('lists the forecast as a table beside the values: date, forecast and range', () => {
        const w = openPage(Show, showProps());
        const rows = w.findAll('[data-test="forecast-row"]');
        expect(rows).toHaveLength(2);
        expect(rows[0].text()).toContain('125');
        expect(rows[0].text()).toContain('115');
        expect(rows[0].text()).toContain('135');
        expect(w.find('[data-test="forecast-empty"]').exists()).toBe(false);
    });

    it('says a forecast needs 4 values in the forecast table when there is none', () => {
        const w = openPage(Show, showProps({ forecast: [] }));
        expect(w.find('[data-test="forecast-empty"]').exists()).toBe(true);
        expect(w.findAll('[data-test="forecast-row"]')).toHaveLength(0);
    });

    it('explains that a forecast needs 4 values when there are too few', () => {
        const w = openPage(Show, showProps({ entries: ENTRIES.slice(0, 2), forecast: [], growth: { pop: [], yoy: [] }, bounds: { first: '2026-01-01', last: '2026-02-01', count: 2 } }));
        expect(w.find('[data-test="need-four"]').exists()).toBe(true);
    });

    it('says there are no values yet for an empty series', () => {
        const w = openPage(Show, showProps({ entries: [], forecast: [], growth: {}, bounds: { first: null, last: null, count: 0 } }));
        expect(w.find('[data-test="no-values"]').exists()).toBe(true);
    });

    it('a range button asks the server for that window', async () => {
        const w = openPage(Show, showProps());
        await w.find('[data-test="range-3m"]').trigger('click');
        expect(router.get).toHaveBeenCalledTimes(1);
        const [url, query] = router.get.mock.calls[0];
        expect(url).toBe('/statistica.show/1');
        expect(query).toEqual({ start_date: '2026-01-01', end_date: '2026-04-01' });
    });

    it('"All" sends empty dates', async () => {
        const w = openPage(Show, showProps({ filters: { start_date: '2026-01-01', end_date: '2026-04-01', mode: 'range' } }));
        await w.find('[data-test="range-all"]').trigger('click');
        expect(router.get.mock.calls[0][1]).toEqual({ start_date: '', end_date: '' });
    });

    it('custom dates are sent when Apply is pressed', async () => {
        const w = openPage(Show, showProps());
        await w.find('[data-test="from"]').setValue('2026-02-01');
        await w.find('[data-test="to"]').setValue('2026-03-01');
        await w.find('[data-test="apply-range"]').trigger('click');
        expect(router.get.mock.calls[0][1]).toEqual({ start_date: '2026-02-01', end_date: '2026-03-01' });
    });

    it('switches the growth bars between period-to-period and year-on-year', async () => {
        const w = openPage(Show, showProps());
        expect(w.find('[data-test="growth-pop"]').exists()).toBe(true);
        await w.find('[data-test="growth-yoy"]').trigger('click');
        expect(w.text()).toContain('Year on year needs values from a year earlier.');
    });

    it('Add a value → Save sends a POST to the series', async () => {
        const w = openPage(Show, showProps());
        await w.find('[data-test="add-entry"]').trigger('click');
        await w.find('[data-test="e-date"]').setValue('2026-05-01');
        await w.find('[data-test="e-value"]').setValue('131.5');
        await w.find('[data-test="e-notes"]').setValue('typed');
        await w.find('[data-test="e-save"]').trigger('click');
        expect(saved[0].method).toBe('post');
        expect(saved[0].url).toBe('/statistica.entries.store/1');
        expect(saved[0].data).toMatchObject({ entry_date: '2026-05-01', value: 131.5, notes: 'typed' });
    });

    it('the pencil on a value fills the form and Save sends a PUT', async () => {
        const w = openPage(Show, showProps());
        await w.findAll('[data-test="edit-entry"]')[2].trigger('click'); // newest first → 3rd is 2026-02-01
        expect(w.find('[data-test="e-date"]').element.value).toBe('2026-02-01');
        expect(w.find('[data-test="e-notes"]').element.value).toBe('Mill increase');
        await w.find('[data-test="e-value"]').setValue('112');
        await w.find('[data-test="e-save"]').trigger('click');
        expect(saved[0].method).toBe('put');
        expect(saved[0].url).toBe('/statistica.entries.update?0=1&1=12');
        expect(saved[0].data.value).toBe(112);
    });

    it('delete a value asks first and then calls the server', async () => {
        const w = openPage(Show, showProps());
        globalThis.confirm = vi.fn(() => false);
        await w.findAll('[data-test="delete-entry"]')[0].trigger('click');
        expect(router.delete).not.toHaveBeenCalled();
        globalThis.confirm = vi.fn(() => true);
        await w.findAll('[data-test="delete-entry"]')[0].trigger('click');
        expect(router.delete).toHaveBeenCalledTimes(1);
        expect(router.delete.mock.calls[0][0]).toBe('/statistica.entries.destroy?0=1&1=14');
    });

    it('select-all then bulk delete sends every id after a confirmation', async () => {
        const w = openPage(Show, showProps());
        await w.find('[data-test="select-all"]').setValue(true);
        await w.find('[data-test="bulk-delete"]').trigger('click');
        expect(router.post).toHaveBeenCalledTimes(1);
        const [url, body] = router.post.mock.calls[0];
        expect(url).toBe('/statistica.entries.bulk-delete/1');
        expect(body.ids.sort()).toEqual([11, 12, 13, 14]);
    });

    it('picking single rows deletes only those', async () => {
        const w = openPage(Show, showProps());
        const boxes = w.findAll('[data-test="select-row"]');
        await boxes[0].setValue(true);
        await boxes[1].setValue(true);
        await w.find('[data-test="bulk-delete"]').trigger('click');
        expect(router.post.mock.calls[0][1].ids.sort()).toEqual([13, 14]);
    });

    it('the import window sends the file to the import address', async () => {
        const w = openPage(Show, showProps());
        await w.find('[data-test="open-import"]').trigger('click');
        const input = w.find('[data-test="i-file"]');
        expect(input.exists()).toBe(true);
        expect(w.find('[data-test="i-save"]').attributes('disabled')).toBeDefined();
        const file = new File(['date,value\n2026-05-01,131'], 'prices.csv', { type: 'text/csv' });
        Object.defineProperty(input.element, 'files', { value: [file], configurable: true });
        await input.trigger('change');
        await w.find('[data-test="i-save"]').trigger('click');
        expect(saved[0].url).toBe('/statistica.import/1');
        expect(saved[0].method).toBe('post');
    });

    it('a view-only person cannot add, import, edit or delete', () => {
        const w = openPage(Show, showProps({ canEdit: false }));
        expect(w.find('[data-test="view-only"]').exists()).toBe(true);
        for (const t of ['add-entry', 'open-import', 'edit-entry', 'delete-entry', 'bulk-delete']) {
            expect(w.find(`[data-test="${t}"]`).exists()).toBe(false);
        }
        expect(w.find('[data-test="template"]').exists()).toBe(false);
    });

    it('shows only the first 100 values and a button for more', async () => {
        const many = Array.from({ length: 130 }, (_, i) => ({ id: 1000 + i, entry_date: `2025-01-${String((i % 28) + 1).padStart(2, '0')}`, value: i + 1, notes: null, created_by_name: null }));
        const w = openPage(Show, showProps({ entries: many, forecast: [], growth: {} }));
        expect(w.findAll('[data-test="entry-row"]')).toHaveLength(100);
        await w.find('[data-test="show-more"]').trigger('click');
        expect(w.findAll('[data-test="entry-row"]')).toHaveLength(130);
    });
});

// ── Compare ─────────────────────────────────────────────────────
const PICK = [
    { id: 1, name: 'Steel', category: 'commodities', unit: 'EGP / ton', color: '#1D9E75', frequency: 'monthly' },
    { id: 2, name: 'USD rate', category: 'fx_rates', unit: 'EGP', color: '#378ADD', frequency: 'daily' },
    { id: 3, name: 'Cement', category: 'commodities', unit: 'EGP / ton', color: '#D85A30', frequency: 'weekly' },
];
const DATA = (ids) => ids.map((id) => ({
    id, name: PICK.find((p) => p.id === id).name, unit: PICK.find((p) => p.id === id).unit, color: PICK.find((p) => p.id === id).color,
    entries: { '2026-01-01': 100 + id, '2026-02-01': 110 + id, '2026-03-01': 120 + id },
}));

describe('Statistica compare page', () => {
    it('says no series are available when the company has none', () => {
        const w = openPage(Compare, { allSeries: [], seriesData: [], selected: [] });
        expect(w.find('[data-test="no-series"]').exists()).toBe(true);
    });

    it('asks for two or more series before drawing', () => {
        const w = openPage(Compare, { allSeries: PICK, seriesData: [], selected: [] });
        expect(w.find('[data-test="hint"]').exists()).toBe(true);
        expect(w.find('[data-test="chart-card"]').exists()).toBe(false);
    });

    it('asks for one more when only one is chosen', () => {
        const w = openPage(Compare, { allSeries: PICK, seriesData: DATA([1]), selected: [1] });
        expect(w.find('[data-test="hint-one"]').exists()).toBe(true);
    });

    it('picking a series reloads the page with the chosen ids', async () => {
        const w = openPage(Compare, { allSeries: PICK, seriesData: DATA([1]), selected: [1] });
        await w.findAll('[data-test="pick"]')[2].trigger('click');
        const [url, query] = router.get.mock.calls[0];
        expect(url).toBe('/statistica.compare');
        expect(query).toEqual({ series: '1,3' });
    });

    it('un-picking the last series reloads with no query', async () => {
        const w = openPage(Compare, { allSeries: PICK, seriesData: DATA([1]), selected: [1] });
        await w.findAll('[data-test="pick"]')[0].trigger('click');
        expect(router.get.mock.calls[0][1]).toEqual({});
    });

    it('draws a line per series with a legend and a statistics row each', () => {
        const w = openPage(Compare, { allSeries: PICK, seriesData: DATA([1, 3]), selected: [1, 3] });
        expect(w.findAll('[data-test="chart-line"]')).toHaveLength(2);
        expect(w.findAll('[data-test="stat-row"]')).toHaveLength(2);
        expect(w.find('[data-test="legend"]').exists()).toBe(true);
        expect(w.find('[data-test="dual-note"]').exists()).toBe(false);
    });

    it('explains the two axes when the units differ', () => {
        const w = openPage(Compare, { allSeries: PICK, seriesData: DATA([1, 2]), selected: [1, 2] });
        expect(w.find('[data-test="dual-note"]').exists()).toBe(true);
    });

    it('the index toggle and range buttons work without reloading', async () => {
        const w = openPage(Compare, { allSeries: PICK, seriesData: DATA([1, 3]), selected: [1, 3] });
        await w.find('[data-test="indexed"]').trigger('click');
        await w.find('[data-test="range-1m"]').trigger('click');
        expect(router.get).not.toHaveBeenCalled();
        expect(w.findAll('[data-test="chart-line"]')).toHaveLength(2);
    });
});

// ── Multivariate ────────────────────────────────────────────────
const RESULT = {
    target: {
        id: 1, name: 'Steel', unit: 'EGP / ton', color: '#1D9E75', frequency: 'monthly',
        historical: [{ date: '2026-01-01', value: 100 }, { date: '2026-02-01', value: 110 }, { date: '2026-03-01', value: 120 }],
        forecast: [
            { date: '2026-04-01', baseline: 128, value: 130, upper: 140, lower: 120 },
            { date: '2026-05-01', baseline: 136, value: 139, upper: 150, lower: 128 },
        ],
    },
    predictors: [{ id: 2, name: 'USD rate' }],
    r_squared: 0.91,
    overlap_count: 24,
    coefficients: [{ series_id: 2, series_name: 'USD rate', coefficient: 3.5 }],
};

describe('Statistica forecast with influencing series', () => {
    it('needs at least 2 series', () => {
        const w = openPage(Multivariate, { allSeries: [PICK[0]], targetId: null, predictorIds: [], result: null, error: null });
        expect(w.find('[data-test="few-series"]').exists()).toBe(true);
    });

    it('asks to choose the series to forecast first', () => {
        const w = openPage(Multivariate, { allSeries: PICK, targetId: null, predictorIds: [], result: null, error: null });
        expect(w.find('[data-test="pick-target-first"]').exists()).toBe(true);
    });

    it('the series being forecast is not offered as its own influence', async () => {
        const w = openPage(Multivariate, { allSeries: PICK, targetId: null, predictorIds: [], result: null, error: null });
        await w.find('[data-test="target"]').setValue('1');
        const names = w.findAll('[data-test="predictor"]').map((b) => b.text());
        expect(names.some((n) => n.includes('Steel'))).toBe(false);
        expect(names).toHaveLength(2);
    });

    it('Run sends the target and the chosen influences', async () => {
        const w = openPage(Multivariate, { allSeries: PICK, targetId: null, predictorIds: [], result: null, error: null });
        await w.find('[data-test="target"]').setValue('1');
        await w.findAll('[data-test="predictor"]')[0].trigger('click');
        await w.findAll('[data-test="predictor"]')[1].trigger('click');
        await w.find('[data-test="run"]').trigger('click');
        const [url, query] = router.get.mock.calls[0];
        expect(url).toBe('/statistica.multivariate');
        expect(query).toEqual({ target: 1, predictors: '2,3' });
    });

    it('shows the error the server sent', () => {
        const w = openPage(Multivariate, { allSeries: PICK, targetId: 1, predictorIds: [2], result: null, error: 'Not enough shared dates.' });
        expect(w.find('[data-test="error"]').text()).toContain('Not enough shared dates.');
    });

    it('shows the fit, coefficients and the step-by-step forecast', () => {
        const w = openPage(Multivariate, { allSeries: PICK, targetId: 1, predictorIds: [2], result: RESULT, error: null });
        expect(w.find('[data-test="r2"]').text()).toContain('91.0%');
        expect(w.find('[data-test="overlap"]').text()).toContain('24');
        expect(w.find('[data-test="steps"]').text()).toContain('2');
        expect(w.findAll('[data-test="coef-row"]')).toHaveLength(1);
        expect(w.findAll('[data-test="fc-row"]')).toHaveLength(2);
        expect(w.find('[data-test="fit-text"]').text()).toContain('Strong');
    });

    it('words a weak and a moderate fit differently', () => {
        const weak = openPage(Multivariate, { allSeries: PICK, targetId: 1, predictorIds: [2], result: { ...RESULT, r_squared: 0.2 }, error: null });
        expect(weak.find('[data-test="fit-text"]').text()).toContain('Weak');
        const mid = openPage(Multivariate, { allSeries: PICK, targetId: 1, predictorIds: [2], result: { ...RESULT, r_squared: 0.6 }, error: null });
        expect(mid.find('[data-test="fit-text"]').text()).toContain('Moderate');
    });
});

// ── StatChart ───────────────────────────────────────────────────
describe('StatChart', () => {
    const line = (id, pts, extra = {}) => ({ id, name: `S${id}`, color: '#1D9E75', unit: 'u', axis: 'left', points: pts, ...extra });

    it('shows the empty message with no points', () => {
        const w = openPage(StatChart, { lines: [line(1, [])] });
        expect(w.find('[data-test="chart-empty"]').exists()).toBe(true);
    });

    it('draws one path per line', () => {
        const pts = [{ date: '2026-01-01', value: 1 }, { date: '2026-02-01', value: 3 }, { date: '2026-03-01', value: 2 }];
        const w = openPage(StatChart, { lines: [line(1, pts), line(2, pts)] });
        expect(w.findAll('[data-test="chart-line"]')).toHaveLength(2);
    });

    it('draws the forecast line and its band', () => {
        const pts = [{ date: '2026-01-01', value: 1 }, { date: '2026-02-01', value: 3 }];
        const fc = { name: 'Forecast', color: '#1D9E75', points: [{ date: '2026-03-01', value: 3, upper: 4, lower: 2 }, { date: '2026-04-01', value: 4, upper: 5, lower: 3 }] };
        const w = openPage(StatChart, { lines: [line(1, pts)], forecast: fc });
        expect(w.find('[data-test="chart-forecast"]').exists()).toBe(true);
        expect(w.find('[data-test="chart-band"]').exists()).toBe(true);
    });
});
