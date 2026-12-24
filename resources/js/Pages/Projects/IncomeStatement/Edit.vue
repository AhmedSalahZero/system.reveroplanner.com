<script setup>
/**
 * Projects/IncomeStatement/Edit.vue
 *
 * Income Statement — the accounting view of the project, month by month:
 *
 *   revenue when the units are DELIVERED → cost of sales (released from inventory) → gross profit
 *   → expenses → operating profit → finance cost (interest during construction goes into the cost of the units,
 *   or is expensed: the user chooses) → profit before tax → tax → net profit
 *   and a bridge from the Project Results Statement (contract basis) to this profit.
 *
 * Read-only. The numbers come from the server (StudyService::incomeStatement).
 * Monthly / Quarterly / Annually (calendar years).
 */
import { keepSign } from '@/Utils/bidi';
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import FinancialTable from '@/Components/FinancialTable.vue';
import PeriodChart from '@/Components/PeriodChart.vue';
import { fmt } from '@/Utils/salesPlan';
import { VIEWS, extraFrom, groupSeries } from '@/Utils/funding';
import { rowTotal } from '@/Utils/financeFormat';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    project: { type: Object, required: true },
    statement: { type: Object, required: true },
    fundingSaved: { type: Boolean, default: false },
    sectionStatus: { type: Object, default: () => ({}) },
});

const { t } = useTranslate();
const view = ref('annual');

const start = computed(() => props.project.start_month);
const cur$ = computed(() => props.project.currency);
const k = computed(() => props.statement.kpis || {});
const bridge = computed(() => props.statement.bridge || {});
const capitalised = computed(() => props.statement.interest !== 'expense');
const here = computed(() => route('projects.income-statement.edit', props.project.id));

const SECTIONS = { revenue: 'Revenue', cost: 'Cost of sales', expenses: 'Expenses', finance: 'Finance cost', tax: 'Tax' };
const LABELS = {
    unit_sales: 'Sales of units (at delivery)', rent: 'Rent Revenues', revenue: 'Total revenue',
    cost_of_sales: 'Cost of units delivered', gross_profit: 'Gross profit',
    land_share: 'Landowner share of sales', expenses: 'Marketing, sales and general expenses', commission: 'Sales commissions', total_expenses: 'Total expenses', operating_profit: 'Operating profit',
    land_loan_interest: 'Land loan interest', loan_interest: 'Development loan interest', interest_capitalised: 'Interest added to the cost of the units',
    finance_cost: 'Net finance cost', profit_before_tax: 'Profit before tax', tax: 'Corporate tax', net_profit: 'Net profit after tax',
};
const SIGNAL = ['gross_profit', 'operating_profit', 'profit_before_tax', 'net_profit'];

const periods = computed(() => groupSeries(start.value, props.statement.rows?.[0]?.values || [], view.value, 'sum').map((p) => p.label));
const extra = computed(() => extraFrom(start.value, (props.statement.rows?.[0]?.values || []).length, Number(props.project.duration_months), view.value));

const grouped = (key) => {
    const r = (props.statement.rows || []).find((x) => x.key === key);
    return r ? groupSeries(start.value, r.values, view.value, 'sum').map((p) => p.value) : [];
};

const table = computed(() => {
    const out = [];
    let section = null;
    for (const r of props.statement.rows || []) {
        if (r.section !== section) {
            section = r.section;
            out.push({ kind: 'header', key: 'h-' + section, label: t(SECTIONS[section]) });
        }
        const values = groupSeries(start.value, r.values, view.value, 'sum').map((p) => p.value);
        if (r.kind === 'line' && values.every((v) => Math.abs(v) < 0.005)) continue;   // a line with nothing in it is left out
        out.push({ key: r.key, label: t(LABELS[r.key] || r.key), kind: r.kind, values, total: rowTotal(r.values, 'sum'), signal: SIGNAL.includes(r.key) });
    }
    return out;
});

// the picture: revenue up, costs down, and the profit of each period as a line
const chart = computed(() => {
    const rev = grouped('revenue');
    const cos = grouped('cost_of_sales');
    const rest = grouped('total_expenses').map((v, i) => v + (grouped('finance_cost')[i] || 0));
    return [
        { key: 'revenue', label: t('Revenue'), type: 'bar', tone: 'primary', values: rev },
        { key: 'cos', label: t('Cost of sales'), type: 'bar', tone: 'amber', values: cos },
        { key: 'rest', label: t('Expenses and finance cost'), type: 'bar', tone: 'violet', values: rest },
        { key: 'profit', label: t('Net profit after tax'), type: 'line', tone: 'green', values: grouped('net_profit') },
    ];
});

const pct = (v) => (v === null || v === undefined ? '—' : keepSign((v * 100).toFixed(1) + '%'));
const negative = computed(() => (k.value.net_profit || 0) < 0);
const signed = (v) => (v > 0 ? '+' : '') + fmt(v);
const bridgeOk = computed(() => Math.abs(bridge.value.check_gap || 0) < 1);
const BRIDGE = [
    { key: 'results_profit', label: 'Profit before tax in the Project Results Statement', note: 'Sales at contract value, when sold' },
    { key: 'not_delivered', label: 'Sales not yet delivered by the end of the study', note: 'Not revenue until delivery' },
    { key: 'kept_as_assets', label: 'Cost of units still in inventory or rented out', note: 'An asset, not yet a cost of sales' },
    { key: 'income_profit', label: 'Profit before tax in the Income Statement', note: '' },
];
</script>

<template>
    <Head :title="t('Income Statement')" />

    <AppLayout>
        <template #header>
            <Link :href="route('projects.edit', project.id)" class="mrp-header-back">
                ← {{ project.name }}
            </Link>
            <h1 class="mrp-header-title">{{ t('Income Statement') }}</h1>
            <p class="mrp-header-sub">{{ t('The accounting profit: revenue when the units are delivered, with the cost of those units, the expenses, the finance cost and the tax.') }}</p>
        </template>

        <ProjectNav :project="project" active="income_statement" :section-status="sectionStatus" />

        <div v-if="!fundingSaved" class="mrp-alert mrp-alert--info is-alert" data-test="funding-note">
            <i class="ti ti-info-circle mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body">
                <p class="mrp-alert__message">{{ t('The funding is not saved yet, so the standard split is used. Choose your equity and loan first.') }}</p>
                <Link :href="route('projects.funding.edit', project.id)" class="mrp-link-btn">{{ t('Go to Funding') }} →</Link>
            </div>
        </div>

        <div v-if="k.sold_not_delivered > 0" class="mrp-alert mrp-alert--warning is-alert" data-test="not-delivered">
            <i class="ti ti-alert-triangle mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body">
                <p class="mrp-alert__message">{{ t(':n of the units sold are not delivered by the end of the study, so they are not revenue yet. Make the study longer to count them.', { n: fmt(k.sold_not_delivered) }) }}</p>
            </div>
        </div>

        <div class="is-kpis" data-test="summary">
            <div class="mrp-card is-kpi">
                <p class="mrp-body-sm is-note">{{ t('Net profit after tax') }}</p>
                <p class="mrp-num is-kpi__value" :class="negative ? 'is-bad' : 'is-good'" data-test="kpi-profit">{{ fmt(k.net_profit) }}</p>
                <p class="mrp-body-sm is-note" data-test="kpi-net-margin">{{ cur$ }} · {{ t(':n of the revenue', { n: pct(k.net_margin) }) }}</p>
            </div>
            <div class="mrp-card is-kpi">
                <p class="mrp-body-sm is-note">{{ t('Total revenue') }}</p>
                <p class="mrp-num is-kpi__value" data-test="kpi-revenue">{{ fmt(k.revenue) }}</p>
                <p class="mrp-body-sm is-note">{{ cur$ }} · {{ t('cost of sales :n', { n: fmt(k.cost_of_sales) }) }}</p>
            </div>
            <div class="mrp-card is-kpi">
                <p class="mrp-body-sm is-note">{{ t('Gross profit') }}</p>
                <p class="mrp-num is-kpi__value" data-test="kpi-gross">{{ fmt(k.gross_profit) }}</p>
                <p class="mrp-body-sm is-note" data-test="kpi-gross-margin">{{ cur$ }} · {{ t(':n of the revenue', { n: pct(k.gross_margin) }) }}</p>
            </div>
            <div class="mrp-card is-kpi">
                <p class="mrp-body-sm is-note">{{ t('Corporate tax') }}</p>
                <p class="mrp-num is-kpi__value" data-test="kpi-tax">{{ fmt(k.tax) }}</p>
                <p class="mrp-body-sm is-note" data-test="kpi-tax-rate">{{ cur$ }} · {{ t('rate :n%', { n: fmt(statement.tax_rate, 2) }) }}</p>
            </div>
        </div>

        <div class="mrp-card is-card" data-test="card-interest">
            <div class="is-head">
                <div class="is-grow">
                    <p class="mrp-form-section__title">{{ t('Interest during construction') }}</p>
                    <p class="mrp-body-sm is-note">{{ t('Loan interest paid while the units are being built can be added to their cost and charged when they are delivered, or charged as a finance cost straight away.') }}</p>
                </div>
                <div class="is-views" role="group" :aria-label="t('Interest during construction')">
                    <Link :href="here" class="mrp-btn mrp-btn--sm" :class="capitalised ? 'mrp-btn--primary' : 'mrp-btn--outline'" data-test="int-capitalise" preserve-scroll>{{ t('Add to the cost of the units') }}</Link>
                    <Link :href="here + '?interest=expense'" class="mrp-btn mrp-btn--sm" :class="!capitalised ? 'mrp-btn--primary' : 'mrp-btn--outline'" data-test="int-expense" preserve-scroll>{{ t('Charge it as finance cost') }}</Link>
                </div>
            </div>
            <p v-if="capitalised" class="mrp-body-sm is-note" data-test="int-note">{{ t(':n of interest is added to the cost of the units.', { n: fmt(k.interest_capitalised) }) }}</p>
        </div>

        <div class="mrp-card is-card" data-test="card-chart">
            <p class="mrp-form-section__title">{{ t('Revenue, cost and profit by period') }}</p>
            <p class="mrp-body-sm is-note">{{ t('Revenue is above the line, costs below it. The green line is the profit after tax of each period.') }}</p>
            <PeriodChart :labels="periods" :series="chart" />
        </div>

        <div class="mrp-card is-card" data-test="card-statement">
            <div class="is-head">
                <div class="is-grow">
                    <p class="mrp-form-section__title">{{ t('Income statement') }}</p>
                    <p class="mrp-body-sm is-note">{{ t('Sales are counted when the units are delivered, and the cost of a unit with it. Costs are in brackets. Years are calendar years.') }}</p>
                </div>
                <div class="is-views" role="group" :aria-label="t('Show by')">
                    <button
                        v-for="v in VIEWS" :key="v.key" type="button" class="mrp-btn mrp-btn--sm" :class="view === v.key ? 'mrp-btn--primary' : 'mrp-btn--outline'"
                        :data-test="'view-' + v.key" @click="view = v.key"
                    >{{ t(v.label) }}</button>
                </div>
            </div>
            <FinancialTable :extra-from="extra" :periods="periods" :rows="table" :currency="cur$" :label="t('Income')" storage-key="mrp.income.unit" />
            <p class="mrp-body-sm is-note" data-test="tax-note">
                <template v-if="statement.tax_rate > 0">{{ t('Tax is :n% of each year\'s profit; an earlier loss is carried forward. Zakat and the running cost of rented units are not counted yet.', { n: fmt(statement.tax_rate, 2) }) }}</template>
                <template v-else>{{ t('No corporate tax rate is set in Study Info, so the tax is zero. Zakat and the running cost of rented units are not counted yet.') }}</template>
            </p>
        </div>

        <div class="mrp-card is-card" data-test="card-bridge">
            <p class="mrp-form-section__title">{{ t('From the Project Results Statement to the Income Statement') }}</p>
            <p class="mrp-body-sm is-note">{{ t('The two statements count the same money. They differ only in timing: when a sale becomes revenue, and when a cost becomes an expense.') }}</p>
            <div class="is-bridge">
                <div v-for="b in BRIDGE" :key="b.key" class="is-bridge__row" :class="{ 'is-bridge__row--total': b.key === 'income_profit' }" data-test="bridge-row" :data-key="b.key">
                    <span>{{ t(b.label) }}<em v-if="b.note">{{ t(b.note) }}</em></span>
                    <strong data-test="bridge-value">{{ b.key === 'results_profit' || b.key === 'income_profit' ? fmt(bridge[b.key]) : signed(bridge[b.key]) }}</strong>
                </div>
            </div>
            <p v-if="!bridgeOk" class="mrp-body-sm is-bad" data-test="bridge-warning">{{ t('The two profits differ by :n that this page cannot explain. Please tell support.', { n: fmt(bridge.check_gap) }) }}</p>
        </div>
    </AppLayout>
</template>

<style scoped>
.is-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: var(--space-4); margin-bottom: var(--space-4); }
.is-kpi { padding: var(--space-4); }
.is-kpi__value { margin: var(--space-1) 0; font-size: 1.5rem; font-weight: 600; }
.is-note { color: var(--mrp-text-secondary); margin: var(--space-1) 0; }
.is-note em, .is-bridge__row em { display: block; font-style: normal; font-size: var(--text-xs); color: var(--mrp-text-muted); }
.is-good { color: var(--mrp-num-green); }
.is-bad { color: var(--mrp-num-red); }
.is-alert { margin-bottom: var(--space-4); }
.is-card { margin-bottom: var(--space-4); padding: var(--space-4); }
.is-head { display: flex; gap: var(--space-3); align-items: flex-start; margin-bottom: var(--space-3); }
.is-grow { flex: 1; }
.is-views { display: flex; gap: var(--space-2); flex-wrap: wrap; }

/* the bridge */
.is-bridge { margin-top: var(--space-3); border: 1px solid var(--mrp-border); border-radius: var(--radius-lg); overflow: hidden; }
.is-bridge__row { display: flex; justify-content: space-between; align-items: center; gap: var(--space-4); padding: var(--space-3) var(--space-4); border-bottom: 1px solid var(--mrp-border-light); font-variant-numeric: tabular-nums; }
.is-bridge__row:last-child { border-bottom: 0; }
.is-bridge__row strong { white-space: nowrap; }
.is-bridge__row--total { background: color-mix(in srgb, var(--mrp-primary) 9%, var(--mrp-surface)); font-weight: 700; color: var(--mrp-num-blue); }

@media (max-width: 1000px) { .is-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 560px) { .is-kpis { grid-template-columns: minmax(0, 1fr); } .is-head { flex-wrap: wrap; } }
</style>
