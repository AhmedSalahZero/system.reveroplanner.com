<script setup>
/**
 * Projects/BalanceSheet/Edit.vue
 *
 * Balance Sheet — what the project owns, owes and is worth at the end of every month:
 *
 *   assets      cash, receivables, inventory (units for sale, at cost), investment property (units for rent), prepaid costs
 *   liabilities customer advances, deposits held, unpaid costs, tax payable, the development loan and the land loan
 *   equity      the equity paid in and the profit kept
 *
 * It is built from the same numbers as the Income Statement and the Project Cash Flow, so assets always equal
 * liabilities plus equity; the page says so, and warns if they ever do not.
 * Read-only. Monthly / Quarterly / Annually (calendar years): each period shows its last month's balance.
 */
import { keepSign } from '@/Utils/bidi';
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import FinancialTable from '@/Components/FinancialTable.vue';
import PeriodChart from '@/Components/PeriodChart.vue';
import { fmt } from '@/Utils/salesPlan';
import { monthLabel } from '@/Utils/dateOffset';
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
const capitalised = computed(() => props.statement.interest !== 'expense');
const here = computed(() => route('projects.balance-sheet.edit', props.project.id));

const SECTIONS = { assets: 'Assets', liabilities: 'Liabilities', equity: 'Equity' };
const LABELS = {
    cash: 'Cash in the bank', receivables: 'Receivables from customers', inventory: 'Inventory: units for sale, at cost', investment_property: 'Investment property: units for rent, at cost',
    prepaid_costs: 'Costs paid in advance', total_assets: 'Total assets',
    customer_advances: 'Customer advances', unearned_rent: 'Rent collected in advance', deposits_held: 'Deposits held', unpaid_costs: 'Unpaid costs (contractors, land, suppliers)', tax_payable: 'Tax payable',
    dev_loan: 'Development loan', land_loan: 'Land loan', total_liabilities: 'Total liabilities',
    paid_in: "Owners' equity paid in", kept_profit: 'Profit kept', total_equity: 'Total equity', liabilities_and_equity: 'Total liabilities and equity',
};
// the headline lines of the sheet
const SIGNAL = [];

const periods = computed(() => groupSeries(start.value, props.statement.rows?.[0]?.values || [], view.value, 'end').map((p) => p.label));
const extra = computed(() => extraFrom(start.value, (props.statement.rows?.[0]?.values || []).length, Number(props.project.duration_months), view.value));
const grouped = (key) => {
    const r = (props.statement.rows || []).find((x) => x.key === key);
    return r ? groupSeries(start.value, r.values, view.value, 'end').map((p) => p.value) : [];
};

const table = computed(() => {
    const out = [];
    let section = null;
    for (const r of props.statement.rows || []) {
        if (r.section !== section) {
            section = r.section;
            out.push({ kind: 'header', key: 'h-' + section, label: t(SECTIONS[section]) });
        }
        const values = groupSeries(start.value, r.values, view.value, 'end').map((p) => p.value);
        if (r.kind === 'line' && values.every((v) => Math.abs(v) < 0.005)) continue;   // a line with nothing in it is left out
        out.push({ key: r.key, label: t(LABELS[r.key] || r.key), kind: r.kind, values, total: rowTotal(r.values, 'end'), signal: SIGNAL.includes(r.key) });
    }
    // the check of every period: balanced when assets equal liabilities and equity in EVERY month of it
    const gaps = props.statement.gap_by_month || [];
    const badMonths = groupSeries(start.value, gaps.map((g) => (Math.abs(g) >= 1 ? 1 : 0)), view.value, 'sum').map((p) => p.value);
    const worst = groupSeries(start.value, gaps.map((g) => -Math.abs(g)), view.value, 'min').map((p) => -p.value);
    const marks = badMonths.map((n) => n < 1);
    const titles = worst.map((g, i) => (marks[i] ? '' : t('Out of balance by :n', { n: fmt(g) })));
    if (gaps.length) out.push({
        key: 'balance_check', kind: 'check', label: t('Assets = liabilities + equity'), marks, titles, totalOk: marks.every(Boolean),
        okLabel: t('Balanced'), badLabel: t('Out of balance'),
    });

    return out;
});

// the picture: what the project owns, what it owes, and what is left for the owners, at the end of each period
const chart = computed(() => [
    { key: 'assets', label: t('Total assets'), type: 'bar', tone: 'primary', values: grouped('total_assets') },
    { key: 'liabilities', label: t('Total liabilities'), type: 'bar', tone: 'amber', values: grouped('total_liabilities') },
    { key: 'equity', label: t('Total equity'), type: 'bar', tone: 'violet', values: grouped('total_equity') },
    { key: 'cash', label: t('Cash in the bank'), type: 'line', tone: 'green', values: grouped('cash') },
]);

const pct = (v) => (v === null || v === undefined ? '—' : keepSign((v * 100).toFixed(1) + '%'));
const times = (v) => (v === null || v === undefined ? '—' : fmt(v, 2) + '×');
const balanced = computed(() => Math.abs(props.statement.check_gap || 0) < 1);
const firstOut = computed(() => {
    const i = (props.statement.gap_by_month || []).findIndex((g) => Math.abs(g) >= 1);
    return i < 0 ? '' : monthLabel(start.value, i);
});
</script>

<template>
    <Head :title="t('Balance Sheet')" />

    <AppLayout>
        <template #header>
            <Link :href="route('projects.edit', project.id)" class="mrp-header-back">
                ← {{ project.name }}
            </Link>
            <h1 class="mrp-header-title">{{ t('Balance Sheet') }}</h1>
            <p class="mrp-header-sub">{{ t('What the project owns, what it owes and what is left for the owners, at the end of every month.') }}</p>
        </template>

        <ProjectNav :project="project" active="balance_sheet" :section-status="sectionStatus" />

        <div v-if="!fundingSaved" class="mrp-alert mrp-alert--info bs-alert" data-test="funding-note">
            <i class="ti ti-info-circle mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body">
                <p class="mrp-alert__message">{{ t('The funding is not saved yet, so the standard split is used. Choose your equity and loan first.') }}</p>
                <Link :href="route('projects.funding.edit', project.id)" class="mrp-link-btn">{{ t('Go to Funding') }} →</Link>
            </div>
        </div>

        <div v-if="!balanced" class="mrp-alert mrp-alert--warning bs-alert" data-test="balance-warning">
            <i class="ti ti-alert-triangle mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body">
                <p class="mrp-alert__message">{{ t('The balance sheet is out of balance by :n, first in :date. Please tell support.', { n: fmt(statement.check_gap), date: firstOut }) }}</p>
            </div>
        </div>

        <div class="bs-kpis" data-test="summary">
            <div class="mrp-card bs-kpi">
                <p class="mrp-body-sm bs-note">{{ t('Total assets') }}</p>
                <p class="mrp-num bs-kpi__value" data-test="kpi-assets">{{ fmt(k.total_assets) }}</p>
                <p class="mrp-body-sm bs-note">{{ cur$ }} · {{ t('at the end of the study') }}</p>
            </div>
            <div class="mrp-card bs-kpi">
                <p class="mrp-body-sm bs-note">{{ t('Total liabilities') }}</p>
                <p class="mrp-num bs-kpi__value" data-test="kpi-liabilities">{{ fmt(k.total_liabilities) }}</p>
                <p class="mrp-body-sm bs-note" data-test="kpi-debt">{{ cur$ }} · {{ t('loans still owed :n', { n: fmt(k.debt) }) }}</p>
            </div>
            <div class="mrp-card bs-kpi">
                <p class="mrp-body-sm bs-note">{{ t('Total equity') }}</p>
                <p class="mrp-num bs-kpi__value" :class="k.equity < 0 ? 'bs-bad' : 'bs-good'" data-test="kpi-equity">{{ fmt(k.equity) }}</p>
                <p class="mrp-body-sm bs-note" data-test="kpi-equity-ratio">{{ cur$ }} · {{ t(':n of the assets', { n: pct(k.equity_ratio) }) }}</p>
            </div>
            <div class="mrp-card bs-kpi">
                <p class="mrp-body-sm bs-note">{{ t('Cash in the bank') }}</p>
                <p class="mrp-num bs-kpi__value" :class="k.cash < 0 ? 'bs-bad' : ''" data-test="kpi-cash">{{ fmt(k.cash) }}</p>
                <p class="mrp-body-sm bs-note" data-test="kpi-inventory">{{ cur$ }} · {{ t('inventory and rented property :n', { n: fmt(k.inventory) }) }}</p>
            </div>
        </div>

        <div class="bs-strip" data-test="ratios">
            <div class="bs-strip__item"><span>{{ t('Equity to assets') }}</span><strong data-test="r-equity-ratio">{{ pct(k.equity_ratio) }}</strong></div>
            <div class="bs-strip__item"><span>{{ t('Loans to equity') }}</span><strong data-test="r-debt-equity">{{ times(k.debt_to_equity) }}</strong></div>
            <div class="bs-strip__item"><span>{{ t('Highest loans owed') }}</span><strong data-test="r-peak-debt">{{ fmt(k.peak_debt) }}</strong></div>
            <div class="bs-strip__item"><span>{{ t('Balance check') }}</span><strong :class="balanced ? 'bs-good' : 'bs-bad'" data-test="balanced">{{ balanced ? t('Balanced') : t('Out of balance') }}</strong></div>
        </div>

        <div class="mrp-card bs-card" data-test="card-interest">
            <div class="bs-head">
                <div class="bs-grow">
                    <p class="mrp-form-section__title">{{ t('Interest during construction') }}</p>
                    <p class="mrp-body-sm bs-note">{{ t('The same choice as in the Income Statement. Added to the cost of the units, the interest sits in inventory until the units are delivered.') }}</p>
                </div>
                <div class="bs-views" role="group" :aria-label="t('Interest during construction')">
                    <Link :href="here" class="mrp-btn mrp-btn--sm" :class="capitalised ? 'mrp-btn--primary' : 'mrp-btn--outline'" data-test="int-capitalise" preserve-scroll>{{ t('Add to the cost of the units') }}</Link>
                    <Link :href="here + '?interest=expense'" class="mrp-btn mrp-btn--sm" :class="!capitalised ? 'mrp-btn--primary' : 'mrp-btn--outline'" data-test="int-expense" preserve-scroll>{{ t('Charge it as finance cost') }}</Link>
                </div>
            </div>
        </div>

        <div class="mrp-card bs-card" data-test="card-chart">
            <p class="mrp-form-section__title">{{ t('Assets, liabilities and equity') }}</p>
            <p class="mrp-body-sm bs-note">{{ t('At the end of each period. The green line is the cash in the bank.') }}</p>
            <PeriodChart :labels="periods" :series="chart" />
        </div>

        <div class="mrp-card bs-card" data-test="card-statement">
            <div class="bs-head">
                <div class="bs-grow">
                    <p class="mrp-form-section__title">{{ t('Balance sheet') }}</p>
                    <p class="mrp-body-sm bs-note">{{ t('Each column is the balance at the end of that period. Years are calendar years.') }}</p>
                </div>
                <div class="bs-views" role="group" :aria-label="t('Show by')">
                    <button
                        v-for="v in VIEWS" :key="v.key" type="button" class="mrp-btn mrp-btn--sm" :class="view === v.key ? 'mrp-btn--primary' : 'mrp-btn--outline'"
                        :data-test="'view-' + v.key" @click="view = v.key"
                    >{{ t(v.label) }}</button>
                </div>
            </div>
            <FinancialTable :extra-from="extra" :periods="periods" :rows="table" :currency="cur$" :label="t('Balance sheet')" :show-total="false" storage-key="mrp.balance.unit" />
            <p class="mrp-body-sm bs-note" data-test="basis-note">{{ t('Units are held at cost, not at their market value: the value of unsold and rented property is in the Valuation. Tax is owed until it is paid, in the next year. Zakat and the running cost of rented units are not counted yet.') }}</p>
        </div>
    </AppLayout>
</template>

<style scoped>
.bs-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: var(--space-4); margin-bottom: var(--space-4); }
.bs-kpi { padding: var(--space-4); }
.bs-kpi__value { margin: var(--space-1) 0; font-size: 1.5rem; font-weight: 600; }
.bs-note { color: var(--mrp-text-secondary); margin: var(--space-1) 0; }
.bs-good { color: var(--mrp-num-green); }
.bs-bad { color: var(--mrp-num-red); }
.bs-alert { margin-bottom: var(--space-4); }
.bs-card { margin-bottom: var(--space-4); padding: var(--space-4); }
.bs-head { display: flex; gap: var(--space-3); align-items: flex-start; margin-bottom: var(--space-3); }
.bs-grow { flex: 1; }
.bs-views { display: flex; gap: var(--space-2); flex-wrap: wrap; }

/* the ratios strip */
.bs-strip { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); margin-bottom: var(--space-4); border: 1px solid var(--mrp-border); border-radius: var(--radius-lg); background: var(--mrp-surface); box-shadow: var(--shadow-card); overflow: hidden; }
.bs-strip__item { display: flex; flex-direction: column; gap: 2px; padding: var(--space-3) var(--space-4); border-inline-end: 1px solid var(--mrp-border-light); }
.bs-strip__item:last-child { border-inline-end: 0; }
.bs-strip__item span { font-size: var(--text-xs); text-transform: uppercase; letter-spacing: 0.05em; color: var(--mrp-text-muted); font-weight: 600; }
.bs-strip__item strong { font-size: 1.15rem; color: var(--mrp-num-blue); font-variant-numeric: tabular-nums; }
.bs-strip__item strong.bs-good { color: var(--mrp-num-green); }
.bs-strip__item strong.bs-bad { color: var(--mrp-num-red); }

@media (max-width: 1000px) { .bs-kpis, .bs-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 560px) { .bs-kpis, .bs-strip { grid-template-columns: minmax(0, 1fr); } .bs-head { flex-wrap: wrap; } }
</style>
