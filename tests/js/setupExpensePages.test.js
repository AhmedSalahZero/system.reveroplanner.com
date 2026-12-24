// ══════════════════════════════════════════════════════════════════
//  setupExpensePages.test.js
//
//  Governmental & Setup Expenses — their own page after Land & Setup.
//  A study with phases gives EACH expense its own split between the phases
//  (exactly 100%, starting at the land share). A study with no phases has
//  one simple list. Payment terms are a drop-down.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);

import { saved, openPage, resetRecorders, findButton } from './_pageHelpers.js';
import SetupExpensesEdit from '@/Pages/Projects/SetupExpenses/Edit.vue';
import { useAuthStore } from '@/stores/useAuthStore';

beforeEach(() => { resetRecorders(); });

const project = { id: 5, name: 'Palm', currency: 'EGP', start_month: '2026-01', setup_type: 'single_building', land_mode: null };
const phases = [
    { id: 8, name: 'Phase 1', land_cost: 300000000, share: 60 },
    { id: 9, name: 'Phase 2', land_cost: 200000000, share: 40 },
];
const types = [{ id: 3, name: 'Registration fees' }, { id: 4, name: 'Permits' }];
const stubs = { ProjectNav: true, PaymentTermsPicker: true };
const props = (o = {}) => ({ project, phases: [], landCost: 10000000, expenses: [], installmentPlans: [{ id: 1, name: '5 years' }], governmentalExpenseTypes: types, sectionStatus: {}, ...o });
const compound = (o = {}) => props({ project: { ...project, setup_type: 'compound', land_mode: 'whole' }, phases, landCost: 500000000, ...o });
const money = (w, i) => w.findAll('input[inputmode="decimal"]')[i];
const expense = (o = {}) => ({ name: 'Permit', governmental_expense_type_id: null, month_offset: 1, basis_percent: null, amount: 100000, payment_mode: 'cash', cash_month_offset: 1, customized_rows: [], ...o });

describe('a study without phases: one simple list', () => {
    it('shows no phase allocation at all and sends no phase split', async () => {
        const w = openPage(SetupExpensesEdit, props({ expenses: [expense()] }), { stubs });
        expect(w.find('[data-test="allocation"]').exists()).toBe(false);
        expect(w.find('[data-test="phase-totals"]').exists()).toBe(false);
        await findButton(w, 'Save and Next').trigger('click');
        expect(saved[0].data.expenses[0].phase_shares).toBeUndefined();
    });
    it('says there are no expenses yet, and Save and Next still works with an empty list', async () => {
        const w = openPage(SetupExpensesEdit, props(), { stubs });
        expect(w.find('[data-test="no-expenses"]').exists()).toBe(true);
        await findButton(w, 'Save and Next').trigger('click');
        expect(saved[0]).toMatchObject({ method: 'put', url: '/projects.setup-expenses.update/5' });
        expect(saved[0].data.expenses).toEqual([]);
    });
    it('Add Expense adds a row; Remove takes it out again', async () => {
        const w = openPage(SetupExpensesEdit, props(), { stubs });
        await findButton(w, 'Add Expense').trigger('click');
        await findButton(w, 'Add Expense').trigger('click');
        expect(w.findAll('button[title="Remove"]')).toHaveLength(2);
        await w.findAll('button[title="Remove"]')[0].trigger('click');
        expect(w.findAll('button[title="Remove"]')).toHaveLength(1);
        expect(w.find('[data-test="no-expenses"]').exists()).toBe(false);
    });
    it('picking an expense type fills the name', async () => {
        const w = openPage(SetupExpensesEdit, props(), { stubs });
        await findButton(w, 'Add Expense').trigger('click');
        await w.find('.mrp-card .mrp-select').setValue(4);
        await findButton(w, 'Save and Next').trigger('click');
        expect(saved[0].data.expenses[0]).toMatchObject({ governmental_expense_type_id: 4, name: 'Permits' });
    });
    it('typing a % works out the amount from the land cost, and an amount works out the %', async () => {
        const w = openPage(SetupExpensesEdit, props(), { stubs });
        await findButton(w, 'Add Expense').trigger('click');
        await w.find('input[max="100"]').setValue('2.5');
        expect(w.find('[data-test="expense-total"]').text()).toBe('250,000');
        await money(w, 0).setValue('500000');
        await findButton(w, 'Save and Next').trigger('click');
        expect(saved[0].data.expenses[0].basis_percent).toBe(5);
    });
    it('shows the live totals: land cost + expenses = total land-stage cost', async () => {
        const w = openPage(SetupExpensesEdit, props(), { stubs });
        await findButton(w, 'Add Expense').trigger('click');
        await money(w, 0).setValue('50000');
        await findButton(w, 'Add Expense').trigger('click');
        await money(w, 1).setValue('25000');
        expect(w.text()).toContain('10,000,000');
        expect(w.find('[data-test="expense-total"]').text()).toBe('75,000');
        expect(w.text()).toContain('10,075,000');
    });
    it('opens with the saved expenses', () => {
        const w = openPage(SetupExpensesEdit, props({ expenses: [expense({ amount: 240000 })] }), { stubs });
        expect(w.findAll('[data-test="expense-row"]')).toHaveLength(1);
        expect(w.find('[data-test="expense-total"]').text()).toBe('240,000');
    });
    it('shows the server error for a missing name', async () => {
        const w = openPage(SetupExpensesEdit, props({ expenses: [expense({ name: '' })] }), { stubs });
        w.vm.$.setupState.form.setError('expenses.0.name', 'The name is required.');
        await w.vm.$nextTick();
        expect(w.text()).toContain('The name is required.');
    });
    it('the Save button is disabled and says Saving… while sending', async () => {
        const w = openPage(SetupExpensesEdit, props(), { stubs });
        w.vm.$.setupState.form.processing = true;
        await w.vm.$nextTick();
        expect(findButton(w, 'Saving').attributes('disabled')).toBeDefined();
    });
});

describe('a study with phases: every expense has its own split', () => {
    const shares = (a, b) => [{ id: 8, share: a }, { id: 9, share: b }];
    it('has no whole-project / by-phase switch any more', () => {
        const w = openPage(SetupExpensesEdit, compound(), { stubs });
        expect(w.find('[data-test="scope-card"]').exists()).toBe(false);
        expect(w.find('[data-test="phase-tabs"]').exists()).toBe(false);
    });
    it('a new expense starts at each phase\'s land share (60 / 40) and shows it as a chip', async () => {
        const w = openPage(SetupExpensesEdit, compound(), { stubs });
        await findButton(w, 'Add Expense').trigger('click');
        const chip = w.find('[data-test="allocation-chip"]');
        expect(chip.text()).toContain('Phase 1 60%');
        expect(chip.text()).toContain('Phase 2 40%');
        await findButton(w, 'Save and Next').trigger('click');
        expect(saved[0].data.expenses[0].phase_shares).toEqual(shares(60, 40));
    });
    it('the chip opens the percentages with each phase\'s part of the amount', async () => {
        const w = openPage(SetupExpensesEdit, compound({ expenses: [expense({ amount: 1000000, phase_shares: shares(60, 40) })] }), { stubs });
        expect(w.find('[data-test="allocation-edit"]').exists()).toBe(false);
        await w.find('[data-test="allocation-chip"]').trigger('click');
        const rows = w.findAll('[data-test="phase-share-row"]');
        expect(rows.map((r) => r.find('input').element.value)).toEqual(['60', '40']);
        expect(rows[0].find('[data-test="phase-share-amount"]').text()).toBe('600,000');
        expect(rows[1].find('[data-test="phase-share-amount"]').text()).toBe('400,000');
        expect(w.find('[data-test="share-status"]').text()).toContain('100%');
    });
    it('one expense can sit fully on one phase while another is split', async () => {
        const w = openPage(SetupExpensesEdit, compound({ expenses: [
            expense({ name: 'Design', phase_shares: shares(100, 0) }),
            expense({ name: 'Permit', phase_shares: shares(30, 70) }),
        ] }), { stubs });
        const chips = w.findAll('[data-test="allocation-chip"]');
        expect(chips[0].text()).toContain('Phase 1 100%');
        expect(chips[1].text()).toContain('Phase 1 30%');
        expect(chips[1].text()).toContain('Phase 2 70%');
    });
    it('warns when one expense does not total 100% and follows the typing', async () => {
        const w = openPage(SetupExpensesEdit, compound({ expenses: [expense({ phase_shares: shares(60, 40) })] }), { stubs });
        await w.find('[data-test="allocation-chip"]').trigger('click');
        await w.findAll('[data-test="phase-share-row"]')[0].find('input').setValue('50');
        expect(w.find('[data-test="share-status"]').text()).toContain('10%');
        expect(w.find('[data-test="allocation-chip"]').text()).toContain('100%');
        await w.findAll('[data-test="phase-share-row"]')[0].find('input').setValue('80');
        expect(w.find('[data-test="share-status"]').text()).toContain('120%');
    });
    it('Save is switched off, with a hint, until every expense totals 100%', async () => {
        const w = openPage(SetupExpensesEdit, compound({ expenses: [expense({ phase_shares: shares(60, 30) })] }), { stubs });
        expect(findButton(w, 'Save and Next').attributes('disabled')).toBeDefined();
        expect(w.find('[data-test="save-hint"]').exists()).toBe(true);
        await w.find('[data-test="allocation-chip"]').trigger('click');
        await w.findAll('[data-test="phase-share-row"]')[1].find('input').setValue('40');
        expect(findButton(w, 'Save and Next').attributes('disabled')).toBeUndefined();
        expect(w.find('[data-test="save-hint"]').exists()).toBe(false);
    });
    it('shows what each phase carries in total', () => {
        const w = openPage(SetupExpensesEdit, compound({ expenses: [
            expense({ amount: 1000000, phase_shares: shares(60, 40) }),
            expense({ amount: 200000, phase_shares: shares(100, 0) }),
        ] }), { stubs });
        expect(w.findAll('[data-test="phase-total"]').map((e) => e.text())).toEqual(['800,000', '400,000']);
    });
    it('shows the server complaint under the expense, with the percentages open', async () => {
        const w = openPage(SetupExpensesEdit, compound({ expenses: [expense({ phase_shares: shares(60, 40) })] }), { stubs });
        w.vm.$.setupState.form.setError('expenses.0.phase_shares', 'Give every phase a percentage; together they must add up to exactly 100%.');
        await w.vm.$nextTick();
        expect(w.find('[data-test="shares-error"]').text()).toContain('exactly 100%');
        expect(w.find('[data-test="allocation-edit"]').exists()).toBe(true);
    });
    it('the % of land amount uses the whole land cost', async () => {
        const w = openPage(SetupExpensesEdit, compound(), { stubs });
        await findButton(w, 'Add Expense').trigger('click');
        await w.find('input[max="100"]').setValue('1');
        expect(w.find('[data-test="expense-total"]').text()).toBe('5,000,000');
    });
    it('Remove works on a phased expense too', async () => {
        const w = openPage(SetupExpensesEdit, compound({ expenses: [expense({ phase_shares: shares(60, 40) })] }), { stubs });
        await w.find('button[title="Remove"]').trigger('click');
        expect(w.find('[data-test="no-expenses"]').exists()).toBe(true);
    });
});

describe('the payment-terms drop-down', () => {
    it('the card asks the picker for its one-line drop-down layout', () => {
        const w = openPage(SetupExpensesEdit, props({ expenses: [expense()] }), { stubs });
        const picker = w.findComponent({ name: 'PaymentTermsPicker' });
        expect(picker.props('selector')).toBe(true);
        expect(picker.props('allowLoan')).toBe(false);
    });
});

describe('Arabic', () => {
    it('is fully translated', () => {
        useAuthStore().locale = 'ar';
        const w = openPage(SetupExpensesEdit, compound({ expenses: [expense()] }), { stubs });
        expect(w.text()).toContain('المصروفات الحكومية والتأسيسية');
        expect(w.text()).toContain('يُحمَّل على');
        expect(w.text()).not.toMatch(/Charged to|Share of the expenses|Add Expense/);
    });
});

describe('the payment month follows the month of the expense', () => {
    const month = (w) => w.find('.mrp-card input[type="number"][min="0"]:not([max])');
    const sent = async (w) => { await findButton(w, 'Save and Next').trigger('click'); return saved[0].data.expenses[0]; };

    it('a new expense in month 12 is paid in month 12 unless another month is typed', async () => {
        const w = openPage(SetupExpensesEdit, props(), { stubs });
        await findButton(w, 'Add Expense').trigger('click');
        await month(w).setValue('1');
        await month(w).setValue('12');
        expect(await sent(w)).toMatchObject({ month_offset: 12, cash_month_offset: 12, installment_start_month_offset: 12 });
    });
    it('a payment month that is different from the expense month is kept', async () => {
        const w = openPage(SetupExpensesEdit, props({ expenses: [expense({ month_offset: 3, cash_month_offset: 5, installment_start_month_offset: 0 })] }), { stubs });
        await month(w).setValue('4');
        expect(await sent(w)).toMatchObject({ month_offset: 4, cash_month_offset: 5, installment_start_month_offset: 0 });
    });
    // the same box while the person is still in it: every key and every press of an arrow is one input
    const typeInto = async (w, ...values) => { await month(w).trigger('focus'); for (const v of values) await month(w).setValue(v); await month(w).trigger('blur'); };
    const paid = (month_offset, cash_month_offset) => openPage(SetupExpensesEdit, props({ expenses: [expense({ month_offset, cash_month_offset })] }), { stubs });

    it('passing over the payment month with the arrows does not tie the two', async () => {
        const w = paid(12, 13);
        await typeInto(w, '13', '14', '15');
        expect(await sent(w)).toMatchObject({ month_offset: 15, cash_month_offset: 13 });
    });
    it('typing 18 does not take over a payment in month 1', async () => {
        const w = paid(12, 1);
        await typeInto(w, '1', '18');
        expect(await sent(w)).toMatchObject({ month_offset: 18, cash_month_offset: 1 });
    });
    it('equal months stay together while the box is cleared and typed again', async () => {
        const w = paid(12, 12);
        await typeInto(w, '1', '', '6');
        await typeInto(w, '7');
        expect(await sent(w)).toMatchObject({ month_offset: 7, cash_month_offset: 7 });
    });
});

describe('a payment before the month of the expense', () => {
    const note = (o) => openPage(SetupExpensesEdit, props({ expenses: [expense({ month_offset: 6, ...o })] }), { stubs }).find('[data-test="paid-before"]');

    it('counts from the first money paid, not from the start of the payment plan', () => {
        const plans = { installmentPlans: [{ id: 1, name: 'Nothing at signing', first_month: 6 }, { id: 2, name: '10% at signing', first_month: 0 }] };
        const withPlan = (id) => openPage(SetupExpensesEdit, props({ ...plans, expenses: [expense({ month_offset: 6, payment_mode: 'installments', installment_plan_id: id, installment_start_month_offset: 0 })] }), { stubs }).find('[data-test="paid-before"]').exists();
        expect([withPlan(1), withPlan(2)]).toEqual([false, true]);
        expect(note({ payment_mode: 'customized', customized_rows: [{ month_offset: 0, amount: 0 }, { month_offset: 6, amount: 400000 }] }).exists()).toBe(false);
    });
    it('is said on the card, for every way to pay', () => {
        expect(note({ cash_month_offset: 0 }).text()).toMatch(/Jan.*2026|01\/2026/);
        expect(note({ payment_mode: 'installments', cash_month_offset: 6, installment_start_month_offset: 2 }).exists()).toBe(true);
        expect(note({ payment_mode: 'customized', cash_month_offset: 6, customized_rows: [{ month_offset: 8, amount: 1 }, { month_offset: 3, amount: 1 }] }).exists()).toBe(true);
    });
    it('is not said when the payment is in that month or later', () => {
        expect(note({ cash_month_offset: 6 }).exists()).toBe(false);
        expect(note({ cash_month_offset: 9 }).exists()).toBe(false);
        expect(note({ payment_mode: 'installments', cash_month_offset: 0, installment_start_month_offset: 6 }).exists()).toBe(false);
        expect(note({ payment_mode: 'customized', cash_month_offset: 0, customized_rows: [{ month_offset: 6, amount: 1 }] }).exists()).toBe(false);
        expect(note({ payment_mode: 'customized', cash_month_offset: 0, customized_rows: [] }).exists()).toBe(false);
    });
});

describe('the first own payment', () => {
    it('opens at the month of the expense', async () => {
        const w = openPage(SetupExpensesEdit, props({ expenses: [expense({ month_offset: 6, cash_month_offset: 6, payment_mode: 'customized' })] }), { stubs: { ProjectNav: true } });
        await findButton(w, 'Add Payment Row').trigger('click');
        await findButton(w, 'Save and Next').trigger('click');
        expect(saved[0].data.expenses[0].customized_rows[0]).toMatchObject({ month_offset: 6 });
    });
});
