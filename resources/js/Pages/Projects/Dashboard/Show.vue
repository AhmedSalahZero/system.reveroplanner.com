<script setup>
/**
 * Projects/Dashboard/Show.vue
 *
 * The Dashboard of a Full Study — the whole study on one page, to read in a minute:
 *   a hero band   the verdict (healthy / needs attention / at risk) and the four numbers an owner asks about first
 *   key numbers   sales, cash collected, cost, profit, project IRR, peak funding, cash and loans at the end, each with its shape over time
 *   owners        what they put in, what they take out, the multiple and the payback; how the project is funded
 *   health checks plain-language traffic lights
 *   charts        sales and collections, where the cost goes, cash and loans, profit, funding, cash to the owners
 *
 * Everything comes from the same statements as the Reports (nothing is calculated here). Monthly / Quarterly / Annually
 * (calendar years) is the same switch as the reports.
 */
import { keepSign } from '@/Utils/bidi';
import { computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import PeriodChart from '@/Components/PeriodChart.vue';
import Sparkline from '@/Components/Sparkline.vue';
import { fmt } from '@/Utils/salesPlan';
import { compact } from '@/Utils/financeFormat';
import { monthLabel } from '@/Utils/dateOffset';
import { VIEWS } from '@/Utils/funding';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    project: { type: Object, required: true },
    view: { type: String, default: 'annual' },
    ready: { type: Boolean, default: false },
    fundingSaved: { type: Boolean, default: false },
    sectionStatus: { type: Object, default: () => ({}) },
    dashboard: { type: Object, default: null },
});

const { t } = useTranslate();

const d = computed(() => props.dashboard);
const k = computed(() => d.value?.kpis || {});
const cur = computed(() => props.project.currency);

const pct = (v, digits = 1) => (v === null || v === undefined ? '—' : keepSign((v * 100).toFixed(digits) + '%'));
const money = (v) => (v === null || v === undefined ? '—' : fmt(v));
const short = (v) => (v === null || v === undefined ? '—' : compact(v));
const times = (v) => (v === null || v === undefined ? '—' : keepSign(Number(v).toFixed(2) + '×'));
const when = (m) => (m === null || m === undefined ? '—' : monthLabel(props.project.start_month, m));
const endMonth = computed(() => (props.project.duration_months ? monthLabel(props.project.start_month, Math.max(0, props.project.duration_months - 1)) : '—'));

function setView(v) {
    router.get(route('projects.dashboard.show', props.project.id), { view: v }, { preserveState: true, preserveScroll: true, replace: true });
}

// ── the verdict ──
const VERDICT = {
    good: { icon: 'ti-circle-check', label: 'Healthy', text: 'Every check is good.' },
    warn: { icon: 'ti-alert-triangle', label: 'Needs attention', text: 'The study works, but some points need a look.' },
    bad: { icon: 'ti-alert-octagon', label: 'At risk', text: 'Something important does not work yet.' },
};
const verdict = computed(() => VERDICT[d.value?.verdict] || VERDICT.good);
const counts = computed(() => {
    const c = { good: 0, warn: 0, bad: 0, info: 0 };
    (d.value?.checks || []).forEach((x) => { c[x.level] += 1; });
    return c;
});
const CHECK_TEXT = {
    cash_short: (v) => t('Cash runs short in :n months. The funding does not cover every month.', { n: v.n }),
    cash_ok: () => t('Cash never runs short.'),
    profit_loss: (v) => t('The project makes a loss of :v.', { v: money(Math.abs(v.v)) }),
    margin_thin: (v) => t('The net margin is only :v%. A margin under 10% leaves little room for error.', { v: v.v }),
    profit_ok: (v) => (v.v === null ? t('The project makes a profit.') : t('A healthy net margin of :v%.', { v: v.v })),
    npv_negative: () => t('The value to the owners today (NPV) is negative: the return is below the cost of equity.'),
    npv_ok: () => t('The value to the owners today (NPV) is positive: the return is above the cost of equity.'),
    debt_left: (v) => t(':v of loans is still owed at the end of the study.', { v: money(v.v) }),
    debt_cleared: () => t('All loans are repaid by the end of the study.'),
    late_collections: (v) => t(':v is collected from buyers after the study ends. It is counted in the value.', { v: money(v.v) }),
    balance_off: (v) => t('The Balance Sheet does not balance in :n months.', { n: v.n }),
    balance_ok: () => t('The Balance Sheet balances in every period.'),
    funding_default: () => t('The funding is not saved yet, so the standard split is used.'),
};
const checkIcon = { good: 'ti-circle-check', warn: 'ti-alert-triangle', bad: 'ti-alert-octagon', info: 'ti-info-circle' };
const checks = computed(() => (d.value?.checks || []).map((x) => ({ ...x, text: (CHECK_TEXT[x.key] || (() => x.key))(x.vars || {}), icon: checkIcon[x.level] })));

// ── the numbers ──
const hero = computed(() => [
    { key: 'profit', label: t('Net profit'), value: short(k.value.net_profit), full: money(k.value.net_profit), sub: t('margin :v', { v: pct(k.value.net_margin) }), tone: k.value.net_profit >= 0 ? 'up' : 'down' },
    { key: 'npv', label: t('Value to the owners today (NPV)'), value: short(k.value.npv), full: money(k.value.npv), sub: t('discounted payback :v', { v: when(k.value.discounted_payback) }), tone: k.value.npv >= 0 ? 'up' : 'down' },
    { key: 'irr', label: t('Return to the owners (IRR)'), value: pct(k.value.equity_irr), full: pct(k.value.equity_irr, 2), sub: t('project IRR :v', { v: pct(k.value.project_irr) }), tone: 'flat' },
    { key: 'multiple', label: t('Cash taken out for each 1 put in'), value: times(k.value.multiple), full: times(k.value.multiple), sub: t('profit on cost :v', { v: pct(k.value.profit_on_cost) }), tone: 'flat' },
]);

const sp = computed(() => d.value?.sparks || {});
const cards = computed(() => {
  const s = d.value?.sparks || {};
  const x = k.value;
  return [
    { key: 'revenue', icon: 'ti-building-store', tone: 'primary', label: t('Total sales'), value: short(x.sales), full: money(x.sales), sub: t('contract value of everything sold'), spark: s.sales },
    { key: 'rent', icon: 'ti-key', tone: 'violet', label: t('Total rent'), value: short(x.rent), full: money(x.rent), sub: t('rent from the units kept for rent'), spark: s.rent },
    { key: 'collected', icon: 'ti-cash', tone: 'teal', label: t('Cash collected'), value: short(x.collected), full: money(x.collected), sub: t('from buyers, deposits and rent'), spark: s.collections },
    { key: 'cost', icon: 'ti-hammer', tone: 'amber', label: t('Total cost'), value: short(x.total_cost), full: money(x.total_cost), sub: t('profit on cost :v', { v: pct(x.profit_on_cost) }), spark: s.cost },
    { key: 'profit', icon: 'ti-trending-up', tone: x.net_profit >= 0 ? 'green' : 'red', label: t('Profit so far'), value: short(x.net_profit), full: money(x.net_profit), sub: t('gross margin :v · net margin :n', { v: pct(x.gross_margin), n: pct(x.net_margin) }), spark: s.profit },
    { key: 'pirr', icon: 'ti-percentage', tone: 'violet', label: t('Project IRR'), value: pct(x.project_irr), full: pct(x.project_irr, 2), sub: t('before the loan, on the project cash flow'), spark: null },
    { key: 'peak', icon: 'ti-mountain', tone: 'amber', label: t('Peak funding need'), value: short(x.peak_need), full: money(x.peak_need), sub: t('reached in :v', { v: when(x.peak_month) }), spark: null },
    { key: 'cash', icon: 'ti-building-bank', tone: 'primary', label: t('Cash in the bank at the end'), value: short(x.closing_cash), full: money(x.closing_cash), sub: t('lowest balance :v', { v: short(x.min_cash) }), spark: s.cash },
    { key: 'debt', icon: 'ti-receipt-2', tone: x.debt_at_end > 1 ? 'red' : 'green', label: t('Loans owed at the end'), value: short(x.debt_at_end), full: money(x.debt_at_end), sub: t('peak loans :v', { v: short(x.peak_debt) }), spark: s.debt },
  ];
});

const owners = computed(() => {
  const put = Math.max(0, k.value.equity_put_in || 0);
  const out = Math.max(0, k.value.equity_taken_out || 0);
  const top = Math.max(put, out, 1);
  return { put, out, putW: (put / top) * 100, outW: (out / top) * 100, gain: out - put };
});

const mix = computed(() => {
  const f = k.value.funding || {};
  const parts = [
    { key: 'equity', label: t('Equity'), value: f.equity || 0, tone: 'primary' },
    { key: 'cushion', label: t('Cushion'), value: f.cushion || 0, tone: 'violet' },
    { key: 'loan', label: t('Development loan'), value: f.loan || 0, tone: 'amber' },
  ].filter((p) => p.value > 0);
  const total = parts.reduce((a, p) => a + p.value, 0) || 1;
  return { parts: parts.map((p) => ({ ...p, share: (p.value / total) * 100 })), total, interest: f.interest_total };
});

// ── the charts ──
const bar = (key, label, tone, values, signed = false) => ({ key, label, type: 'bar', tone, values: values || [], signed });
const line = (key, label, tone, values) => ({ key, label, type: 'line', tone, values: values || [] });
const sum = (values) => (values || []).reduce((a, v) => a + (Number(v) || 0), 0);
const charts = computed(() => {
  const c = d.value?.charts || {};
  const s = (n) => c[n] || { bars: {}, lines: {} };
  return [
    {
        key: 'sales', icon: 'ti-chart-bar', title: t('Sales and cash collected'), note: t('Sales booked against the cash that really comes in.'),
        chip: t('collected :v', { v: short(sum(s('sales').bars.collections)) }),
        series: [bar('collections', t('Collected from sales'), 'teal', s('sales').bars.collections), line('sales', t('Sales booked'), 'primary', s('sales').lines.sales)],
    },
    {
        key: 'cost', icon: 'ti-stack-2', title: t('Where the cost goes'), note: t('Land, fees, construction, expenses and finance cost, period by period.'),
        chip: t('total :v', { v: short(k.value.total_cost) }),
        series: [
            bar('construction', t('Construction'), 'primary', s('cost').bars.construction), bar('land', t('Land'), 'violet', s('cost').bars.land),
            bar('setup', t('Fees and setup'), 'amber', s('cost').bars.setup), bar('soft_cost', t('Soft cost'), 'teal', s('cost').bars.soft_cost),
            bar('expenses', t('Sales and general expenses'), 'green', s('cost').bars.expenses), bar('finance', t('Finance cost'), 'red', s('cost').bars.finance),
        ],
    },
    {
        key: 'cash', icon: 'ti-building-bank', title: t('Cash and loans'), note: t('The cash in the bank, the loans owed, and the cash moving each period.'),
        chip: t('lowest cash :v', { v: short(k.value.min_cash) }),
        series: [bar('net', t('Net cash flow'), 'green', s('cash').bars.net_cash_flow, true), line('cash', t('Cash in the bank'), 'primary', s('cash').lines.closing_cash), line('debt', t('Loans owed'), 'amber', s('cash').lines.debt)],
    },
    {
        key: 'profit', icon: 'ti-trending-up', title: t('Profit'), note: t('The profit of each period and how it builds up.'),
        chip: t('net :v', { v: short(k.value.net_profit) }),
        series: [bar('profit', t('Net profit'), 'green', s('profit').bars.net_profit, true), line('cum', t('Profit so far'), 'violet', s('profit').lines.cumulative_profit)],
    },
    {
        key: 'funding', icon: 'ti-coins', title: t('How the project is funded'), note: t('The equity paid in and the loan drawn, against the loans still owed.'),
        chip: t('peak need :v', { v: short(k.value.peak_need) }),
        series: [bar('equity', t('Equity paid in'), 'primary', s('funding').bars.equity), bar('loan', t('Loans drawn'), 'amber', s('funding').bars.loan), line('debt', t('Loans owed'), 'violet', s('funding').lines.debt)],
    },
    {
        key: 'owners', icon: 'ti-users', title: t('Cash to the owners'), note: t('What the owners put in and take out, and its value today.'),
        chip: t('NPV :v', { v: short(k.value.npv) }),
        series: [bar('fcfe', t('Cash to the owners'), 'green', s('owners').bars.fcfe, true), line('pv', t('Value today, so far'), 'teal', s('owners').lines.cumulative_pv)],
    },
  ];
});
</script>

<template>
    <Head :title="t('Dashboard')" />

    <AppLayout>
        <template #header>
            <Link :href="route('projects.edit', project.id)" class="mrp-header-back">← {{ project.name }}</Link>
            <h1 class="mrp-header-title">{{ t('Dashboard') }}</h1>
            <p class="mrp-header-sub">{{ t('The whole study on one page: the numbers, the shape over time and the health checks.') }}</p>
        </template>

        <ProjectNav :project="project" active="dashboard" :section-status="sectionStatus" />

        <!-- not enough in the study yet -->
        <div v-if="!ready || !d" class="mrp-card db-empty" data-test="empty">
            <span class="db-empty__icon"><i class="ti ti-layout-dashboard" aria-hidden="true"></i></span>
            <h2 class="db-empty__title">{{ t('The dashboard is waiting for your study') }}</h2>
            <p class="mrp-body-sm db-muted">{{ t('Add a sales plan (or a rent plan) and the dashboard fills itself in: numbers, charts and health checks.') }}</p>
            <Link :href="route('projects.sales-plan.index', project.id)" class="mrp-btn mrp-btn--primary" data-test="go-sales">{{ t('Go to the Sales Plan') }} →</Link>
        </div>

        <template v-else>
            <!-- toolbar -->
            <div class="db-bar">
                <div class="db-seg" role="group" :aria-label="t('Show the periods')">
                    <button v-for="v in VIEWS" :key="v.key" type="button" class="db-seg__b" :class="{ 'is-on': view === v.key }" :data-test="'view-' + v.key" :aria-pressed="view === v.key" @click="setView(v.key)">{{ t(v.label) }}</button>
                </div>
                <p class="db-muted db-bar__note">{{ t('Years are calendar years.') }}</p>
                <Link :href="route('projects.reports.index', project.id)" class="mrp-btn mrp-btn--sm mrp-btn--outline" data-test="to-reports"><i class="ti ti-file-spreadsheet" aria-hidden="true"></i> {{ t('Reports') }}</Link>
            </div>

            <!-- hero -->
            <section class="db-hero" :class="'is-' + d.verdict" data-test="hero">
                <div class="db-hero__lead">
                    <p class="db-hero__eyebrow">{{ t('Feasibility study') }}</p>
                    <h2 class="db-hero__name" data-test="hero-name">{{ project.name }}</h2>
                    <p class="db-hero__meta">{{ monthLabel(project.start_month, 0) }} → {{ endMonth }} · {{ project.duration_months }} {{ t('months') }} · {{ cur }}</p>
                    <div class="db-verdict" :class="'is-' + d.verdict" data-test="verdict">
                        <i class="ti" :class="verdict.icon" aria-hidden="true"></i>
                        <span><strong>{{ t(verdict.label) }}</strong><small>{{ t(verdict.text) }}</small></span>
                    </div>
                </div>
                <div class="db-hero__tiles">
                    <div v-for="h in hero" :key="h.key" class="db-tile" :class="'is-' + h.tone" :data-test="'hero-' + h.key" :title="h.full">
                        <span class="db-tile__label">{{ h.label }}</span>
                        <strong class="db-tile__value mrp-num">{{ h.value }}</strong>
                        <span class="db-tile__sub">{{ h.sub }}</span>
                    </div>
                </div>
            </section>

            <!-- key numbers -->
            <div class="db-cards" data-test="cards">
                <article v-for="(c, i) in cards" :key="c.key" class="db-card db-kpi" :class="'tone-' + c.tone" :style="{ '--i': i }" :data-test="'kpi-' + c.key">
                    <header class="db-kpi__head">
                        <span class="db-kpi__icon"><i class="ti" :class="c.icon" aria-hidden="true"></i></span>
                        <span class="db-kpi__label">{{ c.label }}</span>
                    </header>
                    <p class="db-kpi__value mrp-num" :title="c.full" data-test="kpi-value">{{ c.value }}</p>
                    <p class="db-kpi__sub">{{ c.sub }}</p>
                    <Sparkline v-if="c.spark && c.spark.length > 1" :values="c.spark" :tone="c.tone" class="db-kpi__spark" />
                </article>
            </div>

            <!-- owners + funding + checks -->
            <div class="db-trio">
                <section class="db-card db-block" data-test="card-owners">
                    <h3 class="db-block__title"><i class="ti ti-users" aria-hidden="true"></i> {{ t('The owners\' money') }}</h3>
                    <div class="db-flow">
                        <div class="db-flow__row"><span>{{ t('Put in') }}</span><strong class="mrp-num" data-test="o-put">{{ money(owners.put) }}</strong></div>
                        <div class="db-flow__track"><i class="db-flow__fill is-in" :style="{ width: owners.putW + '%' }"></i></div>
                        <div class="db-flow__row"><span>{{ t('Taken out') }}</span><strong class="mrp-num" data-test="o-out">{{ money(owners.out) }}</strong></div>
                        <div class="db-flow__track"><i class="db-flow__fill is-out" :style="{ width: owners.outW + '%' }"></i></div>
                    </div>
                    <Sparkline v-if="sp.owners && sp.owners.length > 1" :values="sp.owners" tone="green" :height="96" class="db-block__spark" />
                    <div class="db-facts">
                        <div><span>{{ t('Gain') }}</span><strong class="mrp-num" :class="owners.gain >= 0 ? 'is-up' : 'is-down'" data-test="o-gain">{{ money(owners.gain) }}</strong></div>
                        <div><span>{{ t('Multiple') }}</span><strong class="mrp-num">{{ times(k.multiple) }}</strong></div>
                        <div><span>{{ t('Payback') }}</span><strong class="mrp-num" data-test="o-payback">{{ when(k.discounted_payback) }}</strong></div>
                    </div>
                    <p v-if="k.has_rent" class="db-muted db-note">{{ t('Includes the value of the rented units at the end: :v.', { v: money(k.terminal_value) }) }}</p>
                </section>

                <section class="db-card db-block" data-test="card-funding">
                    <h3 class="db-block__title"><i class="ti ti-coins" aria-hidden="true"></i> {{ t('How it is funded') }}</h3>
                    <div class="db-mix" role="img" :aria-label="t('Funding mix')">
                        <i v-for="p in mix.parts" :key="p.key" class="db-mix__seg" :class="'tone-' + p.tone" :style="{ width: p.share + '%' }" :title="p.label + ': ' + money(p.value)"></i>
                    </div>
                    <ul class="db-legend">
                        <li v-for="p in mix.parts" :key="p.key" :data-test="'mix-' + p.key"><i class="db-dot" :class="'tone-' + p.tone"></i><span>{{ p.label }}</span><strong class="mrp-num">{{ short(p.value) }}</strong><small>{{ p.share.toFixed(0) }}%</small></li>
                    </ul>
                    <Sparkline v-if="sp.debt && sp.debt.length > 1" :values="sp.debt" tone="amber" :height="96" class="db-block__spark" />
                    <div class="db-facts">
                        <div><span>{{ t('Peak need') }}</span><strong class="mrp-num">{{ short(k.peak_need) }}</strong></div>
                        <div><span>{{ t('Loan interest') }}</span><strong class="mrp-num">{{ short(mix.interest) }}</strong></div>
                        <div><span>{{ t('Loan to cost') }}</span><strong class="mrp-num">{{ pct(k.loan_to_cost, 0) }}</strong></div>
                    </div>
                </section>

                <section class="db-card db-block" data-test="card-checks">
                    <h3 class="db-block__title"><i class="ti ti-heartbeat" aria-hidden="true"></i> {{ t('Health checks') }}
                        <span class="db-count" data-test="check-counts"><b class="is-good">{{ counts.good }}</b><b class="is-warn">{{ counts.warn }}</b><b class="is-bad">{{ counts.bad }}</b></span>
                    </h3>
                    <ul class="db-checks">
                        <li v-for="(c, i) in checks" :key="i" class="db-check" :class="'is-' + c.level" data-test="check" :data-key="c.key">
                            <i class="ti" :class="c.icon" aria-hidden="true"></i><span>{{ c.text }}</span>
                        </li>
                    </ul>
                </section>
            </div>

            <!-- charts -->
            <div class="db-charts" data-test="charts">
                <section v-for="c in charts" :key="c.key" class="db-card db-chart" :data-test="'chart-' + c.key">
                    <header class="db-chart__head">
                        <span class="db-chart__icon"><i class="ti" :class="c.icon" aria-hidden="true"></i></span>
                        <div class="db-chart__titles"><h3>{{ c.title }}</h3><p>{{ c.note }}</p></div>
                        <span class="db-chip">{{ c.chip }}</span>
                    </header>
                    <PeriodChart :labels="d.periods" :series="c.series" :height="250" />
                </section>
            </div>
        </template>
    </AppLayout>
</template>

<style scoped>
/* ── page frame ── */
.db-muted { color: var(--mrp-text-secondary); margin: 0; }
.db-bar { display: flex; align-items: center; gap: var(--space-3); flex-wrap: wrap; margin-bottom: var(--space-4); }
.db-bar__note { font-size: var(--text-xs); margin-inline-end: auto; }
.db-seg { display: inline-flex; padding: 3px; gap: 2px; background: var(--mrp-surface); border: 1px solid var(--mrp-border); border-radius: 999px; box-shadow: var(--shadow-card); }
.db-seg__b { border: 0; background: transparent; color: var(--mrp-text-secondary); font: inherit; font-size: var(--text-sm); font-weight: 600; padding: 7px 16px; border-radius: 999px; cursor: pointer; transition: background .18s, color .18s, box-shadow .18s; }
.db-seg__b:hover { color: var(--mrp-text-primary); }
.db-seg__b.is-on { background: var(--mrp-primary); color: var(--mrp-text-on-primary, #fff); box-shadow: var(--shadow-button); }
.db-seg__b:focus-visible { outline: 2px solid var(--mrp-border-focus, var(--mrp-primary)); outline-offset: 2px; }

/* ── the cards share one look ── */
.db-card { background: var(--mrp-surface); border: 1px solid var(--mrp-border); border-radius: 18px; box-shadow: var(--shadow-card); transition: transform .2s ease, box-shadow .2s ease; }
.db-card:hover { transform: translateY(-2px); box-shadow: var(--shadow-float); }

/* ── hero ── */
.db-hero { position: relative; overflow: hidden; display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.7fr); gap: var(--space-6, 28px); padding: 30px; margin-bottom: var(--space-5, 24px); border-radius: 24px; color: #fff;
    background: radial-gradient(900px 360px at 100% -20%, rgba(255, 255, 255, .20), transparent 60%), radial-gradient(600px 300px at -10% 120%, rgba(139, 92, 246, .35), transparent 60%), linear-gradient(135deg, #1D54D8 0%, #173F9F 52%, #0E2A6E 100%);
    box-shadow: 0 18px 44px rgba(15, 42, 110, .34); }
.db-hero::after { content: ''; position: absolute; inset-inline-end: -90px; top: -90px; width: 280px; height: 280px; border-radius: 50%; border: 36px solid rgba(255, 255, 255, .06); pointer-events: none; }
.db-hero__lead { position: relative; z-index: 1; display: flex; flex-direction: column; justify-content: center; gap: 6px; min-width: 0; }
.db-hero__eyebrow { margin: 0; font-size: var(--text-xs); letter-spacing: .14em; text-transform: uppercase; font-weight: 700; color: rgba(255, 255, 255, .72); }
.db-hero__name { margin: 0; font-size: clamp(1.5rem, 2.4vw, 2.1rem); line-height: 1.15; font-weight: 700; letter-spacing: -.01em; overflow-wrap: anywhere; color: #fff; }
.db-hero__meta { margin: 0 0 12px; font-size: var(--text-sm); color: rgba(255, 255, 255, .78); }
.db-verdict { display: inline-flex; align-items: center; gap: 12px; align-self: flex-start; padding: 10px 16px 10px 12px; border-radius: 14px; background: rgba(255, 255, 255, .12); border: 1px solid rgba(255, 255, 255, .22); backdrop-filter: blur(6px); }
.db-verdict > i { font-size: 1.7rem; }
.db-verdict span { display: flex; flex-direction: column; line-height: 1.25; }
.db-verdict strong { font-size: var(--text-base); }
.db-verdict small { font-size: var(--text-xs); color: rgba(255, 255, 255, .8); }
.db-verdict.is-good > i { color: #5BE3B0; }
.db-verdict.is-warn > i { color: #FFD166; }
.db-verdict.is-bad > i { color: #FF8A80; }
.db-hero__tiles { position: relative; z-index: 1; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
.db-tile { display: flex; flex-direction: column; gap: 4px; padding: 16px 18px; border-radius: 16px; background: rgba(255, 255, 255, .10); border: 1px solid rgba(255, 255, 255, .18); backdrop-filter: blur(8px); transition: background .2s, transform .2s; min-width: 0; }
.db-tile:hover { background: rgba(255, 255, 255, .16); transform: translateY(-2px); }
.db-tile__label { font-size: var(--text-xs); font-weight: 600; color: rgba(255, 255, 255, .78); }
.db-tile__value { font-size: clamp(1.6rem, 2.6vw, 2.2rem); line-height: 1.1; font-weight: 700; letter-spacing: -.02em; color: #fff; }
.db-tile.is-up .db-tile__value { color: #7DF0C4; }
.db-tile.is-down .db-tile__value { color: #FF9C94; }
.db-tile__sub { font-size: var(--text-xs); color: rgba(255, 255, 255, .72); }

/* ── key numbers ── */
.db-cards { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: var(--space-4); margin-bottom: var(--space-5, 24px); }
.db-kpi { --tone: var(--mrp-primary); position: relative; display: flex; flex-direction: column; gap: 4px; padding: 18px 18px 14px; overflow: hidden; animation: db-rise .5s cubic-bezier(.2, .7, .2, 1) both; animation-delay: calc(var(--i) * 45ms); }
.db-kpi::before { content: ''; position: absolute; inset-inline-start: 0; top: 16px; bottom: 16px; width: 4px; border-radius: 0 4px 4px 0; background: var(--tone); }
.db-kpi.tone-primary { --tone: var(--mrp-primary); }
.db-kpi.tone-teal { --tone: var(--mrp-accent-2); }
.db-kpi.tone-amber { --tone: var(--mrp-accent-3); }
.db-kpi.tone-green { --tone: var(--mrp-success); }
.db-kpi.tone-red { --tone: var(--mrp-danger); }
.db-kpi.tone-violet { --tone: var(--mrp-accent-4); }
.db-kpi__head { display: flex; align-items: center; gap: 10px; }
.db-kpi__icon { display: inline-grid; place-items: center; width: 34px; height: 34px; border-radius: 11px; font-size: 1.1rem; color: var(--tone); background: color-mix(in srgb, var(--tone) 14%, transparent); flex: none; }
.db-kpi__label { font-size: var(--text-xs); font-weight: 700; color: var(--mrp-text-secondary); line-height: 1.25; }
.db-kpi__value { margin: 8px 0 0; font-size: 1.85rem; line-height: 1.1; font-weight: 700; letter-spacing: -.02em; color: var(--mrp-text-primary); }
.db-kpi__sub { margin: 0; font-size: var(--text-xs); color: var(--mrp-text-secondary); min-height: 1.2em; }
.db-kpi__spark { margin-top: 8px; }

/* ── owners, funding, checks ── */
.db-trio { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: var(--space-4); margin-bottom: var(--space-5, 24px); }
.db-block { padding: 20px; display: flex; flex-direction: column; gap: 14px; }
.db-block__title { margin: 0; display: flex; align-items: center; gap: 8px; font-size: var(--text-base); font-weight: 700; color: var(--mrp-text-primary); }
.db-block__title > i { color: var(--mrp-primary); font-size: 1.15rem; }
.db-block__spark { margin-top: auto; }
.db-flow { display: flex; flex-direction: column; gap: 6px; }
.db-flow__row { display: flex; justify-content: space-between; align-items: baseline; font-size: var(--text-sm); color: var(--mrp-text-secondary); }
.db-flow__row strong { color: var(--mrp-text-primary); font-size: var(--text-base); }
.db-flow__track { height: 10px; border-radius: 999px; background: var(--mrp-surface-alt, var(--mrp-bg)); overflow: hidden; margin-bottom: 8px; }
.db-flow__fill { display: block; height: 100%; border-radius: 999px; transition: width .6s cubic-bezier(.2, .7, .2, 1); }
.db-flow__fill.is-in { background: linear-gradient(90deg, var(--mrp-accent-3), color-mix(in srgb, var(--mrp-accent-3) 60%, #fff)); }
.db-flow__fill.is-out { background: linear-gradient(90deg, var(--mrp-success), color-mix(in srgb, var(--mrp-success) 60%, #fff)); }
.db-facts { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px 16px; padding-top: 12px; border-top: 1px dashed var(--mrp-border); margin-top: auto; }
.db-facts > div { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.db-facts span { font-size: var(--text-xs); color: var(--mrp-text-secondary); font-weight: 600; }
.db-facts strong { font-size: var(--text-base); color: var(--mrp-text-primary); white-space: nowrap; }
.db-facts .is-up { color: var(--mrp-num-green); }
.db-facts .is-down { color: var(--mrp-num-red); }
.db-note { font-size: var(--text-xs); }
.db-mix { display: flex; height: 18px; border-radius: 999px; overflow: hidden; gap: 2px; background: var(--mrp-surface-alt, var(--mrp-bg)); }
.db-mix__seg { display: block; height: 100%; min-width: 4px; transition: width .6s cubic-bezier(.2, .7, .2, 1); }
.db-mix__seg.tone-primary, .db-dot.tone-primary { background: var(--mrp-primary); }
.db-mix__seg.tone-violet, .db-dot.tone-violet { background: var(--mrp-accent-4); }
.db-mix__seg.tone-amber, .db-dot.tone-amber { background: var(--mrp-accent-3); }
.db-legend { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 8px; }
.db-legend li { display: grid; grid-template-columns: 12px minmax(0, 1fr) auto auto; gap: 8px; align-items: center; font-size: var(--text-sm); color: var(--mrp-text-secondary); }
.db-legend strong { color: var(--mrp-text-primary); }
.db-legend small { width: 3ch; text-align: end; font-size: var(--text-xs); }
.db-dot { width: 12px; height: 12px; border-radius: 4px; }
.db-count { margin-inline-start: auto; display: inline-flex; gap: 4px; }
.db-count b { min-width: 22px; height: 22px; padding: 0 6px; display: inline-grid; place-items: center; border-radius: 999px; font-size: var(--text-xs); color: #fff; }
.db-count .is-good { background: var(--mrp-success); }
.db-count .is-warn { background: var(--mrp-accent-3); }
.db-count .is-bad { background: var(--mrp-danger); }
.db-checks { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 8px; }
.db-check { display: flex; align-items: flex-start; gap: 10px; padding: 9px 12px; border-radius: 12px; font-size: var(--text-sm); line-height: 1.4; color: var(--mrp-text-primary); background: color-mix(in srgb, var(--c) 9%, transparent); border: 1px solid color-mix(in srgb, var(--c) 22%, transparent); }
.db-check > i { color: var(--c); font-size: 1.1rem; margin-top: 1px; flex: none; }
.db-check.is-good { --c: var(--mrp-success); }
.db-check.is-warn { --c: var(--mrp-accent-3); }
.db-check.is-bad { --c: var(--mrp-danger); }
.db-check.is-info { --c: var(--mrp-info, var(--mrp-primary)); }

/* ── charts ── */
.db-charts { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-4); }
.db-chart { padding: 18px 18px 12px; }
.db-chart__head { display: flex; align-items: flex-start; gap: 12px; margin-bottom: 10px; }
.db-chart__icon { display: inline-grid; place-items: center; width: 36px; height: 36px; border-radius: 12px; background: var(--mrp-primary-soft); color: var(--mrp-primary); font-size: 1.15rem; flex: none; }
.db-chart__titles { min-width: 0; flex: 1; }
.db-chart__titles h3 { margin: 0; font-size: var(--text-base); font-weight: 700; color: var(--mrp-text-primary); }
.db-chart__titles p { margin: 2px 0 0; font-size: var(--text-xs); color: var(--mrp-text-secondary); }
.db-chip { flex: none; padding: 5px 11px; border-radius: 999px; font-size: var(--text-xs); font-weight: 700; color: var(--mrp-primary); background: var(--mrp-primary-soft); white-space: nowrap; font-variant-numeric: tabular-nums; }

/* ── empty ── */
.db-empty { display: flex; flex-direction: column; align-items: center; gap: 10px; padding: 56px 24px; text-align: center; border-radius: 24px; }
.db-empty__icon { display: inline-grid; place-items: center; width: 72px; height: 72px; border-radius: 22px; font-size: 2rem; color: var(--mrp-primary); background: var(--mrp-primary-soft); }
.db-empty__title { margin: 6px 0 0; font-size: 1.25rem; color: var(--mrp-text-primary); }

@keyframes db-rise { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }
@media (prefers-reduced-motion: reduce) { .db-kpi { animation: none; } .db-card, .db-tile, .db-flow__fill, .db-mix__seg { transition: none; } .db-card:hover, .db-tile:hover { transform: none; } }
@media (max-width: 1200px) { .db-cards { grid-template-columns: repeat(2, minmax(0, 1fr)); } .db-trio { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 900px) { .db-hero { grid-template-columns: minmax(0, 1fr); padding: 22px; } .db-charts { grid-template-columns: minmax(0, 1fr); } }
@media (max-width: 640px) { .db-trio, .db-cards { grid-template-columns: minmax(0, 1fr); } .db-hero__tiles { grid-template-columns: minmax(0, 1fr); } .db-kpi__value { font-size: 1.6rem; } }
</style>
