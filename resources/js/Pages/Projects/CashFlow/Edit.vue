<script setup>
/**
 * Projects/CashFlow/Edit.vue
 *
 * Project Cash Flow — the cash of the whole project (read-only):
 *
 *   cash in         customers' instalments, rent, deposits
 *   cash out        land, setup, construction, soft cost, expenses
 *   = the project's cash flow before financing
 *   financing       land loan, equity, development loan
 *   = net cash flow, and the cash in the bank
 *
 * Monthly / Quarterly / Annually (calendar years). The numbers come from the server
 * (StudyService::cashFlow, which uses the saved Funding); nothing is typed here.
 */
import { keepSign } from '@/Utils/bidi';
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import { fmt } from '@/Utils/salesPlan';
import { monthLabel } from '@/Utils/dateOffset';
import { VIEWS, extraFrom, groupSeries } from '@/Utils/funding';
import { rowTotal } from '@/Utils/financeFormat';
import FinancialTable from '@/Components/FinancialTable.vue';
import PeriodChart from '@/Components/PeriodChart.vue';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    project: { type: Object, required: true },
    cashFlow: { type: Object, required: true },
    fundingSaved: { type: Boolean, default: false },
    sectionStatus: { type: Object, default: () => ({}) },
});

const { t } = useTranslate();
const view = ref('annual');

const start = computed(() => props.project.start_month);
const cur$ = computed(() => props.project.currency);
const k = computed(() => props.cashFlow.kpis || {});

const LABELS = {
    collections: 'Instalments collected from customers', rent: 'Rent received', deposits: 'Deposits received less paid back', cash_in: 'Cash in',
    land: 'Land', land_share: 'Landowner share of sales', tax: 'Corporate tax paid', setup: 'Governmental and setup expenses', construction: 'Construction', soft_cost: 'Soft cost', expenses: 'Marketing, sales and general expenses', commission: 'Sales commissions', cash_out: 'Cash out',
    project_cash_flow: 'Project cash flow before financing', project_cumulative: 'Running total before financing',
    land_loan_draw: 'Land loan received', land_loan_principal: 'Land loan repaid', land_loan_interest: 'Land loan interest paid',
    equity_in: 'Equity paid in', loan_draw: 'Development loan received', loan_principal: 'Development loan repaid', loan_interest: 'Development loan interest paid', financing: 'Financing',
    net_cash_flow: 'Net cash flow', opening_cash: 'Cash at the start', closing_cash: 'Cash in the bank at the end', debt: 'All loans owed at the end',
};
const SECTIONS = { in: 'Cash in', out: 'Cash out', project: 'The project', financing: 'Financing', net: 'Cash' };

const periods = computed(() => groupSeries(start.value, props.cashFlow.rows?.[0]?.values || [], view.value, 'sum').map((p) => p.label));
const extra = computed(() => extraFrom(start.value, (props.cashFlow.rows?.[0]?.values || []).length, Number(props.project.duration_months), view.value));

// how each line is drawn: the lines that say how the project is doing are coloured, the closing cash is the headline
const KIND = { closing_cash: 'total', opening_cash: 'balance', project_cumulative: 'balance', debt: 'balance' };
const SIGNAL = ['project_cash_flow', 'project_cumulative', 'net_cash_flow', 'closing_cash'];

const table = computed(() => {
    const out = [];
    let section = null;
    for (const r of props.cashFlow.rows || []) {
        if (r.section !== section) {
            section = r.section;
            out.push({ kind: 'header', key: 'h-' + section, label: t(SECTIONS[section]) });
        }
        const values = groupSeries(start.value, r.values, view.value, r.how).map((p) => p.value);
        if (r.kind === 'line' && values.every((v) => Math.abs(v) < 0.005)) continue;   // a line with nothing in it is left out
        out.push({ key: r.key, label: t(LABELS[r.key] || r.key), kind: KIND[r.key] || r.kind, values, total: rowTotal(r.values, r.how), signal: SIGNAL.includes(r.key) });
    }
    return out;
});

// the picture: the net cash of each period as bars, the cash in the bank as a line
const chart = computed(() => {
    const byKey = (key, how) => {
        const r = (props.cashFlow.rows || []).find((x) => x.key === key);
        return r ? groupSeries(start.value, r.values, view.value, how).map((q) => q.value) : [];
    };
    return [
        { key: 'net', label: t('Net cash flow'), type: 'bar', signed: true, values: byKey('net_cash_flow', 'sum') },
        { key: 'cash', label: t('Cash in the bank at the end'), type: 'line', tone: 'primary', values: byKey('closing_cash', 'end') },
    ];
});

const pct = (v) => (v === null || v === undefined ? '—' : keepSign((v * 100).toFixed(1) + '%'));
const when = (m) => (m === null || m === undefined ? '—' : monthLabel(start.value, m));
const short = computed(() => (k.value.short_months || []).length);
</script>

<template>
    <Head :title="t('Project Cash Flow')" />

    <AppLayout>
        <template #header>
            <Link :href="route('projects.edit', project.id)" class="mrp-header-back">
                ← {{ project.name }}
            </Link>
            <h1 class="mrp-header-title">{{ t('Project Cash Flow') }}</h1>
            <p class="mrp-header-sub">{{ t('All the money that comes in and goes out of the project, and the cash left in the bank.') }}</p>
        </template>

        <ProjectNav :project="project" active="cash_flow" :section-status="sectionStatus" />

        <div v-if="!fundingSaved" class="mrp-alert mrp-alert--info cf-alert" data-test="funding-note">
            <i class="ti ti-info-circle mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body">
                <p class="mrp-alert__message">{{ t('The funding is not saved yet, so the standard split is used. Choose your equity and loan first.') }}</p>
                <Link :href="route('projects.funding.edit', project.id)" class="mrp-link-btn">{{ t('Go to Funding') }} →</Link>
            </div>
        </div>

        <div v-if="short > 0" class="mrp-alert mrp-alert--warning cf-alert" data-test="short-warning">
            <i class="ti ti-alert-triangle mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body">
                <p class="mrp-alert__message">{{ t('The cash runs short in :n months, from :date. Change the funding.', { n: short, date: when(k.short_months[0]) }) }}</p>
            </div>
        </div>

        <div class="cf-kpis" data-test="summary">
            <div class="mrp-card cf-kpi">
                <p class="mrp-body-sm cf-note">{{ t('Project cash flow before financing') }}</p>
                <p class="mrp-num cf-kpi__value" data-test="kpi-project">{{ fmt(k.project_cash_flow) }}</p>
                <p class="mrp-body-sm cf-note">{{ cur$ }} · {{ t('cash in :a, cash out :b', { a: fmt(k.cash_in), b: fmt(k.cash_out) }) }}</p>
            </div>
            <div class="mrp-card cf-kpi">
                <p class="mrp-body-sm cf-note">{{ t('Peak funding need') }}</p>
                <p class="mrp-num cf-kpi__value" data-test="kpi-peak">{{ fmt(k.peak_need) }}</p>
                <p class="mrp-body-sm cf-note" data-test="kpi-peak-sub">{{ cur$ }} · {{ k.peak_month === null || k.peak_month === undefined ? t('the project never runs short of cash') : t('at its deepest in :date', { date: when(k.peak_month) }) }}</p>
            </div>
            <div class="mrp-card cf-kpi">
                <p class="mrp-body-sm cf-note">{{ t('Lowest cash in the bank') }}</p>
                <p class="mrp-num cf-kpi__value" :class="{ 'cf-bad': k.min_cash < 0 }" data-test="kpi-min-cash">{{ fmt(k.min_cash) }}</p>
                <p class="mrp-body-sm cf-note">{{ cur$ }}</p>
            </div>
            <div class="mrp-card cf-kpi">
                <p class="mrp-body-sm cf-note">{{ t('Cash in the bank at the end') }}</p>
                <p class="mrp-num cf-kpi__value" data-test="kpi-cash">{{ fmt(k.closing_cash) }}</p>
                <p class="mrp-body-sm cf-note">{{ cur$ }} · {{ t('loans still owed :n', { n: fmt(k.debt_at_end) }) }}</p>
            </div>
        </div>

        <div class="mrp-card cf-card" data-test="card-chart">
            <p class="mrp-form-section__title">{{ t('Cash by period') }}</p>
            <p class="mrp-body-sm cf-note">{{ t('The bars are the net cash of each period, green when money comes in and red when it goes out. The line is the cash in the bank.') }}</p>
            <PeriodChart :labels="periods" :series="chart" />
        </div>

        <div class="mrp-card cf-card" data-test="card-cash">
            <div class="cf-head">
                <div class="cf-grow">
                    <p class="mrp-form-section__title">{{ t('Cash flow statement') }}</p>
                    <p class="mrp-body-sm cf-note">{{ t('Money in is positive, money out is in brackets. Years are calendar years.') }}</p>
                </div>
                <div class="cf-views" role="group" :aria-label="t('Show by')">
                    <button
                        v-for="v in VIEWS" :key="v.key" type="button" class="mrp-btn mrp-btn--sm" :class="view === v.key ? 'mrp-btn--primary' : 'mrp-btn--outline'"
                        :data-test="'view-' + v.key" @click="view = v.key"
                    >{{ t(v.label) }}</button>
                </div>
            </div>

            <FinancialTable :extra-from="extra" :periods="periods" :rows="table" :currency="cur$" :label="t('Cash flow')" storage-key="mrp.cashFlow.unit" />
            <p class="mrp-body-sm cf-note">{{ t('Not counted yet: the running cost of rented units.') }}</p>
        </div>
    </AppLayout>
</template>

<style scoped>
.cf-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: var(--space-4); margin-bottom: var(--space-4); }
.cf-kpi { padding: var(--space-4); }
.cf-kpi__value { margin: var(--space-1) 0; font-size: 1.5rem; font-weight: 600; }
.cf-bad { color: var(--mrp-num-red); }
.cf-note { color: var(--mrp-text-secondary); margin: var(--space-1) 0; }

.cf-alert { margin-bottom: var(--space-4); }
.cf-card { margin-bottom: var(--space-4); padding: var(--space-4); }
.cf-head { display: flex; gap: var(--space-3); align-items: flex-start; margin-bottom: var(--space-3); }
.cf-grow { flex: 1; }
.cf-views { display: flex; gap: var(--space-2); }
@media (max-width: 900px) { .cf-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 560px) { .cf-kpis { grid-template-columns: minmax(0, 1fr); } .cf-head { flex-wrap: wrap; } }
</style>
