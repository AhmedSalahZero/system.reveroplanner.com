// ══════════════════════════════════════════════════════════════════
//  incomeStatementPage.test.js — the Income Statement screen (read-only).
//  Worked example: a 14-month study from 01/2026. Revenue 1,000,000 a month (months 0-13), cost of sales 500,000 a
//  month, expenses 100,000 a month, net finance cost 50,000 a month, tax 20% of the profit.
//    profit before tax 350,000 a month = 4,900,000 for the study; tax 980,000; net profit 3,920,000 (28%).
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, afterEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);

import { openPage } from './_pageHelpers.js';
import IncomeEdit from '@/Pages/Projects/IncomeStatement/Edit.vue';

const mounted = [];
afterEach(() => { mounted.splice(0).forEach((w) => w.unmount()); try { window.localStorage.clear(); } catch (e) { /* nothing kept */ } });

const stubs = { ProjectNav: true };
const project = { id: 5, name: 'Palm', currency: 'EGP', start_month: '2026-01', duration_months: 14, setup_type: 'single_building' };
const s = (v) => Array(14).fill(v);
const row = (key, section, kind, values) => ({ key, section, kind, how: 'sum', values });
const statement = (o = {}) => ({
    months: 14, interest: 'capitalise', tax_rate: 20,
    rows: [
        row('unit_sales', 'revenue', 'line', s(1000000)), row('rent', 'revenue', 'line', s(0)), row('revenue', 'revenue', 'subtotal', s(1000000)),
        row('cost_of_sales', 'cost', 'line', s(-500000)), row('gross_profit', 'cost', 'total', s(500000)),
        row('expenses', 'expenses', 'line', s(-100000)), row('total_expenses', 'expenses', 'subtotal', s(-100000)), row('operating_profit', 'expenses', 'total', s(400000)),
        row('loan_interest', 'finance', 'line', s(-80000)), row('interest_capitalised', 'finance', 'line', s(30000)), row('finance_cost', 'finance', 'subtotal', s(-50000)), row('profit_before_tax', 'finance', 'total', s(350000)),
        row('tax', 'tax', 'line', s(-70000)), row('net_profit', 'tax', 'total', s(280000)),
    ],
    kpis: {
        revenue: 14000000, cost_of_sales: 7000000, gross_profit: 7000000, gross_margin: 0.5, operating_profit: 5600000, operating_margin: 0.4, finance_cost: 700000,
        interest_capitalised: 420000, profit_before_tax: 4900000, tax: 980000, net_profit: 3920000, net_margin: 0.28, kept_as_assets: 0, sold_not_delivered: 0,
    },
    bridge: { results_profit: 4900000, not_delivered: 0, kept_as_assets: 0, income_profit: 4900000, check_gap: 0 },
    ...o,
});
const props = (o = {}) => ({ project, statement: statement(), fundingSaved: true, sectionStatus: {}, ...o });
const open = (p = props()) => { const w = openPage(IncomeEdit, p, { stubs }); mounted.push(w); return w; };
const keys = (w) => w.findAll('[data-test="cash-row"]').map((r) => r.attributes('data-key'));
const kpis = (o) => statement({ kpis: { ...statement().kpis, ...o } });

describe('opening the page', () => {
    it('shows the title and the headline numbers', () => {
        const w = open();
        expect(w.find('h1').text()).toBe('Income Statement');
        expect(w.find('[data-test="kpi-profit"]').text()).toBe('3,920,000');
        expect(w.find('[data-test="kpi-net-margin"]').text()).toContain('28.0%');
        expect(w.find('[data-test="kpi-revenue"]').text()).toBe('14,000,000');
        expect(w.find('[data-test="kpi-gross"]').text()).toBe('7,000,000');
        expect(w.find('[data-test="kpi-gross-margin"]').text()).toContain('50.0%');
        expect(w.find('[data-test="kpi-tax"]').text()).toBe('980,000');
        expect(w.find('[data-test="kpi-tax-rate"]').text()).toContain('20%');
    });

    it('turns the profit red when the project loses money', () => {
        expect(open(props({ statement: kpis({ net_profit: -1000 }) })).find('[data-test="kpi-profit"]').classes()).toContain('is-bad');
        expect(open().find('[data-test="kpi-profit"]').classes()).toContain('is-good');
    });

    it('shows a dash for a margin when there is no revenue', () => {
        const w = open(props({ statement: kpis({ net_margin: null, gross_margin: null }) }));
        expect(w.find('[data-test="kpi-net-margin"]').text()).toContain('—');
        expect(w.find('[data-test="kpi-gross-margin"]').text()).toContain('—');
    });
});

describe('the statement', () => {
    it('has the five sections and the profit lines', () => {
        const w = open();
        expect(w.findAll('[data-test="section-row"]').map((r) => r.text())).toEqual(['Revenue', 'Cost of sales', 'Expenses', 'Finance cost', 'Tax']);
        expect(keys(w)).toEqual(['unit_sales', 'revenue', 'cost_of_sales', 'gross_profit', 'expenses', 'total_expenses', 'operating_profit', 'loan_interest', 'interest_capitalised', 'finance_cost', 'profit_before_tax', 'tax', 'net_profit']);
    });

    it('is yearly by default and adds the months of a calendar year', () => {
        const w = open();
        expect(w.findAll('[data-test="period"]').map((p) => p.text())).toEqual(['2026', '2027']);
        const cells = w.find('[data-key="unit_sales"]').findAll('td');
        expect(cells[1].text()).toBe('12,000');
        expect(cells[2].text()).toBe('2,000');
        expect(cells[3].text()).toBe('14,000');
    });

    it('shows costs in brackets, the interest added to the cost as a plus, and colours the profits', () => {
        const w = open();
        expect(w.find('[data-key="cost_of_sales"]').findAll('td')[1].text()).toBe('(6,000)');
        expect(w.find('[data-key="interest_capitalised"]').findAll('td')[1].text()).toBe('360');
        expect(w.find('[data-key="net_profit"]').findAll('td')[1].classes()).toContain('is-signal');
        expect(w.find('[data-key="net_profit"]').find('[data-test="total-cell"]').text()).toBe('3,920');
    });

    it('switches to quarters and months', async () => {
        const w = open();
        await w.find('[data-test="view-quarterly"]').trigger('click');
        expect(w.findAll('[data-test="period"]')).toHaveLength(5);
        await w.find('[data-test="view-monthly"]').trigger('click');
        expect(w.findAll('[data-test="period"]')).toHaveLength(14);
    });

    it('draws the chart', () => {
        const w = open();
        expect(w.find('[data-test="chart"]').exists()).toBe(true);
        expect(w.find('.pc__legend').text()).toContain('Net profit after tax');
    });

    it('leaves out a line with nothing in it', () => {
        expect(keys(open())).not.toContain('rent');
    });
});

describe('interest during construction', () => {
    it('shows which way the interest is treated and how much goes into the cost of the units', () => {
        const w = open();
        expect(w.find('[data-test="int-capitalise"]').classes()).toContain('mrp-btn--primary');
        expect(w.find('[data-test="int-expense"]').classes()).toContain('mrp-btn--outline');
        expect(w.find('[data-test="int-note"]').text()).toContain('420,000');
    });

    it('marks the other choice when the interest is charged at once, and the choice is a link', () => {
        const w = open(props({ statement: statement({ interest: 'expense' }) }));
        expect(w.find('[data-test="int-expense"]').classes()).toContain('mrp-btn--primary');
        expect(w.find('[data-test="int-capitalise"]').classes()).toContain('mrp-btn--outline');
        expect(w.find('[data-test="int-note"]').exists()).toBe(false);
        expect(w.find('[data-test="int-expense"]').attributes('href')).toContain('interest=expense');
    });
});

describe('the bridge', () => {
    it('shows the four lines from the Results Statement profit to this profit', () => {
        const w = open(props({ statement: statement({ bridge: { results_profit: 6000000, not_delivered: -2000000, kept_as_assets: 900000, income_profit: 4900000, check_gap: 0 } }) }));
        expect(w.findAll('[data-test="bridge-row"]').map((r) => r.attributes('data-key'))).toEqual(['results_profit', 'not_delivered', 'kept_as_assets', 'income_profit']);
        const v = w.findAll('[data-test="bridge-value"]').map((x) => x.text());
        expect(v).toEqual(['6,000,000', '-2,000,000', '+900,000', '4,900,000']);
        expect(w.find('[data-test="bridge-warning"]').exists()).toBe(false);
    });

    it('warns when the two profits do not tie', () => {
        const w = open(props({ statement: statement({ bridge: { ...statement().bridge, check_gap: 5000 } }) }));
        expect(w.find('[data-test="bridge-warning"]').text()).toContain('5,000');
    });
});

describe('the notes', () => {
    it('tells the tax rate, or that none is set', () => {
        expect(open().find('[data-test="tax-note"]').text()).toContain('20%');
        const none = open(props({ statement: statement({ tax_rate: 0 }) }));
        expect(none.find('[data-test="tax-note"]').text()).toContain('zero');
    });

    it('tells when the funding is not saved yet', () => {
        expect(open(props({ fundingSaved: false })).find('[data-test="funding-note"]').exists()).toBe(true);
        expect(open().find('[data-test="funding-note"]').exists()).toBe(false);
    });

    it('warns of units sold but not delivered by the end of the study', () => {
        const w = open(props({ statement: kpis({ sold_not_delivered: 2500000 }) }));
        expect(w.find('[data-test="not-delivered"]').text()).toContain('2,500,000');
        expect(open().find('[data-test="not-delivered"]').exists()).toBe(false);
    });
});
