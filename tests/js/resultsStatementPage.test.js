// ══════════════════════════════════════════════════════════════════
//  resultsStatementPage.test.js — the Project Results Statement screen (with a what-if box).
//  Worked example: a 14-month study from 01/2026. Revenue 1,000,000 a month (months 0-13), development cost
//  600,000 a month, expenses 100,000 a month, finance cost 50,000 a month.
//    profit a month 250,000; for the study 3,500,000 on a revenue of 14,000,000 (margin 25%).
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { nextTick } from 'vue';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);

vi.mock('axios', () => ({ default: { post: vi.fn(), get: vi.fn() } }));

import axios from 'axios';
import { openPage, flushPromises } from './_pageHelpers.js';
import ResultsEdit from '@/Pages/Projects/ResultsStatement/Edit.vue';

const mounted = [];
beforeEach(() => { axios.post.mockReset(); axios.post.mockResolvedValue({ data: null }); });
afterEach(() => { vi.useRealTimers(); mounted.splice(0).forEach((w) => w.unmount()); try { window.localStorage.clear(); } catch (e) { /* nothing kept */ } });

const stubs = { ProjectNav: true };
const project = { id: 5, name: 'Palm', currency: 'EGP', start_month: '2026-01', duration_months: 14, setup_type: 'single_building' };
const s = (v) => Array(14).fill(v);
const row = (key, section, kind, values) => ({ key, section, kind, how: 'sum', values });
const statement = (o = {}) => ({
    months: 14,
    rows: [
        row('unit_sales', 'revenue', 'line', s(1000000)), row('rent', 'revenue', 'line', s(0)), row('revenue', 'revenue', 'subtotal', s(1000000)),
        row('land', 'cost', 'line', s(-600000)), row('development_cost', 'cost', 'subtotal', s(-600000)), row('gross_profit', 'cost', 'total', s(400000)),
        row('expenses', 'expenses', 'line', s(-100000)), row('total_expenses', 'expenses', 'subtotal', s(-100000)), row('operating_profit', 'expenses', 'total', s(300000)),
        row('loan_interest', 'finance', 'line', s(-50000)), row('finance_cost', 'finance', 'subtotal', s(-50000)), row('net_profit', 'finance', 'total', s(250000)),
    ],
    kpis: {
        revenue: 14000000, development_cost: 8400000, gross_profit: 5600000, gross_margin: 0.4, operating_profit: 4200000, operating_margin: 0.3, finance_cost: 700000,
        net_profit: 3500000, net_margin: 0.25, total_cost: 10500000, profit_on_cost: 0.3333, equity: 2000000, return_on_equity: 1.75, equity_multiple: 2.5,
        equity_irr: 0.42, project_irr: 0.3, peak_need: 3000000, peak_debt: 1500000, loan_to_cost: 0.1429, collected_after_study: 0,
    },
    sources: [
        { key: 'customers', amount: 14000000, share: 0.8 }, { key: 'equity', amount: 2000000, share: 0.1143 }, { key: 'loan', amount: 1500000, share: 0.0857 }, { key: 'rent', amount: 0, share: 0 },
    ],
    uses: [
        { key: 'land', amount: 8400000, share: 0.48 }, { key: 'expenses', amount: 1400000, share: 0.08 }, { key: 'cash_left', amount: 7700000, share: 0.44 },
    ],
    sources_total: 17500000, uses_total: 17500000, check_gap: 0, funding: {},
    ...o,
});
const props = (o = {}) => ({ project, statement: statement(), fundingSaved: true, sectionStatus: {}, ...o });
const open = (p = props()) => { const w = openPage(ResultsEdit, p, { stubs }); mounted.push(w); return w; };
const keys = (w) => w.findAll('[data-test="cash-row"]').map((r) => r.attributes('data-key'));

describe('opening the page', () => {
    it('shows the title and the headline numbers', () => {
        const w = open();
        expect(w.find('h1').text()).toBe('Project Results Statement');
        expect(w.find('[data-test="kpi-profit"]').text()).toBe('3,500,000');
        expect(w.find('[data-test="kpi-net-margin"]').text()).toContain('25.0%');
        expect(w.find('[data-test="kpi-revenue"]').text()).toBe('14,000,000');
        expect(w.find('[data-test="kpi-roe"]').text()).toBe('175.0%');
        expect(w.find('[data-test="kpi-irr"]').text()).toBe('42.0%');
        expect(w.find('[data-test="kpi-multiple"]').text()).toContain('2.5');
    });

    it('shows the margins strip', () => {
        const w = open();
        expect(w.find('[data-test="m-gross"]').text()).toBe('40.0%');
        expect(w.find('[data-test="m-operating"]').text()).toBe('30.0%');
        expect(w.find('[data-test="m-cost"]').text()).toBe('33.3%');
        expect(w.find('[data-test="m-loan"]').text()).toBe('14.3%');
        expect(w.find('[data-test="m-project-irr"]').text()).toBe('30.0%');
    });

    it('shows a dash when there is no return', () => {
        const w = open(props({ statement: statement({ kpis: { ...statement().kpis, equity_irr: null, return_on_equity: null, equity_multiple: null, gross_margin: null } }) }));
        expect(w.find('[data-test="kpi-irr"]').text()).toBe('—');
        expect(w.find('[data-test="kpi-roe"]').text()).toBe('—');
        expect(w.find('[data-test="kpi-multiple"]').text()).toBe('—');
        expect(w.find('[data-test="m-gross"]').text()).toBe('—');
    });

    it('turns the profit red when the project loses money', () => {
        const w = open(props({ statement: statement({ kpis: { ...statement().kpis, net_profit: -500000 } }) }));
        expect(w.find('[data-test="kpi-profit"]').classes()).toContain('rs-bad');
        expect(open().find('[data-test="kpi-profit"]').classes()).toContain('rs-good');
    });
});

describe('the statement', () => {
    it('has the four sections and the profit lines', () => {
        const w = open();
        expect(w.findAll('[data-test="section-row"]').map((r) => r.text())).toEqual(['Revenue', 'Development cost', 'Expenses', 'Finance cost and profit']);
        expect(keys(w)).toEqual(['unit_sales', 'revenue', 'land', 'development_cost', 'gross_profit', 'expenses', 'total_expenses', 'operating_profit', 'loan_interest', 'finance_cost', 'net_profit']);
    });

    it('is yearly by default and adds the months of a calendar year', () => {
        const w = open();
        expect(w.findAll('[data-test="period"]').map((p) => p.text())).toEqual(['2026', '2027']);
        const cells = w.find('[data-key="unit_sales"]').findAll('td');
        expect(cells[1].text()).toBe('12,000');        // thousands: the numbers are over 10 million
        expect(cells[2].text()).toBe('2,000');
        expect(cells[3].text()).toBe('14,000');        // total column
    });

    it('shows costs in brackets, and colours the profit lines', () => {
        const w = open();
        expect(w.find('[data-key="land"]').findAll('td')[1].text()).toBe('(7,200)');
        expect(w.find('[data-key="net_profit"]').findAll('td')[1].classes()).toContain('is-signal');
        expect(w.find('[data-key="net_profit"]').classes()).toContain('ft__row--total');
        expect(w.find('[data-key="net_profit"]').find('[data-test="total-cell"]').text()).toBe('3,500');
    });

    it('switches to quarters and months', async () => {
        const w = open();
        await w.find('[data-test="view-quarterly"]').trigger('click');
        expect(w.findAll('[data-test="period"]').map((p) => p.text())).toEqual(['Q1 2026', 'Q2 2026', 'Q3 2026', 'Q4 2026', 'Q1 2027']);
        await w.find('[data-test="view-monthly"]').trigger('click');
        expect(w.findAll('[data-test="period"]')).toHaveLength(14);
    });

    it('draws the chart and follows the switch', async () => {
        const w = open();
        expect(w.find('[data-test="chart"]').exists()).toBe(true);
        expect(w.find('.pc__legend').text()).toContain('Net profit after tax');
        await w.find('[data-test="view-monthly"]').trigger('click');
        await nextTick();
        expect(w.findAll('circle')).toHaveLength(14);
    });

    it('says what the statement leaves out', () => {
        expect(open().find('[data-test="basis-note"]').text()).toContain('Valuation');
    });
});

describe('sources and uses', () => {
    it('lists what has an amount, with the totals', () => {
        const w = open();
        expect(w.findAll('[data-test="source-row"]').map((r) => r.attributes('data-key'))).toEqual(['customers', 'equity', 'loan']);
        expect(w.findAll('[data-test="use-row"]').map((r) => r.attributes('data-key'))).toEqual(['land', 'expenses', 'cash_left']);
        expect(w.find('[data-test="sources-total"]').text()).toBe('17,500,000');
        expect(w.find('[data-test="uses-total"]').text()).toBe('17,500,000');
        expect(w.find('[data-test="check-warning"]').exists()).toBe(false);
    });

    it('warns when the two sides differ', () => {
        const w = open(props({ statement: statement({ check_gap: 5000 }) }));
        expect(w.find('[data-test="check-warning"]').text()).toContain('5,000');
    });
});

describe('the notes', () => {
    it('tells when the funding is not saved yet', () => {
        expect(open(props({ fundingSaved: false })).find('[data-test="funding-note"]').exists()).toBe(true);
        expect(open().find('[data-test="funding-note"]').exists()).toBe(false);
    });

    it('warns of money still to be collected after the study ends', () => {
        const w = open(props({ statement: statement({ kpis: { ...statement().kpis, collected_after_study: 2500000 } }) }));
        expect(w.find('[data-test="after-study"]').text()).toContain('2,500,000');
        expect(open().find('[data-test="after-study"]').exists()).toBe(false);
    });

    it('says how much is left out when customers still pay after month 600', () => {
        const w = open(props({ statement: statement({ kpis: { ...statement().kpis, collected_after_limit: 7000000 } }) }));
        expect(w.find('[data-test="after-limit"]').text()).toContain('7,000,000');
        expect(open().find('[data-test="after-limit"]').exists()).toBe(false);
    });
});


// ── WHAT IF: prices and construction cost changed by a % (nothing is saved) ──
//  The server answers with the whole statement again; here it answers with prices +10%:
//  revenue 15,400,000 and net profit 4,900,000 (instead of 14,000,000 and 3,500,000); the cost is 8,400,000 either way.
const what = () => statement({
    kpis: { ...statement().kpis, revenue: 15400000, net_profit: 4900000, net_margin: 0.3182, development_cost: 9240000, return_on_equity: 2.45, equity: 2000000 },
    sources_total: 19000000, uses_total: 19000000,
});
const type = async (w, sel, v) => { await w.find(sel).setValue(v); };
const later = async () => { await vi.advanceTimersByTimeAsync(500); await flushPromises(); };

describe('what if', () => {
    it('is closed until the user types a change: no comparison, Reset is disabled', () => {
        const w = open();
        expect(w.find('[data-test="card-whatif"]').exists()).toBe(true);
        expect(w.find('[data-test="whatif-compare"]').exists()).toBe(false);
        expect(w.find('[data-test="whatif-reset"]').attributes('disabled')).toBeDefined();
        expect(w.find('[data-test="kpi-profit"]').text()).toBe('3,500,000');
    });

    it('asks the server after a short pause and shows the new results next to the current ones', async () => {
        vi.useFakeTimers();
        axios.post.mockResolvedValue({ data: what() });
        const w = open();
        await type(w, '[data-test="whatif-price"]', 10);
        expect(axios.post).not.toHaveBeenCalled();          // it waits until the user stops typing
        await later();

        expect(axios.post).toHaveBeenCalledTimes(1);
        expect(axios.post.mock.calls[0][1]).toEqual({ price_percent: 10, cost_percent: 0 });
        expect(w.find('[data-test="kpi-profit"]').text()).toBe('4,900,000');
        expect(w.find('[data-test="kpi-revenue"]').text()).toBe('15,400,000');
        expect(w.find('[data-test="whatif-badge"]').text()).toContain('+10%');
        const net = w.find('[data-test="cmp-row"][data-key="net_profit"]');
        expect(net.find('[data-test="cmp-base"]').text()).toBe('3,500,000');
        expect(net.find('[data-test="cmp-now"]').text()).toBe('4,900,000');
        expect(net.find('[data-test="cmp-diff"]').text()).toContain('+1,400,000');
        expect(net.find('[data-test="cmp-diff"]').text()).toContain('+40.0%');
        expect(net.find('[data-test="cmp-diff"]').classes()).toContain('rs-good');
    });

    it('sends the construction cost change too', async () => {
        vi.useFakeTimers();
        axios.post.mockResolvedValue({ data: what() });
        const w = open();
        await type(w, '[data-test="whatif-price"]', 5);
        await type(w, '[data-test="whatif-cost"]', -10);
        await later();
        expect(axios.post.mock.calls.at(-1)[1]).toEqual({ price_percent: 5, cost_percent: -10 });
    });

    it('shows a cost that rises as bad and ratios in points', async () => {
        vi.useFakeTimers();
        axios.post.mockResolvedValue({ data: what() });
        const w = open();
        await type(w, '[data-test="whatif-price"]', 10);
        await later();
        const cost = w.find('[data-test="cmp-row"][data-key="development_cost"]');
        expect(cost.find('[data-test="cmp-diff"]').classes()).toContain('rs-bad');
        expect(w.find('[data-test="cmp-row"][data-key="net_margin"] [data-test="cmp-diff"]').text()).toContain('points');
        expect(w.find('[data-test="cmp-row"][data-key="net_margin"] [data-test="cmp-now"]').text()).toBe('31.8%');
    });

    it('Reset puts the current results back', async () => {
        vi.useFakeTimers();
        axios.post.mockResolvedValue({ data: what() });
        const w = open();
        await type(w, '[data-test="whatif-price"]', 10);
        await later();
        await w.find('[data-test="whatif-reset"]').trigger('click');
        await later();
        expect(w.find('[data-test="kpi-profit"]').text()).toBe('3,500,000');
        expect(w.find('[data-test="whatif-compare"]').exists()).toBe(false);
        expect(w.find('[data-test="whatif-price"]').element.value).toBe('0');
    });

    it('typing 0 and 0 again goes back without asking the server', async () => {
        vi.useFakeTimers();
        axios.post.mockResolvedValue({ data: what() });
        const w = open();
        await type(w, '[data-test="whatif-price"]', 10);
        await later();
        await type(w, '[data-test="whatif-price"]', 0);
        await later();
        expect(axios.post).toHaveBeenCalledTimes(1);
        expect(w.find('[data-test="whatif-compare"]').exists()).toBe(false);
    });

    it('keeps the last good numbers and says so when the server refuses the number', async () => {
        vi.useFakeTimers();
        axios.post.mockRejectedValue(new Error('422'));
        const w = open();
        await type(w, '[data-test="whatif-price"]', 900);
        await later();
        expect(w.find('[data-test="whatif-problem"]').exists()).toBe(true);
        expect(w.find('[data-test="kpi-profit"]').text()).toBe('3,500,000');
    });

    it('draws the statement, the table and the sources from the what-if numbers', async () => {
        vi.useFakeTimers();
        axios.post.mockResolvedValue({ data: what() });
        const w = open();
        await type(w, '[data-test="whatif-price"]', 10);
        await later();
        expect(w.find('[data-test="sources-total"]').text()).toBe('19,000,000');
    });
});
