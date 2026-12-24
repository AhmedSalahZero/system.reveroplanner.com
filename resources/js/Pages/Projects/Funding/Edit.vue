<script setup>
/**
 * Projects/Funding/Edit.vue
 *
 * Funding — how the money the project needs is covered:
 *
 *   1. What does the project need?   the PEAK FUNDING NEED, worked out by the server from the cash of
 *                                    the study (the deepest the cash goes below zero)
 *   2. How is it covered?            the loan % of the need (the equity is calculated: what is left plus the
 *                                    loan interest), a cushion % added to the equity and kept in the bank
 *   3. The development loan          the same loan types and boxes as the land loan
 *   4. The cash, period by period    Monthly / Quarterly / Annually
 *
 * The numbers are worked out by the server (FundingEngine) — the same ones the Results will use — and
 * refresh a moment after the user stops typing. Months are typed as numbers; the page shows the real
 * date (mm/yyyy) next to them.
 */
import { computed, ref, watch, onBeforeUnmount } from 'vue';
import axios from 'axios';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import { fmt } from '@/Utils/salesPlan';
import { monthLabel, addMonthsToYYYYMM } from '@/Utils/dateOffset';
import { LOAN_TYPES, loanType } from '@/Utils/loanTypes';
import { rowTotal } from '@/Utils/financeFormat';
import FinancialTable from '@/Components/FinancialTable.vue';
import PeriodChart from '@/Components/PeriodChart.vue';
import { VIEWS, extraFrom, groupSeries, fundingForm, fundingPayload } from '@/Utils/funding';
import { useTranslate } from '@/composables/useTranslate';
import { problemText } from '@/Utils/serverProblem';
import StaleNumbers from '@/Components/StaleNumbers.vue';

const props = defineProps({
    project: { type: Object, required: true },
    settings: { type: Object, required: true },
    saved: { type: Boolean, default: false },
    funding: { type: Object, required: true },
    sectionStatus: { type: Object, default: () => ({}) },
});

const { t } = useTranslate();

const form = useForm(fundingForm(props.settings));
const f = ref(props.funding);
const view = ref('annual');

const cur$ = computed(() => props.project.currency);
const start = computed(() => props.project.start_month);
// what the live preview refused, shown while typing; Save shows its own messages
const previewErrors = ref({});
const err = (field) => form.errors[field] || previewErrors.value[field]?.[0];

// ── Live numbers from the server ─────────────────────────────────
let timer = null;
let ticket = 0;

function schedule() {
    clearTimeout(timer);
    timer = setTimeout(refresh, 400);
}

const stale = ref('');        // why the last change is not in the numbers
async function refresh() {
    const mine = ++ticket;
    try {
        const res = await axios.post(route('projects.funding.preview', props.project.id), fundingPayload(form));
        if (mine === ticket && res?.data) {
            f.value = res.data;
            stale.value = '';
            previewErrors.value = {};
            form.clearErrors('loan_grace_months', 'loan_step_pct');
        }
    } catch (e) {
        // A half-typed value can be refused by the server; the last good numbers stay on screen.
        if (mine !== ticket) return;
        previewErrors.value = e?.response?.data?.errors || {};
        stale.value = problemText(e, t);
    }
}

watch(() => JSON.stringify(fundingPayload(form)), (now, before) => { if (before && now !== before) schedule(); });
onBeforeUnmount(() => clearTimeout(timer));

// ── 1. The need ──────────────────────────────────────────────────
const noNeed = computed(() => !(f.value.need > 0));
const needDate = computed(() => (f.value.peak_month === null || f.value.peak_month === undefined ? '—' : monthLabel(start.value, f.value.peak_month)));
const moreForInterest = computed(() => Math.max(0, (f.value.need || 0) - (f.value.need_before_loan || 0)));

// ── 2. The split ─────────────────────────────────────────────────
const equityShare = computed(() => f.value.equity_share ?? (100 - (Number(form.loan_percent) || 0)));
const loanShare = computed(() => f.value.loan_share ?? (Number(form.loan_percent) || 0));
const gap = computed(() => f.value.gap || 0);
const short = computed(() => (f.value.short_months || []).length);
const firstShort = computed(() => (short.value ? monthLabel(start.value, f.value.short_months[0]) : ''));

// ── 3. The loan ──────────────────────────────────────────────────
const chosenType = computed(() => loanType(form.loan_schedule_type));
const loanStart = computed(() => addMonthsToYYYYMM(start.value, Number(form.loan_disbursement_month_offset) || 0));

function onLoanTypeChange() {
    const ty = chosenType.value;
    if (ty.grace && !Number(form.loan_grace_months)) form.loan_grace_months = 6;
    if (!ty.grace) form.loan_grace_months = 0;
    if (ty.steps && !Number(form.loan_step_pct)) form.loan_step_pct = 5;
    if (!ty.steps) form.loan_step_pct = null;
    if (form.loan_schedule_type === 'variable') form.loan_payment_timing = 'end';
}

function addRateChange() {
    const rows = form.loan_rate_changes;
    const last = rows.length ? rows[rows.length - 1].month : loanStart.value;
    rows.push({ month: last ? addMonthsToYYYYMM(last, 12) : '', rate: form.loan_annual_rate ?? null });
}
function removeRateChange(i) { form.loan_rate_changes.splice(i, 1); }

// ── 4. The cash, period by period ────────────────────────────────
const m = computed(() => f.value.monthly || {});
const ROWS = [
    { key: 'operating', label: 'Project cash before funding', how: 'sum', kind: 'line', signal: true },
    { key: 'equity_in', label: 'Equity paid in', how: 'sum', kind: 'line' },
    { key: 'loan_draw', label: 'Loan paid out by the bank', how: 'sum', kind: 'line' },
    { key: 'interest_paid', label: 'Loan interest paid', how: 'sum', kind: 'line', neg: true },
    { key: 'loan_principal', label: 'Loan repaid', how: 'sum', kind: 'line', neg: true },
    { key: 'cash', label: 'Cash in the bank at the end', how: 'end', kind: 'total', signal: true },
    { key: 'loan_balance', label: 'Development loan owed at the end', how: 'end', kind: 'balance' },
    { key: 'total_debt', label: 'All loans owed at the end (with the land loan)', how: 'end', kind: 'balance' },
];
const periods = computed(() => groupSeries(start.value, m.value.cash || [], view.value, 'end').map((p) => p.label));
const extra = computed(() => extraFrom(start.value, (m.value.cash || []).length, Number(props.project.duration_months), view.value));
const table = computed(() => ROWS.map((r) => {
    const raw = (m.value[r.key] || []).map((v) => (r.neg ? -v : v));
    return {
        key: r.key, label: t(r.label), kind: r.kind, signal: !!r.signal,
        values: groupSeries(start.value, raw, view.value, r.how).map((p) => p.value),
        total: rowTotal(raw, r.how),
    };
}));

// the picture: when the equity and the loan come in, and the cash in the bank
const chart = computed(() => {
    const by = (key, how) => groupSeries(start.value, m.value[key] || [], view.value, how).map((p) => p.value);
    return [
        { key: 'equity', label: t('Equity paid in'), type: 'bar', tone: 'primary', values: by('equity_in', 'sum') },
        { key: 'loan', label: t('Loan paid out by the bank'), type: 'bar', tone: 'amber', values: by('loan_draw', 'sum') },
        { key: 'cash', label: t('Cash in the bank at the end'), type: 'line', tone: 'teal', values: by('cash', 'end') },
    ];
});

// ── Save ─────────────────────────────────────────────────────────
function submit() {
    form.transform(() => fundingPayload(form)).put(route('projects.funding.update', props.project.id));
}
</script>

<template>
    <Head :title="t('Funding')" />

    <AppLayout>
        <template #header>
            <Link :href="route('projects.edit', project.id)" class="mrp-header-back">
                ← {{ project.name }}
            </Link>
            <h1 class="mrp-header-title">{{ t('Funding') }}</h1>
            <p class="mrp-header-sub">{{ t('How much money the project needs, and how the owners and the bank cover it.') }}</p>
        </template>

        <ProjectNav :project="project" active="funding" :section-status="sectionStatus" />

        <StaleNumbers :problem="stale" />

        <div class="fd-kpis" data-test="summary">
            <div class="mrp-card fd-kpi">
                <p class="mrp-body-sm fd-kpi__label">{{ t('Peak funding need') }}</p>
                <p class="mrp-num fd-kpi__value" data-test="kpi-need">{{ fmt(f.need) }}</p>
                <p class="mrp-body-sm fd-note" data-test="kpi-need-sub">{{ cur$ }} · <template v-if="noNeed">{{ t('the project never runs short of cash') }}</template><template v-else>{{ t('at its deepest in :date', { date: needDate }) }}</template></p>
            </div>
            <div class="mrp-card fd-kpi">
                <p class="mrp-body-sm fd-kpi__label">{{ t('Equity') }} ({{ fmt(equityShare, 2) }}%)</p>
                <p class="mrp-num fd-kpi__value" data-test="kpi-equity">{{ fmt(f.equity) }}</p>
                <p class="mrp-body-sm fd-note">{{ cur$ }} · {{ t('+ cushion :n', { n: fmt(f.cushion) }) }}</p>
            </div>
            <div class="mrp-card fd-kpi">
                <p class="mrp-body-sm fd-kpi__label">{{ t('Development loan') }} ({{ fmt(loanShare, 2) }}%)</p>
                <p class="mrp-num fd-kpi__value" data-test="kpi-loan">{{ fmt(f.loan) }}</p>
                <p class="mrp-body-sm fd-note">{{ cur$ }} · {{ t('interest :n', { n: fmt(f.interest_total) }) }}</p>
            </div>
            <div class="mrp-card fd-kpi">
                <p class="mrp-body-sm fd-kpi__label">{{ t('Funding gap') }}</p>
                <p class="mrp-num fd-kpi__value" :class="{ 'fd-bad': gap > 0 }" data-test="kpi-gap">{{ fmt(gap) }}</p>
                <p class="mrp-body-sm fd-note">{{ cur$ }} · <template v-if="gap > 0">{{ t('not covered yet') }}</template><template v-else>{{ t('fully covered') }}</template></p>
            </div>
        </div>

        <div v-if="short > 0" class="mrp-alert mrp-alert--warning fd-alert" data-test="short-warning">
            <i class="ti ti-alert-triangle mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body">
                <p class="mrp-alert__message">{{ t('The cash runs short in :n months, from :date. Pay the equity in earlier or draw the loan earlier.', { n: short, date: firstShort }) }}</p>
            </div>
        </div>

        <div v-if="!f.converged" class="mrp-alert mrp-alert--info fd-alert" data-test="not-settled">
            <i class="ti ti-info-circle mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body">
                <p class="mrp-alert__message">{{ t('The loan interest did not settle after :n rounds. The figures are close but not exact.', { n: f.rounds }) }}</p>
            </div>
        </div>

        <!-- 1 + 2. THE NEED AND HOW IT IS COVERED -->
        <div class="mrp-card mrp-form-section fd-card" data-test="card-split">
            <div class="fd-card__head">
                <span class="fd-step">1</span>
                <div>
                    <p class="mrp-form-section__title">{{ t('How is the need covered?') }}</p>
                    <p class="mrp-body-sm fd-note">{{ t('Choose how much of the need the bank lends. The owners pay the rest as equity, plus the loan interest, so there is never a funding gap.') }}</p>
                </div>
            </div>

            <div v-if="moreForInterest > 0" class="mrp-body-sm fd-note" data-test="interest-note">
                {{ t('The project needs :a before the loan. The loan interest and repayments before the sales come in add :b, which the equity pays, so the need is :c.', { a: fmt(f.need_before_loan), b: fmt(moreForInterest), c: fmt(f.need) }) }}
            </div>

            <div class="mrp-form-grid-4">
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Loan % of the need before the loan') }} *</label>
                    <input v-model.number="form.loan_percent" type="number" step="0.01" min="0" max="100" class="mrp-input" data-test="loan-pct" />
                    <p class="mrp-computed-date" data-test="loan-amount">= {{ fmt(f.loan) }} {{ cur$ }}</p>
                    <p v-if="err('loan_percent')" class="mrp-form-error">{{ err('loan_percent') }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Equity (calculated)') }}</label>
                    <p class="mrp-input fd-calc" data-test="equity-calc">{{ fmt(equityShare, 2) }}%</p>
                    <p class="mrp-computed-date" data-test="equity-amount">= {{ fmt(f.equity) }} {{ cur$ }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Cushion % of the need, on top of the equity') }} *</label>
                    <input v-model.number="form.cushion_percent" type="number" step="0.01" min="0" max="100" class="mrp-input" data-test="cushion-pct" />
                    <p class="mrp-computed-date" data-test="cushion-amount">= {{ fmt(f.cushion) }} {{ cur$ }}</p>
                    <p v-if="err('cushion_percent')" class="mrp-form-error">{{ err('cushion_percent') }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Equity can be paid in from month') }} *</label>
                    <input v-model.number="form.equity_month_offset" type="number" min="0" class="mrp-input" data-test="equity-month" />
                    <p class="mrp-computed-date">{{ monthLabel(start, form.equity_month_offset) }}</p>
                    <p v-if="err('equity_month_offset')" class="mrp-form-error">{{ err('equity_month_offset') }}</p>
                </div>
            </div>
            <p class="mrp-body-sm fd-note" data-test="how-note">{{ t('The money is paid in as it is needed, month by month: first the equity, until all of it is paid in, then the loan, month by month.') }}</p>
            <p v-if="f.equity_from !== null && f.equity_from !== undefined" class="mrp-body-sm fd-note" data-test="timing-note">
                {{ t('Equity is paid in from :a to :b.', { a: monthLabel(start, f.equity_from), b: monthLabel(start, f.equity_to) }) }}
                <template v-if="f.loan_from !== null && f.loan_from !== undefined">{{ t('The loan is drawn from :a to :b.', { a: monthLabel(start, f.loan_from), b: monthLabel(start, f.loan_to) }) }}</template>
            </p>
            <p class="mrp-body-sm fd-note">{{ t('The cushion is not spent: it stays in the bank as cash, a safety margin for cost overruns, slower sales or delays.') }}</p>
        </div>

        <!-- 3. THE LOAN -->
        <div class="mrp-card mrp-form-section fd-card" data-test="card-loan">
            <div class="fd-card__head">
                <span class="fd-step">2</span>
                <div>
                    <p class="mrp-form-section__title">{{ t('The development loan') }}</p>
                    <p class="mrp-body-sm fd-note">{{ t('The same loan types as the land loan and the Loan Calculator. The interest is worked out month by month and is part of the need.') }}</p>
                </div>
            </div>

            <div class="mrp-form-grid-4">
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Loan Amount') }} <span class="mrp-muted">({{ t('auto') }})</span></label>
                    <div class="mrp-input fd-auto" data-test="loan-auto">{{ fmt(f.loan) }}</div>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Annual Interest Rate %') }} *</label>
                    <input v-model.number="form.loan_annual_rate" type="number" step="0.01" min="0" class="mrp-input" data-test="loan-rate" />
                    <p v-if="err('loan_annual_rate')" class="mrp-form-error">{{ err('loan_annual_rate') }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Term (months)') }} *</label>
                    <input v-model.number="form.loan_term_months" type="number" min="1" class="mrp-input" data-test="loan-term" />
                    <p v-if="err('loan_term_months')" class="mrp-form-error">{{ err('loan_term_months') }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Installment Interval') }} *</label>
                    <select v-model="form.loan_installment_interval" class="mrp-input mrp-select" data-test="loan-interval">
                        <option value="monthly">{{ t('Monthly') }}</option>
                        <option value="quarterly">{{ t('Quarterly') }}</option>
                        <option value="semi_annual">{{ t('Semi-Annual') }}</option>
                    </select>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('The loan can be drawn from month') }} *</label>
                    <input v-model.number="form.loan_disbursement_month_offset" type="number" min="0" class="mrp-input" data-test="loan-month" />
                    <p class="mrp-computed-date">{{ monthLabel(start, form.loan_disbursement_month_offset) }}</p>
                    <p v-if="err('loan_disbursement_month_offset')" class="mrp-form-error">{{ err('loan_disbursement_month_offset') }}</p>
                </div>
                <div class="mrp-form-group" style="grid-column: span 2;">
                    <label class="mrp-form-label">{{ t('Loan Type') }} *</label>
                    <select v-model="form.loan_schedule_type" class="mrp-input mrp-select" data-test="loan-type" @change="onLoanTypeChange">
                        <option v-for="ty in LOAN_TYPES" :key="ty.value" :value="ty.value">{{ t(ty.label) }}</option>
                    </select>
                    <p class="mrp-body-sm fd-note" data-test="loan-type-desc">{{ t(chosenType.desc) }}</p>
                </div>
                <div v-if="chosenType.grace" class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Grace Period (months)') }} *</label>
                    <input v-model.number="form.loan_grace_months" type="number" min="1" class="mrp-input" data-test="loan-grace" />
                    <p v-if="err('loan_grace_months')" class="mrp-form-error">{{ err('loan_grace_months') }}</p>
                </div>
                <div v-if="chosenType.steps" class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Step %') }} *</label>
                    <input v-model.number="form.loan_step_pct" type="number" step="0.01" min="0" max="100" class="mrp-input" data-test="loan-step-pct" />
                    <p v-if="err('loan_step_pct')" class="mrp-form-error">{{ err('loan_step_pct') }}</p>
                </div>
                <div v-if="chosenType.steps" class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Step Every') }} *</label>
                    <select v-model="form.loan_step_interval" class="mrp-input mrp-select" data-test="loan-step-interval">
                        <option value="quarterly">{{ t('Quarter') }}</option>
                        <option value="semi_annual">{{ t('Half-year') }}</option>
                        <option value="annual">{{ t('Year') }}</option>
                    </select>
                </div>
                <div v-if="form.loan_schedule_type !== 'variable'" class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Installment Paid') }}</label>
                    <select v-model="form.loan_payment_timing" class="mrp-input mrp-select" data-test="loan-timing">
                        <option value="end">{{ t('At the end of the period') }}</option>
                        <option value="begin">{{ t('At the start of the period') }}</option>
                    </select>
                </div>
            </div>

            <div class="fd-rates" data-test="rate-changes">
                <div class="fd-rates__head">
                    <div>
                        <p class="mrp-form-label" style="margin: 0;">{{ t('Borrowing Rate Changes') }}</p>
                        <p class="mrp-body-sm fd-note">{{ t('When the bank changes the rate, add the month and the new rate. The loan is recalculated from that month.') }}</p>
                    </div>
                    <button type="button" class="mrp-btn mrp-btn--outline mrp-btn--sm" data-test="rate-add" @click="addRateChange">
                        <i class="ti ti-plus" aria-hidden="true"></i> {{ t('Add Rate Change') }}
                    </button>
                </div>
                <div v-for="(row, i) in form.loan_rate_changes" :key="i" class="fd-rate-row" data-test="rate-row">
                    <div>
                    <input v-model="row.month" type="month" class="mrp-input" data-test="rate-month" :aria-label="t('Month')" />
                    <p v-if="err('loan_rate_changes.' + i + '.month')" class="mrp-form-error">{{ err('loan_rate_changes.' + i + '.month') }}</p>
                    </div>
                    <div>
                    <input v-model.number="row.rate" type="number" step="0.01" min="0" class="mrp-input" data-test="rate-value" :aria-label="t('New rate %')" />
                    <p v-if="err('loan_rate_changes.' + i + '.rate')" class="mrp-form-error">{{ err('loan_rate_changes.' + i + '.rate') }}</p>
                    </div>
                    <button type="button" class="mrp-btn mrp-btn--outline mrp-btn--sm" data-test="rate-remove" :aria-label="t('Remove')" @click="removeRateChange(i)">
                        <i class="ti ti-trash" aria-hidden="true"></i>
                    </button>
                </div>
            </div>
            <p v-if="f.capitalised_in_loan > 0" class="mrp-body-sm fd-note" data-test="capitalised-note">
                {{ t(':n of the interest is added to the loan during the grace period and repaid later.', { n: fmt(f.capitalised_in_loan) }) }}
            </p>
        </div>

        <!-- 4. THE CASH PERIOD BY PERIOD -->
        <div class="mrp-card fd-card" data-test="card-cash">
            <div class="fd-card__head">
                <span class="fd-step">3</span>
                <div class="fd-grow">
                    <p class="mrp-form-section__title">{{ t('The cash, period by period') }}</p>
                    <p class="mrp-body-sm fd-note">{{ t('What the bank account looks like with this funding. Years are calendar years.') }}</p>
                </div>
                <div class="fd-views" role="group" :aria-label="t('Show by')">
                    <button
                        v-for="v in VIEWS" :key="v.key" type="button" class="mrp-btn mrp-btn--sm" :class="view === v.key ? 'mrp-btn--primary' : 'mrp-btn--outline'"
                        :data-test="'view-' + v.key" @click="view = v.key"
                    >{{ t(v.label) }}</button>
                </div>
            </div>

            <PeriodChart :labels="periods" :series="chart" class="fd-chart" />
            <FinancialTable :extra-from="extra" :periods="periods" :rows="table" :currency="cur$" :label="t('Funding')" storage-key="mrp.funding.unit" />
            <p class="mrp-body-sm fd-note">{{ t('Not counted yet: the running cost of rented units.') }}</p>
        </div>

        <div class="fd-actions">
            <button type="button" class="mrp-btn mrp-btn--primary" :disabled="form.processing" data-test="save" @click="submit">
                <i class="ti ti-device-floppy" aria-hidden="true"></i> {{ t('Save Funding') }}
            </button>
        </div>
    </AppLayout>
</template>

<style scoped>
.fd-calc { display: flex; align-items: center; margin: 0; background: var(--mrp-table-head-bg); font-weight: 600; }
.fd-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: var(--space-4); margin-bottom: var(--space-4); }
.fd-kpi { padding: var(--space-4); }
.fd-kpi__label { margin: 0; color: var(--mrp-text-secondary); }
.fd-kpi__value { margin: var(--space-1) 0; font-size: 1.5rem; font-weight: 600; }
.fd-note { color: var(--mrp-text-secondary); margin: var(--space-1) 0; }
.fd-chart { margin-bottom: var(--space-4); }
.fd-bad { color: var(--mrp-danger, #b42318); }
.fd-alert { margin-bottom: var(--space-4); }
.fd-card { margin-bottom: var(--space-4); }
.fd-card__head { display: flex; gap: var(--space-3); align-items: flex-start; margin-bottom: var(--space-3); }
.fd-grow { flex: 1; }
.fd-step { flex: none; width: 1.75rem; height: 1.75rem; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; background: var(--mrp-primary); color: #fff; font-weight: 600; }
.fd-auto { background: var(--mrp-surface-alt); color: var(--mrp-primary); font-weight: 600; }
.fd-rates { margin-top: var(--space-3); }
.fd-rates__head { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-3); align-items: flex-start; }
.fd-rate-row { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto; gap: var(--space-2); margin-top: var(--space-2); }
.fd-views { display: flex; gap: var(--space-2); }
.fd-actions { display: flex; justify-content: flex-end; margin: var(--space-4) 0; }
@media (max-width: 900px) { .fd-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 560px) { .fd-kpis { grid-template-columns: minmax(0, 1fr); } .fd-card__head { flex-wrap: wrap; } }
</style>
