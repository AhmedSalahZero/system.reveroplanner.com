// ══════════════════════════════════════════════════════════════════
//  valuationPage.test.js — the Valuation screen: FCFE discounted at the cost of equity.
//  Worked example: a 14-month study from 01/2026: the owners put in 1,000 in month 0 and take out 1,500 in month 12.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, afterEach, beforeEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);
vi.mock('axios', () => ({ default: { post: vi.fn() } }));

import axios from 'axios';
import { openPage, flushPromises } from './_pageHelpers.js';
import ValuationEdit from '@/Pages/Projects/Valuation/Edit.vue';

const mounted = [];
beforeEach(() => { vi.useFakeTimers(); axios.post.mockReset(); });
afterEach(() => { vi.useRealTimers(); mounted.splice(0).forEach((w) => w.unmount()); try { window.localStorage.clear(); } catch (e) { /* nothing kept */ } });

const stubs = { ProjectNav: true };
const project = { id: 5, name: 'Palm', currency: 'EGP', start_month: '2026-01', duration_months: 14, setup_type: 'single_building' };
const z = () => Array(14).fill(0);
const at = (m, x) => { const a = z(); a[m] = x; return a; };
const row = (key, section, kind, values, how = 'sum') => ({ key, section, kind, how, values });
const valuation = (o = {}) => ({
    months: 14, study_months: 14,
    rows: [
        row('project_cash_flow', 'operations', 'line', (() => { const a = at(0, -1000); a[12] = 1500; return a; })()),
        row('late_collections', 'operations', 'line', z()), row('tax', 'operations', 'line', z()),
        row('land_loan', 'debt', 'line', z()), row('loan_draw', 'debt', 'line', z()), row('loan_principal', 'debt', 'line', z()), row('loan_interest', 'debt', 'line', z()),
        row('cushion_in', 'owners', 'line', z()), row('cushion_back', 'owners', 'line', z()), row('terminal_value', 'owners', 'line', z()), row('debt_at_end', 'owners', 'line', z()),
        row('fcfe', 'result', 'total', (() => { const a = at(0, -1000); a[12] = 1500; return a; })()),
        row('factor', 'result', 'balance', Array(14).fill(1), 'end'),
        row('pv', 'result', 'total', (() => { const a = at(0, -1000); a[12] = 1250; return a; })()),
        row('cumulative_pv', 'result', 'balance', [-1000, ...Array(11).fill(-1000), 250, 250], 'end'),
    ],
    inputs: { cost_of_equity: 20, cap_rate: 9 },
    kpis: {
        npv: 250, equity_irr: 0.5, discounted_payback: 12, equity_put_in: 1000, equity_taken_out: 1500, multiple: 1.5, net_fcfe: 500,
        terminal_value: 0, net_rent_last_year: 0, has_rent: false, late_collections: 0, debt_at_end: 0,
    },
    warnings: [],
    ...o,
});
const props = (o = {}) => ({ project, rates: { cost_of_equity: 20, cap_rate: 9 }, saved: true, valuation: valuation(), loanPercent: 60, fundingSaved: true, sectionStatus: {}, ...o });
const open = (p = props()) => { const w = openPage(ValuationEdit, p, { stubs }); mounted.push(w); return w; };
const keys = (w) => w.findAll('[data-test="cash-row"]').map((r) => r.attributes('data-key'));

describe('opening the page', () => {
    it('shows the title and the headline numbers', () => {
        const w = open();
        expect(w.find('h1').text()).toBe('Valuation');
        expect(w.find('[data-test="kpi-npv"]').text()).toBe('250');
        expect(w.find('[data-test="kpi-npv"]').classes()).toContain('vl-good');
        expect(w.find('[data-test="kpi-irr"]').text()).toBe('50.0%');
        expect(w.find('[data-test="kpi-irr-sub"]').text()).toContain('20%');
        expect(w.find('[data-test="kpi-payback"]').text()).toBe('01/2027');
        expect(w.find('[data-test="kpi-multiple"]').text()).toBe('1.5×');
        expect(w.find('[data-test="kpi-put-in"]').text()).toContain('1,000');
    });

    it('turns the value red when it does not earn the rate', () => {
        const w = open(props({ valuation: valuation({ kpis: { ...valuation().kpis, npv: -40 } }) }));
        expect(w.find('[data-test="kpi-npv"]').classes()).toContain('vl-bad');
    });

    it('shows dashes when there is no return or payback', () => {
        const w = open(props({ valuation: valuation({ kpis: { ...valuation().kpis, equity_irr: null, discounted_payback: null, multiple: null } }) }));
        expect(w.find('[data-test="kpi-irr"]').text()).toBe('—');
        expect(w.find('[data-test="kpi-payback"]').text()).toBe('Not within the study');
        expect(w.find('[data-test="kpi-multiple"]').text()).toBe('—');
    });

    it('starts with the saved rates in the two boxes and says only the cost of equity is used', () => {
        const w = open();
        expect(w.find('[data-test="coe"]').element.value).toBe('20');
        expect(w.find('[data-test="cap"]').element.value).toBe('9');
        expect(w.find('[data-test="coe-note"]').text()).toContain('only this rate');
        expect(w.find('[data-test="unsaved"]').exists()).toBe(false);
        expect(open(props({ saved: false })).find('[data-test="unsaved"]').exists()).toBe(true);
    });
});

describe('the table', () => {
    it('shows the sections and leaves out empty lines and the discount factor', () => {
        const w = open();
        expect(w.findAll('[data-test="section-row"]').map((r) => r.text())).toEqual(['The project', 'Value to the owners']);
        expect(keys(w)).toEqual(['project_cash_flow', 'fcfe', 'pv', 'cumulative_pv']);
    });

    it('shows a line that has something in it, like tax or the cushion', () => {
        const rows = valuation().rows.map((r) => (r.key === 'tax' || r.key === 'cushion_in' ? { ...r, values: at(1, -50) } : r));
        const w = open(props({ valuation: valuation({ rows }) }));
        expect(keys(w)).toContain('tax');
        expect(keys(w)).toContain('cushion_in');
    });

    it('groups the months by calendar year and switches views', async () => {
        const w = open();
        expect(w.findAll('[data-test="period"]').map((p) => p.text())).toEqual(['2026', '2027']);
        await w.find('[data-test="view-quarterly"]').trigger('click');
        expect(w.findAll('[data-test="period"]')).toHaveLength(5);
        await w.find('[data-test="view-monthly"]').trigger('click');
        expect(w.findAll('[data-test="period"]')).toHaveLength(14);
    });

    it('draws the chart', () => {
        const w = open();
        expect(w.find('[data-test="chart"]').exists()).toBe(true);
        expect(w.find('.pc__legend').text()).toContain('Free cash flow to equity');
    });
});

describe('units for rent', () => {
    it('shows the value of the rented units only when there are some', () => {
        expect(open().find('[data-test="rent-strip"]').exists()).toBe(false);
        expect(open().find('[data-test="cap-help"]').text()).toContain('no units for rent');
        const w = open(props({ valuation: valuation({ kpis: { ...valuation().kpis, has_rent: true, net_rent_last_year: 900, terminal_value: 10000, debt_at_end: 200 } }) }));
        expect(w.find('[data-test="rent-net"]').text()).toBe('900');
        expect(w.find('[data-test="rent-value"]').text()).toBe('10,000');
        expect(w.find('[data-test="rent-debt"]').text()).toBe('200');
        expect(w.find('[data-test="cap-help"]').text()).toContain('÷');
    });
});

describe('the notes', () => {
    it('tells about collections after the study ends, with the last month', () => {
        const w = open(props({ valuation: valuation({ warnings: [{ code: 'late_collections', amount: 11520000, last_month: 15 }] }) }));
        expect(w.find('[data-test="late-note"]').text()).toContain('11,520,000');
        expect(w.find('[data-test="late-note"]').text()).toContain('04/2027');
        expect(open().find('[data-test="late-note"]').exists()).toBe(false);
    });

    it('warns about loans still owed and about a missing cap rate', () => {
        const w = open(props({ valuation: valuation({ warnings: [{ code: 'debt_at_end', amount: 700 }, { code: 'no_cap_rate' }] }) }));
        expect(w.find('[data-test="debt-note"]').text()).toContain('700');
        expect(w.find('[data-test="cap-note"]').exists()).toBe(true);
    });

    it('tells when the funding is not saved yet', () => {
        expect(open(props({ fundingSaved: false })).find('[data-test="funding-note"]').exists()).toBe(true);
        expect(open().find('[data-test="funding-note"]').exists()).toBe(false);
    });

    it('says the bank cash is not added again', () => {
        expect(open().find('[data-test="basis-note"]').text()).toContain('not added again');
    });
});

describe('typing a rate', () => {
    it('asks the server for the new numbers after a short pause and shows them', async () => {
        axios.post.mockResolvedValue({ data: valuation({ kpis: { ...valuation().kpis, npv: 99 } }) });
        const w = open();
        await w.find('[data-test="coe"]').setValue('30');
        expect(axios.post).not.toHaveBeenCalled();
        vi.advanceTimersByTime(450);
        await flushPromises();
        expect(axios.post).toHaveBeenCalledTimes(1);
        expect(axios.post.mock.calls[0][1]).toEqual({ cost_of_equity: 30, cap_rate: 9 });
        expect(w.find('[data-test="kpi-npv"]').text()).toBe('99');
    });

    it('keeps the last good numbers when the server refuses a half-typed rate', async () => {
        axios.post.mockRejectedValue(new Error('422'));
        const w = open();
        await w.find('[data-test="cap"]').setValue('');
        vi.advanceTimersByTime(450);
        await flushPromises();
        expect(w.find('[data-test="kpi-npv"]').text()).toBe('250');
    });
});
