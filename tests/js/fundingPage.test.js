// ══════════════════════════════════════════════════════════════════
//  fundingPage.test.js — the Funding screen.
//  Worked example: a project that needs 10,000,000 at its deepest point (month 4), funded 40% equity,
//  60% loan, with a 10% cushion; the study starts in 01/2026 and lasts 14 months.
//  We click and type like a person, then check the request that is sent and the live numbers asked
//  from the server (axios is replaced by a stand-in).
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);
vi.mock('axios', () => ({ default: { post: vi.fn(), get: vi.fn() } }));

import axios from 'axios';
import { saved, openPage, resetRecorders, flushPromises } from './_pageHelpers.js';
import FundingEdit from '@/Pages/Projects/Funding/Edit.vue';

beforeEach(() => { resetRecorders(); axios.post.mockReset(); axios.post.mockResolvedValue({ data: null }); });
const mounted = [];
afterEach(() => { vi.useRealTimers(); mounted.splice(0).forEach((w) => w.unmount()); try { window.localStorage.clear(); } catch (e) { /* nothing kept */ } });

const stubs = { ProjectNav: true };
const project = { id: 5, name: 'Palm', currency: 'EGP', start_month: '2026-01', duration_months: 14, setup_type: 'single_building' };
const settings = (o = {}) => ({
    equity_percent: 40, loan_percent: 60, cushion_percent: 10, equity_month_offset: 0,
    loan_annual_rate: 18, loan_term_months: 36, loan_installment_interval: 'monthly', loan_disbursement_month_offset: 0,
    loan_schedule_type: 'normal', loan_grace_months: 0, loan_step_pct: null, loan_step_interval: 'annual', loan_payment_timing: 'end', loan_rate_changes: null, ...o,
});
const series = (v) => Array(14).fill(v);
const funding = (o = {}) => ({
    need: 10000000, need_before_loan: 9000000, peak_month: 4, equity: 4000000, cushion: 1000000, equity_total: 5000000, loan: 6000000,
    gap: 0, over_funded: 0, equity_share: 40, loan_share: 60, rounds: 5, converged: true, interest_total: 700000, interest_paid_total: 400000, capitalised_in_loan: 0,
    min_cash: 1000000, min_cash_month: 4, short_months: [],
    monthly: {
        operating: [-1000000, ...Array(13).fill(100000)], equity_in: [5000000, ...Array(13).fill(0)], loan_draw: [6000000, ...Array(13).fill(0)],
        interest_paid: series(10000), loan_principal: series(0), cash: series(2000000), loan_balance: series(6000000), total_debt: series(6500000),
    },
    ...o,
});
const props = (o = {}) => ({ project, settings: settings(), saved: false, funding: funding(), sectionStatus: {}, ...o });
const open = (p = props()) => { const w = openPage(FundingEdit, p, { stubs }); mounted.push(w); return w; };
const save = async (w) => { await w.find('[data-test="save"]').trigger('click'); return saved[saved.length - 1]; };
const typeIn = async (w, sel, v, i = 0) => { await w.findAll(sel)[i].setValue(v); };
const later = async () => { await vi.advanceTimersByTimeAsync(500); await flushPromises(); };

describe('opening the page', () => {
    it('shows the title, the need, the equity, the loan and no gap', () => {
        const w = open();
        expect(w.find('h1').text()).toBe('Funding');
        expect(w.find('[data-test="kpi-need"]').text()).toBe('10,000,000');
        expect(w.find('[data-test="kpi-need-sub"]').text()).toContain('05/2026');
        expect(w.find('[data-test="kpi-equity"]').text()).toBe('4,000,000');
        expect(w.find('[data-test="kpi-loan"]').text()).toBe('6,000,000');
        expect(w.find('[data-test="kpi-gap"]').text()).toBe('0');
        expect(w.find('[data-test="split-warning"]').exists()).toBe(false);
        expect(w.find('[data-test="kpi-equity"]').element.previousElementSibling.textContent).toContain('40%');
        expect(w.find('[data-test="short-warning"]').exists()).toBe(false);
    });

    it('shows the amount beside each percentage', () => {
        const w = open();
        expect(w.find('[data-test="equity-amount"]').text()).toContain('4,000,000');
        expect(w.find('[data-test="loan-amount"]').text()).toContain('6,000,000');
        expect(w.find('[data-test="cushion-amount"]').text()).toContain('1,000,000');
        expect(w.find('[data-test="loan-auto"]').text()).toBe('6,000,000');
    });

    it('explains how much the loan interest adds to the need', () => {
        expect(open().find('[data-test="interest-note"]').text()).toContain('1,000,000');
    });

    it('says so when the project never needs money', () => {
        const w = open(props({ funding: funding({ need: 0, peak_month: null, equity: 0, loan: 0, cushion: 0, need_before_loan: 0 }) }));
        expect(w.find('[data-test="kpi-need-sub"]').text()).toContain('never runs short');
    });
});

describe('the warnings', () => {
    it('has no box to type the equity: it is calculated from the loan', () => {
        const w = open();
        expect(w.find('[data-test="equity-pct"]').exists()).toBe(false);
        expect(w.find('[data-test="equity-calc"]').text()).toBe('40%');
        expect(w.find('[data-test="equity-amount"]').text()).toContain('4,000,000');
    });

    it('follows the loan percentage while the user types, until the server answers', async () => {
        const w = open(props({ funding: funding({ equity_share: undefined, loan_share: undefined }) }));
        await typeIn(w, '[data-test="loan-pct"]', 25);
        expect(w.find('[data-test="equity-calc"]').text()).toBe('75%');
    });

    it('names the first month the cash runs short', () => {
        const w = open(props({ funding: funding({ short_months: [2, 3, 4] }) }));
        expect(w.find('[data-test="short-warning"]').text()).toContain('3 months');
        expect(w.find('[data-test="short-warning"]').text()).toContain('03/2026');
    });

    it('tells when the interest did not settle', () => {
        expect(open(props({ funding: funding({ converged: false, rounds: 60 }) })).find('[data-test="not-settled"]').exists()).toBe(true);
    });
});

describe('the loan', () => {
    it('a grace loan asks for its grace months, a step loan for its step', async () => {
        const w = open();
        expect(w.find('[data-test="loan-grace"]').exists()).toBe(false);
        await w.find('[data-test="loan-type"]').setValue('step_up_grace');
        expect(w.find('[data-test="loan-grace"]').exists()).toBe(true);
        expect(w.find('[data-test="loan-step-pct"]').exists()).toBe(true);
        await w.find('[data-test="loan-type"]').setValue('normal');
        expect(w.find('[data-test="loan-grace"]').exists()).toBe(false);
    });

    it('rate changes are added and removed', async () => {
        const w = open();
        await w.find('[data-test="rate-add"]').trigger('click');
        expect(w.findAll('[data-test="rate-row"]')).toHaveLength(1);
        await w.find('[data-test="rate-remove"]').trigger('click');
        expect(w.findAll('[data-test="rate-row"]')).toHaveLength(0);
    });

    it('mentions the interest that is added to the loan', () => {
        expect(open(props({ funding: funding({ capitalised_in_loan: 250000 }) })).find('[data-test="capitalised-note"]').text()).toContain('250,000');
    });
});

describe('the cash by period', () => {
    it('is yearly by default, calendar years', () => {
        const w = open();
        expect(w.findAll('[data-test="period"]').map((p) => p.text())).toEqual(['2026', '2027']);
        expect(w.findAll('[data-test="cash-row"]')).toHaveLength(8);
    });

    it('switches to quarters and to months', async () => {
        const w = open();
        await w.find('[data-test="view-quarterly"]').trigger('click');
        expect(w.findAll('[data-test="period"]').map((p) => p.text())).toEqual(['Q1 2026', 'Q2 2026', 'Q3 2026', 'Q4 2026', 'Q1 2027']);
        await w.find('[data-test="view-monthly"]').trigger('click');
        expect(w.findAll('[data-test="period"]')).toHaveLength(14);
    });

    it('adds the flows of a year and shows the balance at its end', () => {
        const w = open();
        const rows = w.findAll('[data-test="cash-row"]');
        expect(rows[0].findAll('td')[1].text()).toBe('100,000');       // -1,000,000 + 11 x 100,000
        expect(rows[3].findAll('td')[1].text()).toBe('(120,000)');      // interest, 12 x 10,000, shown as money going out, in brackets
        expect(rows[5].findAll('td')[1].text()).toBe('2,000,000');     // cash at the end
    });
});

describe('typing and saving', () => {
    it('asks the server for new numbers a moment after the user stops typing', async () => {
        vi.useFakeTimers();
        axios.post.mockResolvedValue({ data: funding({ need: 12000000, equity: 5200000 }) });
        const w = open();
        await typeIn(w, '[data-test="loan-rate"]', 22);
        await later();
        expect(axios.post).toHaveBeenCalledTimes(1);
        expect(axios.post.mock.calls[0][1].loan_annual_rate).toBe(22);
        expect(w.find('[data-test="kpi-need"]').text()).toBe('12,000,000');
    });

    it('keeps the last numbers when the server refuses a half-typed value', async () => {
        vi.useFakeTimers();
        axios.post.mockRejectedValue(new Error('422'));
        const w = open();
        await typeIn(w, '[data-test="loan-term"]', '');
        await later();
        expect(w.find('[data-test="kpi-need"]').text()).toBe('10,000,000');
    });

    it('saves the choices as numbers', async () => {
        const w = open();
        await typeIn(w, '[data-test="loan-pct"]', 50);
        const s = await save(w);
        expect(s.method).toBe('put');
        expect(s.url).toContain('funding');
        expect(s.data).toMatchObject({ equity_percent: 50, loan_percent: 50, cushion_percent: 10, loan_annual_rate: 18, loan_term_months: 36, loan_schedule_type: 'normal', loan_step_pct: null, loan_rate_changes: [] });
    });
});

describe('when the money comes in', () => {
    it('says the equity comes first and then the loan, with the months', () => {
        const w = openPage(FundingEdit, props({ funding: funding({ equity_from: 0, equity_to: 5, loan_from: 6, loan_to: 11 }) }), { stubs });
        mounted.push(w);
        expect(w.find('[data-test="how-note"]').text()).toContain('first the equity');
        const note = w.find('[data-test="timing-note"]').text();
        expect(note).toContain('01/2026');
        expect(note).toContain('06/2026');
        expect(note).toContain('07/2026');
        expect(note).toContain('12/2026');
    });

    it('shows no months when nothing is paid in', () => {
        const w = openPage(FundingEdit, props({ funding: funding({ equity_from: null, equity_to: null, loan_from: null, loan_to: null }) }), { stubs });
        mounted.push(w);
        expect(w.find('[data-test="timing-note"]').exists()).toBe(false);
    });
});


describe('the design of the cash table', () => {
    it('draws the chart of the money coming in and the cash', () => {
        const w = open();
        expect(w.find('[data-test="chart"]').exists()).toBe(true);
        expect(w.find('.pc__legend').text()).toContain('Equity paid in');
        expect(w.find('.pc__legend').text()).toContain('Loan paid out by the bank');
    });

    it('shows a Total column and the cash in the bank as the headline row', () => {
        const w = open();
        expect(w.find('[data-test="total-head"]').exists()).toBe(true);
        expect(w.find('[data-key="cash"]').classes()).toContain('ft__row--total');
    });

    it('never shows a minus zero', () => {
        const w = open(props({ funding: funding({ monthly: { ...funding().monthly, interest_paid: series(0) } }) }));
        expect(w.find('[data-key="interest_paid"]').text()).not.toContain('-0');
        expect(w.find('[data-key="interest_paid"]').findAll('td')[1].text()).toBe('–');
    });
});
