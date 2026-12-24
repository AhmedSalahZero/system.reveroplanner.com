// ══════════════════════════════════════════════════════════════════
//  loanCalculatorPage.test.js
//
//  Tools → Loan Calculator (LoanEngine/Index.vue).
//   - the five mode tabs and the type list for the other types
//   - which boxes appear for which loan type (grace, steps, timing)
//   - the step-group preview (Step-Up 5% yearly = 1.00 / 1.05 / 1.1025)
//   - Calculate sends exactly the right values (grace and steps are zeroed
//     for types that do not use them; Variable always pays at the end)
//   - results: summary cards, meta strip, schedule table, totals
//   - errors from the server; Export to Excel downloads the file
//   - Add / remove CBE corridor changes
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach } from 'vitest';
import fs from 'node:fs';
import path from 'node:path';
import { ROOT } from './_helpers.js';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);
vi.mock('axios', () => ({ default: { post: vi.fn(), get: vi.fn() } }));

import axios from 'axios';
import { openPage, findButton, findExact, flushPromises } from './_pageHelpers.js';
import LoanPage from '@/Pages/LoanEngine/Index.vue';

const sample = JSON.parse(fs.readFileSync(path.join(ROOT, 'tests/Fixtures/loan_result_sample.json'), 'utf8'));
const open = () => openPage(LoanPage);
const tab = (w, label) => w.findAll('button').find((b) => b.text().trim() === label);
const sentPayload = () => axios.post.mock.calls.at(-1)[1];

beforeEach(() => {
    axios.post.mockReset();
    axios.post.mockResolvedValue({ data: { success: true, data: sample } });
});

describe('Loan Calculator — choosing the loan type', () => {
    it('starts as an Annuity with the default loan', () => {
        const w = open();
        expect(w.find('input[type="number"]').element.value).toBe('1000000');
        expect(w.find('input[type="date"]').element.value).toBe('2026-01-01');
        expect(w.text()).toContain('Calculate Schedule');
        expect(w.text()).not.toContain('TOTALS');
    });

    it('has tabs for the five main types', () => {
        const w = open();
        ['Annuity', 'Variable', 'Step-Up', 'Step-Down', 'Grace'].forEach((l) => expect(tab(w, l)).toBeTruthy());
    });

    it('the type reference lists all ten types including the two new "Interest Paid" step types', () => {
        const w = open();
        ['Grace (No Cap)', 'Grace (Capitalised)', 'Step-Up + Grace', 'Step-Down + Grace', 'Step-Up + Grace (Paid)', 'Step-Down + Grace (Paid)'].forEach((l) => expect(w.text()).toContain(l));
    });

    it('grace and step boxes are hidden for a plain Annuity', () => {
        const w = open();
        expect(w.text()).not.toContain('Grace Period');
        expect(w.text()).not.toContain('Step Interval');
    });

    it('the Step-Up tab shows the step boxes but no grace box', async () => {
        const w = open();
        await tab(w, 'Step-Up').trigger('click');
        expect(w.html()).toContain('value="quarterly"');
        expect(w.findAll('select').some((s) => s.html().includes('Every 12 months'))).toBe(true);
        expect(w.text()).not.toContain('Grace Period');
    });

    it('step interval offers every 3, 6 and 12 months', async () => {
        const w = open();
        await tab(w, 'Step-Up').trigger('click');
        const sel = w.findAll('select').find((s) => s.html().includes('Every 12 months'));
        expect(sel.findAll('option').map((o) => o.attributes('value'))).toEqual(['quarterly', 'semi_annual', 'annual']);
    });

    it('the Grace tab shows the grace-period box', async () => {
        const w = open();
        await tab(w, 'Grace').trigger('click');
        expect(w.text()).toContain('Grace');
        expect(w.findAll('input[type="number"][min="0"]').length).toBeGreaterThan(0);
    });

    it('clicking a reference card for a type that has no tab (e.g. Step-Up + Grace Paid) shows the type dropdown with it selected', async () => {
        const w = open();
        const card = w.findAll('button').filter((d) => d.text().startsWith('Step-Up + Grace (Paid)')).at(-1);
        await card.trigger('click');
        const dropdown = w.findAll('select').find((s) => s.html().includes('step_up_grace_no_cap'));
        expect(dropdown.element.value).toBe('step_up_grace_no_cap');
        expect(dropdown.findAll('option').map((o) => o.attributes('value'))).toEqual(
            ['normal', 'variable', 'step_up', 'step_down', 'grace_no_cap', 'grace_cap', 'step_up_grace', 'step_down_grace', 'step_up_grace_no_cap', 'step_down_grace_no_cap']);
    });

    it('Variable hides the payment-timing choice', async () => {
        const w = open();
        expect(w.html()).toContain('Beginning of Period');
        await tab(w, 'Variable').trigger('click');
        expect(w.html()).not.toContain('Beginning of Period');
    });

    it('the step preview groups periods: Step-Up 5% yearly on 36 months = ×1.00, ×1.05, ×1.1025', async () => {
        const w = open();
        await tab(w, 'Step-Up').trigger('click');
        const stepBox = w.findAll('input[type="number"]').find((i) => i.element.value === '5');
        expect(stepBox).toBeTruthy();
        const t = w.text();
        expect(t).toContain('1.0000');
        expect(t).toContain('1.0500');
        expect(t).toContain('1.1025');
    });

    it('Step-Down shrinks (×0.95, ×0.9025) and a quarterly step makes 12 groups (last = ×0.5688)', async () => {
        const w = open();
        await tab(w, 'Step-Down').trigger('click');
        expect(w.text()).toContain('0.9500');
        expect(w.text()).toContain('0.9025');
        const sel = w.findAll('select').find((s) => s.html().includes('Every 12 months'));
        await sel.setValue('quarterly');
        expect(w.text()).toContain('0.5688');                  // 0.95 ^ 11
    });
});

describe('Loan Calculator — Calculate button', () => {
    it('sends the default annuity loan to the server', async () => {
        const w = open();
        await findButton(w, 'Calculate Schedule').trigger('click');
        await flushPromises();
        expect(axios.post).toHaveBeenCalledTimes(1);
        expect(axios.post.mock.calls[0][0]).toBe('/loan-engine/calculate');
        expect(sentPayload()).toMatchObject({
            principal: 1000000, annual_rate: 20, term_months: 36, disbursement_date: '2026-01-01', payment_timing: 'end',
            installment_interval: 'monthly', schedule_type: 'normal', grace_months: 0, step_pct: 0, step_interval: 'annual',
        });
    });

    it('typed values are what is sent', async () => {
        const w = open();
        const [principal, rate, term] = w.findAll('input[type="number"]');
        await principal.setValue('2500000');
        await rate.setValue('18.5');
        await term.setValue('48');
        await w.find('input[type="date"]').setValue('2026-03-15');
        await w.findAll('select')[0].setValue('quarterly');
        await findButton(w, 'Calculate Schedule').trigger('click');
        expect(sentPayload()).toMatchObject({ principal: 2500000, annual_rate: 18.5, term_months: 48, disbursement_date: '2026-03-15', installment_interval: 'quarterly' });
    });

    it('an Annuity never sends grace or steps even if they were typed on another type before', async () => {
        const w = open();
        await tab(w, 'Grace').trigger('click');
        const grace = w.findAll('input[type="number"][min="0"]').at(-1);
        await grace.setValue('6');
        await tab(w, 'Annuity').trigger('click');
        await findButton(w, 'Calculate Schedule').trigger('click');
        expect(sentPayload()).toMatchObject({ schedule_type: 'normal', grace_months: 0, step_pct: 0, step_interval: 'annual' });
    });

    it('a Grace loan sends the grace months', async () => {
        const w = open();
        await tab(w, 'Grace').trigger('click');
        await w.findAll('input[type="number"][min="0"]').at(-1).setValue('6');
        await findButton(w, 'Calculate Schedule').trigger('click');
        expect(sentPayload()).toMatchObject({ schedule_type: 'grace_cap', grace_months: 6 });
    });

    it('a Step-Up loan sends its step % and interval, and no grace', async () => {
        const w = open();
        await tab(w, 'Step-Up').trigger('click');
        await w.findAll('select').find((s) => s.html().includes('Every 12 months')).setValue('semi_annual');
        await findButton(w, 'Calculate Schedule').trigger('click');
        expect(sentPayload()).toMatchObject({ schedule_type: 'step_up', step_pct: 5, step_interval: 'semi_annual', grace_months: 0 });
    });

    it('Variable always pays at the end of the period even if Beginning was chosen first', async () => {
        const w = open();
        await w.findAll('select').find((s) => s.html().includes('Beginning of Period')).setValue('begin');
        await tab(w, 'Variable').trigger('click');
        await findButton(w, 'Calculate Schedule').trigger('click');
        expect(sentPayload()).toMatchObject({ schedule_type: 'variable', payment_timing: 'end' });
    });

    it('switching tabs clears an old result', async () => {
        const w = open();
        await findButton(w, 'Calculate Schedule').trigger('click');
        await flushPromises();
        expect(w.text()).toContain('TOTALS');
        await tab(w, 'Step-Up').trigger('click');
        expect(w.text()).not.toContain('TOTALS');
    });

    it('while waiting the button says Calculating… and is disabled', async () => {
        let release;
        axios.post.mockReturnValue(new Promise((r) => { release = r; }));
        const w = open();
        await findButton(w, 'Calculate Schedule').trigger('click');
        expect(findButton(w, 'Calculating').attributes('disabled')).toBeDefined();
        release({ data: { success: true, data: sample } });
        await flushPromises();
        expect(findButton(w, 'Calculate Schedule')).toBeTruthy();
    });
});

describe('Loan Calculator — result', () => {
    async function calculated() {
        const w = open();
        await findButton(w, 'Calculate Schedule').trigger('click');
        await flushPromises();
        return w;
    }

    it('shows the four summary cards from the server', async () => {
        const w = await calculated();
        const fmt = (n) => Number(n).toLocaleString('en-EG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const t = w.text();
        expect(t).toContain(fmt(sample.summary.original_principal));
        expect(t).toContain(fmt(sample.params.pmt_base));
        expect(t).toContain(fmt(sample.summary.total_interest));
        expect(t).toContain(fmt(sample.summary.total_installments));
    });

    it('shows one table row per schedule row plus the totals row', async () => {
        const w = await calculated();
        expect(w.findAll('tbody tr')).toHaveLength(sample.schedule.length);
        expect(w.text()).toContain('TOTALS');
    });

    it('marks the disbursement row with "D" and the last payment row', async () => {
        const w = await calculated();
        expect(w.findAll('tbody tr')[0].classes()).toContain('disbursement-row');
        expect(w.findAll('tbody tr').at(-1).classes()).toContain('last-row');
        expect(w.findAll('tbody tr')[0].text()).toContain('D');
    });

    it('shows the meta strip (basis, interval, periods, type)', async () => {
        const w = await calculated();
        expect(w.text()).toContain('Basis:');
        expect(w.text()).toContain('Periods:');
        expect(w.text()).toContain('Annuity'); // 'normal' is shown by its friendly name
    });

    it('shows two interest columns for an expanded (quarterly/semi-annual) schedule', async () => {
        const expanded = JSON.parse(JSON.stringify(sample));
        expanded.params.is_expanded = true;
        expanded.schedule = expanded.schedule.map((r) => ({ ...r, monthly_interest: r.interest, interest_payment: r.interest }));
        axios.post.mockResolvedValue({ data: { success: true, data: expanded } });
        const w = await calculated();
        expect(w.text()).toContain('Monthly Interest');
        expect(w.text()).toContain('Interest Payment');
        expect(w.text()).toContain('accrual rows shown');
        // the total is the sum of the Monthly Interest column, so it is under it
        const foot = w.findAll('tfoot td').map((c) => c.text().trim());
        expect(foot[2]).not.toBe('');
        expect(foot[3]).toBe('');
    });

    it('shows the Variable explanation line for a variable loan', async () => {
        const v = JSON.parse(JSON.stringify(sample));
        v.params.is_variable = true; v.params.principal_per_period = 27777.78;
        axios.post.mockResolvedValue({ data: { success: true, data: v } });
        const w = await calculated();
        expect(w.text()).toContain('Principal / Period');
        expect(w.text()).toContain('27,777.78');
    });

    it('shows an error from the server', async () => {
        axios.post.mockResolvedValue({ data: { success: false, error: 'Term too short.' } });
        const w = await calculated();
        expect(w.text()).toContain('Term too short.');
        expect(w.text()).not.toContain('TOTALS');
    });

    it('joins validation errors with " | "', async () => {
        axios.post.mockRejectedValue({ response: { data: { errors: { principal: ['Principal must be positive.'], annual_rate: ['Rate is required.'] } } } });
        const w = await calculated();
        expect(w.text()).toContain('Principal must be positive. | Rate is required.');
    });

    it('says so when there is no connection', async () => {
        axios.post.mockRejectedValue(new Error('Network Error'));
        const w = await calculated();
        expect(w.text()).toContain('No connection to the server.');
    });
});

describe('Loan Calculator — Export to Excel', () => {
    beforeEach(() => {
        globalThis.URL.createObjectURL = vi.fn(() => 'blob:x');
        globalThis.URL.revokeObjectURL = vi.fn();
    });

    it('is only offered after a result exists, posts to /loan-engine/export and downloads the file', async () => {
        const w = open();
        expect(w.text()).not.toContain('Export to Excel');
        await findButton(w, 'Calculate Schedule').trigger('click');
        await flushPromises();
        axios.post.mockResolvedValueOnce({ data: new Blob(['x']), headers: { 'content-disposition': 'attachment; filename="Loan_2026.xlsx"' } });
        const clicked = [];
        const realCreate = document.createElement.bind(document);
        vi.spyOn(document, 'createElement').mockImplementation((tag) => {
            const el = realCreate(tag);
            if (tag === 'a') el.click = () => clicked.push({ href: el.href, download: el.download });
            return el;
        });
        await findButton(w, 'Export to Excel').trigger('click');
        await flushPromises();
        expect(axios.post.mock.calls.at(-1)[0]).toBe('/loan-engine/export');
        expect(axios.post.mock.calls.at(-1)[2]).toMatchObject({ responseType: 'blob' });
        expect(clicked).toHaveLength(1);
        expect(clicked[0].download).toBe('Loan_2026.xlsx');
        expect(URL.revokeObjectURL).toHaveBeenCalled();
        document.createElement.mockRestore();
    });

    it('shows "Export failed" when the download fails', async () => {
        const w = open();
        await findButton(w, 'Calculate Schedule').trigger('click');
        await flushPromises();
        axios.post.mockRejectedValueOnce(new Error('boom'));
        await findButton(w, 'Export to Excel').trigger('click');
        await flushPromises();
        expect(w.text()).toContain('Export failed: No connection to the server.');
    });
});

describe('Loan Calculator — CBE corridor changes', () => {
    it('+ Add adds a row, ✕ removes it, and the rows are sent with Calculate', async () => {
        const w = open();
        expect(w.text()).toContain('CBE Corridor Changes');
        await findExact(w, '+ Add').trigger('click');
        await findExact(w, '+ Add').trigger('click');
        expect(w.findAll('button').filter((b) => b.text() === '✕')).toHaveLength(2);
        const dates = w.findAll('input[type="date"]');
        await dates.at(-2).setValue('2026-07-01');
        await dates.at(-1).setValue('2027-01-01');
        await w.findAll('button').find((b) => b.text() === '✕').trigger('click');
        expect(w.findAll('button').filter((b) => b.text() === '✕')).toHaveLength(1);
        await findButton(w, 'Calculate Schedule').trigger('click');
        expect(sentPayload().corridor_changes).toEqual([{ date: '2027-01-01', corridor_rate: 0, margin: 0 }]);
    });
});
