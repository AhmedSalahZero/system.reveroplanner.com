<script setup>
/**
 * Projects/Valuation/Edit.vue
 *
 * Valuation for the owners — the free cash flow to equity (FCFE) discounted at the cost of equity:
 *
 *   FCFE = the project's cash flow + loans drawn − loan interest and repayments − tax
 *   the loan is already inside it, so ONLY the cost of equity is used to discount (no WACC)
 *   units for sale: no terminal value · units kept for rent: net rent of the last 12 months ÷ cap rate
 *   the cushion the owners pay in comes back at the end · collections after the study ends are counted
 *
 * The user types two rates (cost of equity, cap rate). The numbers come from the server and are recalculated
 * while typing (nothing is saved until "Save"). Monthly / Quarterly / Annually (calendar years).
 */
import { keepSign } from '@/Utils/bidi';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import axios from 'axios';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import FinancialTable from '@/Components/FinancialTable.vue';
import PeriodChart from '@/Components/PeriodChart.vue';
import { fmt } from '@/Utils/salesPlan';
import { monthLabel } from '@/Utils/dateOffset';
import { VIEWS, extraFrom, groupSeries } from '@/Utils/funding';
import { nothingToGetBack, rowTotal } from '@/Utils/financeFormat';
import { useTranslate } from '@/composables/useTranslate';
import { problemText } from '@/Utils/serverProblem';
import StaleNumbers from '@/Components/StaleNumbers.vue';

const props = defineProps({
    project: { type: Object, required: true },
    rates: { type: Object, required: true },
    saved: { type: Boolean, default: false },
    valuation: { type: Object, required: true },
    loanPercent: { type: Number, default: 0 },
    fundingSaved: { type: Boolean, default: false },
    sectionStatus: { type: Object, default: () => ({}) },
});

const { t } = useTranslate();
const view = ref('annual');
const v = ref(props.valuation);
const form = useForm({ cost_of_equity: props.rates.cost_of_equity, cap_rate: props.rates.cap_rate });

const start = computed(() => props.project.start_month);
const cur$ = computed(() => props.project.currency);
const k = computed(() => v.value.kpis || {});
const rows = computed(() => v.value.rows || []);

// ── live numbers ─────────────────────────────────────────────────
let timer = null;
let ticket = 0;
const ratesNow = () => ({ cost_of_equity: Number(form.cost_of_equity) || 0, cap_rate: Number(form.cap_rate) || 0 });

const stale = ref('');        // why the last change is not in the numbers
async function refresh() {
    const mine = ++ticket;
    try {
        const res = await axios.post(route('projects.valuation.preview', props.project.id), ratesNow());
        if (mine === ticket && res?.data) { v.value = res.data; stale.value = ''; }
    } catch (e) {
        // A half-typed rate can be refused; the last good numbers stay on screen, and the page says so.
        if (mine === ticket) stale.value = problemText(e, t);
    }
}
watch(() => JSON.stringify(ratesNow()), (now, before) => {
    if (before && now !== before) { clearTimeout(timer); timer = setTimeout(refresh, 400); }
});
onBeforeUnmount(() => clearTimeout(timer));

function submit() {
    form.transform(() => ratesNow()).put(route('projects.valuation.update', props.project.id));
}

// ── the table ────────────────────────────────────────────────────
const SECTIONS = { operations: 'The project', debt: 'Loans', owners: 'Owners and the end of the study', result: 'Value to the owners' };
const LABELS = {
    project_cash_flow: 'Project cash flow, before financing', late_collections: 'Collections after the study ends', tax: 'Tax',
    land_loan: 'Land loan (drawn less repaid and interest)', loan_draw: 'Development loan drawn', loan_principal: 'Development loan repaid', loan_interest: 'Development loan interest',
    cushion_in: 'Cushion paid in by the owners', cushion_back: 'Cushion returned to the owners', terminal_value: 'Value of the units kept for rent', debt_at_end: 'Loans still owed at the end',
    fcfe: 'Free cash flow to equity (FCFE)', pv: 'Worth today', cumulative_pv: 'Worth today, running total',
};
const SHOWN = (r) => r.key !== 'factor';

const periods = computed(() => groupSeries(start.value, rows.value[0]?.values || [], view.value, 'sum').map((p) => p.label));
const extra = computed(() => extraFrom(start.value, (rows.value[0]?.values || []).length, Number(props.project.duration_months), view.value));
const grouped = (key, how = 'sum') => {
    const r = rows.value.find((x) => x.key === key);
    return r ? groupSeries(start.value, r.values, view.value, how).map((p) => p.value) : [];
};

const table = computed(() => {
    const out = [];
    let section = null;
    for (const r of rows.value.filter(SHOWN)) {
        const values = groupSeries(start.value, r.values, view.value, r.how).map((p) => p.value);
        if (r.kind === 'line' && values.every((x) => Math.abs(x) < 0.005)) continue;   // a line with nothing in it is left out, and a section with no lines has no heading
        if (r.section !== section) {
            section = r.section;
            out.push({ kind: 'header', key: 'h-' + section, label: t(SECTIONS[section]) });
        }
        out.push({ key: r.key, label: t(LABELS[r.key] || r.key), kind: r.kind, values, total: rowTotal(r.values, r.how) });
    }
    return out;
});

const chart = computed(() => [
    { key: 'fcfe', label: t('Free cash flow to equity (FCFE)'), type: 'bar', tone: 'primary', values: grouped('fcfe') },
    { key: 'cum', label: t('Worth today, running total'), type: 'line', tone: 'green', values: grouped('cumulative_pv', 'end') },
]);

// ── headline numbers ─────────────────────────────────────────────
const pct = (x) => (x === null || x === undefined ? '—' : keepSign((x * 100).toFixed(1) + '%'));
const times = (x) => (x === null || x === undefined ? '—' : fmt(x, 2) + '×');
const payback = computed(() => (k.value.discounted_payback === null || k.value.discounted_payback === undefined ? t(nothingToGetBack(k.value) ? 'Nothing to get back' : 'Not within the study') : monthLabel(start.value, k.value.discounted_payback)));
const good = computed(() => k.value.npv >= 0);
const warn = (code) => (v.value.warnings || []).find((w) => w.code === code);
const lateMonth = computed(() => (warn('late_collections') ? monthLabel(start.value, warn('late_collections').last_month) : ''));
</script>

<template>
    <Head :title="t('Valuation')" />

    <AppLayout>
        <template #header>
            <Link :href="route('projects.edit', project.id)" class="mrp-header-back">
                ← {{ project.name }}
            </Link>
            <h1 class="mrp-header-title">{{ t('Valuation') }}</h1>
            <p class="mrp-header-sub">{{ t('What the project is worth to its owners: the cash they put in and take out, brought back to today.') }}</p>
        </template>

        <ProjectNav :project="project" active="valuation" :section-status="sectionStatus" />

        <StaleNumbers :problem="stale" />

        <div v-if="!fundingSaved" class="mrp-alert mrp-alert--info vl-alert" data-test="funding-note">
            <i class="ti ti-info-circle mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body">
                <p class="mrp-alert__message">{{ t('The funding is not saved yet, so the standard split is used. Choose your equity and loan first.') }}</p>
                <Link :href="route('projects.funding.edit', project.id)" class="mrp-link-btn">{{ t('Go to Funding') }} →</Link>
            </div>
        </div>

        <div v-if="warn('late_collections')" class="mrp-alert mrp-alert--info vl-alert" data-test="late-note">
            <i class="ti ti-calendar-time mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body">
                <p class="mrp-alert__message">{{ t('Customers still pay :n after the study duration, until :date. It is counted in all the statements and in the valuation.', { n: fmt(warn('late_collections').amount), date: lateMonth }) }}</p>
            </div>
        </div>

        <div v-if="warn('debt_at_end')" class="mrp-alert mrp-alert--warning vl-alert" data-test="debt-note">
            <i class="ti ti-alert-triangle mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body">
                <p class="mrp-alert__message">{{ t('Loans of :n are still owed when the study ends. They are deducted from the owners in the last month.', { n: fmt(warn('debt_at_end').amount) }) }}</p>
            </div>
        </div>

        <div v-if="warn('no_cap_rate')" class="mrp-alert mrp-alert--warning vl-alert" data-test="cap-note">
            <i class="ti ti-alert-triangle mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body">
                <p class="mrp-alert__message">{{ t('There are units for rent but the cap rate is 0, so they are given no value. Enter a cap rate.') }}</p>
            </div>
        </div>

        <div class="mrp-card vl-card" data-test="card-rates">
            <p class="mrp-form-section__title">{{ t('Rates') }}</p>
            <div class="vl-rates">
                <div class="mrp-form-group">
                    <label class="mrp-form-label" for="coe">{{ t('Cost of equity (% a year)') }}</label>
                    <input id="coe" v-model.number="form.cost_of_equity" type="number" step="0.01" min="0" max="100" class="mrp-input" data-test="coe" />
                    <p v-if="form.errors.cost_of_equity" class="mrp-form-error">{{ form.errors.cost_of_equity }}</p>
                    <p class="mrp-body-sm vl-note" data-test="coe-note">{{ t('The return the owners expect for their risk. The loan interest and repayments are already taken out of the cash flow, so only this rate is used.') }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label" for="cap">{{ t('Cap rate for the units for rent (% a year)') }}</label>
                    <input id="cap" v-model.number="form.cap_rate" type="number" step="0.01" min="0" max="100" class="mrp-input" data-test="cap" />
                    <p v-if="form.errors.cap_rate" class="mrp-form-error">{{ form.errors.cap_rate }}</p>
                    <p class="mrp-body-sm vl-note" data-test="cap-help">{{ k.has_rent ? t('Units for rent are valued where their rent duration ends: the net rent of its last 12 months ÷ this rate.') : t('Not used: this study has no units for rent, so there is no value after the last collection.') }}</p>
                </div>
            </div>
            <div class="vl-actions">
                <button type="button" class="mrp-btn mrp-btn--primary" :disabled="form.processing" data-test="save" @click="submit">
                    <i class="ti ti-device-floppy" aria-hidden="true"></i> {{ t('Save rates') }}
                </button>
                <span v-if="!saved" class="mrp-body-sm vl-note" data-test="unsaved">{{ t('Not saved yet: the standard rates are used.') }}</span>
            </div>
        </div>

        <div class="vl-kpis" data-test="summary">
            <div class="mrp-card vl-kpi">
                <p class="mrp-body-sm vl-note">{{ t('Value to the owners today (NPV)') }}</p>
                <p class="mrp-num vl-kpi__value" :class="good ? 'vl-good' : 'vl-bad'" data-test="kpi-npv">{{ fmt(k.npv) }}</p>
                <p class="mrp-body-sm vl-note">{{ cur$ }} · {{ good ? t('worth doing at this rate') : t('does not earn this rate') }}</p>
            </div>
            <div class="mrp-card vl-kpi">
                <p class="mrp-body-sm vl-note">{{ t('Return to the owners (IRR)') }}</p>
                <p class="mrp-num vl-kpi__value" data-test="kpi-irr">{{ pct(k.equity_irr) }}</p>
                <p class="mrp-body-sm vl-note" data-test="kpi-irr-sub">{{ t('against :n expected', { n: fmt(form.cost_of_equity, 2) + '%' }) }}</p>
            </div>
            <div class="mrp-card vl-kpi">
                <p class="mrp-body-sm vl-note">{{ t('Owners get their money back, in today\'s terms') }}</p>
                <p class="mrp-num vl-kpi__value" data-test="kpi-payback">{{ payback }}</p>
                <p class="mrp-body-sm vl-note">{{ t('Discounted payback') }}</p>
            </div>
            <div class="mrp-card vl-kpi">
                <p class="mrp-body-sm vl-note">{{ t('Cash taken out for each 1 put in') }}</p>
                <p class="mrp-num vl-kpi__value" data-test="kpi-multiple">{{ times(k.multiple) }}</p>
                <p class="mrp-body-sm vl-note" data-test="kpi-put-in">{{ cur$ }} · {{ t('put in :n', { n: fmt(k.equity_put_in) }) }}</p>
            </div>
        </div>

        <div v-if="k.has_rent" class="vl-strip" data-test="rent-strip">
            <div class="vl-strip__item"><span>{{ t('Net rent of the last 12 months') }}</span><strong data-test="rent-net">{{ fmt(k.net_rent_last_year) }}</strong></div>
            <div class="vl-strip__item"><span>{{ t('Value of the units for rent at the end') }}</span><strong data-test="rent-value">{{ fmt(k.terminal_value) }}</strong></div>
            <div class="vl-strip__item"><span>{{ t('Loans still owed at the end') }}</span><strong data-test="rent-debt">{{ fmt(k.debt_at_end) }}</strong></div>
        </div>

        <div class="mrp-card vl-card" data-test="card-chart">
            <p class="mrp-form-section__title">{{ t('Free cash flow to equity') }}</p>
            <p class="mrp-body-sm vl-note">{{ t('Below zero the owners put money in; above zero they take it out. The green line adds up what each period is worth today.') }}</p>
            <PeriodChart :labels="periods" :series="chart" />
        </div>

        <div class="mrp-card vl-card" data-test="card-statement">
            <div class="vl-head">
                <div class="vl-grow">
                    <p class="mrp-form-section__title">{{ t('Cash flow to the owners') }}</p>
                    <p class="mrp-body-sm vl-note">{{ t('Each month is brought back to today at the cost of equity. Years are calendar years.') }}</p>
                </div>
                <div class="vl-views" role="group" :aria-label="t('Show by')">
                    <button
                        v-for="x in VIEWS" :key="x.key" type="button" class="mrp-btn mrp-btn--sm" :class="view === x.key ? 'mrp-btn--primary' : 'mrp-btn--outline'"
                        :data-test="'view-' + x.key" @click="view = x.key"
                    >{{ t(x.label) }}</button>
                </div>
            </div>
            <FinancialTable :extra-from="extra" :periods="periods" :rows="table" :currency="cur$" :label="t('Cash flow to the owners')" storage-key="mrp.valuation.unit" />
            <p class="mrp-body-sm vl-note" data-test="basis-note">{{ t('The cash left in the bank is not added again: each month\'s surplus is counted in the month it arises. Units for sale have no value after their last collection. Tax is taken out in the month it is paid. Zakat is not counted yet.') }}</p>
        </div>
    </AppLayout>
</template>

<style scoped>
.vl-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: var(--space-4); margin-bottom: var(--space-4); }
.vl-kpi { padding: var(--space-4); }
.vl-kpi__value { margin: var(--space-1) 0; font-size: 1.5rem; font-weight: 600; }
.vl-note { color: var(--mrp-text-secondary); margin: var(--space-1) 0; }
.vl-good { color: var(--mrp-num-green); }
.vl-bad { color: var(--mrp-num-red); }
.vl-alert { margin-bottom: var(--space-4); }
.vl-card { margin-bottom: var(--space-4); padding: var(--space-4); }
.vl-rates { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-4); }
.vl-actions { display: flex; align-items: center; gap: var(--space-3); margin-top: var(--space-3); }
.vl-head { display: flex; gap: var(--space-3); align-items: flex-start; margin-bottom: var(--space-3); }
.vl-grow { flex: 1; }
.vl-views { display: flex; gap: var(--space-2); flex-wrap: wrap; }

.vl-strip { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); margin-bottom: var(--space-4); border: 1px solid var(--mrp-border); border-radius: var(--radius-lg); background: var(--mrp-surface); box-shadow: var(--shadow-card); overflow: hidden; }
.vl-strip__item { display: flex; flex-direction: column; gap: 2px; padding: var(--space-3) var(--space-4); border-inline-end: 1px solid var(--mrp-border-light); }
.vl-strip__item:last-child { border-inline-end: 0; }
.vl-strip__item span { font-size: var(--text-xs); text-transform: uppercase; letter-spacing: 0.05em; color: var(--mrp-text-muted); font-weight: 600; }
.vl-strip__item strong { font-size: 1.15rem; color: var(--mrp-num-blue); font-variant-numeric: tabular-nums; }

@media (max-width: 1000px) { .vl-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 700px) { .vl-rates, .vl-strip { grid-template-columns: minmax(0, 1fr); } }
@media (max-width: 560px) { .vl-kpis { grid-template-columns: minmax(0, 1fr); } .vl-head { flex-wrap: wrap; } }
</style>
