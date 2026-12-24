<script setup>
/**
 * Projects/SetupExpenses/Edit.vue
 *
 * Governmental & Setup Expenses — the last step of the setup group before
 * Properties (Land → Land Use → Service & Common Areas → this page).
 *
 * One compact card per expense:
 *   line 1  Expense · Month · % of land · Amount
 *   line 2  Payment terms drop-down (+ only the boxes that method needs)
 *   line 3  (studies with phases) which phase carries it, as a small chip
 *           that opens the percentages — each expense has its OWN split,
 *           starting at the phases' land share, and must total exactly 100%.
 * A study without phases shows no allocation line.
 */
import { computed, reactive } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import PaymentTermsPicker from '@/Components/PaymentTermsPicker.vue';
import FormattedNumberInput from '@/Components/FormattedNumberInput.vue';
import { monthLabel } from '@/Utils/dateOffset';
import { useTranslate } from '@/composables/useTranslate';
import { fmtArea } from '@/Utils/landUse';
import { phaseShareStatus } from '@/Utils/landSplit';

const props = defineProps({
    project: { type: Object, required: true },
    phases: { type: Array, default: () => [] },
    landCost: { type: Number, default: 0 },
    expenses: { type: Array, default: () => [] },
    version: { type: String, default: undefined },
    installmentPlans: { type: Array, default: () => [] },
    governmentalExpenseTypes: { type: Array, default: () => [] },
    sectionStatus: { type: Object, default: () => ({}) },
});

const { t } = useTranslate();

const hasPhases = computed(() => props.phases.length > 0);

// Where a new expense starts: every phase at its land share
const defaultShares = () => props.phases.map((p) => ({ id: p.id, share: Number(p.share) || 0 }));

function rowDefaults(row = {}) {
    return {
        name: row.name ?? '',
        governmental_expense_type_id: row.governmental_expense_type_id ?? null,
        month_offset: row.month_offset ?? 0,
        basis_percent: row.basis_percent ?? null,
        amount: row.amount ?? 0,
        payment_mode: row.payment_mode ?? 'cash',
        cash_month_offset: row.cash_month_offset ?? 0,
        installment_plan_id: row.installment_plan_id ?? null,
        installment_start_month_offset: row.installment_start_month_offset ?? 0,
        customized_rows: row.customized_rows ?? [],
        phase_shares: row.phase_shares ?? defaultShares(),
    };
}

// The list as it was when this page was opened. A refused save brings newer props, so it is not read from them later.
const opened = props.version;

const form = useForm({
    expenses: props.expenses.map(rowDefaults),
});

// which cards have their percentages open
const open = reactive({});
// The save's messages for one expense, by field name — the payment boxes show them.
const errorsOf = (i) => Object.fromEntries(
    Object.entries(form.errors).filter(([k]) => k.startsWith(`expenses.${i}.`)).map(([k, v]) => [k.slice(`expenses.${i}.`.length), v]),
);
const isOpen = (i) => !!open[i] || Object.keys(errorsOf(i)).some((k) => k.startsWith('phase_shares.')) || !!form.errors[`expenses.${i}.phase_shares`] || !!form.errors[`expenses.${i}.customized_rows`];
const toggle = (i) => { open[i] = !open[i]; };

// A payment month that was the month of the expense follows it; a different month was chosen on purpose.
// Decided once, when the person enters the box: 12 → 13 → 14 must not pick up a payment that happens to be in month 13.
const PAYMENT_MONTHS = ['cash_month_offset', 'installment_start_month_offset'];
const sameMonths = (row) => PAYMENT_MONTHS.filter((key) => row[key] === row.month_offset);
let following = null;
function onMonthInput(row, value) {
    const keys = following ?? sameMonths(row);
    row.month_offset = value === '' ? '' : Number(value);
    keys.forEach((key) => { row[key] = row.month_offset; });
}

/** The month of the first payment when it is before the month of the expense, else null. */
function paidBefore(row) {
    const plan = props.installmentPlans.find((p) => p.id === Number(row.installment_plan_id));
    const start = row.installment_start_month_offset;
    const months = {
        cash: [row.cash_month_offset],
        installments: [start === '' || start === null ? start : Number(start) + (plan?.first_month ?? 0)],
        customized: row.customized_rows.filter((r) => Number(r.amount) > 0).map((r) => r.month_offset),
    }[row.payment_mode].filter((m) => m !== '' && m !== null).map(Number);
    const first = Math.min(...months);

    return row.month_offset !== '' && first < Number(row.month_offset) ? first : null;
}

function addExpenseRow() {
    form.expenses.push(rowDefaults());
}
function removeExpenseRow(row) {
    const i = form.expenses.indexOf(row);
    if (i >= 0) form.expenses.splice(i, 1);
}

function onBasisPercentInput(row) {
    if (row.basis_percent !== null && row.basis_percent !== '' && props.landCost) {
        row.amount = Math.round((props.landCost * Number(row.basis_percent) / 100) * 100) / 100;
    }
}
function onAmountInput(row, value) {
    row.amount = value;
    if (props.landCost) row.basis_percent = Math.round((Number(value) / props.landCost * 100) * 100) / 100;
}
function onExpenseTypeChange(row) {
    if (row.governmental_expense_type_id) {
        const type = props.governmentalExpenseTypes.find((i) => i.id === row.governmental_expense_type_id);
        if (type) row.name = type.name;
    }
}

const totalExpenses = computed(() => form.expenses.reduce((sum, r) => sum + (Number(r.amount) || 0), 0));

// Allocation helpers
const phaseName = (id) => props.phases.find((p) => p.id === id)?.name ?? '';
const shareState = (row) => phaseShareStatus(row.phase_shares);
const sameAsLand = (row) => row.phase_shares.every((s) => Math.abs((Number(s.share) || 0) - (Number(props.phases.find((p) => p.id === s.id)?.share) || 0)) < 0.005);
function shareSummary(row) {
    const parts = row.phase_shares.filter((s) => Number(s.share) > 0);
    if (parts.length === 1) return t(':phase 100%', { phase: phaseName(parts[0].id) });
    const text = parts.map((s) => `${phaseName(s.id)} ${Number(s.share)}%`).join(' · ');
    return sameAsLand(row) ? t('All phases, by land share') + ' (' + text + ')' : text;
}
const shareAmount = (row, s) => Math.round((Number(row.amount) || 0) * (Number(s.share) || 0)) / 100;

// Small summary: what each phase carries in total
const phaseTotals = computed(() => props.phases.map((p) => ({
    id: p.id,
    name: p.name,
    total: form.expenses.reduce((sum, r) => {
        const s = r.phase_shares.find((x) => x.id === p.id);
        return sum + shareAmount(r, s || { share: 0 });
    }, 0),
})));

const allSharesOk = computed(() => !hasPhases.value || form.expenses.every((r) => shareState(r).state === 'ok'));

function submit() {
    form.transform((d) => ({
        version: opened,
        expenses: d.expenses.map((r) => ({ ...r, phase_shares: hasPhases.value ? r.phase_shares : undefined })),
    })).put(route('projects.setup-expenses.update', props.project.id));
}
</script>

<template>
    <Head :title="t('Governmental & Setup Expenses')" />

    <AppLayout>
        <template #header>
            <Link :href="route('projects.edit', project.id)" class="mrp-header-back">
                ← {{ project.name }}
            </Link>
            <h1 class="mrp-header-title">{{ t('Governmental & Setup Expenses') }}</h1>
            <p class="mrp-header-sub">{{ t('Government fees, permits and licences of the project.') }}</p>
        </template>

        <ProjectNav :project="project" active="setup_expenses" :section-status="sectionStatus" />

        <div class="mrp-card mrp-form-section">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon mrp-form-section__icon--amber"><i class="ti ti-file-invoice" aria-hidden="true"></i></span>
                <p class="mrp-form-section__title">{{ t('Governmental & Setup Expenses') }}</p>
            </div>
            <p class="mrp-body-sm mrp-muted" style="margin: -8px 0 var(--space-4);">
                {{ t('Government fees, permits and licences tied to the land. Design and consultant fees belong in Soft Cost & Expenses.') }}
                <Link :href="route('governmental-expense-types.index')" class="mrp-link-btn" style="font-size: inherit;">{{ t('Manage expense types') }}</Link>
            </p>

            <p v-if="form.expenses.length === 0" class="mrp-body mrp-muted" data-test="no-expenses">{{ t('No expenses yet. Add the first one below, or continue if there are none.') }}</p>

            <div style="display: flex; flex-direction: column; gap: var(--space-3);">
                <div v-for="(row, i) in form.expenses" :key="i" class="mrp-card" style="margin: 0; padding: var(--space-4); background: var(--mrp-surface-alt);" data-test="expense-row">
                    <div class="mrp-form-grid-4" style="align-items: start;">
                        <div class="mrp-form-group" style="margin-bottom: 0;">
                            <label class="mrp-form-label">{{ t('Expense') }}</label>
                            <select v-model="row.governmental_expense_type_id" class="mrp-input mrp-select" @change="onExpenseTypeChange(row)">
                                <option :value="null">{{ t('Custom (type below)') }}</option>
                                <option v-for="type in governmentalExpenseTypes" :key="type.id" :value="type.id">{{ type.name }}</option>
                            </select>
                            <input
                                v-if="!row.governmental_expense_type_id"
                                v-model="row.name" type="text" class="mrp-input" style="margin-top: var(--space-1);"
                                :placeholder="t('e.g. Building permit')"
                            />
                            <p v-if="form.errors[`expenses.${i}.name`]" class="mrp-form-error">{{ form.errors[`expenses.${i}.name`] }}</p>
                        </div>
                        <div class="mrp-form-group" style="margin-bottom: 0;">
                            <label class="mrp-form-label">{{ t('Month (offset)') }}</label>
                            <input :value="row.month_offset" type="number" min="0" class="mrp-input" @focus="following = sameMonths(row)" @blur="following = null" @input="onMonthInput(row, $event.target.value)" />
                        <p v-if="form.errors[`expenses.${i}.month_offset`]" class="mrp-form-error">{{ form.errors[`expenses.${i}.month_offset`] }}</p>
                            <div><span class="mrp-computed-date">{{ monthLabel(project.start_month, row.month_offset) }}</span></div>
                        </div>
                        <div class="mrp-form-group" style="margin-bottom: 0;">
                            <label class="mrp-form-label">{{ t('% of Land Amount') }}</label>
                            <input v-model.number="row.basis_percent" type="number" step="0.01" min="0" max="100" class="mrp-input" @input="onBasisPercentInput(row)" />
                            <p v-if="form.errors[`expenses.${i}.basis_percent`]" class="mrp-form-error">{{ form.errors[`expenses.${i}.basis_percent`] }}</p>
                        </div>
                        <div class="mrp-form-group" style="margin-bottom: 0;">
                            <label class="mrp-form-label">{{ t('Amount') }} ({{ project.currency }})</label>
                            <FormattedNumberInput :model-value="row.amount" @update:modelValue="(v) => onAmountInput(row, v)" />
                        <p v-if="form.errors[`expenses.${i}.amount`]" class="mrp-form-error">{{ form.errors[`expenses.${i}.amount`] }}</p>
                        </div>
                    </div>

                    <div style="margin-top: var(--space-3);">
                        <PaymentTermsPicker
                            :terms="row"
                            :anchor-month="project.start_month"
                            :total-amount="row.amount || 0"
                            :installment-plans="installmentPlans"
                            :allow-loan="false"
                            :errors="errorsOf(i)"
                            :selector="true"
                            :first-month="Number(row.month_offset) || 0"
                        />
                        <p v-if="paidBefore(row) !== null" class="mrp-body-sm mrp-muted" style="margin: var(--space-2) 0 0;" data-test="paid-before">
                            {{ t('The first payment is in :paid, before the month of the expense (:month).', { paid: monthLabel(project.start_month, paidBefore(row)), month: monthLabel(project.start_month, row.month_offset) }) }}
                        </p>
                    </div>

                    <!-- Which phase carries this expense -->
                    <div v-if="hasPhases" style="margin-top: var(--space-3); display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2);" data-test="allocation">
                        <span class="mrp-form-label" style="margin: 0;">{{ t('Charged to') }}</span>
                        <button
                            type="button" data-test="allocation-chip"
                            :class="['mrp-badge', shareState(row).state === 'ok' ? 'mrp-badge--info' : 'mrp-badge--danger']"
                            style="cursor: pointer; border: 0;" :aria-expanded="isOpen(i)" @click="toggle(i)"
                        >
                            {{ shareState(row).state === 'ok' ? shareSummary(row) : t('Percentages must add up to 100%') }}
                            <i :class="['ti', isOpen(i) ? 'ti-chevron-up' : 'ti-pencil']" aria-hidden="true"></i>
                        </button>
                        <button type="button" class="mrp-icon-btn mrp-icon-btn--danger" style="margin-inline-start: auto;" :title="t('Remove')" data-test="remove-expense" @click="removeExpenseRow(row)">
                            <i class="ti ti-trash" aria-hidden="true"></i>
                        </button>
                    </div>
                    <div v-else style="display: flex; justify-content: flex-end; margin-top: var(--space-2);">
                        <button type="button" class="mrp-icon-btn mrp-icon-btn--danger" :title="t('Remove')" data-test="remove-expense" @click="removeExpenseRow(row)">
                            <i class="ti ti-trash" aria-hidden="true"></i>
                        </button>
                    </div>

                    <div v-if="hasPhases && isOpen(i)" style="margin-top: var(--space-2); display: flex; flex-wrap: wrap; gap: var(--space-4); align-items: flex-start;" data-test="allocation-edit">
                        <div v-for="(s, j) in row.phase_shares" :key="s.id" data-test="phase-share-row">
                            <label class="mrp-form-label">{{ phaseName(s.id) }} (%)</label>
                            <input v-model.number="s.share" type="number" step="0.01" min="0" max="100" class="mrp-input" style="width: 100px;" :aria-label="phaseName(s.id)" />
                            <p v-if="form.errors[`expenses.${i}.phase_shares.${j}.share`]" class="mrp-form-error">{{ form.errors[`expenses.${i}.phase_shares.${j}.share`] }}</p>
                            <div class="mrp-body-sm mrp-muted mrp-num" data-test="phase-share-amount">{{ fmtArea(shareAmount(row, s)) }}</div>
                        </div>
                        <p class="mrp-body-sm" style="margin: 0; align-self: center;" data-test="share-status">
                            <span v-if="shareState(row).state === 'ok'" class="mrp-badge mrp-badge--success">{{ t('100% assigned') }}</span>
                            <span v-else-if="shareState(row).state === 'short'" class="mrp-badge mrp-badge--danger">{{ t(':diff% is still not given to any phase.', { diff: shareState(row).diff }) }}</span>
                            <span v-else class="mrp-badge mrp-badge--danger">{{ t('The percentages add up to :total%, which is :diff% too much.', { total: shareState(row).total, diff: shareState(row).diff }) }}</span>
                        </p>
                    </div>
                    <p v-if="form.errors[`expenses.${i}.phase_shares`]" class="mrp-form-error" data-test="shares-error">{{ form.errors[`expenses.${i}.phase_shares`] }}</p>
                </div>
            </div>

            <button type="button" class="mrp-link-btn" style="margin-top: var(--space-4);" data-test="add-expense" @click="addExpenseRow">
                + {{ t('Add Expense') }}
            </button>
        </div>

        <!-- What each phase carries in total -->
        <div v-if="hasPhases && form.expenses.length" class="mrp-card" style="margin-top: var(--space-4); display: flex; gap: var(--space-5); flex-wrap: wrap;" data-test="phase-totals">
            <div v-for="p in phaseTotals" :key="p.id">
                <p class="mrp-body-sm mrp-muted" style="margin: 0;">{{ p.name }}</p>
                <p class="mrp-num" style="font-size: 16px; font-weight: 600; margin: 0;" data-test="phase-total">{{ fmtArea(p.total) }}</p>
            </div>
        </div>

        <div class="mrp-card" style="margin-top: var(--space-4); display: flex; gap: var(--space-5); flex-wrap: wrap;">
            <div><p class="mrp-body-sm mrp-muted" style="margin: 0;">{{ t('Land cost') }}</p><p class="mrp-num" style="font-size: 18px; font-weight: 600;">{{ landCost.toLocaleString('en-US') }}</p></div>
            <div><p class="mrp-body-sm mrp-muted" style="margin: 0;">{{ t('Governmental & setup expenses') }}</p><p class="mrp-num" style="font-size: 18px; font-weight: 600;" data-test="expense-total">{{ totalExpenses.toLocaleString('en-US') }}</p></div>
            <div><p class="mrp-body-sm mrp-muted" style="margin: 0;">{{ t('Total land-stage cost') }}</p><p class="mrp-num" style="font-size: 18px; font-weight: 700; color: var(--mrp-primary);">{{ (landCost + totalExpenses).toLocaleString('en-US') }}</p></div>
        </div>

        <div style="display: flex; gap: var(--space-3); align-items: center; margin-top: var(--space-5);">
            <button type="button" class="mrp-btn mrp-btn--primary" :disabled="form.processing || !allSharesOk" data-test="save" @click="submit">
                {{ form.processing ? t('Saving…') : t('Save and Next: Price Cards') }}
            </button>
            <span v-if="!allSharesOk" class="mrp-body-sm mrp-muted" data-test="save-hint">{{ t('Fix the phase percentages first — each expense must total 100%.') }}</span>
        </div>
    </AppLayout>
</template>
