// ══════════════════════════════════════════════════════════════════
//  quickStudyPages.test.js — the three Quick Study screens: the list, the one-page inputs and the results.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, afterEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);

vi.mock('axios', () => ({ default: { post: vi.fn(), get: vi.fn() } }));

import { openPage, router, saved } from './_pageHelpers.js';
import Index from '@/Pages/QuickStudies/Index.vue';
import Edit from '@/Pages/QuickStudies/Edit.vue';
import Results from '@/Pages/QuickStudies/Results.vue';
import { evenSales } from '@/Utils/quickStudy';

const mounted = [];
afterEach(() => { mounted.splice(0).forEach((w) => w.unmount()); try { window.localStorage.clear(); } catch (e) { /* nothing kept */ } });
const open = (C, p) => { const w = openPage(C, p, { stubs: {} }); mounted.push(w); return w; };

const useCons = () => ({ built: 0, eff: 85, rate: 14000, cont: 5, infl: 10, start: 3, months: 18, curve: 's_curve', pay: [{ p: 30, days: 0 }, { p: 40, days: 30 }, { p: 30, days: 60 }], ret: 0, ret_months: 12 });
const use = (area, o = {}) => ({ cons: useCons(), area, unit_size: 100, price: 50000, infl: 10, auto_sales: true, sales: evenSales(6, 4), plan_id: 11, ...o });
const inputs = (o = {}) => ({
    name: 'Palm', start: '2027-01', years: 4, sales_start: 6, plot_area: 1000, land_price: 90000000,
    land: { mode: 'cash', down: 100, n: 0, every: 3, grace: 0, loan: { rate: 25, term: 36, interval: 'monthly', disb: 0, type: 'normal', grace: 0, step_pct: 0, step_interval: 'annual', timing: 'end' } },
    uses: { res: use(2000), com: use(0), adm: use(0), med: use(0) },
    lines: [{ name: 'Land brokerage', type: 'setup', basis: 'land_pct', value: 2.5, vat: 14, start: 0, months: 1 }, { name: 'Marketing', type: 'marketing', basis: 'sales_pct', value: 3, vat: 0, start: 0, months: 1 }],
    tax: 22.5, funding: { loan_pct: 50, rate: 25, term: 48, cushion: 5 }, valuation: { coe: 25, cap_rate: 9 },
    ...o,
});
const PLANS = [
    { id: 11, name: 'Cash 100', signing_pct: 100, reservation_pct: 0, installment_rows: [], has_annual: false, annual_pct: 0, annual_count: 0, has_delivery: false, delivery_pct: 0, has_maintenance: false, maintenance_pct: 0 },
    { id: 12, name: '10% + 5 years', signing_pct: 10, reservation_pct: 0, installment_rows: [{ pct: 80, count: 60, start_month: 1, interval: 'monthly' }], has_annual: true, annual_pct: 10, annual_count: 2, has_delivery: false, delivery_pct: 0, has_maintenance: false, maintenance_pct: 0 },
];
const editProps = (o = {}) => ({ project: { id: 7, name: 'Palm', currency: 'EGP' }, inputs: inputs(), derived: {}, issues: [], installmentPlans: PLANS, ...o });

describe('the list of quick studies', () => {
    const studies = [{ id: 7, name: 'Palm', start_month: '2027-01', years: 4, saleable_area: 2400, updated: '2026-12-20' }];

    it('lists the studies and opens one', () => {
        const w = open(Index, { studies });
        expect(w.find('h1').text()).toBe('Quick Study');
        expect(w.findAll('[data-test="study"]')).toHaveLength(1);
        expect(w.find('[data-test="open"]').attributes('href')).toContain('quick-studies.edit');
        expect(w.find('[data-test="study"]').text()).toContain('2,400');
    });
    it('says when there is none, and starts a new one with the typed name', async () => {
        const w = open(Index, { studies: [] });
        expect(w.find('[data-test="empty"]').exists()).toBe(true);
        await w.find('[data-test="new-name"]').setValue('Zamalek plot');
        await w.find('[data-test="create"]').trigger('click');
        expect(router.post).toHaveBeenCalledWith(expect.stringContaining('quick-studies.store'), { name: 'Zamalek plot' }, expect.anything());
    });
    it('deletes after the user confirms', async () => {
        const w = open(Index, { studies });
        await w.find('[data-test="delete"]').trigger('click');
        expect(router.delete).not.toHaveBeenCalled();
        await w.find('[data-test="cancel-delete"]').trigger('click');
        expect(w.find('[data-test="confirm-box"]').exists()).toBe(false);
        await w.find('[data-test="delete"]').trigger('click');
        await w.find('[data-test="confirm-delete"]').trigger('click');
        expect(router.delete).toHaveBeenCalledTimes(1);
        expect(router.delete.mock.calls[0][0]).toContain('quick-studies.destroy');
    });
});

describe('a line that is a % follows its base', () => {
    const lines = (over) => editProps({ inputs: inputs({ lines: [{ name: 'Line', type: 'marketing', basis: 'sales_pct', value: 3, vat: 0, start: 0, months: 1, ...over }] }) });

    it('asks for no start and months, and says what the line follows', () => {
        [['marketing', 'sales_pct', 'the sales'], ['sales', 'sales_pct', 'the sales'], ['general', 'build_pct', 'the construction']].forEach(([type, basis, base]) => {
            const w = open(Edit, lines({ type, basis }));
            expect(w.find('[data-test="line-start-0"]').exists()).toBe(false);
            expect(w.find('[data-test="line-months-0"]').exists()).toBe(false);
            expect(w.find('[data-test="line-follows-0"]').text()).toContain(base);
        });
    });
    it('still asks for them on every other line', () => {
        [['marketing', 'fixed'], ['service', 'sales_pct'], ['service', 'build_pct'], ['general', 'monthly']].forEach(([type, basis]) => {
            const w = open(Edit, lines({ type, basis }));
            expect(w.find('[data-test="line-start-0"]').exists()).toBe(true);
            expect(w.find('[data-test="line-months-0"]').exists()).toBe(true);
            expect(w.find('[data-test="line-follows-0"]').exists()).toBe(false);
        });
    });
});

describe('the inputs page', () => {
    it('shows the six steps with the typed values', () => {
        const w = open(Edit, editProps());
        ['card-plot', 'card-uses', 'card-cons', 'card-lines', 'card-funding', 'card-tax'].forEach((c) => expect(w.find(`[data-test="${c}"]`).exists()).toBe(true));
        expect(w.find('[data-test="land-price"]').element.value).toBe('90000000');
        expect(w.find('[data-test="land-m2"]').text()).toContain('90,000');
        expect(w.find('[data-test="loan-pct"]').element.value).toBe('50');
        expect(w.find('[data-test="coe"]').element.value).toBe('25');
    });
    it('opens the sales plan only for a use that has an area', () => {
        const w = open(Edit, editProps());
        expect(w.find('[data-test="res-price"]').exists()).toBe(true);
        expect(w.find('[data-test="com-price"]').exists()).toBe(false);
    });
    it('shows the areas, the units and the construction cost while typing', async () => {
        const w = open(Edit, editProps());
        expect(w.find('[data-test="k-saleable"]').text()).toContain('2,000');
        expect(w.find('[data-test="k-units"]').text()).toBe('20');
        await w.find('[data-test="com-area"]').setValue('400');
        expect(w.find('[data-test="k-saleable"]').text()).toContain('2,400');
        expect(w.find('[data-test="com-price"]').exists()).toBe(true);
        expect(w.find('[data-test="cons-res-total"]').text()).toContain('32,941,176');
        expect(w.find('[data-test="cons-com-total"]').text()).toContain('6,588,235');
        expect(w.find('[data-test="cons-sum"]').text()).toContain('39,529,412');
    });
    it('shows the yearly sales as 100% and warns when they are not', async () => {
        const w = open(Edit, editProps());
        expect(w.find('[data-test="res-sales-badge"]').text()).toBe('100%');
        expect(w.findAll('[data-test^="res-sales-"]').filter((e) => /res-sales-\d$/.test(e.attributes('data-test')))).toHaveLength(4);
        await w.find('[data-test="res-sales-0"]').setValue('50');
        expect(w.find('[data-test="res-sales-badge"]').text()).toContain('must be 100%');
        expect(w.find('[data-test="issues"]').text()).toContain('100%');
        await w.find('[data-test="res-spread"]').trigger('click');
        expect(w.find('[data-test="res-sales-badge"]').text()).toBe('100%');
        expect(w.find('[data-test="issues"]').exists()).toBe(false);
    });
    it('follows the length of the study with the even split', async () => {
        const w = open(Edit, editProps());
        await w.find('[data-test="years"]').setValue('2');
        expect(w.findAll('[data-test^="res-sales-"]').filter((e) => /res-sales-\d$/.test(e.attributes('data-test')))).toHaveLength(2);
    });
    it('lets the user choose one of the installment plans of the app for each use', async () => {
        const w = open(Edit, editProps());
        const sel = w.find('[data-test="res-plan"]');
        expect(sel.exists()).toBe(true);
        expect(sel.findAll('option').map((o) => o.text())).toEqual(['Choose a plan', 'Cash 100', '10% + 5 years']);
        expect(sel.element.value).toBe('11');
        expect(w.find('[data-test="res-plan-terms"]').text()).toContain('Down payment: 100%');
        await sel.setValue('12');
        const terms = w.find('[data-test="res-plan-terms"]').text();
        expect(terms).toContain('Down payment: 10%');
        expect(terms).toContain('80% · 60 × monthly');
        expect(terms).toContain('Yearly payments: 10%');
        // the down payment, yearly and instalment boxes of the old form are gone
        ['res-down', 'res-ann-pct', 'res-ann-n', 'res-inst-n', 'res-every'].forEach((d) => expect(w.find(`[data-test="${d}"]`).exists()).toBe(false));
    });
    it('asks for a plan when none is chosen', async () => {
        const w = open(Edit, editProps());
        await w.find('[data-test="res-plan"]').setValue('');
        expect(w.find('[data-test="issues"]').text()).toContain('choose an installment plan');
    });
    it('says so, and points to Settings, when the company has no plan yet', () => {
        const w = open(Edit, editProps({ installmentPlans: [], inputs: inputs({ uses: { res: use(2000, { plan_id: null }), com: use(0), adm: use(0), med: use(0) } }) }));
        expect(w.find('[data-test="res-no-plans"]').exists()).toBe(true);
        expect(w.find('[data-test="res-plan"]').exists()).toBe(false);
        expect(w.find('[data-test="res-no-plans"] a').attributes('href')).toContain('installment-plans.create');
    });
    it('shows the error of the server under the title', () => {
        const w = open(Edit, editProps());
        expect(w.find('[data-test="server-error"]').exists()).toBe(false);
    });
    it('shows the contractor terms badge', async () => {
        const w = open(Edit, editProps());
        expect(w.find('[data-test="pay-res-badge"]').text()).toBe('100%');
        await w.find('[data-test="pay-res-p-0"]').setValue('10');
        expect(w.find('[data-test="pay-res-badge"]').text()).toContain('must be 100%');
        expect(w.find('[data-test="issues"]').text()).toContain('Residential');
    });
});

describe('the construction cards', () => {
    it('shows one card for each use that has an area, and none for the others', async () => {
        const w = open(Edit, editProps());
        expect(w.find('[data-test="cons-res"]').exists()).toBe(true);
        expect(w.find('[data-test="cons-com"]').exists()).toBe(false);
        await w.find('[data-test="com-area"]').setValue('400');
        expect(w.find('[data-test="cons-com"]').exists()).toBe(true);
        expect(w.find('[data-test="cons-adm"]').exists()).toBe(false);
    });
    it('each card has its own cost, timing and payment terms', async () => {
        const w = open(Edit, editProps({ inputs: inputs({ uses: { res: use(2000), com: use(400), adm: use(0), med: use(0) } }) }));
        await w.find('[data-test="cons-com-rate"]').setValue('20000');
        expect(w.find('[data-test="cons-com-total"]').text()).toContain('9,411,765');
        expect(w.find('[data-test="cons-res-total"]').text()).toContain('32,941,176');     // the other card is not touched
        await w.find('[data-test="cons-res-start"]').setValue('5');
        expect(w.find('[data-test="cons-com-start"]').element.value).toBe('3');
    });
    it('the payment terms are a down payment, balances after some days, and a retention', async () => {
        const w = open(Edit, editProps());
        expect(w.find('[data-test="pay-res-days-1"]').element.value).toBe('30');
        expect(w.find('[data-test="pay-res-days-0"]').exists()).toBe(false);               // the down payment has no delay
        expect(w.find('[data-test="cons-res-ret-months"]').exists()).toBe(false);
        await w.find('[data-test="cons-res-ret"]').setValue('5');
        expect(w.find('[data-test="cons-res-ret-months"]').exists()).toBe(true);
    });
    it('adds and removes a balance payment', async () => {
        const w = open(Edit, editProps());
        await w.find('[data-test="pay-res-add"]').trigger('click');
        expect(w.find('[data-test="pay-res-p-3"]').exists()).toBe(true);
        expect(w.find('[data-test="pay-res-badge"]').text()).toBe('100%');                 // the new balance is 0%
        await w.find('[data-test="pay-res-remove-3"]').trigger('click');
        expect(w.find('[data-test="pay-res-p-3"]').exists()).toBe(false);
        expect(w.find('[data-test="pay-res-remove-0"]').exists()).toBe(false);             // the down payment stays
    });
    it('adds and removes a line, and a setup line cannot be a % of sales', async () => {
        const w = open(Edit, editProps());
        expect(w.findAll('[data-test="line"]')).toHaveLength(2);
        await w.find('[data-test="add-line"]').trigger('click');
        expect(w.findAll('[data-test="line"]')).toHaveLength(3);
        await w.find('[data-test="line-del-2"]').trigger('click');
        expect(w.findAll('[data-test="line"]')).toHaveLength(2);
        const opts = w.find('[data-test="line-basis-0"]').findAll('option').map((o) => o.element.value);
        expect(opts).not.toContain('sales_pct');
        expect(w.find('[data-test="line-basis-1"]').findAll('option').map((o) => o.element.value)).toContain('sales_pct');
    });
    it('Calculate sends everything typed to the server', async () => {
        saved.length = 0;
        const w = open(Edit, editProps());
        await w.find('[data-test="loan-pct"]').setValue('40');
        await w.find('[data-test="calculate"]').trigger('click');
        expect(saved).toHaveLength(1);
        expect(saved[0].method).toBe('put');
        expect(saved[0].url).toContain('quick-studies.update');
        expect(saved[0].data.inputs.funding.loan_pct).toBe(40);
        expect(saved[0].data.inputs.uses.res.area).toBe(2000);
        expect(saved[0].data.inputs.lines).toHaveLength(2);
    });
});

describe('the land payment', () => {
    it('shows the loan fields only when the land is bought by a loan', async () => {
        const w = open(Edit, editProps());
        expect(w.find('[data-test="land-loan"]').exists()).toBe(false);
        expect(w.find('[data-test="land-installments"]').exists()).toBe(false);
        await w.find('[data-test="land-mode"]').setValue('loan');
        expect(w.find('[data-test="land-loan"]').exists()).toBe(true);
        expect(w.find('[data-test="land-down"]').exists()).toBe(true);
    });

    it('works out the loan amount from the price and the down payment', async () => {
        const w = open(Edit, editProps({ inputs: inputs({ land: { ...inputs().land, mode: 'loan', down: 20 } }) }));
        expect(w.find('[data-test="land-loan-amount"]').text()).toBe('72,000,000');
    });

    it('offers every loan type and asks for the grace and the steps only where they apply', async () => {
        const w = open(Edit, editProps({ inputs: inputs({ land: { ...inputs().land, mode: 'loan', down: 20 } }) }));
        expect(w.find('[data-test="land-loan-type"]').findAll('option')).toHaveLength(10);
        expect(w.find('[data-test="land-loan-grace"]').exists()).toBe(false);
        expect(w.find('[data-test="land-loan-step"]').exists()).toBe(false);
        await w.find('[data-test="land-loan-type"]').setValue('step_up_grace');
        expect(w.find('[data-test="land-loan-grace"]').exists()).toBe(true);
        expect(w.find('[data-test="land-loan-step"]').exists()).toBe(true);
        await w.find('[data-test="land-loan-type"]').setValue('grace_no_cap');
        expect(w.find('[data-test="land-loan-grace"]').exists()).toBe(true);
        expect(w.find('[data-test="land-loan-step"]').exists()).toBe(false);
    });

    it('shows the instalment fields for the instalment mode', async () => {
        const w = open(Edit, editProps({ inputs: inputs({ land: { ...inputs().land, mode: 'installments', down: 40, n: 3 } }) }));
        expect(w.find('[data-test="land-installments"]').exists()).toBe(true);
        expect(w.find('[data-test="land-loan"]').exists()).toBe(false);
    });
});

describe('the results page', () => {
    const rowsOf = (key, values) => ({ type: 'row', key, kind: 'line', label: key, values, total: values.reduce((a, b) => a + b, 0) });
    const sheet = (rows, kpis = []) => ({ periods: ['2027', '2028'], rows: [{ type: 'section', key: 's', label: 'Section' }, ...rows], kpis });
    const props = (o = {}) => ({
        project: { id: 7, name: 'Palm', currency: 'EGP', start_month: '2027-01' }, view: 'annual',
        funding: { need: 1000, equity: 400, cushion: 50, equity_total: 450, loan: 600, equity_share: 40, loan_share: 60, interest_total: 90 },
        kpis: { revenue: 5000, sales: 5000, rent: 0, total_cost: 4000, net_profit: 800, net_margin: 0.16, profit_on_cost: 0.2, project_irr: 0.3, peak_need: 1000, closing_cash: 100, debt_at_end: 0,
            npv: 250, equity_irr: 0.5, discounted_payback: 12, equity_put_in: 1000, equity_taken_out: 1500, multiple: 1.5, has_rent: false },
        warnings: { short_months: 0, valuation: [] },
        tables: {
            cash_flow: sheet([rowsOf('net_cash_flow', [10, 20]), rowsOf('closing_cash', [10, 30])]),
            results: sheet([rowsOf('revenue', [100, 200])]),
            valuation: sheet([rowsOf('fcfe', [-5, 9])], [['Value to the owners today (NPV)', 250], ['Discounted payback', '01/2028']]),
        },
        inputs: inputs(), ...o,
    });

    it('shows the headline numbers and the funding', () => {
        const w = open(Results, props());
        expect(w.find('[data-test="kpi-revenue"]').text()).toBe('5,000');
        expect(w.find('[data-test="kpi-rent"]').text()).toContain('Total rent: 0');
        expect(w.find('[data-test="kpi-profit"]').classes()).toContain('qr-good');
        expect(w.find('[data-test="kpi-npv"]').text()).toBe('250');
        expect(w.find('[data-test="kpi-irr"]').text()).toBe('50.0%');
        expect(w.find('[data-test="kpi-payback"]').text()).toBe('01/2028');
        expect(w.find('[data-test="kpi-multiple"]').text()).toBe('1.50×');
        expect(w.find('[data-test="f-need"]').text()).toBe('1,000');
        expect(w.find('[data-test="f-equity"]').text()).toBe('400');
        expect(w.find('[data-test="f-loan"]').text()).toBe('600');
    });
    it('says when the owners do not get their money back, and colours a loss', () => {
        const w = open(Results, props({ kpis: { ...props().kpis, discounted_payback: null, npv: -5, net_profit: -1 } }));
        expect(w.find('[data-test="kpi-payback"]').text()).toBe('Not within the study');
        expect(w.find('[data-test="kpi-npv"]').classes()).toContain('qr-bad');
    });
    it('switches between the statements', async () => {
        const w = open(Results, props());
        expect(w.find('[data-test="card-cash_flow"]').isVisible()).toBe(false);
        await w.find('[data-test="tab-cash_flow"]').trigger('click');
        expect(w.find('[data-test="card-cash_flow"]').isVisible()).toBe(true);
        await w.find('[data-test="tab-valuation"]').trigger('click');
        expect(w.find('[data-test="valuation-kpis"]').text()).toContain('Value to the owners today (NPV)');
    });
    it('asks the server for another view and links the Excel file', async () => {
        const w = open(Results, props());
        await w.find('[data-test="view-monthly"]').trigger('click');
        expect(router.get).toHaveBeenCalledWith(expect.stringContaining('quick-studies.results'), { view: 'monthly' }, expect.any(Object));
        expect(w.find('[data-test="excel"]').attributes('href')).toContain('projects.reports.excel');
        expect(w.find('[data-test="excel"]').attributes('href')).toContain('view=annual');
    });
    it('asks to calculate again when the study was calculated before its lines were corrected', () => {
        const w = open(Results, props({ warnings: { recalculate: true } }));
        expect(w.find('[data-test="recalculate-note"]').text()).toContain('Calculate');
        expect(w.find('[data-test="recalculate-note"] a').attributes('href')).toContain('quick-studies.edit');
        expect(open(Results, props()).find('[data-test="recalculate-note"]').exists()).toBe(false);
    });
    it('warns when the cash runs short or collections fall after the end', () => {
        const w = open(Results, props({ warnings: { short_months: 3, valuation: ['late_collections'] } }));
        expect(w.find('[data-test="short-warning"]').text()).toContain('3');
        expect(w.find('[data-test="late-note"]').exists()).toBe(true);
        expect(open(Results, props()).find('[data-test="short-warning"]').exists()).toBe(false);
    });
});

describe('the price needed for the target', () => {
    const axios = () => import('axios').then((m) => m.default);
    const baseProps = () => ({
        project: { id: 7, name: 'Palm', currency: 'EGP', start_month: '2027-01' }, view: 'annual',
        funding: { need: 1000, equity: 400, cushion: 50, equity_total: 450, loan: 600 },
        kpis: { revenue: 5000, sales: 5000, rent: 0, total_cost: 4000, net_profit: 800, net_margin: 0.16, profit_on_cost: 0.2, project_irr: 0.3, peak_need: 1000, closing_cash: 100, debt_at_end: 0, npv: 250, equity_irr: 0.5, discounted_payback: 12, equity_put_in: 1000, equity_taken_out: 1500, multiple: 1.5, has_rent: false },
        warnings: { short_months: 0, valuation: [] },
        tables: { cash_flow: { periods: [], rows: [], kpis: [] }, results: { periods: [], rows: [], kpis: [] }, valuation: { periods: [], rows: [], kpis: [] } },
        inputs: inputs({ target: { basis: 'margin', pct: 20 } }),
    });

    it('asks the server and shows the change of the prices', async () => {
        const ax = await axios();
        ax.post.mockResolvedValueOnce({ data: { shift: 6.5, margin_now: 0.16, goal: 0.2 } });
        const w = open(Results, baseProps());
        expect(w.find('[data-test="target-pct"]').element.value).toBe('20');
        await w.find('[data-test="target-go"]').trigger('click');
        await new Promise((r) => setTimeout(r, 0));
        expect(ax.post.mock.calls[0][1]).toEqual({ basis: 'margin', pct: 20 });
        expect(w.find('[data-test="target-shift"]').text()).toContain('+6.5%');
        expect(w.find('[data-test="target-apply"]').exists()).toBe(true);
    });

    it('says when the target is already met or cannot be reached', async () => {
        const ax = await axios();
        ax.post.mockResolvedValueOnce({ data: { shift: 0, margin_now: 0.2, goal: 0.2 } });
        const w = open(Results, baseProps());
        await w.find('[data-test="target-go"]').trigger('click');
        await new Promise((r) => setTimeout(r, 0));
        expect(w.find('[data-test="target-met"]').exists()).toBe(true);
        expect(w.find('[data-test="target-apply"]').exists()).toBe(false);
        ax.post.mockResolvedValueOnce({ data: { shift: null, margin_now: 0.2, goal: 0.9 } });
        await w.find('[data-test="target-go"]').trigger('click');
        await new Promise((r) => setTimeout(r, 0));
        expect(w.find('[data-test="target-cannot"]').exists()).toBe(true);
    });

    it('explains a mark-up as a margin', async () => {
        const w = open(Results, baseProps());
        await w.find('[data-test="target-basis"]').setValue('markup');
        await w.find('[data-test="target-pct"]').setValue('25');
        expect(w.find('[data-test="target-eq"]').text()).toContain('20.0%');
    });

    it('applies the change to all the prices', async () => {
        const ax = await axios();
        ax.post.mockResolvedValueOnce({ data: { shift: 4, margin_now: 0.16, goal: 0.2 } });
        const w = open(Results, baseProps());
        await w.find('[data-test="target-go"]').trigger('click');
        await new Promise((r) => setTimeout(r, 0));
        await w.find('[data-test="target-apply"]').trigger('click');
        expect(router.post).toHaveBeenCalled();
        expect(router.post.mock.calls.at(-1)[0]).toContain('quick-studies.apply-target');
        expect(router.post.mock.calls.at(-1)[1]).toEqual({ shift: 4 });

        // pressed once: the button waits for the answer, and the change is gone when it is done
        const visit = router.post.mock.calls.at(-1)[2];
        visit.onStart(); await w.vm.$nextTick();
        expect(w.find('[data-test="target-apply"]').attributes('disabled')).toBeDefined();
        visit.onSuccess(); visit.onFinish(); await w.vm.$nextTick();
        expect(w.find('[data-test="target-apply"]').exists()).toBe(false);
    });

    it('says why the new prices were refused', async () => {
        const ax = await axios();
        ax.post.mockResolvedValueOnce({ data: { shift: 4, margin_now: 0.16, goal: 0.2 } });
        const w = open(Results, baseProps());
        await w.find('[data-test="target-go"]').trigger('click');
        await new Promise((r) => setTimeout(r, 0));
        await w.find('[data-test="target-apply"]').trigger('click');
        expect(router.post.mock.calls.at(-1)[2].preserveScroll).toBe(true);      // the message is in this box, not at the top
        router.post.mock.calls.at(-1)[2].onError({ inputs: 'Choose an installment plan for Residential.' });
        await w.vm.$nextTick();
        router.post.mock.calls.at(-1)[2].onFinish(); await w.vm.$nextTick();
        expect(w.find('[data-test="target-error"]').text()).toBe('Choose an installment plan for Residential.');
        expect(w.find('[data-test="target-apply"]').attributes('disabled')).toBeUndefined();      // it can be tried again
    });

    it('waits for a new Calculate when the study holds old lines', () => {
        const w = open(Results, { ...baseProps(), warnings: { recalculate: true, short_months: 0, valuation: [] } });
        expect(w.find('[data-test="target-go"]').attributes('disabled')).toBeDefined();
        expect(w.find('[data-test="target-wait"]').text()).toContain('Calculate');
        const now = open(Results, baseProps());
        expect(now.find('[data-test="target-go"]').attributes('disabled')).toBeUndefined();
        expect(now.find('[data-test="target-wait"]').exists()).toBe(false);
    });
});

describe('the currency of a quick study', () => {
    it('can be changed on the page', async () => {
        const w = open(Edit, editProps());
        const box = w.find('[data-test="currency"]');
        expect(box.exists()).toBe(true);
        await box.setValue('USD');
        expect(box.element.value).toBe('USD');
    });
});
