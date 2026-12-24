// ══════════════════════════════════════════════════════════════════
//  The same number everywhere, part 2: the real screens against the Excel report.
//  tests/Feature/SameNumber/ScreenExcelServerTest.php saves one crowded study (what the server gives the screens, and
//  every cell of the Excel files). Here each screen is opened with it, in every view and both languages, the amounts are
//  shown in full, and every label, period and amount on the screen is compared with the Excel cell.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);
vi.mock('axios', () => ({ default: { post: vi.fn(() => Promise.resolve({ data: null })) } }));

import { mount, flushPromises } from '@vue/test-utils';
import { useAuthStore } from '@/stores/useAuthStore';
import CashFlow from '@/Pages/Projects/CashFlow/Edit.vue';
import Results from '@/Pages/Projects/ResultsStatement/Edit.vue';
import Income from '@/Pages/Projects/IncomeStatement/Edit.vue';
import Balance from '@/Pages/Projects/BalanceSheet/Edit.vue';
import Valuation from '@/Pages/Projects/Valuation/Edit.vue';
import Funding from '@/Pages/Projects/Funding/Edit.vue';
import Dashboard from '@/Pages/Projects/Dashboard/Show.vue';
import QuickResults from '@/Pages/QuickStudies/Results.vue';
import PeriodTable from '@/Components/PeriodTable.vue';

const fixture = (name) => JSON.parse(readFileSync(resolve(__dirname, `../Fixtures/same-number/${name}.json`), 'utf8'));
const study = fixture('study');
const tables = fixture('plan-tables');
const quick = fixture('quick-study');
const project = study.project;

const PAGES = {
    cash_flow: { page: CashFlow, props: (s) => ({ cashFlow: s }) },
    results: { page: Results, props: (s) => ({ statement: s }) },
    income: { page: Income, props: (s) => ({ statement: s }) },
    balance: { page: Balance, props: (s) => ({ statement: s }) },
    valuation: { page: Valuation, props: (s) => ({ valuation: s, rates: study.valuation.rates, saved: true, loanPercent: study.valuation.loanPercent }) },
};
const VIEWS = ['monthly', 'quarterly', 'annual'];

async function open(page, props, locale) {
    useAuthStore().locale = locale;
    const w = mount(page, { props: { project, fundingSaved: true, ...props }, global: { mocks: { route: globalThis.route }, stubs: { ProjectNav: true, PeriodChart: true } } });
    await flushPromises();
    return w;
}

/** '(1,234)' -> -1234, '–' -> 0 */
function amount(text) {
    const t = text.trim();
    if (t === '–') return 0;
    expect(t).toMatch(/^\(?[\d,]+\)?$/);
    const n = Number(t.replace(/[(),]/g, ''));
    return t.startsWith('(') ? -n : n;
}

/** The table on the screen as rows of [label, ...cells]. */
function screenRows(w) {
    return w.findAll('[data-test="cash-table"] tbody tr').map((tr) => {
        const cells = tr.findAll('td');
        if (tr.attributes('data-test') === 'section-row') return { label: cells[0].text(), cells: [] };
        if (tr.attributes('data-test') === 'check-row') {
            return { label: cells[0].text(), marks: tr.findAll('[data-test="check-cell"]').map((c) => (c.attributes('data-ok') === '1' ? '✓' : '✗')) };
        }
        return { label: cells[0].text(), cells: cells.slice(1).map((c) => amount(c.text())) };
    });
}

beforeEach(() => localStorage.clear());

describe('every cell on the screen is the cell of the Excel file', () => {
    let compared = 0;
    for (const [key, { page, props }] of Object.entries(PAGES)) {
        for (const interest of ['capitalise', 'expense']) {
            for (const locale of ['en', 'ar']) {
                it(`${key}, interest: ${interest}, ${locale}`, async () => {
                    const w = await open(page, props(study.statements[interest][key]), locale);
                    await w.find('[data-test="unit-1"]').trigger('click');
                    for (const view of VIEWS) {
                        await w.find(`[data-test="view-${view}"]`).trigger('click');
                        const sheet = study.excel[key][view][interest];
                        const words = locale === 'ar' ? study.arabic[key][view][interest].rows : sheet.rows.map((r) => r[0]);
                        const withTotal = key !== 'balance';
                        const periods = w.findAll('[data-test="period"]').map((p) => p.text());
                        expect(periods).toEqual((withTotal ? sheet.periods.slice(0, -1) : sheet.periods).map(String));

                        const rows = screenRows(w);
                        expect(rows.map((r) => r.label), view).toEqual(words.slice(0, rows.length));
                        rows.forEach((r, i) => {
                            const excel = sheet.rows[i].slice(1).filter((c) => c !== null);
                            if (r.marks) {
                                expect(r.marks).toEqual(excel);
                                return;
                            }
                            expect(r.cells.length, r.label).toBe(excel.length);
                            r.cells.forEach((v, c) => {
                                // the screen shows whole pounds, the file shows piasters
                                expect(Math.abs(v - excel[c]), `${view}, ${r.label}, column ${c}: ${v} against ${excel[c]}`).toBeLessThanOrEqual(0.51);
                                compared++;
                            });
                        });
                        // whatever is left in the file is a note under the table, never an amount the screen does not show
                        sheet.rows.slice(rows.length).forEach((r) => expect(r.slice(1).every((c) => c === null || c === ''), r[0]).toBe(true));
                    }
                });
            }
        }
    }
    it('really compared thousands of amounts', () => expect(compared).toBeGreaterThan(15000));
});

/** The number of a headline: '20,709,662' -> 20709662, '112.4%' -> 1.124, '4.15×' -> 4.15 */
function headline(text) {
    const n = Number(text.replace(/[^\d.-]/g, ''));
    return text.includes('%') ? n / 100 : n;
}
const same = (shown, excel, delta = 0.51) => expect(Math.abs(headline(shown) - excel), `${shown} against ${excel}`).toBeLessThanOrEqual(delta);
const kpi = (sheet, label) => sheet.kpis.find((k) => k[0] === label)[1];

describe('the headline numbers', () => {
    const funding = study.excel.funding.annual.capitalise;
    const value = study.excel.valuation.annual.capitalise;

    it('Funding: the cards and the table are the numbers of the file', async () => {
        const w = await open(Funding, study.funding, 'en');
        const text = (k) => w.find(`[data-test="${k}"]`).text();
        same(text('kpi-need'), kpi(funding, 'Peak funding need'));
        same(text('kpi-equity'), kpi(funding, 'Equity (calculated)'));
        same(text('kpi-loan'), kpi(funding, 'Development loan'));
        same(text('cushion-amount').replace('EGP', ''), kpi(funding, 'Cushion kept in the bank'));
        same(text('equity-calc'), kpi(funding, 'Equity share of the need (%)'), 0.0001);
        expect(text('kpi-need-sub')).toContain('12/2027');
        expect(kpi(funding, 'Month of the highest need')).toBe('12/2027');

        // the same lines on the Funding page and in the Cash Flow sheet
        await w.find('[data-test="unit-1"]').trigger('click');
        for (const view of VIEWS) {
            await w.find(`[data-test="view-${view}"]`).trigger('click');
            const line = (key) => w.find(`[data-key="${key}"]`).findAll('td').slice(1).map((c) => amount(c.text()));
            const excel = (label) => study.excel.cash_flow[view].capitalise.rows.filter((r) => r[0] === label).pop().slice(1);
            for (const [key, label] of [['equity_in', 'Equity paid in'], ['loan_draw', 'Development loan received'], ['loan_principal', 'Development loan repaid'],
                ['interest_paid', 'Development loan interest paid'], ['cash', 'Cash in the bank at the end'], ['total_debt', 'All loans owed at the end']]) {
                line(key).forEach((v, i) => expect(Math.abs(v - excel(label)[i]), `${view}, ${label}`).toBeLessThanOrEqual(0.51));
            }
        }
    });

    it('Valuation: the cards are the numbers of the file', async () => {
        const w = await open(Valuation, PAGES.valuation.props(study.statements.capitalise.valuation), 'en');
        const text = (k) => w.find(`[data-test="${k}"]`).text();
        same(text('kpi-npv'), kpi(value, 'Value to the owners today (NPV)'));
        same(text('kpi-irr'), kpi(value, 'Return to the owners (IRR)'), 0.0006);
        same(text('kpi-multiple'), kpi(value, 'Cash taken out for each 1 put in'), 0.0051);
        same(text('rent-net'), kpi(value, 'Net rent of the last 12 months'));
        same(text('rent-value'), kpi(value, 'Value of the units for rent at the end'));
        expect(text('kpi-payback')).toBe('09/2028');
        expect(kpi(value, 'Discounted payback')).toBe('09/2028');
    });

    it('Dashboard: the cards are the numbers of the file', async () => {
        const w = await open(Dashboard, study.dashboard, 'en');
        const total = (sheet, label) => study.excel[sheet].annual.capitalise.rows.filter((r) => r[0] === label && r.at(-1) !== null).pop().at(-1);
        const full = (k) => w.find(`[data-test="${k}"]`).attributes('title') ?? w.find(`[data-test="${k}"] [data-test="kpi-value"]`).attributes('title');
        same(full('hero-profit'), total('results', 'Net profit after tax'));
        same(full('hero-npv'), kpi(value, 'Value to the owners today (NPV)'));
        same(full('hero-irr'), kpi(value, 'Return to the owners (IRR)'), 0.00006);
        same(full('hero-multiple'), kpi(value, 'Cash taken out for each 1 put in'), 0.0051);
        same(full('kpi-revenue'), total('results', 'Sales of units (contract value)'));
        same(full('kpi-rent'), total('results', 'Rent Revenues'));
        same(full('kpi-collected'), total('cash_flow', 'Cash in'));
        same(full('kpi-peak'), kpi(funding, 'Peak funding need'));
        same(full('kpi-cash'), total('cash_flow', 'Cash in the bank at the end'));
        same(w.find('[data-test="o-put"]').text(), kpi(value, 'Equity put in'));
        same(w.find('[data-test="o-out"]').text(), kpi(value, 'Cash taken out'));
        expect(w.find('[data-test="o-payback"]').text()).toBe('09/2028');
    });
});

describe('the schedule and collections tables', () => {
    for (const [name, { table, excel }] of Object.entries(tables)) {
        it(name, async () => {
            const [base, report] = name.split('.');
            const w = await open(PeriodTable, { table, base, report }, 'en');
            const rows = [...w.findAll('[data-test="period-row"]'), w.find('[data-test="period-total"]')];
            expect(rows.length).toBe(excel.length);
            rows.forEach((tr, i) => {
                const [period, ...cells] = tr.findAll('td').map((c) => c.text());
                expect(period).toBe(String(excel[i][0]));
                expect(cells.length).toBe(table.columns.length);
                cells.forEach((c, j) => same(c || '0', Number(excel[i][j + 1]) || 0));
            });
        });
    }
});

describe('the results of a Quick Study', () => {
    for (const view of VIEWS) {
        it(`every cell of the three tables, ${view}`, async () => {
            const { props, excel } = quick[view];
            const w = await open(QuickResults, props, 'en');
            for (const key of ['cash_flow', 'results', 'valuation']) {
                const card = w.find(`[data-test="card-${key}"]`);
                await card.find('[data-test="unit-1"]').trigger('click');
                expect(card.findAll('[data-test="period"]').map((p) => p.text())).toEqual(excel[key].periods.slice(0, -1).map(String));
                const rows = screenRows(card);
                expect(rows.map((r) => r.label)).toEqual(excel[key].rows.slice(0, rows.length).map((r) => r[0]));
                rows.forEach((r, i) => r.cells.forEach((v, c) => expect(Math.abs(v - excel[key].rows[i][c + 1]), `${key}, ${r.label}`).toBeLessThanOrEqual(0.51)));
            }
            const total = (sheet, label) => excel[sheet].rows.filter((r) => r[0] === label && r.at(-1) !== null).pop().at(-1);
            const text = (k) => w.find(`[data-test="${k}"]`).text();
            same(text('kpi-revenue'), total('results', 'Sales of units (contract value)'));
            same(text('kpi-profit'), total('results', 'Net profit after tax'));
            same(text('kpi-npv'), kpi(excel.valuation, 'Value to the owners today (NPV)'));
            same(text('kpi-irr'), kpi(excel.valuation, 'Return to the owners (IRR)'), 0.0006);
        });
    }
});
