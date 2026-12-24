<script setup>
/**
 * Projects/SalesPlan/Edit.vue
 *
 * The form of ONE sales plan, chosen (or added, or copied) on the list page (Index.vue). The other plans of
 * the same phase are not shown here, but they are sent along when saving and counted by the server.
 *
 *   1. What does it sell?       categories and properties (the same unit type can be split between plans)
 *   2. How do sales start?      on a date, or when construction reaches a % (+ a wait)
 *   3. What is for sale, at what price?   by unit · by property · by area, and its payment plan
 *   4. How fast does it sell?   period, spread, % of the units sold, price rise
 *   5. The sales agent
 *
 * The numbers (sales, cash by year, commission) are worked out by the server — the same
 * engine the Results will use — for ALL the plans of the phase together, and refresh a
 * moment after the user stops typing. Months are typed as numbers from the study start;
 * the page always shows the real date (mm/yyyy) next to them.
 */
import { computed, reactive, ref, watch, onMounted, onBeforeUnmount } from 'vue';
import axios from 'axios';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { leaveNewForm } from '@/Utils/freshAfterBack';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import SalesBars from '@/Components/SalesBars.vue';
import {
    MODES, SPREADS, RISE_EVERY, USE_LABELS, fmt, dateOf, typedSalesStart, curvePoints,
    yearsIn, evenYearly, yearlyTotal, fitYearly, phaseForm, newPlanForm, phasePayload, forSaleOf, priceOf, salePercentOf, priceFactor,
    toggleScope, inScope, isTyped,
} from '@/Utils/salesPlan';
import { useTranslate } from '@/composables/useTranslate';
import { vWindow } from '@/composables/useWindowFocus';
import { problemText } from '@/Utils/serverProblem';
import StaleNumbers from '@/Components/StaleNumbers.vue';

const props = defineProps({
    project: { type: Object, required: true },
    phases: { type: Array, default: () => [] },
    installmentPlans: { type: Array, default: () => [] },
    open: { type: Object, default: () => ({}) },          // what the list asked to open
    planNames: { type: Array, default: () => [] },        // the names every saved sales plan of the study has
    sectionStatus: { type: Object, default: () => ({}) },
});

const { t } = useTranslate();
const MAX_PLANS = 12;

const form = useForm({ phases: props.phases.map(phaseForm) });
// A new plan is numbered across the whole study, so two phases never both get "Sales plan 1".
function freeName(plans) {
    const used = new Set([...props.planNames, ...plans.map((p) => p.name)]);
    let n = 1;
    while (used.has('Sales plan ' + n) || used.has(t('Sales plan :n', { n }))) n++;
    return { n, name: t('Sales plan :n', { n }) };
}
// A plan that was never saved gets its name in the language of the page.
form.phases.forEach((ph) => ph.plans.forEach((pl) => { if (!pl.id && pl.name === 'Sales plan 1') { pl.name = ''; pl.name = freeName(ph.plans).name; } }));

const summaries = reactive(props.phases.map((p) => p.summary));
const active = ref(0);                                   // the selling phase on show
const planAt = reactive(props.phases.map(() => 0));      // the sales plan on show, in each phase
const expanded = ref(false);
function onKey(e) { if (e.key === 'Escape') expanded.value = false; }
if (typeof window !== 'undefined') window.addEventListener('keydown', onKey);

// ── open what the list asked for ────────────────────────────────
onMounted(() => {
    const o = props.open || {};
    const i = props.phases.findIndex((p) => (p.id ?? 0) === o.phase);
    if (i >= 0) active.value = i;
    const ph = form.phases[active.value];
    if (!ph) return;
    const j = ph.plans.findIndex((p) => p.id === o.plan);
    if (j >= 0) planAt[active.value] = j;
    if (o.new && props.phases[active.value].saved) addPlan();
});

const EMPTY = { counts: {}, totals: {}, yearly: [], plan_totals: [], view: null };

const phase = computed(() => props.phases[active.value]);
const plansOf = computed(() => form.phases[active.value].plans);
const cur = computed(() => plansOf.value[planAt[active.value]] || plansOf.value[0]);
const multi = computed(() => plansOf.value.length > 1);
const sum = computed(() => summaries[active.value]?.plans?.[planAt[active.value]] || EMPTY);
const phaseTotal = computed(() => summaries[active.value]?.total || EMPTY);
const counts = computed(() => sum.value.counts || {});
const totals = computed(() => sum.value.totals || {});
const start = computed(() => props.project.start_month);
const cur$ = computed(() => props.project.currency);
const hasPhases = computed(() => props.phases.length > 1);

// Only the phase on show is sent, so the server numbers its errors from 0.
const prefix = computed(() => 'phases.0.plans.' + planAt[active.value] + '.');
const err = (field) => form.errors[prefix.value + field];
// An error in something this page does not show (another plan of the phase) must still be seen.
const otherError = computed(() => Object.entries(form.errors).find(([k]) => !k.startsWith(prefix.value))?.[1]);

// ── The inventory as THIS plan sees it (its categories and properties, minus what other plans use) ──
const inv = computed(() => phase.value.inventory);
const view = computed(() => {
    if (sum.value.view) return sum.value.view;
    const types = inv.value.unit_types.filter((tp) => inScope(cur.value.categories, tp.project_type) && inScope(cur.value.building_ids, tp.building_id));
    return {
        unit_types: types.map((tp) => ({ ...tp, free_all: tp.free })),
        properties: inv.value.properties.filter((p) => inScope(cur.value.building_ids, p.building_id)),
        uses: inv.value.uses.filter((u) => inScope(cur.value.categories, u.category)),
    };
});
const priceTypes = computed(() => view.value.unit_types);
const hasUnits = computed(() => inv.value.unit_types.length > 0);
const scopeEmpty = computed(() => hasUnits.value && view.value.unit_types.length === 0);
const availUnits = computed(() => view.value.unit_types.reduce((s, tp) => s + (Number(tp.free) || 0), 0));
const availArea = computed(() => view.value.unit_types.reduce((s, tp) => s + (Number(tp.free) || 0) * (Number(tp.saleable_area_sqm) || 0), 0));

// The row typed for a unit type / property / use (the rows are kept for everything in the phase).
const rowU = (key) => cur.value.unit_rows.find((r) => r.key === key);
const rowP = (id) => cur.value.property_rows.find((r) => Number(r.building_id) === Number(id));
const rowA = (cat) => cur.value.use_rows.find((r) => r.category === cat);
const rowErrOf = (list, finder, field) => {
    const i = cur.value[list].indexOf(finder);
    return i < 0 ? undefined : err(list + '.' + i + '.' + field);
};

// ── Live numbers from the server ─────────────────────────────────
const timers = {};
const ticket = {};

function schedule(i) {
    clearTimeout(timers[i]);
    timers[i] = setTimeout(() => refresh(i), 350);
}

const stale = ref('');        // why the last change is not in the numbers
async function refresh(i) {
    const mine = (ticket[i] = (ticket[i] || 0) + 1);
    try {
        const res = await axios.post(route('projects.sales-plan.preview', props.project.id), { phase: phasePayload(form.phases[i]) });
        if (mine === ticket[i] && res?.data) { summaries[i] = res.data; stale.value = ''; }
    } catch (e) {
        // A half-typed value can be refused by the server; the last good numbers stay on screen, and the page says so.
        if (mine === ticket[i]) stale.value = problemText(e, t);
    }
}

watch(
    () => form.phases.map((p) => JSON.stringify(phasePayload(p))),
    (now, before) => { now.forEach((s, i) => { if (before && s !== before[i]) schedule(i); }); },
);
onBeforeUnmount(() => {
    Object.values(timers).forEach(clearTimeout);
    if (typeof window !== 'undefined') window.removeEventListener('keydown', onKey);
});

// ── The sales plans of a phase ───────────────────────────────────
function addPlan() {
    const ph = form.phases[active.value];
    if (ph.plans.length >= MAX_PLANS) return;
    const { n, name } = freeName(ph.plans);
    ph.plans.push(newPlanForm(phase.value.inventory, n, name));
    planAt[active.value] = ph.plans.length - 1;
    refresh(active.value);
}

// ── 1. What does it sell? ────────────────────────────────────────
const allCategories = computed(() => inv.value.uses.map((u) => u.category));
const allBuildings = computed(() => inv.value.properties.map((p) => Number(p.building_id)));

function toggleCategory(c) { cur.value.categories = toggleScope(cur.value.categories, allCategories.value, c); refresh(active.value); }
function toggleBuilding(id) { cur.value.building_ids = toggleScope(cur.value.building_ids, allBuildings.value, Number(id)); refresh(active.value); }

// ── 2. How sales start ───────────────────────────────────────────
const salesStartMonth = computed(() => (cur.value.launch_mode === 'construction' && !sum.value.launch_pending && sum.value.sales_start !== undefined
    ? sum.value.sales_start : typedSalesStart(cur.value)));
const constructionMode = computed(() => cur.value.launch_mode === 'construction');
// Is a construction plan covering this phase, and does it reach the typed %?
const linked = computed(() => !!summaries[active.value]?.construction_linked);
const reached = computed(() => constructionMode.value && linked.value && !sum.value.launch_pending && sum.value.construction_month !== undefined && sum.value.construction_month !== null);

// ── 3. Prices ────────────────────────────────────────────────────
const rowOf = (key) => (sum.value.rows || {})[key];

const missingPrice = computed(() => {
    if (cur.value.pricing_mode === 'unit') {
        return priceTypes.value.some((tp) => forSaleOf(tp, rowU(tp.key)).sale > 0 && !(priceOf(tp.price_per_sqm, rowU(tp.key)) > 0));
    }
    const list = cur.value.pricing_mode === 'property' ? view.value.properties : view.value.uses;
    return list.some((it) => {
        const r = cur.value.pricing_mode === 'property' ? rowP(it.building_id) : rowA(it.category);
        return salePercentOf(r) > 0 && it.free_area_sqm > 0 && !(priceOf(it.avg_price_per_sqm, r) > 0);
    });
});

/** Green = the Price Card's price, blue = typed by the user, amber = nothing yet. */
function priceTone(card, row) {
    if (isTyped(row.price_per_sqm)) return 'typed';
    return card !== null && card !== undefined ? 'card' : 'none';
}

const riseFactor = computed(() => priceFactor(salesStartMonth.value, cur.value.price_rise_percent, cur.value.price_rise_every_months));

function useLabel(c) { return t(USE_LABELS[c] || c); }
function typeLabel(tp) {
    return tp.unit_name + ' · ' + fmt(tp.saleable_area_sqm, 2) + ' m²' + (tp.floor_type_name ? ' · ' + tp.floor_type_name : '');
}
const chosenPlan = computed(() => props.installmentPlans.find((p) => p.id === cur.value.installment_plan_id) || null);
const phasePlanLabel = computed(() => (chosenPlan.value
    ? t('Default: :name', { name: chosenPlan.value.name })
    : t('Default: none (paid in full when sold)')));
const planWarnings = computed(() => (sum.value.plan_totals || []).filter((p) => p.plan_id && Math.abs(p.percent - 100) > 0.01));

// ── 4. How fast it sells ─────────────────────────────────────────
const years = computed(() => yearsIn(cur.value.sales_period_months));
const yearlyOk = computed(() => cur.value.spread !== 'yearly' || Math.abs(yearlyTotal(cur.value.yearly_percents) - 100) < 0.01);

function chooseSpread(key) {
    cur.value.spread = key;
    if (key === 'yearly') cur.value.yearly_percents = fitYearly(cur.value.yearly_percents, years.value);
}
watch(years, () => {
    form.phases.forEach((ph) => ph.plans.forEach((p) => { if (p.spread === 'yearly') p.yearly_percents = fitYearly(p.yearly_percents, yearsIn(p.sales_period_months)); }));
});
function evenOut() { cur.value.yearly_percents = evenYearly(years.value); }

// ── The results of this plan (at the end of the page) ─────────────────────────
const rsTotals = computed(() => sum.value.totals || {});

// ── Save ─────────────────────────────────────────────────────────
const canSave = computed(() => !form.processing && plansOf.value.every((p) => p.spread !== 'yearly' || Math.abs(yearlyTotal(p.yearly_percents) - 100) < 0.01));

// Saves this phase only: its other plans go along unchanged, other phases are not touched.
function submit() {
    const i = active.value;
    form.transform((d) => ({ phases: [phasePayload(d.phases[i])] })).put(route('projects.sales-plan.update', props.project.id), leaveNewForm());
}
</script>

<template>
    <Head :title="t('Sales Plan')" />

    <AppLayout>
        <template #header>
            <div class="mrp-header-row">
                <div>
                    <Link :href="route('projects.edit', project.id)" class="mrp-header-back">
                        ← {{ project.name }}
                    </Link>
                    <h1 class="mrp-header-title">{{ t('Sales Plan') }}</h1>
                    <p class="mrp-header-sub">{{ t('When sales start, what is sold at what price, how fast it sells, and how the cash comes in.') }}</p>
                </div>
                <div class="mrp-header-actions">
                    <Link :href="route('projects.sales-plan.index', project.id)" class="mrp-btn mrp-btn--outline" data-test="back-to-list">← {{ t('Back to the list') }}</Link>
                </div>
            </div>
        </template>

        <ProjectNav :project="project" active="sales_plan" :section-status="sectionStatus" />

        <StaleNumbers :problem="stale" />

        <div v-if="otherError" class="mrp-alert mrp-alert--danger" role="alert" data-test="other-error">
            <div class="mrp-alert__body"><p class="mrp-alert__message">{{ otherError }}</p></div>
        </div>

        <div class="mrp-card sp-plans" data-test="plan-head">
            <p v-if="hasPhases" class="mrp-body-sm sp-note" data-test="phase-name">{{ t('Phase') }}: <strong>{{ phase.name }}</strong></p>
            <div class="mrp-form-group sp-planhead__name">
                <label class="mrp-form-label" for="sp-plan-name">{{ t('Name of this sales plan') }}</label>
                <input id="sp-plan-name" v-model="cur.name" type="text" maxlength="120" class="mrp-input" data-test="plan-name" />
                <p v-if="err('name')" class="mrp-form-error">{{ err('name') }}</p>
            </div>
        </div>

        <!-- The picture at a glance -->
        <div class="sp-kpis" data-test="summary">
            <div class="mrp-card sp-kpi">
                <p class="mrp-body-sm sp-note sp-kpi__label"><i class="ti ti-tag" aria-hidden="true"></i> {{ t('Sales value today') }}</p>
                <p class="mrp-num sp-kpi__value" data-test="kpi-today">{{ fmt(totals.sales_today) }}</p>
                <p class="mrp-body-sm sp-note sp-kpi__sub">{{ cur$ }} · {{ t('at the prices you typed') }}</p>
            </div>
            <div class="mrp-card sp-kpi">
                <p class="mrp-body-sm sp-note sp-kpi__label"><i class="ti ti-trending-up" aria-hidden="true"></i> {{ t('Sales at their sale dates') }}</p>
                <p class="mrp-num sp-kpi__value" data-test="kpi-booked">{{ fmt(totals.sales_booked) }}</p>
                <p class="mrp-body-sm sp-note sp-kpi__sub" data-test="kpi-booked-sub">{{ cur$ }} · {{ t('prices ×:f at the start of sales', { f: fmt(riseFactor, 2) }) }}</p>
            </div>
            <div class="mrp-card sp-kpi">
                <p class="mrp-body-sm sp-note sp-kpi__label"><i class="ti ti-home-2" aria-hidden="true"></i> {{ t('Units') }}</p>
                <p class="mrp-num sp-kpi__value" data-test="kpi-units">{{ fmt(counts.units_sale) }} <span class="sp-kpi__unit">{{ t('for sale') }}</span></p>
                <p class="mrp-body-sm sp-note sp-kpi__sub" data-test="kpi-units-sub">
                    {{ t('of :n units available to this plan', { n: fmt(availUnits) }) }}<template v-if="counts.units_frozen"> · {{ fmt(counts.units_frozen) }} {{ t('handed to the landowner') }}</template>
                </p>
            </div>
            <div class="mrp-card sp-kpi">
                <p class="mrp-body-sm sp-note sp-kpi__label"><i class="ti ti-cash" aria-hidden="true"></i> {{ t('Average price per m²') }}</p>
                <p class="mrp-num sp-kpi__value" data-test="kpi-avg">{{ counts.avg_price_per_sqm ? fmt(counts.avg_price_per_sqm) : '—' }}</p>
                <p class="mrp-body-sm sp-note sp-kpi__sub">{{ cur$ }} · {{ fmt(counts.area_sale) }} m² {{ t('for sale') }}</p>
            </div>
        </div>

        <div v-if="multi && phaseTotal.counts?.units_rent > 0" class="mrp-alert mrp-alert--info sp-unassigned" data-test="unassigned-note">
            <i class="ti ti-info-circle mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body">
                <p class="mrp-alert__message">{{ t(':n units (:m m²) are in no sales plan, so they are kept for rent.', { n: fmt(phaseTotal.counts.units_rent), m: fmt(phaseTotal.counts.area_rent) }) }}</p>
            </div>
        </div>

        <div class="sp-grid">
            <div class="sp-main">

                <!-- 1. WHAT DOES THIS PLAN SELL -->
                <div class="mrp-card mrp-form-section sp-card" data-test="card-scope">
                    <div class="sp-card__head">
                        <span class="sp-step">1</span>
                        <div class="sp-card__title">
                            <p class="mrp-form-section__title">{{ t('What does this sales plan sell?') }}</p>
                            <p class="mrp-body-sm sp-note">{{ t('Tick the categories and the properties. Two plans may sell the same unit type — you share its units out in step 3.') }}</p>
                        </div>
                    </div>

                    <p class="mrp-form-label">{{ t('Categories') }}</p>
                    <div class="sp-chips" role="group" :aria-label="t('Categories')">
                        <button
                            v-for="u in inv.uses" :key="u.category" type="button" class="sp-check" :class="{ 'sp-check--on': inScope(cur.categories, u.category) }"
                            :aria-pressed="inScope(cur.categories, u.category)" :data-test="'scope-category-' + u.category" @click="toggleCategory(u.category)"
                        >
                            <i class="ti sp-check__box" :class="inScope(cur.categories, u.category) ? 'ti-square-check-filled' : 'ti-square'" aria-hidden="true"></i>
                            <span class="sp-check__name">{{ useLabel(u.category) }}</span>
                            <span class="sp-check__sub">{{ fmt(u.free_units) }} {{ t('units') }}</span>
                        </button>
                    </div>

                    <p class="mrp-form-label sp-scope__label">{{ t('Properties') }}</p>
                    <div class="sp-chips" role="group" :aria-label="t('Properties')">
                        <button
                            v-for="p in inv.properties" :key="p.building_id" type="button" class="sp-check" :class="{ 'sp-check--on': inScope(cur.building_ids, Number(p.building_id)) }"
                            :aria-pressed="inScope(cur.building_ids, Number(p.building_id))" :data-test="'scope-building-' + p.building_id" @click="toggleBuilding(p.building_id)"
                        >
                            <i class="ti sp-check__box" :class="inScope(cur.building_ids, Number(p.building_id)) ? 'ti-square-check-filled' : 'ti-square'" aria-hidden="true"></i>
                            <span class="sp-check__name">{{ p.building_name }}</span>
                            <span class="sp-check__sub">{{ fmt(p.free_units) }} {{ t('units') }}</span>
                        </button>
                    </div>

                    <p v-if="!scopeEmpty" class="sp-planfact" data-test="scope-summary">
                        <i class="ti ti-checklist" aria-hidden="true"></i>
                        {{ t(':n unit types · :u units available · :a m²', { n: fmt(view.unit_types.length), u: fmt(availUnits), a: fmt(availArea) }) }}
                    </p>
                    <div v-else class="mrp-alert mrp-alert--warning" data-test="scope-empty">
                        <i class="ti ti-alert-triangle mrp-alert__icon" aria-hidden="true"></i>
                        <div class="mrp-alert__body">
                            <p class="mrp-alert__message">{{ t('Nothing is selected yet. Tick at least one category and one property for this sales plan.') }}</p>
                        </div>
                    </div>
                </div>

                <!-- 2. HOW SALES START -->
                <div class="mrp-card mrp-form-section sp-card" data-test="card-launch">
                    <div class="sp-card__head">
                        <span class="sp-step">2</span>
                        <div class="sp-card__title">
                            <p class="mrp-form-section__title">{{ t('How do sales start?') }}</p>
                            <p class="mrp-body-sm sp-note">{{ t('Sales can start on a date, or only after the construction reaches a set percentage.') }}</p>
                        </div>
                    </div>

                    <div class="sp-choice" role="radiogroup" :aria-label="t('How do sales start?')">
                        <button type="button" role="radio" class="sp-tile" :class="{ 'sp-tile--on': !constructionMode }" :aria-checked="!constructionMode" data-test="launch-date" @click="cur.launch_mode = 'date'">
                            <i class="ti ti-calendar-event sp-tile__icon" aria-hidden="true"></i>
                            <span class="sp-tile__name">{{ t('On a date') }}</span>
                            <span class="sp-tile__hint">{{ t('Sales start a number of months after the phase starts.') }}</span>
                        </button>
                        <button type="button" role="radio" class="sp-tile" :class="{ 'sp-tile--on': constructionMode }" :aria-checked="constructionMode" data-test="launch-construction" @click="cur.launch_mode = 'construction'">
                            <i class="ti ti-building-community sp-tile__icon" aria-hidden="true"></i>
                            <span class="sp-tile__name">{{ t('By construction progress') }}</span>
                            <span class="sp-tile__hint">{{ t('Sales start once a set share of the construction cost is done.') }}</span>
                        </button>
                    </div>

                    <div v-if="constructionMode" class="sp-construction" data-test="construction-box">
                        <div class="mrp-form-grid-2">
                            <div class="mrp-form-group">
                                <label class="mrp-form-label">{{ t('Construction completed before sales (%)') }}</label>
                                <input v-model.number="cur.launch_progress_percent" type="number" min="0" max="100" step="0.5" class="mrp-input" data-test="launch-percent" />
                                <p class="mrp-body-sm sp-note">{{ t('Measured as a share of the phase’s total construction cost.') }}</p>
                                <p v-if="err('launch_progress_percent')" class="mrp-form-error">{{ err('launch_progress_percent') }}</p>
                            </div>
                            <div class="mrp-form-group">
                                <label class="mrp-form-label">{{ t('Wait after reaching it (months)') }}</label>
                                <input v-model.number="cur.launch_wait_months" type="number" min="0" max="120" class="mrp-input" data-test="launch-wait" />
                                <p class="mrp-body-sm sp-note">{{ t('Time for approvals and registration before the first sale.') }}</p>
                                <p v-if="err('launch_wait_months')" class="mrp-form-error">{{ err('launch_wait_months') }}</p>
                            </div>
                        </div>
                        <div v-if="reached" class="mrp-alert mrp-alert--success" data-test="construction-notice">
                            <i class="ti ti-circle-check mrp-alert__icon" aria-hidden="true"></i>
                            <div class="mrp-alert__body">
                                <p class="mrp-alert__message" data-test="construction-reached">{{ t('The construction of this phase reaches :p% in :d. Sales start :s.', { p: fmt(cur.launch_progress_percent, 1), d: dateOf(start, sum.construction_month), s: dateOf(start, sum.sales_start) }) }}</p>
                                <p class="mrp-alert__message">{{ t('The money spent on construction before the first sale is paid by the company (equity or loan).') }}</p>
                            </div>
                        </div>
                        <div v-else class="mrp-alert mrp-alert--info" data-test="construction-notice">
                            <i class="ti ti-hammer mrp-alert__icon" aria-hidden="true"></i>
                            <div class="mrp-alert__body">
                                <p v-if="linked" class="mrp-alert__message" data-test="construction-never">{{ t('The construction plans of this phase never reach :p%. Make them longer or lower the %.', { p: fmt(cur.launch_progress_percent, 1) }) }}</p>
                                <p v-else class="mrp-alert__message">{{ t('Create a construction plan for this phase. Sales start once its construction reaches :p%, plus the wait above. Until then, type the month sales will start below.', { p: fmt(cur.launch_progress_percent, 1) }) }}</p>
                                <p class="mrp-alert__message sp-soon"><Link :href="route('projects.construction.edit', project.id)" class="mrp-btn mrp-btn--outline" data-test="to-construction"><i class="ti ti-hammer" aria-hidden="true"></i> {{ linked ? t('Open Construction') : t('Create a construction plan') }}</Link></p>
                            </div>
                        </div>
                    </div>

                    <div class="mrp-form-grid-2 sp-months">
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Phase starts in month') }}</label>
                            <input v-model.number="cur.phase_start_month" type="number" min="0" max="600" class="mrp-input" data-test="phase-start" />
                            <div><span class="mrp-computed-date" data-test="phase-start-date">{{ dateOf(start, cur.phase_start_month) }}</span></div>
                            <p v-if="err('phase_start_month')" class="mrp-form-error">{{ err('phase_start_month') }}</p>
                        </div>
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ constructionMode ? (reached ? t('Sales start (set by the construction plan)') : t('If no construction plan reaches it: sales start after (months)')) : t('Sales start after (months)') }}</label>
                            <input v-model.number="cur.sales_start_after" type="number" min="0" max="600" class="mrp-input" :disabled="reached" data-test="sales-after" />
                            <div><span class="mrp-computed-date" data-test="sales-start-date">{{ dateOf(start, salesStartMonth) }}</span></div>
                            <p v-if="err('sales_start_after')" class="mrp-form-error">{{ err('sales_start_after') }}</p>
                        </div>
                    </div>
                    <p class="mrp-body-sm sp-note">{{ t('Months are counted from the study start (:date). Change the start date of the study and everything moves with it.', { date: dateOf(start, 0) }) }}</p>

                    <!-- Timeline -->
                    <ol class="sp-timeline" data-test="timeline">
                        <li class="sp-timeline__item"><span class="sp-timeline__date">{{ dateOf(start, cur.phase_start_month) }}</span><span class="sp-timeline__name">{{ t('Phase starts') }}</span></li>
                        <li class="sp-timeline__item sp-timeline__item--on"><span class="sp-timeline__date">{{ dateOf(start, salesStartMonth) }}</span><span class="sp-timeline__name">{{ t('First sale') }}</span></li>
                        <li class="sp-timeline__item"><span class="sp-timeline__date">{{ dateOf(start, sum.sales_end) }}</span><span class="sp-timeline__name">{{ t('Last sale') }}</span></li>
                        <li class="sp-timeline__item"><span class="sp-timeline__date">{{ sum.last_cash_month !== null && sum.last_cash_month !== undefined ? dateOf(start, sum.last_cash_month) : '—' }}</span><span class="sp-timeline__name">{{ t('Last payment received') }}</span></li>
                    </ol>
                </div>

                <!-- 3. WHAT IS FOR SALE, AT WHAT PRICE -->
                <div class="mrp-card mrp-form-section sp-card" data-test="card-pricing">
                    <div class="sp-card__head">
                        <span class="sp-step">3</span>
                        <div class="sp-card__title">
                            <p class="mrp-form-section__title">{{ t('What is for sale, and at what price?') }}</p>
                            <p class="mrp-body-sm sp-note">{{ t('Choose how you want to price this sales plan. What you type in each way is kept when you switch.') }}</p>
                        </div>
                    </div>

                    <div class="sp-choice sp-choice--3" role="radiogroup" :aria-label="t('Pricing mode')">
                        <button v-for="m in MODES" :key="m.key" type="button" role="radio" class="sp-tile" :class="{ 'sp-tile--on': cur.pricing_mode === m.key }" :aria-checked="cur.pricing_mode === m.key" :data-test="'mode-' + m.key" @click="cur.pricing_mode = m.key">
                            <i class="ti sp-tile__icon" :class="m.icon" aria-hidden="true"></i>
                            <span class="sp-tile__name">{{ t(m.label) }}</span>
                            <span class="sp-tile__hint">{{ t(m.hint) }}</span>
                        </button>
                    </div>

                    <!-- Payment plan of this sales plan -->
                    <div class="sp-payblock" data-test="panel-customers">
                        <div class="sp-payblock__head">
                            <i class="ti ti-credit-card sp-panel__icon" aria-hidden="true"></i>
                            <div>
                                <label class="sp-panel__title" for="sp-phase-plan">{{ t('Payment plan for this sales plan') }}</label>
                                <p class="mrp-body-sm sp-note">{{ t('Every row below uses this plan unless you pick another one for that row.') }}</p>
                            </div>
                        </div>
                        <select id="sp-phase-plan" v-model="cur.installment_plan_id" class="mrp-input mrp-select" data-test="phase-plan">
                            <option :value="null">{{ t('No plan — paid in full when sold') }}</option>
                            <option v-for="p in installmentPlans" :key="p.id" :value="p.id">{{ p.name }}</option>
                        </select>
                        <p v-if="chosenPlan" class="sp-planfact" data-test="plan-hint">
                            <i class="ti ti-package-import" aria-hidden="true"></i>
                            <template v-if="chosenPlan.has_delivery && chosenPlan.delivery_pct > 0">{{ t('Delivery payment: :p% after :m months from the sale.', { p: fmt(chosenPlan.delivery_pct, 2), m: chosenPlan.delivery_start_month }) }}</template>
                            <template v-else>{{ t('This plan has no delivery payment.') }}</template>
                        </p>
                        <p v-else class="mrp-body-sm sp-note">{{ t('Plans are made in Settings → Installment Plans.') }}</p>
                        <p v-if="err('installment_plan_id')" class="mrp-form-error">{{ err('installment_plan_id') }}</p>

                        <div v-if="installmentPlans.length === 0" class="mrp-alert mrp-alert--info" data-test="no-plans">
                            <i class="ti ti-info-circle mrp-alert__icon" aria-hidden="true"></i>
                            <div class="mrp-alert__body">
                                <p class="mrp-alert__message">{{ t('There are no payment plans yet.') }}</p>
                                <Link :href="route('installment-plans.index')" class="mrp-link-btn">{{ t('Create a payment plan') }} →</Link>
                            </div>
                        </div>
                        <div v-for="w in planWarnings" :key="w.plan_id" class="mrp-alert mrp-alert--warning" data-test="plan-warning">
                            <i class="ti ti-alert-triangle mrp-alert__icon" aria-hidden="true"></i>
                            <div class="mrp-alert__body">
                                <p class="mrp-alert__message">{{ t('The plan “:name” collects :p% of the price, not 100%.', { name: w.label, p: fmt(w.percent, 2) }) }}</p>
                            </div>
                        </div>
                    </div>

                    <div v-if="!hasUnits" class="mrp-alert mrp-alert--info" data-test="no-units">
                        <i class="ti ti-info-circle mrp-alert__icon" aria-hidden="true"></i>
                        <div class="mrp-alert__body">
                            <p class="mrp-alert__message">{{ t('This phase has no properties yet. Add its properties first, then come back to price them.') }}</p>
                            <Link :href="route('projects.properties', project.id)" class="mrp-link-btn">{{ t('Go to Properties') }} →</Link>
                        </div>
                    </div>

                    <template v-else-if="!scopeEmpty">
                        <div v-if="missingPrice" class="mrp-alert mrp-alert--warning" data-test="missing-price">
                            <i class="ti ti-alert-triangle mrp-alert__icon" aria-hidden="true"></i>
                            <div class="mrp-alert__body">
                                <p class="mrp-alert__message">{{ t('Some of what is for sale has no price. Type a price per m² in the table, or create its Price Card.') }}</p>
                                <Link :href="route('projects.price-cards.index', project.id)" class="mrp-link-btn">{{ t('Go to Price Cards') }} →</Link>
                            </div>
                        </div>

                        <p class="sp-legend" data-test="price-legend">
                            <span class="sp-legend__item sp-legend__item--card"><i class="sp-legend__dot"></i>{{ t('Green: the price from the Price Card') }}</span>
                            <span class="sp-legend__item sp-legend__item--typed"><i class="sp-legend__dot"></i>{{ t('Blue: a price you typed') }}</span>
                        </p>

                        <!-- BY UNIT -->
                        <div v-if="cur.pricing_mode === 'unit'" class="sp-table-wrap" data-test="table-unit">
                            <table class="sp-table">
                                <thead>
                                    <tr>
                                        <th>{{ t('Unit type') }}</th>
                                        <th class="sp-num">{{ t('Available') }}</th>
                                        <th class="sp-num">{{ t('For sale') }}</th>
                                        <th class="sp-num">{{ t('Price per m²') }} ({{ cur$ }})</th>
                                        <th>{{ t('Payment plan') }}</th>
                                        <th class="sp-num">{{ t('Value today') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="tp in priceTypes" :key="tp.key" data-test="unit-row">
                                        <td :data-label="t('Unit type')">
                                            <strong>{{ typeLabel(tp) }}</strong>
                                            <span class="sp-sub">{{ tp.building_name }}<template v-if="tp.frozen"> · {{ t(':n handed to the landowner', { n: tp.frozen }) }}</template></span>
                                        </td>
                                        <td class="sp-num" :data-label="t('Available')">
                                            <span data-test="unit-free">{{ fmt(tp.free) }}</span>
                                            <span v-if="tp.free_all > tp.free" class="sp-sub" data-test="unit-shared">{{ t('of :n free — the rest is in other plans', { n: fmt(tp.free_all) }) }}</span>
                                        </td>
                                        <td class="sp-num" :data-label="t('For sale')">
                                            <input v-model.number="rowU(tp.key).units_for_sale" type="number" min="0" :max="tp.free" :placeholder="String(tp.free)" class="mrp-input sp-input" data-test="unit-sale" :aria-label="t('For sale')" :disabled="tp.free === 0" />
                                            <p v-if="rowErrOf('unit_rows', rowU(tp.key), 'units_for_sale')" class="mrp-form-error">{{ rowErrOf('unit_rows', rowU(tp.key), 'units_for_sale') }}</p>
                                        </td>
                                        <td class="sp-num" :data-label="t('Price per m²')">
                                            <input v-model.number="rowU(tp.key).price_per_sqm" type="number" min="0" step="any" :placeholder="tp.price_per_sqm !== null ? fmt(tp.price_per_sqm, 2) : t('type a price')" class="mrp-input sp-input sp-input--wide" :class="'sp-price--' + priceTone(tp.price_per_sqm, rowU(tp.key))" data-test="unit-price" :aria-label="t('Price per m²')" />
                                            <p v-if="rowErrOf('unit_rows', rowU(tp.key), 'price_per_sqm')" class="mrp-form-error">{{ rowErrOf('unit_rows', rowU(tp.key), 'price_per_sqm') }}</p>
                                            <span v-if="priceTone(tp.price_per_sqm, rowU(tp.key)) === 'typed'" class="sp-src sp-src--typed" data-test="unit-src">{{ t('typed by you') }}<template v-if="tp.price_per_sqm !== null"> · <button type="button" class="sp-reset" data-test="unit-reset" @click="rowU(tp.key).price_per_sqm = null">{{ t('use the Price Card price') }}</button></template></span>
                                            <span v-else-if="priceTone(tp.price_per_sqm, rowU(tp.key)) === 'card'" class="sp-src sp-src--card" data-test="unit-src">{{ t('from the Price Card') }}</span>
                                            <span v-else class="sp-src sp-src--none" data-test="unit-src">{{ t('no Price Card') }}</span>
                                        </td>
                                        <td :data-label="t('Payment plan')">
                                            <select v-model="rowU(tp.key).installment_plan_id" class="mrp-input mrp-select sp-select" data-test="unit-plan" :aria-label="t('Payment plan')">
                                                <option :value="null">{{ phasePlanLabel }}</option>
                                                <option v-for="p in installmentPlans" :key="p.id" :value="p.id">{{ p.name }}</option>
                                            </select>
                                        </td>
                                        <td class="sp-num" :data-label="t('Value today')" data-test="unit-value">{{ rowOf(tp.key) ? fmt(rowOf(tp.key).value) : '—' }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- BY PROPERTY -->
                        <div v-else-if="cur.pricing_mode === 'property'" class="sp-table-wrap" data-test="table-property">
                            <table class="sp-table">
                                <thead>
                                    <tr>
                                        <th>{{ t('Property') }}</th>
                                        <th class="sp-num">{{ t('Saleable m²') }}</th>
                                        <th class="sp-num">{{ t('For sale (%)') }}</th>
                                        <th class="sp-num">{{ t('Price per m²') }} ({{ cur$ }})</th>
                                        <th>{{ t('Payment plan') }}</th>
                                        <th class="sp-num">{{ t('Value today') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="p in view.properties" :key="p.building_id" data-test="property-row">
                                        <td :data-label="t('Property')">
                                            <strong>{{ p.building_name }}</strong>
                                            <span class="sp-sub">≈ {{ fmt(p.free_units) }} {{ t('units') }}<template v-if="p.frozen_units"> · {{ t(':n handed to the landowner', { n: p.frozen_units }) }}</template></span>
                                        </td>
                                        <td class="sp-num" :data-label="t('Saleable m²')" data-test="property-area">{{ fmt(p.free_area_sqm, 2) }}</td>
                                        <td class="sp-num" :data-label="t('For sale (%)')">
                                            <input v-model.number="rowP(p.building_id).sale_percent" type="number" min="0" max="100" step="0.5" placeholder="100" class="mrp-input sp-input" data-test="property-percent" :aria-label="t('For sale (%)')" />
                                            <p v-if="rowErrOf('property_rows', rowP(p.building_id), 'sale_percent')" class="mrp-form-error">{{ rowErrOf('property_rows', rowP(p.building_id), 'sale_percent') }}</p>
                                        </td>
                                        <td class="sp-num" :data-label="t('Price per m²')">
                                            <input v-model.number="rowP(p.building_id).price_per_sqm" type="number" min="0" step="any" :placeholder="p.avg_price_per_sqm !== null ? fmt(p.avg_price_per_sqm, 2) : t('type a price')" class="mrp-input sp-input sp-input--wide" :class="'sp-price--' + priceTone(p.avg_price_per_sqm, rowP(p.building_id))" data-test="property-price" :aria-label="t('Price per m²')" />
                                            <p v-if="rowErrOf('property_rows', rowP(p.building_id), 'price_per_sqm')" class="mrp-form-error">{{ rowErrOf('property_rows', rowP(p.building_id), 'price_per_sqm') }}</p>
                                            <span v-if="priceTone(p.avg_price_per_sqm, rowP(p.building_id)) === 'typed'" class="sp-src sp-src--typed" data-test="property-src">{{ t('typed by you') }}<template v-if="p.avg_price_per_sqm !== null"> · <button type="button" class="sp-reset" @click="rowP(p.building_id).price_per_sqm = null">{{ t('use the Price Card price') }}</button></template></span>
                                            <span v-else-if="priceTone(p.avg_price_per_sqm, rowP(p.building_id)) === 'card'" class="sp-src sp-src--card" data-test="property-src">{{ t('average of its Price Cards') }}</span>
                                            <span v-else class="sp-src sp-src--none" data-test="property-src">{{ t('no Price Card') }}</span>
                                        </td>
                                        <td :data-label="t('Payment plan')">
                                            <select v-model="rowP(p.building_id).installment_plan_id" class="mrp-input mrp-select sp-select" :aria-label="t('Payment plan')">
                                                <option :value="null">{{ phasePlanLabel }}</option>
                                                <option v-for="pl in installmentPlans" :key="pl.id" :value="pl.id">{{ pl.name }}</option>
                                            </select>
                                        </td>
                                        <td class="sp-num" :data-label="t('Value today')" data-test="property-value">{{ rowOf(String(p.building_id)) ? fmt(rowOf(String(p.building_id)).value) : '—' }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- BY AREA -->
                        <div v-else class="sp-table-wrap" data-test="table-area">
                            <table class="sp-table">
                                <thead>
                                    <tr>
                                        <th>{{ t('Use') }}</th>
                                        <th class="sp-num">{{ t('Saleable m²') }}</th>
                                        <th class="sp-num">{{ t('For sale (%)') }}</th>
                                        <th class="sp-num">{{ t('Price per m²') }} ({{ cur$ }})</th>
                                        <th>{{ t('Payment plan') }}</th>
                                        <th class="sp-num">{{ t('Value today') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="u in view.uses" :key="u.category" data-test="area-row">
                                        <td :data-label="t('Use')">
                                            <strong>{{ useLabel(u.category) }}</strong>
                                            <span class="sp-sub">≈ {{ fmt(u.free_units) }} {{ t('units') }}</span>
                                        </td>
                                        <td class="sp-num" :data-label="t('Saleable m²')" data-test="area-area">{{ fmt(u.free_area_sqm, 2) }}</td>
                                        <td class="sp-num" :data-label="t('For sale (%)')">
                                            <input v-model.number="rowA(u.category).sale_percent" type="number" min="0" max="100" step="0.5" placeholder="100" class="mrp-input sp-input" data-test="area-percent" :aria-label="t('For sale (%)')" />
                                            <p v-if="rowErrOf('use_rows', rowA(u.category), 'sale_percent')" class="mrp-form-error">{{ rowErrOf('use_rows', rowA(u.category), 'sale_percent') }}</p>
                                        </td>
                                        <td class="sp-num" :data-label="t('Price per m²')">
                                            <input v-model.number="rowA(u.category).price_per_sqm" type="number" min="0" step="any" :placeholder="u.avg_price_per_sqm !== null ? fmt(u.avg_price_per_sqm, 2) : t('type a price')" class="mrp-input sp-input sp-input--wide" :class="'sp-price--' + priceTone(u.avg_price_per_sqm, rowA(u.category))" data-test="area-price" :aria-label="t('Price per m²')" />
                                            <p v-if="rowErrOf('use_rows', rowA(u.category), 'price_per_sqm')" class="mrp-form-error">{{ rowErrOf('use_rows', rowA(u.category), 'price_per_sqm') }}</p>
                                            <span v-if="priceTone(u.avg_price_per_sqm, rowA(u.category)) === 'typed'" class="sp-src sp-src--typed" data-test="area-src">{{ t('typed by you') }}<template v-if="u.avg_price_per_sqm !== null"> · <button type="button" class="sp-reset" @click="rowA(u.category).price_per_sqm = null">{{ t('use the Price Card price') }}</button></template></span>
                                            <span v-else-if="priceTone(u.avg_price_per_sqm, rowA(u.category)) === 'card'" class="sp-src sp-src--card" data-test="area-src">{{ t('average of its Price Cards') }}</span>
                                            <span v-else class="sp-src sp-src--none" data-test="area-src">{{ t('no Price Card') }}</span>
                                        </td>
                                        <td :data-label="t('Payment plan')">
                                            <select v-model="rowA(u.category).installment_plan_id" class="mrp-input mrp-select sp-select" :aria-label="t('Payment plan')">
                                                <option :value="null">{{ phasePlanLabel }}</option>
                                                <option v-for="pl in installmentPlans" :key="pl.id" :value="pl.id">{{ pl.name }}</option>
                                            </select>
                                        </td>
                                        <td class="sp-num" :data-label="t('Value today')" data-test="area-value">{{ rowOf(u.category) ? fmt(rowOf(u.category).value) : '—' }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <p v-if="cur.pricing_mode !== 'unit'" class="mrp-body-sm sp-note" data-test="approx-note">
                            <i class="ti ti-info-circle" aria-hidden="true"></i>
                            {{ t('In this mode the work is done in m². Unit counts are approximate (m² ÷ the average unit). Garden, parking and unique-unit premiums are not added.') }}
                        </p>
                        <p v-if="counts.units_frozen" class="mrp-body-sm sp-note" data-test="frozen-note">
                            <i class="ti ti-key" aria-hidden="true"></i>
                            {{ t(':n units were handed to the landowner (Land Cost). They are not for sale and not for rent.', { n: fmt(counts.units_frozen) }) }}
                        </p>
                    </template>

                    <!-- Price rise -->
                    <div class="sp-rise" data-test="price-rise">
                        <p class="mrp-form-label">{{ t('Prices rise over time') }}</p>
                        <div class="sp-rise__row">
                            <span>{{ t('Prices rise by') }}</span>
                            <input v-model.number="cur.price_rise_percent" type="number" min="0" max="100" step="0.5" class="mrp-input sp-input" data-test="rise-percent" :aria-label="t('Price rise (%)')" />
                            <span>% {{ t('every') }}</span>
                            <select v-model.number="cur.price_rise_every_months" class="mrp-input mrp-select sp-select sp-select--short" data-test="rise-every" :aria-label="t('Every how many months')">
                                <option v-for="n in RISE_EVERY" :key="n" :value="n">{{ n }} {{ t('months') }}</option>
                            </select>
                        </div>
                        <p class="mrp-body-sm sp-note" data-test="rise-explain">
                            {{ t('The prices above are today’s prices (study start :date). Sales start in :start, so they sell at ×:f.', { date: dateOf(start, 0), start: dateOf(start, salesStartMonth), f: fmt(riseFactor, 3) }) }}
                        </p>
                        <p v-if="err('price_rise_percent')" class="mrp-form-error">{{ err('price_rise_percent') }}</p>
                    </div>
                </div>

                <!-- 4. HOW FAST IT SELLS -->
                <div class="mrp-card mrp-form-section sp-card" data-test="card-pace">
                    <div class="sp-card__head">
                        <span class="sp-step">4</span>
                        <div class="sp-card__title">
                            <p class="mrp-form-section__title">{{ t('How fast does it sell?') }}</p>
                            <p class="mrp-body-sm sp-note">{{ t('The selling period, how the sales are spread over it, and how much of what is for sale is sold.') }}</p>
                        </div>
                    </div>

                    <div class="mrp-form-grid-2">
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Selling period (months)') }}</label>
                            <input v-model.number="cur.sales_period_months" type="number" min="1" max="240" class="mrp-input" data-test="period" />
                            <div><span class="mrp-computed-date" data-test="period-dates">{{ dateOf(start, salesStartMonth) }} → {{ dateOf(start, sum.sales_end ?? salesStartMonth) }}</span></div>
                            <p v-if="err('sales_period_months')" class="mrp-form-error">{{ err('sales_period_months') }}</p>
                        </div>
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Share of the units that are sold (%)') }}</label>
                            <input v-model.number="cur.sell_through_percent" type="number" min="0" max="100" step="0.5" class="mrp-input" data-test="sell-through" />
                            <p class="mrp-body-sm sp-note">{{ t('100% means everything for sale is sold during the period.') }}</p>
                            <p v-if="err('sell_through_percent')" class="mrp-form-error">{{ err('sell_through_percent') }}</p>
                        </div>
                    </div>

                    <p class="mrp-form-label" style="margin-top: var(--space-3);">{{ t('How the sales are spread') }}</p>
                    <div class="sp-spreads" role="radiogroup" :aria-label="t('How the sales are spread')">
                        <button v-for="s in SPREADS" :key="s.key" type="button" role="radio" class="sp-spread" :class="{ 'sp-spread--on': cur.spread === s.key }" :aria-checked="cur.spread === s.key" :data-test="'spread-' + s.key" @click="chooseSpread(s.key)">
                            <svg class="sp-spread__glyph" viewBox="0 0 64 28" aria-hidden="true">
                                <polyline :points="curvePoints(s.key, cur.sales_period_months, s.key === 'yearly' ? (cur.spread === 'yearly' ? cur.yearly_percents : evenYearly(years)) : [], 64, 28)" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />
                            </svg>
                            <span class="sp-spread__name">{{ t(s.label) }}</span>
                        </button>
                    </div>
                    <p class="mrp-body-sm sp-note" data-test="spread-hint">{{ t(SPREADS.find((s) => s.key === cur.spread).hint) }}</p>

                    <div v-if="cur.spread === 'yearly'" class="sp-yearly" data-test="yearly-box">
                        <div class="sp-yearly__grid">
                            <div v-for="(v, i) in cur.yearly_percents" :key="i" class="mrp-form-group">
                                <label class="mrp-form-label">{{ t('Year :n', { n: i + 1 }) }} (%)</label>
                                <input v-model.number="cur.yearly_percents[i]" type="number" min="0" max="100" step="0.5" class="mrp-input" data-test="yearly-input" />
                                <p v-if="err('yearly_percents.' + i)" class="mrp-form-error">{{ err('yearly_percents.' + i) }}</p>
                            </div>
                        </div>
                        <p class="mrp-body" data-test="yearly-status">
                            <span v-if="yearlyOk" class="mrp-badge mrp-badge--success">{{ t('Adds up to 100%.') }}</span>
                            <span v-else class="mrp-badge mrp-badge--danger">{{ t('Now :n% — the years must add up to 100%.', { n: fmt(yearlyTotal(cur.yearly_percents), 2) }) }}</span>
                            <button type="button" class="mrp-link-btn" data-test="yearly-even" @click="evenOut">{{ t('Split evenly') }}</button>
                        </p>
                        <p v-if="err('yearly_percents')" class="mrp-form-error">{{ err('yearly_percents') }}</p>
                    </div>
                </div>

                <!-- 5. THE AGENT -->
                <div class="mrp-card mrp-form-section sp-card" data-test="card-cash">
                    <div class="sp-card__head">
                        <span class="sp-step">5</span>
                        <div class="sp-card__title">
                            <p class="mrp-form-section__title">{{ t('What does the sales agent get?') }}</p>
                            <p class="mrp-body-sm sp-note">{{ t('Leave the commission at 0 if there is no sales agent.') }}</p>
                        </div>
                    </div>

                    <section class="sp-panel" data-test="panel-agent">
                        <div class="sp-agent">
                            <div>
                                <label class="mrp-form-label" for="sp-agent">{{ t('Commission (%)') }}</label>
                                <input id="sp-agent" v-model.number="cur.agent_percent" type="number" min="0" max="100" step="0.1" class="mrp-input sp-agent__input" data-test="agent-percent" />
                                <p v-if="err('agent_percent')" class="mrp-form-error">{{ err('agent_percent') }}</p>
                            </div>
                            <div>
                                <p class="mrp-form-label">{{ t('Calculated on') }}</p>
                                <div class="sp-seg" role="radiogroup" :aria-label="t('Calculated on')">
                                    <button type="button" role="radio" class="sp-seg__btn" :class="{ 'sp-seg__btn--on': cur.agent_base === 'sales' }" :aria-checked="cur.agent_base === 'sales'" data-test="agent-base-sales" @click="cur.agent_base = 'sales'">{{ t('Sales booked') }}</button>
                                    <button type="button" role="radio" class="sp-seg__btn" :class="{ 'sp-seg__btn--on': cur.agent_base === 'cash' }" :aria-checked="cur.agent_base === 'cash'" data-test="agent-base-cash" @click="cur.agent_base = 'cash'">{{ t('Cash collected') }}</button>
                                </div>
                            </div>
                            <div>
                                <p class="mrp-form-label">{{ t('Paid') }}</p>
                                <div class="sp-seg" role="radiogroup" :aria-label="t('Paid')">
                                    <button type="button" role="radio" class="sp-seg__btn" :class="{ 'sp-seg__btn--on': cur.agent_pay === 'monthly' }" :aria-checked="cur.agent_pay === 'monthly'" data-test="agent-pay-monthly" @click="cur.agent_pay = 'monthly'">{{ t('Every month') }}</button>
                                    <button type="button" role="radio" class="sp-seg__btn" :class="{ 'sp-seg__btn--on': cur.agent_pay === 'quarterly' }" :aria-checked="cur.agent_pay === 'quarterly'" data-test="agent-pay-quarterly" @click="cur.agent_pay = 'quarterly'">{{ t('At the end of each quarter') }}</button>
                                </div>
                            </div>
                        </div>
                        <p v-if="cur.agent_percent > 0" class="sp-planfact sp-planfact--strong" data-test="agent-total">
                            <i class="ti ti-cash" aria-hidden="true"></i>
                            {{ t('Total commission: :n :c', { n: fmt(totals.agent), c: cur$ }) }}
                        </p>
                    </section>
                </div>

                <!-- The results: wide, at the end -->
                <div class="mrp-card sp-results" data-test="results">
                    <div class="sp-results__head">
                        <p class="mrp-form-section__title" style="margin: 0;">{{ t('Sales and cash by year') }}</p>
                        <div class="sp-results__tools">
                            <button type="button" class="mrp-btn mrp-btn--secondary sp-expand" data-test="chart-expand" @click="expanded = true">
                                <i class="ti ti-arrows-maximize" aria-hidden="true"></i> {{ t('Expand') }}
                            </button>
                        </div>
                    </div>
                    <div class="sp-results__body">
                        <div class="sp-results__chart" data-test="chart-card">
                            <SalesBars :years="sum.yearly || []" :currency="cur$" size="lg" />
                        </div>
                        <div class="sp-results__facts" data-test="facts">
                            <p class="sp-panel__title">{{ t('In plain words') }}</p>
                            <ul class="sp-facts">
                                <li data-test="fact-sales">{{ t('Sales start in :a and finish in :b.', { a: dateOf(start, sum.sales_start ?? salesStartMonth), b: dateOf(start, sum.sales_end ?? salesStartMonth) }) }}</li>
                                <li data-test="fact-cash">{{ t('Cash collected: :n :c', { n: fmt(rsTotals.collected), c: cur$ }) }}</li>
                                <li v-if="rsTotals.collected_after > 0" class="sp-facts__warn" data-test="fact-after">{{ t(':n :c arrives after the study ends.', { n: fmt(rsTotals.collected_after), c: cur$ }) }}</li>
                                <li v-if="rsTotals.agent > 0" data-test="fact-agent">{{ t('Agent commission: :n :c', { n: fmt(rsTotals.agent), c: cur$ }) }}</li>
                                <li v-if="phaseTotal.counts?.units_rent > 0" data-test="fact-rent">{{ t(':n m² is kept for rent — its rent comes from the Rent step.', { n: fmt(phaseTotal.counts.area_rent) }) }}</li>
                            </ul>
                        </div>
                    </div>
                </div>

                <div class="sp-actions">
                    <button type="button" class="mrp-btn mrp-btn--primary" :disabled="!canSave" data-test="save" @click="submit">
                        {{ form.processing ? t('Saving…') : t('Save Sales Plan') }}
                    </button>
                </div>
            </div>
        </div>

        <div v-if="expanded" v-window class="sp-modal" role="dialog" aria-modal="true" :aria-label="t('Sales and cash by year')" data-test="chart-modal" @click.self="expanded = false">
            <div class="sp-modal__box">
                <div class="sp-results__head">
                    <p class="mrp-form-section__title" style="margin: 0;">{{ t('Sales and cash by year') }}</p>
                    <button type="button" class="mrp-btn mrp-btn--secondary" data-test="chart-close" @click="expanded = false">
                        <i class="ti ti-x" aria-hidden="true"></i> {{ t('Close') }}
                    </button>
                </div>
                <SalesBars :years="sum.yearly || []" :currency="cur$" size="xl" />
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
/* Only the tokens of the REVERO Blueprint design (resources/css/app.css) — no colours of their own. */
.sp-tabs { display: flex; gap: var(--space-2); overflow-x: auto; padding-bottom: var(--space-2); margin-bottom: var(--space-4); }
.sp-tab {
    flex: none; display: inline-flex; align-items: center; gap: var(--space-2); cursor: pointer;
    padding: var(--space-2) var(--space-4); border-radius: var(--radius-pill); font-size: var(--text-base); font-weight: var(--fw-medium);
    background: var(--mrp-surface); color: var(--mrp-text-secondary); border: 1px solid var(--mrp-border);
    transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}
.sp-tab:hover { border-color: var(--mrp-border-focus); }
.sp-tab--active { background: var(--mrp-primary); border-color: var(--mrp-primary); color: var(--mrp-text-on-primary); }
.sp-tab:focus-visible { outline: 2px solid var(--mrp-border-focus); outline-offset: 2px; }
.sp-tab__dot { width: 8px; height: 8px; border-radius: 50%; background: var(--mrp-border-input); }
.sp-tab__dot--on { background: var(--mrp-success); }
.sp-tab__sub { font-size: var(--text-sm); opacity: 0.8; font-variant-numeric: tabular-nums; }

.sp-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: var(--space-4); }
.sp-kpi { padding: var(--space-3) var(--space-4); display: flex; flex-direction: column; gap: var(--space-1); min-width: 0; }
.sp-kpi__label { margin: 0; display: flex; align-items: center; gap: var(--space-2); }
.sp-kpi__value { font-size: var(--text-xl); font-weight: var(--fw-bold); margin: 0; overflow-wrap: anywhere; }
.sp-kpi__unit { font-size: var(--text-base); font-weight: var(--fw-medium); color: var(--mrp-text-secondary); }
.sp-kpi__sub { margin: 0; }

.sp-grid { margin-top: var(--space-5); }
.sp-main { min-width: 0; display: flex; flex-direction: column; gap: var(--space-5); }

.sp-card__head { display: flex; align-items: center; gap: var(--space-3); margin-bottom: var(--space-4); }
.sp-card__title { flex: 1; min-width: 0; }
.sp-card__title p { margin: 0; }
.sp-step {
    flex: none; width: 30px; height: 30px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center;
    background: var(--mrp-badge-bg); color: var(--mrp-badge-text); font-weight: var(--fw-bold);
}

.sp-choice { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-3); }
.sp-choice--3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
.sp-tile {
    display: flex; flex-direction: column; align-items: flex-start; gap: var(--space-1); text-align: start; cursor: pointer;
    padding: var(--space-3) var(--space-4); border-radius: var(--radius-lg); background: var(--mrp-surface);
    border: 1.5px solid var(--mrp-border-input); color: var(--mrp-text-primary);
    transition: border-color 0.15s ease, background 0.15s ease, box-shadow 0.15s ease;
}
.sp-tile:hover { border-color: var(--mrp-border-focus); }
.sp-tile:focus-visible { outline: 2px solid var(--mrp-border-focus); outline-offset: 2px; }
.sp-tile--on { border-color: var(--mrp-primary); background: var(--mrp-badge-bg); box-shadow: var(--shadow-card); }
.sp-tile__icon { font-size: 22px; color: var(--mrp-primary); }
.sp-tile__name { font-weight: var(--fw-semibold); }
.sp-tile__hint { font-size: var(--text-sm); color: var(--mrp-text-secondary); line-height: 1.45; }
.sp-tile { position: relative; padding: var(--space-4) var(--space-5); gap: var(--space-2); }
.sp-tile__name { font-size: var(--text-lg); }
.sp-tile__icon { font-size: 26px; }
.sp-tile::after {
    content: ''; position: absolute; top: var(--space-3); inset-inline-end: var(--space-3); width: 22px; height: 22px; border-radius: 50%;
    border: 2px solid var(--mrp-border-input); background: var(--mrp-surface);
}
.sp-tile--on::after {
    border-color: var(--mrp-primary); background: var(--mrp-primary);
    box-shadow: inset 0 0 0 4px var(--mrp-surface);
}

/* Colour: each card of a group has its own colour — a bar on top and a thin border, like the Project Set-up cards. */
.sp-tile { --tc: var(--mrp-accent-1); border: 1px solid color-mix(in srgb, var(--tc) 45%, var(--mrp-border-input)); border-top: 4px solid var(--tc); }
.sp-tile:nth-child(2) { --tc: var(--mrp-accent-2); }
.sp-tile:nth-child(3) { --tc: var(--mrp-accent-4); }
.sp-tile:hover { border-color: var(--tc); }
.sp-tile__icon { color: var(--tc); }
.sp-tile--on { border-color: var(--tc); background: color-mix(in srgb, var(--tc) 10%, var(--mrp-surface)); }
.sp-tile--on::after { border-color: var(--tc); background: var(--tc); box-shadow: inset 0 0 0 4px var(--mrp-surface); }

.sp-construction { margin-top: var(--space-4); }
.sp-soon { margin-top: var(--space-2); display: flex; align-items: center; gap: var(--space-2); flex-wrap: wrap; }
.sp-months { margin-top: var(--space-4); }

.sp-timeline {
    list-style: none; margin: var(--space-4) 0 0; padding: var(--space-3) 0 0; display: grid; grid-template-columns: repeat(4, minmax(0, 1fr));
    border-top: 1px dashed var(--mrp-border);
}
.sp-timeline__item { position: relative; display: flex; flex-direction: column; gap: 2px; padding-inline-start: var(--space-4); min-width: 0; }
.sp-timeline__item::before {
    content: ''; position: absolute; inset-inline-start: 0; top: 5px; width: 9px; height: 9px; border-radius: 50%;
    background: var(--mrp-surface); border: 2px solid var(--mrp-border-input);
}
.sp-timeline__item--on::before { background: var(--mrp-primary); border-color: var(--mrp-primary); }
.sp-timeline__date { font-weight: var(--fw-semibold); font-variant-numeric: tabular-nums; }
.sp-timeline__name { font-size: var(--text-sm); color: var(--mrp-text-secondary); }

/* Tables: a real table on a wide screen, a stack of small cards on a phone */
.sp-table-wrap { margin-top: var(--space-4); border: 1px solid var(--mrp-border); border-radius: var(--radius-lg); overflow: hidden; }
.sp-table { width: 100%; border-collapse: collapse; font-size: var(--text-base); }
.sp-table th {
    background: var(--mrp-table-head-bg); color: var(--mrp-table-head-text); font-size: var(--text-sm); font-weight: var(--fw-semibold);
    text-align: start; padding: var(--space-2) var(--space-3); border-bottom: 2px solid var(--mrp-table-head-border); white-space: nowrap;
}
.sp-table td { padding: var(--space-2) var(--space-3); border-bottom: 1px solid var(--mrp-border-light); vertical-align: top; }
.sp-table tbody tr:last-child td { border-bottom: 0; }
.sp-num { text-align: end; font-variant-numeric: tabular-nums; }
.sp-table th.sp-num { text-align: end; }
.sp-sub { display: block; font-size: var(--text-sm); color: var(--mrp-text-secondary); margin-top: 2px; font-weight: var(--fw-regular); }
.sp-sub--warn { color: var(--mrp-num-amber); }
.sp-input { width: 112px; min-width: 96px; padding-inline: var(--space-2); max-width: 100%; margin-inline-start: auto; text-align: end; }
.sp-input--wide { width: 130px; min-width: 110px; max-width: 100%; }
.sp-select { min-width: 190px; max-width: 320px; font-weight: var(--fw-medium); }
.sp-select--short { min-width: 130px; max-width: 160px; }
.sp-note { color: var(--mrp-text-secondary); margin: 0; }
.sp-form-hint, .sp-note + .sp-note { margin-top: var(--space-1); }
.sp-planhint {
    display: flex; align-items: center; gap: var(--space-2); flex-wrap: wrap; margin: var(--space-3) 0 0;
    padding: var(--space-3) var(--space-4); border-radius: var(--radius-md); background: var(--mrp-badge-bg); color: var(--mrp-text-primary);
}
.sp-planhint .ti { color: var(--mrp-primary); font-size: 18px; }

@media (max-width: 760px) {
    .sp-table-wrap { border: 0; border-radius: 0; overflow: visible; }
    .sp-table thead { display: none; }
    .sp-table, .sp-table tbody, .sp-table tr, .sp-table td { display: block; width: 100%; }
    .sp-table tr {
        margin-bottom: var(--space-3); border: 1px solid var(--mrp-border); border-radius: var(--radius-lg);
        background: var(--mrp-surface); padding: var(--space-2) var(--space-3); box-shadow: var(--shadow-card);
    }
    .sp-table td { border: 0; padding: var(--space-2) 0; display: flex; justify-content: space-between; align-items: center; gap: var(--space-3); text-align: end; }
    .sp-table td:first-child { display: block; text-align: start; padding-bottom: var(--space-2); border-bottom: 1px solid var(--mrp-border-light); }
    .sp-table td[data-label]:not(:first-child)::before { content: attr(data-label); color: var(--mrp-text-secondary); font-weight: var(--fw-medium); font-size: var(--text-sm); text-align: start; flex: 1; }
    .sp-table td > :not(.sp-sub) { flex: none; }
    .sp-table td.sp-num { flex-wrap: wrap; }
    .sp-input, .sp-input--wide { max-width: 130px; }
    .sp-select { max-width: 100%; min-width: 0; width: 100%; }
    .sp-table td:has(.sp-select) { flex-direction: column; align-items: stretch; }
    .sp-table td:has(.sp-select) .sp-select { padding-inline: var(--space-2) 30px; font-size: 12.5px; }
    .mrp-select[data-test="phase-plan"] { padding-inline: var(--space-2) 30px; }
}

.sp-rise { margin-top: var(--space-5); padding-top: var(--space-4); border-top: 1px solid var(--mrp-border-light); }
.sp-rise__row { display: flex; align-items: center; gap: var(--space-2); flex-wrap: wrap; margin-bottom: var(--space-2); }
.sp-rise__row .sp-input { margin-inline-start: 0; }

.sp-spreads { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: var(--space-2); }
.sp-spread {
    display: flex; flex-direction: column; align-items: center; gap: var(--space-2); cursor: pointer; padding: var(--space-4) var(--space-2);
    border-radius: var(--radius-md); background: var(--mrp-surface); border: 1.5px solid var(--mrp-border-input); color: var(--mrp-text-secondary);
    transition: border-color 0.15s ease, background 0.15s ease, color 0.15s ease;
}
.sp-spread:hover { border-color: var(--mrp-border-focus); }
.sp-spread:focus-visible { outline: 2px solid var(--mrp-border-focus); outline-offset: 2px; }
.sp-spread--on { border-color: var(--mrp-primary); background: var(--mrp-badge-bg); color: var(--mrp-primary); }
.sp-spread__glyph { width: 100%; max-width: 88px; height: 38px; }
.sp-spread__name { font-size: var(--text-base); font-weight: var(--fw-semibold); color: var(--mrp-text-primary); text-align: center; }

.sp-yearly { margin-top: var(--space-3); }
.sp-yearly__grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(110px, 1fr)); gap: var(--space-3); }

.sp-actions { display: flex; gap: var(--space-3); flex-wrap: wrap; }

.sp-facts { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: var(--space-2); font-size: var(--text-base); color: var(--mrp-text-primary); }
.sp-facts li { padding-inline-start: var(--space-4); position: relative; line-height: 1.5; }
.sp-facts li::before { content: ''; position: absolute; inset-inline-start: 0; top: 0.6em; width: 6px; height: 6px; border-radius: 50%; background: var(--mrp-primary); }
.sp-facts__warn { color: var(--mrp-num-amber); }
.sp-facts__warn::before { background: var(--mrp-warning); }


/* Step 4: two clear panels */
.sp-panels { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-4); }
.sp-panel {
    border: 1px solid var(--mrp-border); border-radius: var(--radius-lg); padding: var(--space-4) var(--space-5);
    background: var(--mrp-surface); display: flex; flex-direction: column; gap: var(--space-2); min-width: 0;
}
.sp-panel__head { display: flex; align-items: flex-start; gap: var(--space-3); margin-bottom: var(--space-2); }
.sp-panel__head p { margin: 0; }
.sp-panel__icon {
    flex: none; width: 40px; height: 40px; border-radius: var(--radius-md); display: inline-flex; align-items: center; justify-content: center;
    background: var(--mrp-badge-bg); color: var(--mrp-primary); font-size: 22px;
}
.sp-panel__title { font-size: var(--text-lg); font-weight: var(--fw-semibold); color: var(--mrp-text-primary); margin: 0; }
.sp-panel__label { margin: var(--space-3) 0 0; }
.sp-agent__input { max-width: 160px; }
.sp-planfact {
    display: flex; align-items: center; gap: var(--space-2); margin: var(--space-2) 0 0; padding: var(--space-3) var(--space-4);
    border-radius: var(--radius-md); background: var(--mrp-badge-bg); color: var(--mrp-text-primary); font-size: var(--text-base);
}
.sp-planfact .ti { color: var(--mrp-primary); font-size: 18px; }
.sp-planfact--strong { font-weight: var(--fw-semibold); margin-top: var(--space-4); }

.sp-seg { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); border: 1.5px solid var(--mrp-border-input); border-radius: var(--radius-md); overflow: hidden; }
.sp-seg__btn {
    padding: var(--space-3) var(--space-3); background: var(--mrp-surface); color: var(--mrp-text-primary); cursor: pointer; border: 0;
    font-size: var(--text-base); font-weight: var(--fw-medium); text-align: center; transition: background 0.15s ease, color 0.15s ease;
}
.sp-seg__btn + .sp-seg__btn { border-inline-start: 1.5px solid var(--mrp-border-input); }
.sp-seg__btn:hover { background: var(--mrp-badge-bg); }
.sp-seg__btn:focus-visible { outline: 2px solid var(--mrp-border-focus); outline-offset: -2px; }
.sp-seg__btn--on, .sp-seg__btn--on:hover { background: var(--mrp-primary); color: var(--mrp-text-on-primary); font-weight: var(--fw-semibold); }

/* Results: wide, at the end of the page */
.sp-results { margin-top: var(--space-5); padding: var(--space-5); }
.sp-results__head { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); margin-bottom: var(--space-4); }
.sp-expand { display: inline-flex; align-items: center; gap: var(--space-2); }
.sp-results__body { display: grid; grid-template-columns: minmax(0, 2fr) minmax(260px, 1fr); gap: var(--space-6); align-items: start; }
.sp-results__facts { border-inline-start: 1px solid var(--mrp-border-light); padding-inline-start: var(--space-5); }
.sp-results__facts .sp-panel__title { margin-bottom: var(--space-3); }

.sp-modal {
    position: fixed; inset: 0; z-index: 1000; display: flex; align-items: center; justify-content: center;
    padding: var(--space-4); background: rgba(10, 25, 48, 0.62);
}
.sp-modal__box {
    width: min(1200px, 100%); max-height: 100%; overflow: auto; background: var(--mrp-surface); border-radius: var(--radius-lg);
    padding: var(--space-5); box-shadow: var(--shadow-card);
}

@media (max-width: 900px) {
    .sp-panels, .sp-results__body { grid-template-columns: minmax(0, 1fr); }
    .sp-results__facts { border-inline-start: 0; padding-inline-start: 0; border-top: 1px solid var(--mrp-border-light); padding-top: var(--space-4); }
}

/* The sales plans of a phase */
.sp-plans { padding: var(--space-4) var(--space-5); margin-bottom: var(--space-4); }
.sp-plans__row { display: flex; gap: var(--space-2); flex-wrap: wrap; align-items: center; }
.sp-chip {
    display: inline-flex; align-items: center; gap: var(--space-2); cursor: pointer; padding: var(--space-2) var(--space-4);
    border-radius: var(--radius-md); background: var(--mrp-surface); color: var(--mrp-text-primary); border: 1.5px solid var(--mrp-border-input);
    font-size: var(--text-base); font-weight: var(--fw-medium); transition: background 0.15s ease, border-color 0.15s ease;
}
.sp-chip:hover { border-color: var(--mrp-border-focus); }
.sp-chip:focus-visible { outline: 2px solid var(--mrp-border-focus); outline-offset: 2px; }
.sp-chip--active { background: var(--mrp-primary); border-color: var(--mrp-primary); color: var(--mrp-text-on-primary); }
.sp-chip--error { border-color: var(--mrp-danger); }
.sp-chip__sub { font-size: var(--text-sm); opacity: 0.85; font-variant-numeric: tabular-nums; }
.sp-chip--add { border-style: dashed; color: var(--mrp-primary); font-weight: var(--fw-semibold); }
.sp-chip--add:disabled { opacity: 0.5; cursor: not-allowed; }
.sp-planhead { display: flex; align-items: flex-end; gap: var(--space-4); flex-wrap: wrap; margin-top: var(--space-4); }
.sp-planhead__name { flex: 1 1 280px; max-width: 460px; margin-bottom: 0; }
.sp-planhead__remove { margin-bottom: 2px; }
.sp-confirm { display: flex; align-items: center; gap: var(--space-2); flex-wrap: wrap; color: var(--mrp-text-primary); font-weight: var(--fw-medium); }
.sp-caption { margin: 0 0 var(--space-2); color: var(--mrp-text-primary); }
.sp-strip {
    display: flex; align-items: center; gap: var(--space-3); flex-wrap: wrap; margin-top: var(--space-4); padding: var(--space-3) var(--space-4);
    border-radius: var(--radius-md); background: var(--mrp-badge-bg); color: var(--mrp-text-primary);
}
.sp-strip .ti { color: var(--mrp-primary); font-size: 20px; }
.sp-unassigned { margin-top: var(--space-3); }

/* Step 1: what the plan sells */
.sp-chips { display: flex; gap: var(--space-2); flex-wrap: wrap; }
.sp-check {
    display: inline-flex; align-items: center; gap: var(--space-2); cursor: pointer; padding: var(--space-2) var(--space-4);
    border-radius: var(--radius-md); background: var(--mrp-surface); color: var(--mrp-text-primary); border: 1.5px solid var(--mrp-border-input);
    font-size: var(--text-base); transition: background 0.15s ease, border-color 0.15s ease;
}
.sp-check:hover { border-color: var(--mrp-border-focus); }
.sp-check:focus-visible { outline: 2px solid var(--mrp-border-focus); outline-offset: 2px; }
.sp-check--on { border-color: var(--mrp-primary); background: var(--mrp-badge-bg); }
.sp-check__box { font-size: 22px; color: var(--mrp-text-secondary); }
.sp-check--on .sp-check__box { color: var(--mrp-primary); }
.sp-check__name { font-weight: var(--fw-semibold); }
.sp-check__sub { font-size: var(--text-sm); color: var(--mrp-text-secondary); }
.sp-scope__label { margin-top: var(--space-4); }

/* The payment plan of the sales plan */
.sp-payblock {
    margin-top: var(--space-4); border: 1px solid var(--mrp-border); border-radius: var(--radius-lg); padding: var(--space-4) var(--space-5);
    background: var(--mrp-surface); display: flex; flex-direction: column; gap: var(--space-2);
}
.sp-payblock__head { display: flex; align-items: flex-start; gap: var(--space-3); margin-bottom: var(--space-1); }
.sp-payblock__head p { margin: 0; }
.sp-payblock .mrp-select { max-width: 420px; }

/* Green = Price Card, blue = typed by the user */
.sp-legend { display: flex; gap: var(--space-5); flex-wrap: wrap; margin: var(--space-4) 0 0; font-size: var(--text-sm); font-weight: var(--fw-medium); }
.sp-legend__item { display: inline-flex; align-items: center; gap: var(--space-2); }
.sp-legend__dot { width: 10px; height: 10px; border-radius: 50%; display: inline-block; background: currentColor; }
.sp-legend__item--card { color: var(--mrp-num-green); }
.sp-legend__item--typed { color: var(--mrp-num-blue); }
.sp-price--card { border-color: var(--mrp-num-green); }
.sp-price--card::placeholder { color: var(--mrp-num-green); opacity: 1; font-weight: var(--fw-semibold); }
.sp-price--typed { border-color: var(--mrp-num-blue); color: var(--mrp-num-blue); font-weight: var(--fw-semibold); }
.sp-price--none { border-color: var(--mrp-warning); }
.sp-src { display: block; font-size: var(--text-sm); font-weight: var(--fw-medium); margin-top: 2px; }
.sp-src--card { color: var(--mrp-num-green); }
.sp-src--typed { color: var(--mrp-num-blue); }
.sp-src--none { color: var(--mrp-num-amber); }
.sp-reset { background: none; border: 0; padding: 0; cursor: pointer; color: var(--mrp-num-blue); font: inherit; text-decoration: underline; }

/* The agent */
.sp-agent { display: grid; grid-template-columns: 180px minmax(0, 1fr) minmax(0, 1fr); gap: var(--space-5); align-items: start; }
.sp-seg--small .sp-seg__btn { padding: var(--space-2) var(--space-4); font-size: var(--text-sm); }
.sp-results__tools { display: flex; align-items: center; gap: var(--space-3); flex-wrap: wrap; }
.sp-overview { margin-top: var(--space-5); padding-top: var(--space-4); border-top: 1px solid var(--mrp-border-light); }
.sp-overview .sp-panel__title { margin-bottom: var(--space-3); }
.sp-table__total td { background: var(--mrp-badge-bg); border-top: 2px solid var(--mrp-border); }
@media (max-width: 900px) {
    .sp-agent { grid-template-columns: minmax(0, 1fr); }
}

@media (max-width: 1100px) {
    .sp-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 640px) {
    .sp-kpis { grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
    .sp-choice, .sp-choice--3 { grid-template-columns: minmax(0, 1fr); }
    .sp-spreads { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .sp-timeline { grid-template-columns: repeat(2, minmax(0, 1fr)); row-gap: var(--space-3); }
}
</style>
