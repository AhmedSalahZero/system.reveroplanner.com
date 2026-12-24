// ══════════════════════════════════════════════════════════════════
//  otherCalculatorPages.test.js
//
//  Installment Calculator, Price Test (recommended price) and Expense
//  Planner, plus the Dashboard welcome page. For each page we fill the
//  boxes, click Calculate and check what is sent and how the result,
//  totals and errors are shown.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);
vi.mock('axios', () => ({ default: { post: vi.fn(), get: vi.fn() } }));

import axios from 'axios';
import { openPage, findButton, flushPromises } from './_pageHelpers.js';
import InstallmentCalculator from '@/Pages/InstallmentCalculator/Index.vue';
import PriceTest from '@/Pages/Tools/PriceTest/Index.vue';
import ExpensePlanner from '@/Pages/ExpensePlanner/Index.vue';
import Dashboard from '@/Pages/Dashboard.vue';

beforeEach(() => { axios.post.mockReset(); });
const sent = () => axios.post.mock.calls.at(-1);

// ───────────────────────── Installment Calculator ─────────────────────
describe('Installment Calculator', () => {
    const rows = [
        { due_type: 'installment', due_date: '2026-03-01', amount: 100 },
        { due_type: 'signing', due_date: '2026-01-01', amount: 500 },
        { due_type: 'delivery', due_date: '2027-01-01', amount: 250 },
        { due_type: 'reservation', due_date: '2026-02-01', amount: 50 },
        { due_type: 'maintenance', due_date: '2027-02-01', amount: 25 },
    ];
    const open = () => openPage(InstallmentCalculator);

    it('starts with one installment row and "No schedule yet"', () => {
        const w = open();
        expect(w.text()).toContain('No schedule yet');
        expect(w.findAll('button.mrp-btn--ghost')).toHaveLength(1);   // only "Add" — no remove for a single row
    });

    it('Calculate Schedule posts the typed plan', async () => {
        axios.post.mockResolvedValue({ data: { success: true, rows } });
        const w = open();
        const nums = w.findAll('input[type="number"]');
        await nums[0].setValue('50000');                  // signing amount
        await w.findAll('input[type="month"]')[0].setValue('2026-01');
        await findButton(w, 'Calculate Schedule').trigger('click');
        await flushPromises();
        expect(sent()[0]).toBe('/installment-calculator.calculate');
        expect(sent()[1]).toMatchObject({ signing_amount: 50000, signing_date: '2026-01', has_annual: false });
    });

    it('sorts rows by date and totals them: 925 grand total', async () => {
        axios.post.mockResolvedValue({ data: { success: true, rows } });
        const w = open();
        await findButton(w, 'Calculate Schedule').trigger('click');
        await flushPromises();
        const types = w.findAll('tbody tr').map((r) => r.findAll('td')[1].text());
        expect(types).toEqual(['Signing', 'Reservation', 'Installment', 'Delivery', 'Maintenance']);
        const kpis = w.findAll('.mrp-kpi-row-4 .mrp-card p:nth-child(2)').map((p) => p.text());
        expect(kpis).toEqual(['550.00', '100.00', '275.00', '925.00']);     // signing+reservation, installments, delivery+maintenance, grand
        expect(w.find('tfoot').text()).toContain('925.00');
    });

    it('shows a message when the server returns no rows', async () => {
        axios.post.mockResolvedValue({ data: { success: true, rows: [] } });
        const w = open();
        await findButton(w, 'Calculate Schedule').trigger('click');
        await flushPromises();
        expect(w.text()).toContain('No payment rows');
    });

    it('Add / Remove installment rows (a Remove button appears once there are two)', async () => {
        const w = open();
        const ghost = () => w.findAll('button.mrp-btn--ghost');
        expect(ghost()).toHaveLength(1);                       // just "Add"
        await ghost()[0].trigger('click');
        expect(ghost()).toHaveLength(3);                       // Add + two Remove
        await ghost()[1].trigger('click');
        expect(ghost()).toHaveLength(1);
    });

    it('Annual / Delivery / Maintenance sections open with their ticks and are sent', async () => {
        axios.post.mockResolvedValue({ data: { success: true, rows: [] } });
        const w = open();
        for (const box of w.findAll('input[type="checkbox"]')) await box.setValue(true);
        await findButton(w, 'Calculate Schedule').trigger('click');
        expect(sent()[1]).toMatchObject({ has_annual: true, has_delivery: true, has_maintenance: true, delivery_interval: 'monthly' });
    });

    it('server validation errors are joined with " | "', async () => {
        axios.post.mockRejectedValue({ response: { data: { errors: { signing_date: ['Pick a date.'], installment_rows: ['Add a row.'] } } } });
        const w = open();
        await findButton(w, 'Calculate Schedule').trigger('click');
        await flushPromises();
        expect(w.find('.mrp-alert--danger').text()).toContain('Pick a date. | Add a row.');
    });

    it('success:false shows the server message; a network failure is said in plain words', async () => {
        axios.post.mockResolvedValueOnce({ data: { success: false, error: 'Bad plan' } });
        const w = open();
        await findButton(w, 'Calculate Schedule').trigger('click');
        await flushPromises();
        expect(w.text()).toContain('Bad plan');
        axios.post.mockRejectedValueOnce(new Error('Network Error'));
        await findButton(w, 'Calculate Schedule').trigger('click');
        await flushPromises();
        expect(w.text()).toContain('No connection to the server.');
    });
});

// ───────────────────────── Price Test ─────────────────────────────────
describe('Price Test (recommended price)', () => {
    const plans = [{ id: 3, name: '5-Year Plan' }, { id: 4, name: '7-Year Plan' }];
    const result = { success: true, cash_price: 1000000, pricing: { recommended_price: 1250000, uplift_pct: 25, pv_factor: 0.8 }, rows: [{ due_type: 'signing', month: 0, amount: 10 }, { due_type: 'installment', month: 6, amount: 5 }] };

    it('with no plans it tells the user to create one first', () => {
        const w = openPage(PriceTest, { plans: [] });
        expect(w.text()).toContain('No installment plans yet');
        expect(findButton(w, 'Calculate Recommended Price')).toBeFalsy();
    });

    it('starts on the first plan with a 12% rate', () => {
        const w = openPage(PriceTest, { plans });
        expect(w.find('select').element.value).toBe('3');
        expect(w.findAll('input[type="number"]')[1].element.value).toBe('12');
        expect(w.text()).toContain('No result yet');
    });

    it('Calculate sends plan, cash price and rate; shows recommended price, uplift and schedule', async () => {
        axios.post.mockResolvedValue({ data: result });
        const w = openPage(PriceTest, { plans });
        await w.findAll('input[type="number"]')[0].setValue('1000000');
        await w.find('select').setValue(4);
        await findButton(w, 'Calculate Recommended Price').trigger('click');
        await flushPromises();
        expect(sent()[0]).toBe('/price-test.calculate');
        expect(sent()[1]).toEqual({ plan_id: 4, cash_price: 1000000, annual_rate: 12 });
        const t = w.text();
        expect(t).toContain('1,250,000.00');
        expect(t).toContain('+25.00%');
        expect(t).toContain('Month 6');
        expect(w.findAll('tbody tr')).toHaveLength(2);
    });

    it('shows validation and server errors', async () => {
        axios.post.mockRejectedValue({ response: { data: { errors: { cash_price: ['Cash price is required.'] } } } });
        const w = openPage(PriceTest, { plans });
        await findButton(w, 'Calculate Recommended Price').trigger('click');
        await flushPromises();
        expect(w.text()).toContain('Cash price is required.');
        axios.post.mockResolvedValue({ data: { success: false, error: 'Plan is not 100%.' } });
        await findButton(w, 'Calculate Recommended Price').trigger('click');
        await flushPromises();
        expect(w.text()).toContain('Plan is not 100%.');
    });
});

// ───────────────────────── Expense Planner ────────────────────────────
describe('Expense Planner', () => {
    const planned = {
        success: true,
        data: {
            month_labels: ['Jan 2026', 'Feb 2026'], monthly_revenue: [1000, 1000], monthly_collection: [900, 1000],
            lines: [{ label: 'Rent', monthly: [100, 100], annual: 200 }, { label: 'Ads', monthly: [50, 60], annual: 110 }],
            grand_total: [150, 160], annual_total: 310,
        },
    };
    const open = () => openPage(ExpensePlanner);

    it('starts with one fixed-recurring row and "No schedule yet"', () => {
        const w = open();
        expect(w.text()).toContain('No schedule yet');
        expect(w.findAll('button').filter((b) => b.text().includes('Remove Row'))).toHaveLength(1);
    });

    it('the boxes change with the expense type', async () => {
        const w = open();
        const typeSelect = () => w.findAll('select').find((s) => s.html().includes('percentage_revenue'));
        expect(w.find('input[placeholder="e.g. Marketing, Office Rent"]').exists()).toBe(true);
        await typeSelect().setValue('percentage_revenue');
        expect(w.text()).toContain('Rate');
        expect(w.findAll('input[type="month"]').length).toBe(1);        // only the plan start month, no row start
        await typeSelect().setValue('per_employee');
        expect(w.text()).toContain('Headcount');
        await typeSelect().setValue('cost_per_unit');
        expect(w.find('input[placeholder*="Square Meter"]').exists()).toBe(true);
        await typeSelect().setValue('one_time');
        expect(w.text()).toContain('Amortiz');
    });

    it('the money collected after the plan is on its own line', async () => {
        axios.post.mockResolvedValue({ data: { ...planned, data: { ...planned.data, collected_after: 100 } } });
        const w = open();
        await findButton(w, 'Calculate Schedule').trigger('click');
        await flushPromises();
        expect(w.find('[data-test="collected-after"]').text()).toMatch(/100(\.00)?/);
        axios.post.mockResolvedValue({ data: planned });
        await findButton(w, 'Calculate Schedule').trigger('click');
        await flushPromises();
        expect(w.find('[data-test="collected-after"]').exists()).toBe(false);
    });

    it('Add Expense Row / Remove Row', async () => {
        const w = open();
        await findButton(w, 'Add Expense Row').trigger('click');
        expect(w.findAll('button').filter((b) => b.text().includes('Remove Row'))).toHaveLength(2);
        await findButton(w, 'Remove Row').trigger('click');
        expect(w.findAll('button').filter((b) => b.text().includes('Remove Row'))).toHaveLength(1);
    });

    it('custom collection shows tranches; Add Tranche / remove', async () => {
        const w = open();
        const preset = w.findAll('select').find((s) => s.html().includes('value="custom"'));
        expect(w.text()).not.toContain('Add Tranche');
        await preset.setValue('custom');
        expect(w.text()).toContain('Add Tranche');
        await findButton(w, 'Add Tranche').trigger('click');
        expect(w.findAll('button.mrp-btn--ghost').length).toBeGreaterThanOrEqual(3);
    });

    it('advance collection shows the advance % box', async () => {
        const w = open();
        const preset = w.findAll('select').find((s) => s.html().includes('value="advance"'));
        await preset.setValue('advance');
        expect(w.findAll('input[type="number"][max="100"]').length).toBeGreaterThan(0);
    });

    it('Calculate builds the revenue list (12 months, growth applied each 12 months) and sends everything', async () => {
        axios.post.mockResolvedValue({ data: planned });
        const w = open();
        await w.find('input[type="month"]').setValue('2026-01');
        await w.find('input[type="number"][max="120"]').setValue('24');
        await w.find('input[type="number"][min="0"][placeholder="0.00"]').setValue('1000');
        const growth = w.findAll('input[type="number"]').find((i) => i.attributes('placeholder') === '0' && !i.attributes('min') && !i.attributes('max') && !i.attributes('step'));
        await growth.setValue('10');
        await w.find('input[placeholder="e.g. Marketing, Office Rent"]').setValue('Rent');
        await findButton(w, 'Calculate Schedule').trigger('click');
        await flushPromises();
        expect(sent()[0]).toBe('/expense-planner.calculate');
        const p = sent()[1];
        expect(p.months).toBe(24);
        expect(p.start_month).toBe('2026-01');
        expect(p.monthly_revenue).toHaveLength(24);
        expect(p.monthly_revenue[0]).toBe(1000);
        expect(p.monthly_revenue[11]).toBe(1000);
        expect(p.monthly_revenue[12]).toBeCloseTo(1100, 6);
        expect(p.monthly_revenue[23]).toBeCloseTo(1100, 6);
        expect(p.collection_terms.preset).toBe('cash');
        expect(p.rows[0]).toMatchObject({ label: 'Rent', type: 'fixed_recurring' });
    });

    it('shows totals and one column per expense line', async () => {
        axios.post.mockResolvedValue({ data: planned });
        const w = open();
        await findButton(w, 'Calculate Schedule').trigger('click');
        await flushPromises();
        const t = w.text();
        ['Rent', 'Ads', 'Jan 2026', 'Feb 2026', '2,000.00', '1,900.00', '310.00'].forEach((x) => expect(t).toContain(x));
        expect(w.findAll('tbody tr')).toHaveLength(2);
    });

    it('shows errors from the server', async () => {
        axios.post.mockRejectedValue({ response: { data: { errors: { start_month: ['Start month required.'] } } } });
        const w = open();
        await findButton(w, 'Calculate Schedule').trigger('click');
        await flushPromises();
        expect(w.text()).toContain('Start month required.');
    });
});

// ───────────────────────── Dashboard ─────────────────────────────────
describe('Dashboard', () => {
    it('welcomes the company and links to its users', () => {
        const w = openPage(Dashboard, { company: { name: 'Delta Real Estate' } });
        expect(w.text()).toContain('Delta Real Estate');
        expect(w.findAll('a').some((a) => a.attributes('href') === '/company-users.index')).toBe(true);
    });
});
