// ══════════════════════════════════════════════════════════════════
//  landLoanType.test.js
//  A land bought by loan: the loan type (same ones as the Loan Calculator), the boxes each type
//  needs, and the card where the user records the bank's rate changes.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { reactive } from 'vue';
import { mount, flushPromises, config } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('axios', () => ({ default: { post: vi.fn(), get: vi.fn() } }));

import axios from 'axios';
import PaymentTermsPicker from '@/Components/PaymentTermsPicker.vue';
import { LOAN_TYPES, loanType, ensureLoanDefaults, monthText, rateStory } from '@/Utils/loanTypes';
import ar from '@/lang/ar.js';

beforeEach(() => {
    config.global.mocks = { route: (...a) => globalThis.route(...a) };
    axios.post.mockReset();
});
afterEach(() => { document.body.innerHTML = ''; });

const make = (terms = {}, props = {}) => {
    const state = reactive({
        payment_mode: 'loan', cash_month_offset: 0, installment_plan_id: null, installment_start_month_offset: 0,
        loan_down_payment_percent: 20, loan_annual_rate: 12, loan_term_months: 60, loan_installment_interval: 'monthly',
        loan_disbursement_month_offset: 0, customized_rows: [], ...terms,
    });
    const w = mount(PaymentTermsPicker, { props: { terms: state, installmentPlans: [], anchorMonth: '2027-01', totalAmount: 1000000, ...props } });
    return { w, state };
};

describe('loan types list', () => {
    it('has the ten types of the Loan Calculator, annuity first', () => {
        expect(LOAN_TYPES.map((x) => x.value)).toEqual([
            'normal', 'variable', 'step_up', 'step_down', 'grace_no_cap', 'grace_cap',
            'step_up_grace', 'step_down_grace', 'step_up_grace_no_cap', 'step_down_grace_no_cap',
        ]);
    });

    it('says which boxes each type needs', () => {
        expect(loanType('normal')).toMatchObject({ grace: false, steps: false });
        expect(loanType('variable')).toMatchObject({ grace: false, steps: false });
        expect(loanType('step_up')).toMatchObject({ grace: false, steps: true });
        expect(loanType('grace_cap')).toMatchObject({ grace: true, steps: false });
        expect(loanType('step_down_grace_no_cap')).toMatchObject({ grace: true, steps: true });
        expect(loanType('nonsense').value).toBe('normal');
    });

    it('every type has an Arabic name and description', () => {
        for (const ty of LOAN_TYPES) {
            expect(ar[ty.label], ty.label).toBeTruthy();
            expect(ar[ty.desc], ty.desc).toBeTruthy();
        }
    });

    it('fills what an older land is missing: an annuity paid at the end, no rate change', () => {
        const t = {};
        ensureLoanDefaults(t);
        expect(t).toEqual({ loan_schedule_type: 'normal', loan_grace_months: 0, loan_step_pct: null, loan_step_interval: 'annual', loan_payment_timing: 'end', loan_rate_changes: [] });
        const kept = { loan_schedule_type: 'step_up', loan_grace_months: 3, loan_step_pct: 4, loan_step_interval: 'quarterly', loan_payment_timing: 'begin', loan_rate_changes: [{ month: '2028-01', rate: 9 }] };
        ensureLoanDefaults(kept);
        expect(kept.loan_schedule_type).toBe('step_up');
        expect(kept.loan_rate_changes).toHaveLength(1);
    });

    it('shows a month as mm/yyyy', () => {
        expect(monthText('2028-03')).toBe('03/2028');
        expect(monthText('')).toBe('—');
        expect(monthText('March')).toBe('—');
    });

    it('tells the rate story in date order and leaves out unfinished rows', () => {
        const story = rateStory(12, [{ month: '2029-01', rate: 15 }, { month: '', rate: 10 }, { month: '2027-06', rate: 11.5 }, { month: '2028-01', rate: '' }]);
        expect(story.start).toBe(12);
        expect(story.steps).toEqual([{ month: '06/2027', rate: 11.5 }, { month: '01/2029', rate: 15 }]);
    });
});

describe('the loan type box on the Land Cost page', () => {
    it('opens as an annuity, with no grace or step boxes', () => {
        const { w, state } = make();
        expect(state.loan_schedule_type).toBe('normal');
        expect(w.find('[data-test="loan-type"]').element.value).toBe('normal');
        expect(w.find('[data-test="loan-grace"]').exists()).toBe(false);
        expect(w.find('[data-test="loan-step-pct"]').exists()).toBe(false);
        expect(w.find('[data-test="loan-timing"]').exists()).toBe(true);
    });

    it('lists every loan type in the drop-down', () => {
        const { w } = make();
        expect(w.find('[data-test="loan-type"]').findAll('option')).toHaveLength(10);
    });

    it('is not shown for the other payment methods', async () => {
        const { w, state } = make();
        state.payment_mode = 'cash';
        await w.vm.$nextTick();
        expect(w.find('[data-test="loan-type-box"]').exists()).toBe(false);
        expect(w.find('[data-test="rate-changes"]').exists()).toBe(false);
    });

    it('a grace type asks for the grace months and starts at 6', async () => {
        const { w, state } = make();
        await w.find('[data-test="loan-type"]').setValue('grace_cap');
        expect(state.loan_schedule_type).toBe('grace_cap');
        expect(state.loan_grace_months).toBe(6);
        expect(w.find('[data-test="loan-grace"]').exists()).toBe(true);
        expect(w.find('[data-test="loan-step-pct"]').exists()).toBe(false);
        await w.find('[data-test="loan-grace"]').setValue(9);
        expect(state.loan_grace_months).toBe(9);
    });

    it('a step type asks for the step % and how often, with a first value', async () => {
        const { w, state } = make();
        await w.find('[data-test="loan-type"]').setValue('step_up');
        expect(state.loan_step_pct).toBe(5);
        expect(w.find('[data-test="loan-step-pct"]').exists()).toBe(true);
        expect(w.find('[data-test="loan-step-interval"]').findAll('option')).toHaveLength(3);
        expect(w.find('[data-test="loan-grace"]').exists()).toBe(false);
        await w.find('[data-test="loan-step-interval"]').setValue('semi_annual');
        expect(state.loan_step_interval).toBe('semi_annual');
    });

    it('a step + grace type asks for both', async () => {
        const { w } = make();
        await w.find('[data-test="loan-type"]').setValue('step_down_grace');
        expect(w.find('[data-test="loan-grace"]').exists()).toBe(true);
        expect(w.find('[data-test="loan-step-pct"]').exists()).toBe(true);
    });

    it('going back to an annuity drops the grace and the step', async () => {
        const { w, state } = make();
        await w.find('[data-test="loan-type"]').setValue('step_up_grace');
        await w.find('[data-test="loan-type"]').setValue('normal');
        expect(state.loan_grace_months).toBe(0);
        expect(state.loan_step_pct).toBeNull();
        expect(w.find('[data-test="loan-grace"]').exists()).toBe(false);
    });

    it('a variable loan is always paid at the end — no choice offered', async () => {
        const { w, state } = make({ loan_payment_timing: 'begin' });
        await w.find('[data-test="loan-type"]').setValue('variable');
        expect(state.loan_payment_timing).toBe('end');
        expect(w.find('[data-test="loan-timing"]').exists()).toBe(false);
    });

    it('shows the payment timing choice for the other types', async () => {
        const { w, state } = make();
        await w.find('[data-test="loan-timing"]').setValue('begin');
        expect(state.loan_payment_timing).toBe('begin');
    });

    it('describes the chosen type in a line under the drop-down', async () => {
        const { w } = make();
        expect(w.find('[data-test="loan-type-desc"]').text()).toMatch(/same installment/i);
        await w.find('[data-test="loan-type"]').setValue('grace_cap');
        expect(w.find('[data-test="loan-type-desc"]').text()).toMatch(/added to the loan/i);
    });

    it('shows the save messages under the grace and step boxes', async () => {
        const { w } = make({ loan_schedule_type: 'step_up_grace' }, { errors: { loan_grace_months: 'Grace too long', loan_step_pct: 'Need a step' } });
        expect(w.text()).toContain('Grace too long');
        expect(w.text()).toContain('Need a step');
    });

    it('a land saved before these existed opens as an annuity', () => {
        const { state } = make({ loan_schedule_type: undefined });
        expect(state.loan_schedule_type).toBe('normal');
        expect(state.loan_rate_changes).toEqual([]);
    });
});

describe('the borrowing rate changes card', () => {
    it('starts empty with a plain line saying the rate stays', () => {
        const { w } = make();
        expect(w.find('[data-test="rate-changes"]').exists()).toBe(true);
        expect(w.findAll('[data-test="rate-row"]')).toHaveLength(0);
        expect(w.find('[data-test="rate-none"]').exists()).toBe(true);
    });

    it('adds a row a year after the loan starts, with today\'s rate to edit', async () => {
        const { w, state } = make({ loan_disbursement_month_offset: 2 });
        await w.find('[data-test="rate-add"]').trigger('click');
        expect(state.loan_rate_changes).toEqual([{ month: '2028-03', rate: 12 }]);
        expect(w.findAll('[data-test="rate-row"]')).toHaveLength(1);
        expect(w.find('[data-test="rate-none"]').exists()).toBe(false);
    });

    it('the next row starts a year after the last one', async () => {
        const { w, state } = make();
        await w.find('[data-test="rate-add"]').trigger('click');
        await w.find('[data-test="rate-add"]').trigger('click');
        expect(state.loan_rate_changes.map((r) => r.month)).toEqual(['2028-01', '2029-01']);
    });

    it('typing the month and the new rate changes the data', async () => {
        const { w, state } = make();
        await w.find('[data-test="rate-add"]').trigger('click');
        await w.find('[data-test="rate-month"]').setValue('2028-09');
        await w.find('[data-test="rate-value"]').setValue(15.5);
        expect(state.loan_rate_changes[0]).toEqual({ month: '2028-09', rate: 15.5 });
    });

    it('removes a row', async () => {
        const { w, state } = make({ loan_rate_changes: [{ month: '2028-01', rate: 13 }, { month: '2029-01', rate: 14 }] });
        await w.findAll('[data-test="rate-remove"]')[0].trigger('click');
        expect(state.loan_rate_changes).toEqual([{ month: '2029-01', rate: 14 }]);
    });

    it('tells the story: the first rate, then each change as mm/yyyy', () => {
        const { w } = make({ loan_rate_changes: [{ month: '2029-03', rate: 16 }, { month: '2028-01', rate: 14 }] });
        const story = w.find('[data-test="rate-story"]').text();
        expect(story).toContain('12% from the start');
        expect(story).toMatch(/14% from 01\/2028.*16% from 03\/2029/);
    });

    it('warns about a change on or before the month the loan starts', async () => {
        const { w } = make({ loan_disbursement_month_offset: 6, loan_rate_changes: [{ month: '2027-03', rate: 9 }] });
        expect(w.find('[data-test="rate-before"]').exists()).toBe(true);
        w.vm.terms.loan_rate_changes[0].month = '2028-03';
        await w.vm.$nextTick();
        expect(w.find('[data-test="rate-before"]').exists()).toBe(false);
    });

    it('shows the save message of a row under its own box', () => {
        const { w } = make({ loan_rate_changes: [{ month: '', rate: 9 }] }, { errors: { 'loan_rate_changes.0.month': 'Pick a month' } });
        expect(w.find('[data-test="rate-month-error"]').text()).toBe('Pick a month');
    });
});

describe('the payment schedule preview with the loan type', () => {
    it('sends the loan type, grace, step, timing and only the finished rate changes', async () => {
        axios.post.mockResolvedValue({ data: { rows: [] } });
        const { w } = make({
            loan_schedule_type: 'step_up_grace', loan_grace_months: 6, loan_step_pct: 4, loan_step_interval: 'semi_annual', loan_payment_timing: 'begin',
            loan_rate_changes: [{ month: '2028-01', rate: 14 }, { month: '', rate: 9 }, { month: '2029-01', rate: '' }],
        });
        await w.find('[data-test="pt-schedule"]').trigger('click');
        await flushPromises();
        const sent = axios.post.mock.calls[0][1];
        expect(sent).toMatchObject({
            mode: 'loan', loan_schedule_type: 'step_up_grace', loan_grace_months: 6, loan_step_pct: 4,
            loan_step_interval: 'semi_annual', loan_payment_timing: 'begin',
        });
        expect(sent.loan_rate_changes).toEqual([{ month: '2028-01', rate: 14 }]);
    });
});
