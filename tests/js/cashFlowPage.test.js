// ══════════════════════════════════════════════════════════════════
//  cashFlowPage.test.js — the Project Cash Flow screen (read-only).
//  Worked example: a 14-month study starting 01/2026. Customers pay 1,000,000 a month in months 0-13,
//  the project pays 600,000 a month for construction, the owners put in 2,000,000 in month 0.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, afterEach } from 'vitest';
import { nextTick } from 'vue';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);

import { openPage } from './_pageHelpers.js';
import CashFlowEdit from '@/Pages/Projects/CashFlow/Edit.vue';

const mounted = [];
afterEach(() => { mounted.splice(0).forEach((w) => w.unmount()); try { window.localStorage.clear(); } catch (e) { /* nothing kept */ } });

const stubs = { ProjectNav: true };
const project = { id: 5, name: 'Palm', currency: 'EGP', start_month: '2026-01', duration_months: 14, setup_type: 'single_building' };
const s = (v) => Array(14).fill(v);
const row = (key, section, kind, values, how = 'sum') => ({ key, section, kind, how, values });
const cashFlow = (o = {}) => ({
    months: 14,
    rows: [
        row('collections', 'in', 'line', s(1000000)), row('rent', 'in', 'line', s(0)), row('deposits', 'in', 'line', s(0)), row('cash_in', 'in', 'subtotal', s(1000000)),
        row('land', 'out', 'line', s(0)), row('construction', 'out', 'line', s(-600000)), row('cash_out', 'out', 'subtotal', s(-600000)),
        row('project_cash_flow', 'project', 'total', s(400000)),
        row('equity_in', 'financing', 'line', [2000000, ...Array(13).fill(0)]), row('financing', 'financing', 'subtotal', [2000000, ...Array(13).fill(0)]),
        row('net_cash_flow', 'net', 'total', [2400000, ...Array(13).fill(400000)]),
        row('closing_cash', 'net', 'balance', Array.from({ length: 14 }, (_, i) => 2400000 + i * 400000), 'end'),
    ],
    kpis: { cash_in: 14000000, cash_out: 8400000, project_cash_flow: 5600000, peak_need: 0, peak_month: null, project_irr: 0.35, project_payback: null, owners_irr: 0.2, owners_multiple: 3.8, owners_profit: 5600000, closing_cash: 7600000, debt_at_end: 0, min_cash: 2000000, short_months: [] },
    check_gap: 0, funding: {},
    ...o,
});
const props = (o = {}) => ({ project, cashFlow: cashFlow(), fundingSaved: true, sectionStatus: {}, ...o });
const open = (p = props()) => { const w = openPage(CashFlowEdit, p, { stubs }); mounted.push(w); return w; };
const keys = (w) => w.findAll('[data-test="cash-row"]').map((r) => r.attributes('data-key'));

describe('opening the page', () => {
    it('shows the title and the four headline numbers', () => {
        const w = open();
        expect(w.find('h1').text()).toBe('Project Cash Flow');
        expect(w.find('[data-test="kpi-project"]').text()).toBe('5,600,000');
        expect(w.find('[data-test="kpi-peak"]').text()).toBe('0');
        expect(w.find('[data-test="kpi-min-cash"]').text()).toBe('2,000,000');
        expect(w.find('[data-test="kpi-irr"]').exists()).toBe(false);
        expect(w.find('[data-test="kpi-owners-irr"]').exists()).toBe(false);
        expect(w.find('[data-test="kpi-cash"]').text()).toBe('7,600,000');
    });

    it('shows when the funding need is deepest', () => {
        const w = open(props({ cashFlow: cashFlow({ kpis: { ...cashFlow().kpis, peak_need: 3000000, peak_month: 4 } }) }));
        expect(w.find('[data-test="kpi-peak"]').text()).toBe('3,000,000');
        expect(w.find('[data-test="kpi-peak-sub"]').text()).toContain('05/2026');
    });

    it('leaves out a line with nothing in it but keeps the totals', () => {
        const k = keys(open());
        expect(k).toContain('collections');
        expect(k).not.toContain('rent');
        expect(k).not.toContain('land');
        expect(k).toEqual(expect.arrayContaining(['cash_in', 'cash_out', 'project_cash_flow', 'financing', 'net_cash_flow', 'closing_cash']));
    });

    it('has a heading row for each section', () => {
        expect(open().findAll('[data-test="section-row"]').map((r) => r.text())).toEqual(['Cash in', 'Cash out', 'The project', 'Financing', 'Cash']);
    });
});

describe('the periods', () => {
    it('is yearly by default, calendar years', () => {
        const w = open();
        expect(w.findAll('[data-test="period"]').map((p) => p.text())).toEqual(['2026', '2027']);
        const collections = w.find('[data-key="collections"]').findAll('td');
        expect(collections[1].text()).toBe('12,000');      // the table shows thousands when the numbers are this big
        expect(collections[2].text()).toBe('2,000');
    });

    it('switches to quarters and to months', async () => {
        const w = open();
        await w.find('[data-test="view-quarterly"]').trigger('click');
        expect(w.findAll('[data-test="period"]').map((p) => p.text())).toEqual(['Q1 2026', 'Q2 2026', 'Q3 2026', 'Q4 2026', 'Q1 2027']);
        await w.find('[data-test="view-monthly"]').trigger('click');
        expect(w.findAll('[data-test="period"]')).toHaveLength(14);
    });

    it('shows the cash in the bank as it is at the end of each period', () => {
        const cells = open().find('[data-key="closing_cash"]').findAll('td');
        expect(cells[1].text()).toBe('6,800');     // month 11 = 2,400,000 + 11 x 400,000, in thousands
        expect(cells[2].text()).toBe('7,600');     // month 13
    });
});

describe('the notes', () => {
    it('tells when the funding is not saved yet', () => {
        expect(open(props({ fundingSaved: false })).find('[data-test="funding-note"]').exists()).toBe(true);
        expect(open().find('[data-test="funding-note"]').exists()).toBe(false);
    });

    it('warns when the cash runs short', () => {
        const w = open(props({ cashFlow: cashFlow({ kpis: { ...cashFlow().kpis, short_months: [2, 3] } }) }));
        expect(w.find('[data-test="short-warning"]').text()).toContain('03/2026');
    });
});


describe('the design', () => {
    it('shows money out in brackets, in the unit chosen, with a Total column', async () => {
        const w = open();
        expect(w.find('[data-key="construction"]').findAll('td')[1].text()).toBe('(7,200)');
        expect(w.find('[data-key="construction"]').find('[data-test="total-cell"]').text()).toBe('(8,400)');
        await w.find('[data-test="unit-1"]').trigger('click');
        expect(w.find('[data-key="construction"]').findAll('td')[1].text()).toBe('(7,200,000)');
        expect(w.find('[data-key="collections"]').find('[data-test="total-cell"]').text()).toBe('14,000,000');
    });

    it('treats the cash in the bank as the headline row and the net cash as a coloured signal', () => {
        const w = open();
        expect(w.find('[data-key="closing_cash"]').classes()).toContain('ft__row--total');
        expect(w.find('[data-key="net_cash_flow"]').findAll('td')[1].classes()).toContain('is-signal');
    });

    it('takes the total of the cash in the bank from its last month', () => {
        expect(open().find('[data-key="closing_cash"]').find('[data-test="total-cell"]').text()).toBe('7,600');
    });

    it('draws the chart above the statement and follows the switch', async () => {
        const w = open();
        expect(w.find('[data-test="chart"]').exists()).toBe(true);
        expect(w.findAll('rect.pc__bar')).toHaveLength(2);
        await w.find('[data-test="view-monthly"]').trigger('click');
        await nextTick();
        expect(w.findAll('rect.pc__bar')).toHaveLength(14);
    });
});
