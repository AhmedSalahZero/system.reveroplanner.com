// ══════════════════════════════════════════════════════════════════
//  balanceSheetPage.test.js — the Balance Sheet screen (read-only).
//  Worked example: a 14-month study from 01/2026 (month-end balances, so a year shows its LAST month):
//    cash 6,000,000 + inventory 4,000,000 = assets 10,000,000 from month 0;
//    customer advances 2,000,000 and the development loan 3,000,000 = liabilities 5,000,000;
//    equity paid in 4,000,000 + profit kept 1,000,000 = equity 5,000,000.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, afterEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);

import { openPage } from './_pageHelpers.js';
import BalanceEdit from '@/Pages/Projects/BalanceSheet/Edit.vue';

const mounted = [];
afterEach(() => { mounted.splice(0).forEach((w) => w.unmount()); try { window.localStorage.clear(); } catch (e) { /* nothing kept */ } });

const stubs = { ProjectNav: true };
const project = { id: 5, name: 'Palm', currency: 'EGP', start_month: '2026-01', duration_months: 14, setup_type: 'single_building' };
const s = (v) => Array(14).fill(v);
const row = (key, section, kind, values) => ({ key, section, kind, how: 'end', values });
const statement = (o = {}) => ({
    months: 14, interest: 'capitalise',
    rows: [
        row('cash', 'assets', 'line', s(6000000)), row('receivables', 'assets', 'line', s(0)), row('inventory', 'assets', 'line', s(4000000)),
        row('investment_property', 'assets', 'line', s(0)), row('prepaid_costs', 'assets', 'line', s(0)), row('total_assets', 'assets', 'total', s(10000000)),
        row('customer_advances', 'liabilities', 'line', s(2000000)), row('deposits_held', 'liabilities', 'line', s(0)), row('unpaid_costs', 'liabilities', 'line', s(0)),
        row('tax_payable', 'liabilities', 'line', s(0)), row('dev_loan', 'liabilities', 'line', s(3000000)), row('land_loan', 'liabilities', 'line', s(0)),
        row('total_liabilities', 'liabilities', 'subtotal', s(5000000)),
        row('paid_in', 'equity', 'line', s(4000000)), row('kept_profit', 'equity', 'line', s(1000000)), row('total_equity', 'equity', 'subtotal', s(5000000)),
        row('liabilities_and_equity', 'equity', 'total', s(10000000)),
    ],
    kpis: {
        total_assets: 10000000, total_liabilities: 5000000, equity: 5000000, cash: 6000000, inventory: 4000000, debt: 3000000, peak_debt: 3500000,
        equity_ratio: 0.5, debt_to_equity: 0.6,
    },
    check_gap: 0, gap_by_month: s(0),
    ...o,
});
const props = (o = {}) => ({ project, statement: statement(), fundingSaved: true, sectionStatus: {}, ...o });
const open = (p = props()) => { const w = openPage(BalanceEdit, p, { stubs }); mounted.push(w); return w; };
const keys = (w) => w.findAll('[data-test="cash-row"]').map((r) => r.attributes('data-key'));
const kpis = (o) => statement({ kpis: { ...statement().kpis, ...o } });

describe('opening the page', () => {
    it('shows the title and the headline numbers', () => {
        const w = open();
        expect(w.find('h1').text()).toBe('Balance Sheet');
        expect(w.find('[data-test="kpi-assets"]').text()).toBe('10,000,000');
        expect(w.find('[data-test="kpi-liabilities"]').text()).toBe('5,000,000');
        expect(w.find('[data-test="kpi-debt"]').text()).toContain('3,000,000');
        expect(w.find('[data-test="kpi-equity"]').text()).toBe('5,000,000');
        expect(w.find('[data-test="kpi-equity-ratio"]').text()).toContain('50.0%');
        expect(w.find('[data-test="kpi-cash"]').text()).toBe('6,000,000');
        expect(w.find('[data-test="kpi-inventory"]').text()).toContain('4,000,000');
    });

    it('shows the ratios and says it is balanced', () => {
        const w = open();
        expect(w.find('[data-test="r-equity-ratio"]').text()).toBe('50.0%');
        expect(w.find('[data-test="r-debt-equity"]').text()).toBe('0.6×');
        expect(w.find('[data-test="r-peak-debt"]').text()).toBe('3,500,000');
        expect(w.find('[data-test="balanced"]').text()).toBe('Balanced');
        expect(w.find('[data-test="balanced"]').classes()).toContain('bs-good');
        expect(w.find('[data-test="balance-warning"]').exists()).toBe(false);
    });

    it('shows dashes when the equity is nothing', () => {
        const w = open(props({ statement: kpis({ equity_ratio: null, debt_to_equity: null }) }));
        expect(w.find('[data-test="r-equity-ratio"]').text()).toBe('—');
        expect(w.find('[data-test="r-debt-equity"]').text()).toBe('—');
    });

    it('turns the equity red when it is negative', () => {
        expect(open(props({ statement: kpis({ equity: -100 }) })).find('[data-test="kpi-equity"]').classes()).toContain('bs-bad');
        expect(open().find('[data-test="kpi-equity"]').classes()).toContain('bs-good');
    });
});

describe('the balance check', () => {
    it('warns, with the first month, when assets and liabilities plus equity differ', () => {
        const gaps = s(0);
        gaps[3] = 2500;
        const w = open(props({ statement: statement({ check_gap: 2500, gap_by_month: gaps }) }));
        const warning = w.find('[data-test="balance-warning"]');
        expect(warning.text()).toContain('2,500');
        expect(warning.text()).toContain('04/2026');
        expect(w.find('[data-test="balanced"]').text()).toBe('Out of balance');
        expect(w.find('[data-test="balanced"]').classes()).toContain('bs-bad');
    });

    it('ignores a difference under 1', () => {
        expect(open(props({ statement: statement({ check_gap: 0.4 }) })).find('[data-test="balance-warning"]').exists()).toBe(false);
    });
});

describe('the sheet', () => {
    it('has the three sections, the totals, and leaves out empty lines', () => {
        const w = open();
        expect(w.findAll('[data-test="section-row"]').map((r) => r.text())).toEqual(['Assets', 'Liabilities', 'Equity']);
        expect(keys(w)).toEqual([
            'cash', 'inventory', 'total_assets', 'customer_advances', 'dev_loan', 'total_liabilities', 'paid_in', 'kept_profit', 'total_equity', 'liabilities_and_equity',
        ]);
    });

    it('has no Total column, because a balance cannot be added up', () => {
        const w = open();
        expect(w.find('[data-test="total-head"]').exists()).toBe(false);
    });

    it('shows each year as its LAST month, not the sum of the months', () => {
        const w = open();
        expect(w.findAll('[data-test="period"]').map((p) => p.text())).toEqual(['2026', '2027']);
        const cells = w.find('[data-key="cash"]').findAll('td');
        expect(cells[1].text()).toBe('6,000');         // thousands: 6,000,000 at the end of 2026, not 72 million
        expect(cells[2].text()).toBe('6,000');
        expect(w.find('[data-key="total_assets"]').findAll('td')[1].text()).toBe('10,000');
    });

    it('switches to quarters and months', async () => {
        const w = open();
        await w.find('[data-test="view-quarterly"]').trigger('click');
        expect(w.findAll('[data-test="period"]')).toHaveLength(5);
        await w.find('[data-test="view-monthly"]').trigger('click');
        expect(w.findAll('[data-test="period"]')).toHaveLength(14);
    });

    it('draws the chart with assets, liabilities and equity', () => {
        const w = open();
        expect(w.find('[data-test="chart"]').exists()).toBe(true);
        const legend = w.find('.pc__legend').text();
        expect(legend).toContain('Total assets');
        expect(legend).toContain('Total liabilities');
        expect(legend).toContain('Total equity');
    });

    it('shows a line that has something in it, like unpaid costs and tax payable', () => {
        const rows = statement().rows.map((r) => (r.key === 'unpaid_costs' || r.key === 'tax_payable' ? { ...r, values: s(250000) } : r));
        const w = open(props({ statement: statement({ rows }) }));
        expect(keys(w)).toContain('unpaid_costs');
        expect(keys(w)).toContain('tax_payable');
    });
});

describe('the check row', () => {
    const marks = (w) => w.findAll('[data-test="check-cell"]').map((c) => c.attributes('data-ok'));

    it('puts a tick under every period when it balances', () => {
        const w = open();
        expect(w.find('[data-test="check-row"]').text()).toContain('Assets = liabilities + equity');
        expect(marks(w)).toEqual(['1', '1']);
        expect(w.find('[data-test="check-cell"] i').classes()).toContain('ti-check');
        expect(w.find('[data-test="check-row"] [data-test="total-cell"]').exists()).toBe(false);   // no Total column here
    });

    it('shows a cross in the period that is out and only there, with the amount on hover', async () => {
        const gaps = s(0);
        gaps[3] = 2500;                              // April 2026
        const w = open(props({ statement: statement({ check_gap: 2500, gap_by_month: gaps }) }));
        expect(marks(w)).toEqual(['0', '1']);        // 2026 is out, 2027 is fine
        const bad = w.findAll('[data-test="check-cell"]')[0];
        expect(bad.find('i').classes()).toContain('ti-x');
        expect(bad.attributes('title')).toContain('2,500');

        await w.find('[data-test="view-monthly"]').trigger('click');
        const monthly = marks(w);
        expect(monthly).toHaveLength(14);
        expect(monthly.map((m, i) => (m === '0' ? i : -1)).filter((i) => i >= 0)).toEqual([3]);   // exactly April

        await w.find('[data-test="view-quarterly"]').trigger('click');
        expect(marks(w)).toEqual(['1', '0', '1', '1', '1']);                                        // Q2 2026
    });

    it('ignores a difference under 1', () => {
        const gaps = s(0);
        gaps[3] = 0.4;
        expect(marks(open(props({ statement: statement({ gap_by_month: gaps }) })))).toEqual(['1', '1']);
    });
});

describe('interest during construction', () => {
    it('marks the way the interest is treated, and each choice is a link', () => {
        const w = open();
        expect(w.find('[data-test="int-capitalise"]').classes()).toContain('mrp-btn--primary');
        expect(w.find('[data-test="int-expense"]').attributes('href')).toContain('interest=expense');
        const x = open(props({ statement: statement({ interest: 'expense' }) }));
        expect(x.find('[data-test="int-expense"]').classes()).toContain('mrp-btn--primary');
    });
});

describe('the notes', () => {
    it('says the units are held at cost and that tax is not paid', () => {
        expect(open().find('[data-test="basis-note"]').text()).toContain('Valuation');
    });

    it('tells when the funding is not saved yet', () => {
        expect(open(props({ fundingSaved: false })).find('[data-test="funding-note"]').exists()).toBe(true);
        expect(open().find('[data-test="funding-note"]').exists()).toBe(false);
    });
});
