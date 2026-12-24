<script setup>
/**
 * Components/PaymentTermsPicker.vue
 *
 * Cash / Installments / Loan / Customized — one component, used for
 * both Land's own payment terms (full, allowLoan) and each
 * Governmental Expense row's payment terms (compact, no loan option
 * — a small permit fee doesn't get bank-financed).
 *
 * `terms` is mutated directly (not a v-model emit) — it's a plain
 * reactive object living inside the parent's useForm() tree, so
 * direct mutation here is the same object the parent already tracks.
 * Deliberate, not an oversight: emitting a dozen+ granular update
 * events for this many fields would be pure boilerplate.
 *
 * `anchorMonth` is the real YYYY-MM calendar month that offset=0
 * resolves to for THIS picker instance. The caller resolves any
 * upstream chaining (e.g. Land's own picker is anchored to the
 * project start + land_purchase_month_offset, already resolved
 * before it reaches here) — this component only ever does one hop:
 * anchorMonth + this field's own offset.
 *
 * "See Payment Schedule" calls the live preview endpoint (reuses
 * InstallmentCollectionPlanScheduler/LoanEngine exactly as built —
 * nothing persisted, computed on demand, per the "compute live,
 * don't persist yet" decision).
 */
import { ref, watch } from 'vue';
import axios from 'axios';
import { monthLabel, addMonthsToYYYYMM } from '@/Utils/dateOffset';
import { LOAN_TYPES, loanType, ensureLoanDefaults, loanNote, monthText, rateStory } from '@/Utils/loanTypes';
import { useTranslate } from '@/composables/useTranslate';
import FormattedNumberInput from '@/Components/FormattedNumberInput.vue';
import SettingsModal from '@/Components/SettingsModal.vue';
import { problemText } from '@/Utils/serverProblem';

const props = defineProps({
    terms: { type: Object, required: true },
    anchorMonth: { type: String, default: null },
    totalAmount: { type: Number, default: 0 },
    installmentPlans: { type: Array, required: true },
    allowLoan: { type: Boolean, default: true },
    compact: { type: Boolean, default: false },
    // One drop-down for the payment method with its few boxes beside it on one line (used by the expense cards).
    selector: { type: Boolean, default: false },
    // Messages from the save, by field name (e.g. { loan_annual_rate: '…' }) — shown under the loan boxes.
    errors: { type: Object, default: () => ({}) },
    // The month a new payment row opens at (an expense of month 6 is first paid in month 6).
    firstMonth: { type: Number, default: 0 },
});

const { t } = useTranslate();

const MODES = [
    ['cash', 'Cash'],
    ['installments', 'Installments'],
    ['loan', 'Loan'],
    ['customized', 'Customized'],
].filter(([key]) => props.allowLoan || key !== 'loan');

// ── Loan: type, grace, steps and the bank's rate changes ──────────
// A land that was saved before these existed opens as an ordinary annuity loan.
ensureLoanDefaults(props.terms);
watch(() => props.terms.payment_mode, (mode) => { if (mode === 'loan') ensureLoanDefaults(props.terms); });

const chosenType = () => loanType(props.terms.loan_schedule_type);

function onLoanTypeChange() {
    const type = chosenType();
    // a grace type opens with a sensible grace; a type without grace or steps drops them
    if (type.grace && !Number(props.terms.loan_grace_months)) props.terms.loan_grace_months = 6;
    if (!type.grace) props.terms.loan_grace_months = 0;
    if (type.steps && !Number(props.terms.loan_step_pct)) props.terms.loan_step_pct = 5;
    if (!type.steps) props.terms.loan_step_pct = null;
    if (props.terms.loan_schedule_type === 'variable') props.terms.loan_payment_timing = 'end';
}

const loanStartMonth = () => addMonthsToYYYYMM(props.anchorMonth, props.terms.loan_disbursement_month_offset || 0);

function addRateChange() {
    ensureLoanDefaults(props.terms);
    const rows = props.terms.loan_rate_changes;
    // the next change starts a year after the last one (or after the loan starts)
    const last = rows.length ? rows[rows.length - 1].month : loanStartMonth();
    rows.push({ month: last ? addMonthsToYYYYMM(last, 12) : '', rate: props.terms.loan_annual_rate ?? null });
}

function removeRateChange(i) {
    props.terms.loan_rate_changes.splice(i, 1);
}

/** A change on or before the month the loan is paid out changes nothing — warn instead of silently ignoring it. */
const beforeLoan = (row) => !!row.month && !!loanStartMonth() && row.month <= loanStartMonth();

function addCustomRow() {
    if (!props.terms.customized_rows) props.terms.customized_rows = [];
    props.terms.customized_rows.push({ month_offset: props.firstMonth, percent: null, amount: 0 });
}

// The share of the amount each row stands for, remembered so that changing the price (digit by digit)
// moves the payments with it without losing precision.
const rowShares = new WeakMap();
const cents = (n) => Math.round(n * 100) / 100;

watch(() => [props.terms, props.totalAmount], ([terms, now], [oldTerms, before]) => {
    if (terms !== oldTerms) return;   // the box now shows another record: leave its figures alone
    (terms.customized_rows || []).forEach((row) => {
        if (before > 0 && !rowShares.has(row)) rowShares.set(row, Number(row.amount || 0) / before);
        if (now > 0 && rowShares.has(row)) {
            row.amount = cents(rowShares.get(row) * now);
            if (rowShares.get(row) > 0) row.percent = cents(rowShares.get(row) * 100);
        }
    });
});

const customSum = () => (props.terms.customized_rows || []).reduce((s, r) => s + Number(r.amount || 0), 0);
const customMatches = () => Math.abs(customSum() - Number(props.totalAmount || 0)) <= 1;

// Spread the whole amount over the rows in the same proportions they have now.
function fitCustomRows() {
    const sum = customSum();
    const total = Number(props.totalAmount || 0);
    if (sum <= 0 || total <= 0) return;
    const rows = props.terms.customized_rows;
    let given = 0;
    rows.forEach((row, i) => {
        rowShares.delete(row);
        row.amount = i === rows.length - 1 ? cents(total - given) : cents((Number(row.amount || 0) * total) / sum);
        row.percent = cents((row.amount / total) * 100);
        given = cents(given + row.amount);
    });
}

function removeCustomRow(i) {
    props.terms.customized_rows.splice(i, 1);
}

function onCustomPercentInput(row) {
    rowShares.delete(row);
    if (row.percent !== null && row.percent !== '' && props.totalAmount) {
        row.amount = Math.round((props.totalAmount * Number(row.percent) / 100) * 100) / 100;
    }
}

function onCustomAmountInput(row, value) {
    rowShares.delete(row);
    row.amount = value;
    if (props.totalAmount) {
        row.percent = Math.round((Number(value) / props.totalAmount * 100) * 100) / 100;
    }
}

function downPaymentAmount() {
    if (!props.terms.loan_down_payment_percent || !props.totalAmount) return 0;
    return Math.round(props.totalAmount * Number(props.terms.loan_down_payment_percent) / 100 * 100) / 100;
}

function loanAmountPreview() {
    return Math.max(0, (props.totalAmount || 0) - downPaymentAmount());
}

// ── See Payment Schedule ────────────────────────────────────────
const scheduleOpen = ref(false);
const scheduleLoading = ref(false);
const scheduleRows = ref([]);
const scheduleError = ref('');

async function openSchedule() {
    scheduleOpen.value = true;
    scheduleLoading.value = true;
    scheduleRows.value = [];
    scheduleError.value = '';

    try {
        const res = await axios.post(route('payment-terms.preview'), {
            mode: props.terms.payment_mode,
            anchor_month: props.anchorMonth,
            total_amount: props.totalAmount,
            cash_month_offset: props.terms.cash_month_offset,
            installment_plan_id: props.terms.installment_plan_id,
            installment_start_month_offset: props.terms.installment_start_month_offset,
            loan_down_payment_percent: props.terms.loan_down_payment_percent,
            loan_annual_rate: props.terms.loan_annual_rate,
            loan_term_months: props.terms.loan_term_months,
            loan_installment_interval: props.terms.loan_installment_interval,
            loan_disbursement_month_offset: props.terms.loan_disbursement_month_offset,
            loan_schedule_type: props.terms.loan_schedule_type,
            loan_grace_months: props.terms.loan_grace_months,
            loan_step_pct: props.terms.loan_step_pct,
            loan_step_interval: props.terms.loan_step_interval,
            loan_payment_timing: props.terms.loan_payment_timing,
            loan_rate_changes: (props.terms.loan_rate_changes || []).filter((c) => c.month && c.rate !== null && c.rate !== ''),
            customized_rows: props.terms.customized_rows,
        });
        scheduleRows.value = res.data.rows;
    } catch (e) {
        scheduleError.value = problemText(e, t);
    } finally {
        scheduleLoading.value = false;
    }
}
</script>

<template>
    <div>
        <!-- Selector layout: method drop-down + the boxes it needs, all on one line -->
        <div v-if="selector" class="mrp-pt-line" data-test="pt-selector" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: var(--space-3); align-items: start;">
            <div class="mrp-form-group" style="margin-bottom: 0;">
                <label class="mrp-form-label">{{ t('Payment Terms') }}</label>
                <select v-model="terms.payment_mode" class="mrp-input mrp-select" data-test="pt-mode">
                    <option v-for="mode in MODES" :key="mode[0]" :value="mode[0]">{{ t(mode[1]) }}</option>
                </select>
            </div>
            <div v-if="terms.payment_mode === 'cash'" class="mrp-form-group" style="margin-bottom: 0;">
                <label class="mrp-form-label">{{ t('Payment Month (offset)') }} *</label>
                <input v-model.number="terms.cash_month_offset" type="number" min="0" class="mrp-input" />
                <p v-if="errors.cash_month_offset" class="mrp-form-error">{{ errors.cash_month_offset }}</p>
                <div><span class="mrp-computed-date">{{ monthLabel(anchorMonth, terms.cash_month_offset) }}</span></div>
            </div>
            <template v-else-if="terms.payment_mode === 'installments'">
                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Installment Plan') }} *</label>
                    <select v-model="terms.installment_plan_id" class="mrp-input mrp-select">
                        <option :value="null">{{ t('Select a plan') }}</option>
                        <option v-for="p in installmentPlans" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select>
                    <p v-if="errors.installment_plan_id" class="mrp-form-error">{{ errors.installment_plan_id }}</p>
                </div>
                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Starting Month (offset)') }} *</label>
                    <input v-model.number="terms.installment_start_month_offset" type="number" min="0" class="mrp-input" />
                    <p v-if="errors.installment_start_month_offset" class="mrp-form-error">{{ errors.installment_start_month_offset }}</p>
                    <div><span class="mrp-computed-date">{{ monthLabel(anchorMonth, terms.installment_start_month_offset) }}</span></div>
                </div>
            </template>
            <div v-if="terms.payment_mode !== 'cash'" class="mrp-form-group" style="margin-bottom: 0;">
                <label class="mrp-form-label">&nbsp;</label>
                <button type="button" class="mrp-btn mrp-btn--outline" data-test="pt-schedule" @click="openSchedule">
                    <i class="ti ti-calendar-stats" aria-hidden="true"></i> {{ t('See Payment Schedule') }}
                </button>
            </div>
        </div>

        <div v-if="!selector" style="display: flex; gap: var(--space-2); margin-bottom: var(--space-3); flex-wrap: wrap; align-items: center;">
            <label
                v-for="mode in MODES" :key="mode[0]"
                class="mrp-btn" :class="[terms.payment_mode === mode[0] ? 'mrp-btn--primary' : 'mrp-btn--outline', compact ? 'mrp-btn--sm' : '']"
                style="cursor: pointer;"
            >
                <input type="radio" :value="mode[0]" v-model="terms.payment_mode" style="display: none;" />
                {{ t(mode[1]) }}
            </label>

            <button
                v-if="terms.payment_mode !== 'cash'"
                type="button" class="mrp-btn mrp-btn--outline" :class="compact ? 'mrp-btn--sm' : ''"
                style="margin-inline-start: auto;" data-test="pt-schedule"
                @click="openSchedule"
            >
                <i class="ti ti-calendar-stats" aria-hidden="true"></i> {{ t('See Payment Schedule') }}
            </button>
        </div>

        <!-- Cash -->
        <div v-if="!selector && terms.payment_mode === 'cash'" :class="compact ? '' : 'mrp-form-grid-3'">
            <div class="mrp-form-group" style="margin-bottom: 0;">
                <label class="mrp-form-label">{{ t('Payment Month (offset)') }} *</label>
                <input v-model.number="terms.cash_month_offset" type="number" min="0" class="mrp-input" :style="compact ? 'width: 90px;' : ''" />
                <p v-if="errors.cash_month_offset" class="mrp-form-error">{{ errors.cash_month_offset }}</p>
                <div><span class="mrp-computed-date">{{ monthLabel(anchorMonth, terms.cash_month_offset) }}</span></div>
            </div>
        </div>

        <!-- Installments -->
        <div v-else-if="!selector && terms.payment_mode === 'installments'" :class="compact ? '' : 'mrp-form-grid-3'">
            <div class="mrp-form-group" :style="compact ? 'display: inline-block; margin-inline-end: var(--space-2);' : ''">
                <label class="mrp-form-label">{{ t('Installment Plan') }} *</label>
                <select v-model="terms.installment_plan_id" class="mrp-input mrp-select" :style="compact ? 'width: 140px;' : ''">
                    <option :value="null">{{ t('Select a plan') }}</option>
                    <option v-for="p in installmentPlans" :key="p.id" :value="p.id">{{ p.name }}</option>
                </select>
                <p v-if="errors.installment_plan_id" class="mrp-form-error">{{ errors.installment_plan_id }}</p>
            </div>
            <div class="mrp-form-group" style="margin-bottom: 0;" :style="compact ? 'display: inline-block;' : ''">
                <label class="mrp-form-label">{{ t('Starting Month (offset)') }} *</label>
                <input v-model.number="terms.installment_start_month_offset" type="number" min="0" class="mrp-input" :style="compact ? 'width: 90px;' : ''" />
                <p v-if="errors.installment_start_month_offset" class="mrp-form-error">{{ errors.installment_start_month_offset }}</p>
                <div><span class="mrp-computed-date">{{ monthLabel(anchorMonth, terms.installment_start_month_offset) }}</span></div>
            </div>
        </div>

        <!-- Loan -->
        <div v-else-if="!selector && terms.payment_mode === 'loan'" data-test="pt-loan">
        <div class="mrp-form-grid-4">
            <div class="mrp-form-group">
                <label class="mrp-form-label">{{ t('Down Payment % of Land') }} *</label>
                <input v-model.number="terms.loan_down_payment_percent" type="number" step="0.01" min="0" max="100" class="mrp-input" />
                <p v-if="errors.loan_down_payment_percent" class="mrp-form-error">{{ errors.loan_down_payment_percent }}</p>
            </div>
            <div class="mrp-form-group">
                <label class="mrp-form-label">{{ t('Down Payment Amount') }} <span class="mrp-muted">({{ t('auto') }})</span></label>
                <div class="mrp-input" style="background: var(--mrp-surface-alt); color: var(--mrp-text-secondary);">{{ downPaymentAmount().toLocaleString('en-US') }}</div>
            </div>
            <div class="mrp-form-group">
                <label class="mrp-form-label">{{ t('Loan Amount') }} <span class="mrp-muted">({{ t('auto') }})</span></label>
                <div class="mrp-input" style="background: var(--mrp-surface-alt); color: var(--mrp-primary); font-weight: 600;">{{ loanAmountPreview().toLocaleString('en-US') }}</div>
            </div>
            <div class="mrp-form-group">
                <label class="mrp-form-label">{{ t('Annual Interest Rate %') }} *</label>
                <input v-model.number="terms.loan_annual_rate" type="number" step="0.01" min="0" class="mrp-input" />
                <p v-if="errors.loan_annual_rate" class="mrp-form-error">{{ errors.loan_annual_rate }}</p>
            </div>
            <div class="mrp-form-group">
                <label class="mrp-form-label">{{ t('Term (months)') }} *</label>
                <input v-model.number="terms.loan_term_months" type="number" min="1" max="600" class="mrp-input" />
                <p v-if="errors.loan_term_months" class="mrp-form-error">{{ errors.loan_term_months }}</p>
            </div>
            <div class="mrp-form-group">
                <label class="mrp-form-label">{{ t('Installment Interval') }} *</label>
                <select v-model="terms.loan_installment_interval" class="mrp-input mrp-select">
                    <option value="monthly">{{ t('Monthly') }}</option>
                    <option value="quarterly">{{ t('Quarterly') }}</option>
                    <option value="semi_annual">{{ t('Semi-Annual') }}</option>
                </select>
            </div>
            <div class="mrp-form-group" style="margin-bottom: 0;">
                <label class="mrp-form-label">{{ t('Disbursement Month (offset)') }} *</label>
                <input v-model.number="terms.loan_disbursement_month_offset" type="number" min="0" class="mrp-input" />
                <p v-if="errors.loan_disbursement_month_offset" class="mrp-form-error">{{ errors.loan_disbursement_month_offset }}</p>
                <div><span class="mrp-computed-date">{{ monthLabel(anchorMonth, terms.loan_disbursement_month_offset) }}</span></div>
            </div>
        </div>

        <!-- Loan type: the same types as the Loan Calculator -->
        <div class="lt-type" data-test="loan-type-box">
            <div class="mrp-form-grid-4">
                <div class="mrp-form-group" style="grid-column: span 2;">
                    <label class="mrp-form-label">{{ t('Loan Type') }} *</label>
                    <select v-model="terms.loan_schedule_type" class="mrp-input mrp-select" data-test="loan-type" @change="onLoanTypeChange">
                        <option v-for="ty in LOAN_TYPES" :key="ty.value" :value="ty.value">{{ t(ty.label) }}</option>
                    </select>
                    <p class="mrp-body-sm lt-desc" data-test="loan-type-desc">{{ t(chosenType().desc) }}</p>
                </div>
                <div v-if="chosenType().grace" class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Grace Period (months)') }} *</label>
                    <input v-model.number="terms.loan_grace_months" type="number" min="1" class="mrp-input" data-test="loan-grace" />
                    <p v-if="errors.loan_grace_months" class="mrp-form-error">{{ errors.loan_grace_months }}</p>
                </div>
                <div v-if="chosenType().steps" class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Step %') }} *</label>
                    <input v-model.number="terms.loan_step_pct" type="number" step="0.01" min="0" max="100" class="mrp-input" data-test="loan-step-pct" />
                    <p v-if="errors.loan_step_pct" class="mrp-form-error">{{ errors.loan_step_pct }}</p>
                </div>
                <div v-if="chosenType().steps" class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Step Every') }} *</label>
                    <select v-model="terms.loan_step_interval" class="mrp-input mrp-select" data-test="loan-step-interval">
                        <option value="quarterly">{{ t('Quarter') }}</option>
                        <option value="semi_annual">{{ t('Half-year') }}</option>
                        <option value="annual">{{ t('Year') }}</option>
                    </select>
                </div>
                <div v-if="terms.loan_schedule_type !== 'variable'" class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Installment Paid') }}</label>
                    <select v-model="terms.loan_payment_timing" class="mrp-input mrp-select" data-test="loan-timing">
                        <option value="end">{{ t('At the end of the period') }}</option>
                        <option value="begin">{{ t('At the start of the period') }}</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Borrowing rate changes: the bank changes the rate during the loan -->
        <div class="lt-rates" data-test="rate-changes">
            <div class="lt-rates-head">
                <div>
                    <p class="mrp-form-label" style="margin: 0;">{{ t('Borrowing Rate Changes') }}</p>
                    <p class="mrp-body-sm lt-desc">{{ t('When the bank changes the rate, add the month and the new rate. The loan is recalculated from that month.') }}</p>
                </div>
                <button type="button" class="mrp-btn mrp-btn--outline mrp-btn--sm" data-test="rate-add" @click="addRateChange">
                    <i class="ti ti-plus" aria-hidden="true"></i> {{ t('Add Rate Change') }}
                </button>
            </div>

            <div v-if="!(terms.loan_rate_changes || []).length" class="mrp-body-sm lt-desc" data-test="rate-none">
                {{ t('No change — the rate above stays for the whole loan.') }}
            </div>

            <div v-for="(row, i) in (terms.loan_rate_changes || [])" :key="i" class="lt-rate-row" data-test="rate-row">
                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('From Month') }}</label>
                    <input v-model="row.month" type="month" class="mrp-input" data-test="rate-month" />
                    <p v-if="errors['loan_rate_changes.' + i + '.month']" class="mrp-form-error" data-test="rate-month-error">{{ errors['loan_rate_changes.' + i + '.month'] }}</p>
                    <p v-else-if="beforeLoan(row)" class="mrp-form-error" data-test="rate-before">{{ t('This is before the loan starts, so it is not used.') }}</p>
                </div>
                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('New Annual Rate %') }}</label>
                    <input v-model.number="row.rate" type="number" step="0.01" min="0" max="100" class="mrp-input" data-test="rate-value" />
                    <p v-if="errors['loan_rate_changes.' + i + '.rate']" class="mrp-form-error" data-test="rate-value-error">{{ errors['loan_rate_changes.' + i + '.rate'] }}</p>
                </div>
                <button type="button" class="mrp-icon-btn mrp-icon-btn--danger" :title="t('Remove')" data-test="rate-remove" @click="removeRateChange(i)">
                    <i class="ti ti-trash" aria-hidden="true"></i>
                </button>
            </div>

            <p v-if="rateStory(terms.loan_annual_rate, terms.loan_rate_changes).steps.length" class="mrp-body-sm lt-story" data-test="rate-story">
                {{ Number(terms.loan_annual_rate || 0) }}% {{ t('from the start') }}<template v-for="st in rateStory(terms.loan_annual_rate, terms.loan_rate_changes).steps" :key="st.month">, {{ t('then') }} {{ st.rate }}% {{ t('from') }} {{ st.month }}</template>
            </p>
            <p v-if="errors.loan_rate_changes" class="mrp-form-error">{{ errors.loan_rate_changes }}</p>
        </div>
        </div>

        <!-- Customized -->
        <div v-else-if="terms.payment_mode === 'customized'" :style="selector ? 'margin-top: var(--space-3);' : ''">
            <div class="mrp-table-wrap">
                <div class="mrp-table-scroll">
                    <table class="mrp-table mrp-table--compact" style="table-layout: fixed; width: 100%;">
                        <colgroup>
                            <col style="width: 110px;" />
                            <col style="width: 90px;" />
                            <col style="width: 100px;" />
                            <col style="width: 140px;" />
                            <col style="width: 44px;" />
                        </colgroup>
                        <thead>
                            <tr>
                                <th class="mrp-table-num">{{ t('Month (offset)') }}</th>
                                <th>{{ t('Date') }}</th>
                                <th class="mrp-table-num">{{ t('Payment %') }}</th>
                                <th class="mrp-table-num">{{ t('Payment Amount') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, i) in (terms.customized_rows || [])" :key="i">
                                <td class="mrp-table-num"><input v-model.number="row.month_offset" type="number" min="0" class="mrp-input" />
                                    <p v-if="errors['customized_rows.' + i + '.month_offset']" class="mrp-form-error">{{ errors['customized_rows.' + i + '.month_offset'] }}</p></td>
                                <td><span class="mrp-computed-date">{{ monthLabel(anchorMonth, row.month_offset) }}</span></td>
                                <td class="mrp-table-num"><input v-model.number="row.percent" type="number" step="0.01" min="0" max="100" class="mrp-input" @input="onCustomPercentInput(row)" />
                                    <p v-if="errors['customized_rows.' + i + '.percent']" class="mrp-form-error">{{ errors['customized_rows.' + i + '.percent'] }}</p></td>
                                <td class="mrp-table-num"><FormattedNumberInput :model-value="row.amount" @update:modelValue="(v) => onCustomAmountInput(row, v)" /></td>
                                <td>
                                    <button type="button" class="mrp-icon-btn mrp-icon-btn--danger" :title="t('Remove')" @click="removeCustomRow(i)">
                                        <i class="ti ti-trash" aria-hidden="true"></i>
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <button type="button" class="mrp-link-btn" style="margin-top: var(--space-2);" @click="addCustomRow">
                + {{ t('Add Payment Row') }}
            </button>
            <p
                v-if="(terms.customized_rows || []).length"
                :class="customMatches() ? 'mrp-muted' : 'mrp-form-error'"
                style="margin-top: var(--space-2);"
                data-test="custom-total"
            >
                {{ t('Payments total :sum of :total', { sum: customSum().toLocaleString('en-US'), total: Number(totalAmount || 0).toLocaleString('en-US') }) }}
                <button v-if="!customMatches() && customSum() > 0 && totalAmount > 0" type="button" class="mrp-link-btn" data-test="custom-fit" @click="fitCustomRows">
                    {{ t('Fit to the full amount') }}
                </button>
            </p>
            <p v-if="errors.customized_rows && !customMatches()" class="mrp-form-error" data-test="custom-error">{{ errors.customized_rows }}</p>
        </div>

        <SettingsModal :show="scheduleOpen" :title="t('Payment Schedule')" @close="scheduleOpen = false">
            <div v-if="scheduleLoading" class="mrp-body-sm mrp-muted">{{ t('Loading…') }}</div>
            <p v-else-if="scheduleError" class="mrp-form-error" data-test="schedule-error">{{ scheduleError }}</p>
            <div v-else-if="scheduleRows.length === 0" class="mrp-body-sm mrp-muted">{{ t('Nothing to show yet — fill in the terms above first.') }}</div>
            <div v-else class="mrp-table-wrap">
                <div class="mrp-table-scroll">
                    <table class="mrp-table mrp-table--compact">
                        <thead>
                            <tr>
                                <th>{{ t('Date') }}</th>
                                <th>{{ t('Description') }}</th>
                                <th class="mrp-table-num">{{ t('Amount') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, i) in scheduleRows" :key="i">
                                <td>{{ row.date }}</td>
                                <td class="mrp-muted">{{ loanNote(row.label, t) }}</td>
                                <td class="mrp-table-num">{{ Number(row.amount).toLocaleString('en-US') }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <template #footer>
                <button type="button" class="mrp-btn mrp-btn--outline" @click="scheduleOpen = false">{{ t('Close') }}</button>
            </template>
        </SettingsModal>
    </div>
</template>

<style scoped>
/* Loan type + the bank's rate changes (Land Cost → Loan) */
.lt-type,
.lt-rates {
    margin-top: var(--space-3);
}
.lt-rates {
    border: 1px solid var(--mrp-border);
    border-radius: var(--radius-md);
    background: var(--mrp-surface-alt);
    padding: var(--space-3);
}
.lt-rates-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: var(--space-3);
    flex-wrap: wrap;
    margin-bottom: var(--space-2);
}
.lt-desc {
    color: var(--mrp-text-secondary);
    margin: var(--space-1) 0 0;
}
.lt-rate-row {
    display: grid;
    grid-template-columns: minmax(140px, 1fr) minmax(140px, 1fr) auto;
    gap: var(--space-3);
    align-items: end;
    margin-top: var(--space-2);
}
.lt-story {
    margin: var(--space-3) 0 0;
    color: var(--mrp-text-primary);
    font-weight: 600;
}
@media (max-width: 520px) {
    .lt-rate-row { grid-template-columns: 1fr 1fr auto; }
}
</style>
