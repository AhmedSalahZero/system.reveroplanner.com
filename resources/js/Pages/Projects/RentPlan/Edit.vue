<script setup>
/**
 * Projects/RentPlan/Edit.vue
 *
 * Rent Plan — the units that are NOT sold (not in the Sales Plan, not handed to the landowner)
 * are rented. A phase can have several rent plans; this is the form of ONE of them:
 *
 *   1. What is rented, at what rent?   each unit type: how many (blank = all that are left) and the
 *                                      rent per unit per month, or per m² per month
 *   2. When does the rent start?       some months after the construction of the phase ends,
 *                                      and how fast the units are leased
 *   3. The lease                       monthly / quarterly in advance, lease term, yearly increase, insurance
 *
 * The numbers (rent, cash, insurance) are worked out by the server — the same engine the Results
 * will use — and refresh a moment after the user stops typing. Months are typed as numbers; the
 * page always shows the real date (mm/yyyy) next to them.
 */
import { computed, reactive, ref, watch, onBeforeUnmount } from 'vue';
import axios from 'axios';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { leaveNewForm } from '@/Utils/freshAfterBack';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import SalesBars from '@/Components/SalesBars.vue';
import { fmt, dateOf, curvePoints } from '@/Utils/salesPlan';
import { SPREADS, COLLECTIONS, phaseForm, phasePayload, isTyped, unitsRented, unitRent, rentSource } from '@/Utils/rentPlan';
import { useTranslate } from '@/composables/useTranslate';
import { vWindow } from '@/composables/useWindowFocus';
import { problemText } from '@/Utils/serverProblem';
import StaleNumbers from '@/Components/StaleNumbers.vue';

const props = defineProps({
    project: { type: Object, required: true },
    phases: { type: Array, default: () => [] },
    multiPhase: { type: Boolean, default: false },
    sectionStatus: { type: Object, default: () => ({}) },
});

const { t } = useTranslate();

const form = useForm({ phases: props.phases.map(phaseForm) });
const summaries = reactive(props.phases.map((p) => p.summary));
const active = ref(0);                                   // the page holds the one phase the list asked for
const expanded = ref(false);
function onKey(e) { if (e.key === 'Escape') expanded.value = false; }
if (typeof window !== 'undefined') window.addEventListener('keydown', onKey);

const EMPTY = { counts: {}, totals: {}, yearly: [], rows: {} };

const phase = computed(() => props.phases[active.value]);
const cur = computed(() => form.phases[active.value].plan);
const sum = computed(() => summaries[active.value] || EMPTY);
const counts = computed(() => sum.value.counts || {});
const totals = computed(() => sum.value.totals || {});
const start = computed(() => props.project.start_month);
const cur$ = computed(() => props.project.currency);
const hasPhases = computed(() => props.multiPhase);
const types = computed(() => phase.value.inventory.unit_types);

// Only the phase on show is sent, so the server numbers its errors from 0.
const prefix = computed(() => 'phases.0.plan.');
const err = (field) => form.errors[prefix.value + field];

const rowOf = (key) => cur.value.unit_rows.find((r) => r.key === key);
const sumRow = (key) => (sum.value.rows || {})[key] || {};
const rowErr = (key, field) => {
    const i = cur.value.unit_rows.findIndex((r) => r.key === key);
    return i < 0 ? undefined : err('unit_rows.' + i + '.' + field);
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
        const res = await axios.post(route('projects.rent-plan.preview', props.project.id), { phase: phasePayload(form.phases[i]) });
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


// ── 1. What is rented ────────────────────────────────────────────
const noUnits = computed(() => types.value.length === 0);
const leftUnits = computed(() => types.value.reduce((s, tp) => s + (Number(tp.for_rent) || 0), 0));
const nothingLeft = computed(() => !noUnits.value && leftUnits.value === 0);
const missingRent = computed(() => (counts.value.units_without_rent || 0) > 0);

function typeLabel(tp) {
    return tp.unit_name + ' · ' + fmt(tp.saleable_area_sqm, 2) + ' m²' + (tp.floor_type_name ? ' · ' + tp.floor_type_name : '');
}
function rentTone(row) { return rentSource(row); }

// ── 2. When the rent starts, how fast ────────────────────────────
const rentStart = computed(() => sum.value.rent_start ?? (Number(cur.value.rent_start_after) || 0));
const linked = computed(() => !!sum.value.construction_linked);
const reached = computed(() => linked.value && !sum.value.start_pending && sum.value.construction_end !== null && sum.value.construction_end !== undefined);
const lastLeaseMonth = computed(() => rentStart.value + Math.max(1, Number(cur.value.leasing_period_months) || 1) - 1);

const lastRentMonth = computed(() => rentStart.value + (sum.value.rent_months || Number(cur.value.rent_duration_months) || props.project.duration_months || 1) - 1);

// ── 3. The lease ─────────────────────────────────────────────────
const termMonths = computed(() => Math.max(1, Number(cur.value.lease_years) || 1) * 12);
const depositExample = computed(() => (Number(cur.value.insurance_months) || 0) * (Number(totals.value.monthly_today) || 0));

// ── The results ──────────────────────────────────────────────────
const yearly = computed(() => sum.value.yearly || []);

// ── Save ─────────────────────────────────────────────────────────
const canSave = computed(() => !form.processing);

function submit() {
    const i = active.value;
    form.transform((d) => ({ phases: [phasePayload(d.phases[i])] })).put(route('projects.rent-plan.update', props.project.id), leaveNewForm());
}

</script>

<template>
    <Head :title="t('Rent Plan')" />

    <AppLayout>
        <template #header>
            <div class="mrp-header-row">
                <div>
                    <Link :href="route('projects.edit', project.id)" class="mrp-header-back">
                        ← {{ project.name }}
                    </Link>
                    <h1 class="mrp-header-title">{{ t('Rent Plan') }}</h1>
                    <p class="mrp-header-sub">{{ t('Which units are rented, at what rent, from when, and how the rent and the insurance come in.') }}</p>
                </div>
                <div class="mrp-header-actions">
                    <Link :href="route('projects.rent-plan.index', project.id)" class="mrp-btn mrp-btn--outline" data-test="back-to-list">← {{ t('Back to the list') }}</Link>
                </div>
            </div>
        </template>

        <ProjectNav :project="project" active="rent_plan" :section-status="sectionStatus" />

        <StaleNumbers :problem="stale" />

        <div class="mrp-card rp-phase">
            <p v-if="hasPhases" class="rp-phase__name" data-test="phase-name">{{ t('Phase') }}: <strong>{{ phase.name }}</strong></p>
            <label class="rp-phase__field">
                <span>{{ t('Plan name') }}</span>
                <input v-model="cur.name" type="text" maxlength="120" class="mrp-input" data-test="plan-name" />
                <span v-if="err('name')" class="mrp-form-error">{{ err('name') }}</span>
            </label>
        </div>
        <p v-if="phase.other_plans?.length" class="mrp-body-sm rp-note rp-others" data-test="others-note">
            {{ t('This phase also has: :names. A unit is never counted twice: units you type here are taken from a plan whose box was left empty.', { names: phase.other_plans.join(', ') }) }}
        </p>

        <div class="rp-kpis" data-test="summary">
            <div class="mrp-card rp-kpi">
                <p class="mrp-body-sm rp-kpi__label">{{ t('Units for rent') }}</p>
                <p class="mrp-num rp-kpi__value" data-test="kpi-units">{{ fmt(counts.units_rent) }} <span class="rp-kpi__unit">{{ t('units') }}</span></p>
                <p class="mrp-body-sm rp-note rp-kpi__sub" data-test="kpi-units-sub">
                    {{ t('of :n this plan can take', { n: fmt(counts.units_available) }) }}<template v-if="counts.units_frozen"> · {{ fmt(counts.units_frozen) }} {{ t('to the landowner') }}</template>
                </p>
            </div>
            <div class="mrp-card rp-kpi">
                <p class="mrp-body-sm rp-kpi__label">{{ t('Monthly rent today') }}</p>
                <p class="mrp-num rp-kpi__value" data-test="kpi-monthly">{{ fmt(totals.monthly_today) }}</p>
                <p class="mrp-body-sm rp-note rp-kpi__sub" data-test="kpi-yearly">{{ cur$ }} · {{ fmt(totals.yearly_today) }} {{ t('a year when fully leased') }}</p>
            </div>
            <div class="mrp-card rp-kpi">
                <p class="mrp-body-sm rp-kpi__label">{{ t('Total rent') }}</p>
                <p class="mrp-num rp-kpi__value" data-test="kpi-rent">{{ fmt(totals.rent_cash) }}</p>
                <p class="mrp-body-sm rp-note rp-kpi__sub">{{ cur$ }} · {{ t('rent received') }}</p>
            </div>
            <div class="mrp-card rp-kpi">
                <p class="mrp-body-sm rp-kpi__label">{{ t('Insurance held at the end') }}</p>
                <p class="mrp-num rp-kpi__value" data-test="kpi-deposit">{{ fmt(totals.deposit_held) }}</p>
                <p class="mrp-body-sm rp-note rp-kpi__sub">{{ cur$ }} · {{ t('paid back when the leases end') }}</p>
            </div>
        </div>

        <div v-if="!phase.inventory.sales_saved && !noUnits" class="mrp-alert mrp-alert--info rp-alert" data-test="no-sales-note">
            <i class="ti ti-info-circle mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body">
                <p class="mrp-alert__message">{{ t('No Sales Plan is saved yet, so every unit that is not handed to the landowner is shown here. Save the Sales Plan first and only the units it leaves appear.') }}</p>
                <Link :href="route('projects.sales-plan.index', project.id)" class="mrp-link-btn">{{ t('Go to Sales Plan') }} →</Link>
            </div>
        </div>

        <div class="rp-grid">
            <div class="rp-main">
                <!-- 1. WHAT IS RENTED -->
                <div class="mrp-card mrp-form-section rp-card" data-test="card-units">
                    <div class="rp-card__head">
                        <span class="rp-step">1</span>
                        <div class="rp-card__title">
                            <p class="mrp-form-section__title">{{ t('What is rented, and at what rent?') }}</p>
                            <p class="mrp-body-sm rp-note">{{ t('Only the units that are not sold, not handed to the landowner and not in another rent plan. Type how many this plan takes, and the rent of ONE unit per month, or the rent per m² per month.') }}</p>
                        </div>
                    </div>

                    <div v-if="noUnits" class="mrp-alert mrp-alert--info" data-test="no-units">
                        <i class="ti ti-info-circle mrp-alert__icon" aria-hidden="true"></i>
                        <div class="mrp-alert__body">
                            <p class="mrp-alert__message">{{ t('There are no units yet. Build the properties first, then come back here.') }}</p>
                            <Link :href="route('projects.properties', project.id)" class="mrp-link-btn">{{ t('Go to Properties') }} →</Link>
                        </div>
                    </div>

                    <div v-else-if="nothingLeft" class="mrp-alert mrp-alert--info" data-test="nothing-left">
                        <i class="ti ti-info-circle mrp-alert__icon" aria-hidden="true"></i>
                        <div class="mrp-alert__body">
                            <p class="mrp-alert__message">{{ t('Every unit is sold, handed to the landowner or already in another rent plan, so there is nothing to rent here.') }}</p>
                        </div>
                    </div>

                    <template v-else>
                        <div v-if="missingRent" class="mrp-alert mrp-alert--warning" data-test="missing-rent">
                            <i class="ti ti-alert-triangle mrp-alert__icon" aria-hidden="true"></i>
                            <div class="mrp-alert__body">
                                <p class="mrp-alert__message">{{ t(':n rented units have no rent yet. Type a rent per unit or per m² in the table.', { n: fmt(counts.units_without_rent) }) }}</p>
                            </div>
                        </div>

                        <div class="rp-table-wrap" data-test="table-unit">
                            <table class="rp-table">
                                <thead>
                                    <tr>
                                        <th>{{ t('Unit type') }}</th>
                                        <th class="rp-num">{{ t('Can be taken') }}</th>
                                        <th class="rp-num">{{ t('Rented') }}</th>
                                        <th class="rp-num">{{ t('Rent per unit / month') }} ({{ cur$ }})</th>
                                        <th class="rp-num">{{ t('or per m² / month') }} ({{ cur$ }})</th>
                                        <th class="rp-num">{{ t('Monthly rent today') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="tp in types" :key="tp.key" data-test="unit-row">
                                        <td :data-label="t('Unit type')">
                                            <strong>{{ typeLabel(tp) }}</strong>
                                            <span class="rp-sub">{{ tp.building_name }}<template v-if="tp.sold"> · {{ t(':n sold', { n: fmt(tp.sold) }) }}</template><template v-if="tp.frozen"> · {{ t(':n handed to the landowner', { n: fmt(tp.frozen) }) }}</template><template v-if="tp.in_other_plans"> · {{ t(':n in other rent plans', { n: fmt(tp.in_other_plans) }) }}</template></span>
                                        </td>
                                        <td class="rp-num" :data-label="t('Can be taken')" data-test="unit-left">{{ fmt(tp.for_rent) }}</td>
                                        <td class="rp-num" :data-label="t('Rented')">
                                            <input v-model.number="rowOf(tp.key).units_for_rent" type="number" min="0" :max="tp.for_rent" :placeholder="String(tp.for_rent)" class="mrp-input rp-input" data-test="unit-rented" :aria-label="t('Rented')" />
                                            <p v-if="rowErr(tp.key, 'units_for_rent')" class="mrp-form-error">{{ rowErr(tp.key, 'units_for_rent') }}</p>
                                        </td>
                                        <td class="rp-num" :data-label="t('Rent per unit / month')">
                                            <input v-model.number="rowOf(tp.key).rent_per_unit" type="number" min="0" step="any" class="mrp-input rp-input" data-test="unit-rent" :aria-label="t('Rent per unit / month')" />
                                            <p v-if="rowErr(tp.key, 'rent_per_unit')" class="mrp-form-error">{{ rowErr(tp.key, 'rent_per_unit') }}</p>
                                        </td>
                                        <td class="rp-num" :data-label="t('or per m² / month')">
                                            <input v-model.number="rowOf(tp.key).rent_per_sqm" type="number" min="0" step="any" class="mrp-input rp-input" data-test="unit-rent-sqm" :aria-label="t('or per m² / month')" />
                                            <p v-if="rowErr(tp.key, 'rent_per_sqm')" class="mrp-form-error">{{ rowErr(tp.key, 'rent_per_sqm') }}</p>
                                            <span v-if="rentTone(rowOf(tp.key)) === 'sqm'" class="rp-src rp-src--typed" data-test="unit-src">≈ {{ fmt(unitRent(tp, rowOf(tp.key))) }} {{ t('per unit') }}</span>
                                            <span v-else-if="rentTone(rowOf(tp.key)) === 'none'" class="rp-src rp-src--none" data-test="unit-src">{{ t('no rent yet') }}</span>
                                        </td>
                                        <td class="rp-num" :data-label="t('Monthly rent today')" data-test="unit-monthly">{{ sumRow(tp.key).monthly ? fmt(sumRow(tp.key).monthly) : '—' }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </template>
                </div>

                <!-- 2. WHEN, HOW FAST -->
                <div class="mrp-card mrp-form-section rp-card" data-test="card-start">
                    <div class="rp-card__head">
                        <span class="rp-step">2</span>
                        <div class="rp-card__title">
                            <p class="mrp-form-section__title">{{ t('When does the rent start, and how fast are the units leased?') }}</p>
                            <p class="mrp-body-sm rp-note">{{ t('Rent starts some months after the construction of the phase ends. Units are not all leased on the first day.') }}</p>
                        </div>
                    </div>

                    <div class="mrp-form-grid-2">
                        <div class="mrp-form-group">
                            <label class="mrp-form-label" for="rp-after">{{ t('Rent starts … months after construction ends') }}</label>
                            <input id="rp-after" v-model.number="cur.rent_start_after" type="number" min="0" max="600" class="mrp-input" data-test="start-after" />
                            <div><span class="mrp-computed-date" data-test="start-date">{{ dateOf(start, rentStart) }}</span></div>
                            <p v-if="err('rent_start_after')" class="mrp-form-error">{{ err('rent_start_after') }}</p>
                        </div>
                        <div class="mrp-form-group">
                            <label class="mrp-form-label" for="rp-period">{{ t('Months to lease all units') }}</label>
                            <input id="rp-period" v-model.number="cur.leasing_period_months" type="number" min="1" max="240" class="mrp-input" data-test="period" />
                            <div><span class="mrp-computed-date" data-test="period-dates">{{ dateOf(start, rentStart) }} → {{ dateOf(start, lastLeaseMonth) }}</span></div>
                            <p class="mrp-body-sm rp-note">{{ t('How long it takes until every unit is rented out. It is not how long they stay rented.') }}</p>
                            <p v-if="err('leasing_period_months')" class="mrp-form-error">{{ err('leasing_period_months') }}</p>
                        </div>
                        <div class="mrp-form-group">
                            <label class="mrp-form-label" for="rp-duration">{{ t('Rent duration (months)') }}</label>
                            <input id="rp-duration" v-model.number="cur.rent_duration_months" type="number" min="1" max="600" class="mrp-input" :placeholder="String(project.duration_months)" data-test="duration" />
                            <div><span class="mrp-computed-date" data-test="duration-dates">{{ dateOf(start, rentStart) }} → {{ dateOf(start, lastRentMonth) }}</span></div>
                            <p class="mrp-body-sm rp-note">{{ t('How long the rent is counted, from the first rent month. The units are valued at its end. It starts equal to the study duration.') }}</p>
                            <p v-if="err('rent_duration_months')" class="mrp-form-error">{{ err('rent_duration_months') }}</p>
                        </div>
                    </div>

                    <div v-if="reached" class="mrp-alert mrp-alert--success" data-test="construction-notice">
                        <i class="ti ti-circle-check mrp-alert__icon" aria-hidden="true"></i>
                        <div class="mrp-alert__body">
                            <p class="mrp-alert__message" data-test="construction-ends">{{ t('The construction of this phase ends in :d. The rent starts :s.', { d: dateOf(start, sum.construction_end), s: dateOf(start, rentStart) }) }}</p>
                        </div>
                    </div>
                    <div v-else class="mrp-alert mrp-alert--info" data-test="construction-notice">
                        <i class="ti ti-info-circle mrp-alert__icon" aria-hidden="true"></i>
                        <div class="mrp-alert__body">
                            <p v-if="linked" class="mrp-alert__message" data-test="construction-never">{{ t('The construction plans of this phase never reach 100%. For now the months are counted from the study start.') }}</p>
                            <p v-else class="mrp-alert__message" data-test="construction-none">{{ t('No construction plan covers this phase yet, so the months are counted from the study start. Once Construction is set up the rent follows its end date.') }}</p>
                            <Link :href="route('projects.construction.edit', project.id)" class="mrp-link-btn">{{ t('Go to Construction') }} →</Link>
                        </div>
                    </div>
                    <div v-if="sum.starts_after_study" class="mrp-alert mrp-alert--warning" data-test="after-study">
                        <i class="ti ti-alert-triangle mrp-alert__icon" aria-hidden="true"></i>
                        <div class="mrp-alert__body">
                            <p class="mrp-alert__message">{{ t('The rent starts after the study duration. It is still counted for the whole rent duration.') }}</p>
                        </div>
                    </div>

                    <p class="mrp-form-label" style="margin-top: var(--space-3);">{{ t('How the units are leased over the period') }}</p>
                    <div class="rp-spreads" role="radiogroup" :aria-label="t('How the units are leased over the period')">
                        <button v-for="s in SPREADS" :key="s.key" type="button" role="radio" class="rp-spread" :class="{ 'rp-spread--on': cur.spread === s.key }" :aria-checked="cur.spread === s.key" :data-test="'spread-' + s.key" @click="cur.spread = s.key">
                            <svg class="rp-spread__glyph" viewBox="0 0 64 28" aria-hidden="true">
                                <polyline :points="curvePoints(s.key, cur.leasing_period_months, [], 64, 28)" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />
                            </svg>
                            <span class="rp-spread__name">{{ t(s.label) }}</span>
                        </button>
                    </div>
                    <p class="mrp-body-sm rp-note" data-test="spread-hint">{{ t(SPREADS.find((s) => s.key === cur.spread).hint) }}</p>
                </div>

                <!-- 3. THE LEASE -->
                <div class="mrp-card mrp-form-section rp-card" data-test="card-lease">
                    <div class="rp-card__head">
                        <span class="rp-step">3</span>
                        <div class="rp-card__title">
                            <p class="mrp-form-section__title">{{ t('How is the rent collected?') }}</p>
                            <p class="mrp-body-sm rp-note">{{ t('The rent is always paid in advance. The insurance is kept by the owner during the lease and paid back when it ends.') }}</p>
                        </div>
                    </div>

                    <div class="rp-choice" role="radiogroup" :aria-label="t('Rent collection')" data-test="collection">
                        <button v-for="c in COLLECTIONS" :key="c.key" type="button" role="radio" class="rp-tile" :class="{ 'rp-tile--on': cur.collection === c.key }" :aria-checked="cur.collection === c.key" :data-test="'collection-' + c.key" @click="cur.collection = c.key">
                            <i class="ti rp-tile__icon" :class="c.icon" aria-hidden="true"></i>
                            <span class="rp-tile__name">{{ t(c.label) }}</span>
                            <span class="rp-tile__hint">{{ t(c.hint) }}</span>
                        </button>
                    </div>

                    <div class="rp-lease">
                        <div class="mrp-form-group">
                            <label class="mrp-form-label" for="rp-years">{{ t('Lease term (years)') }}</label>
                            <input id="rp-years" v-model.number="cur.lease_years" type="number" min="1" max="30" class="mrp-input" data-test="lease-years" />
                            <p class="mrp-body-sm rp-note">{{ t('When a lease ends it is renewed on the same terms.') }}</p>
                            <p v-if="err('lease_years')" class="mrp-form-error">{{ err('lease_years') }}</p>
                        </div>
                        <div class="mrp-form-group">
                            <label class="mrp-form-label" for="rp-ins">{{ t('Insurance (months of rent)') }}</label>
                            <input id="rp-ins" v-model.number="cur.insurance_months" type="number" min="0" max="24" step="0.5" class="mrp-input" data-test="insurance" />
                            <p class="mrp-body-sm rp-note">{{ t('Paid by the tenant when the lease starts, paid back when it ends.') }}</p>
                            <p v-if="err('insurance_months')" class="mrp-form-error">{{ err('insurance_months') }}</p>
                        </div>
                        <div class="mrp-form-group">
                            <label class="mrp-form-label" for="rp-inc">{{ t('Rent increase every year (%)') }}</label>
                            <input id="rp-inc" v-model.number="cur.rent_increase_percent" type="number" min="0" max="100" step="0.5" class="mrp-input" data-test="increase" />
                            <p class="mrp-body-sm rp-note">{{ t('Added on each anniversary of the lease.') }}</p>
                            <p v-if="err('rent_increase_percent')" class="mrp-form-error">{{ err('rent_increase_percent') }}</p>
                        </div>
                    </div>

                    <p class="rp-planfact rp-planfact--strong" data-test="lease-story">
                        <i class="ti ti-key" aria-hidden="true"></i>
                        {{ t('A unit leased today pays the rent for :n months, then the lease is renewed.', { n: termMonths }) }}
                        <template v-if="cur.insurance_months > 0 && depositExample > 0"> {{ t('The insurance of all the units together is :n :c, paid back at the end of each lease term.', { n: fmt(depositExample), c: cur$ }) }}</template>
                    </p>
                </div>

                <!-- The results -->
                <div class="mrp-card rp-results" data-test="results">
                    <div class="rp-results__head">
                        <p class="mrp-form-section__title" style="margin: 0;">{{ t('Rent and cash by year') }}</p>
                        <button type="button" class="mrp-btn mrp-btn--secondary rp-expand" data-test="chart-expand" @click="expanded = true">
                            <i class="ti ti-arrows-maximize" aria-hidden="true"></i> {{ t('Expand') }}
                        </button>
                    </div>
                    <div class="rp-results__body">
                        <div class="rp-results__chart" data-test="chart-card">
                            <SalesBars :years="yearly" :currency="cur$" size="lg" :first-label="t('Rent earned')" :second-label="t('Rent received')" :empty-text="t('Nothing to show yet — type the rent of the units.')" />
                        </div>
                        <div class="rp-results__facts" data-test="facts">
                            <p class="rp-panel__title">{{ t('In plain words') }}</p>
                            <ul class="rp-facts">
                                <li v-if="sum.first_rent_month !== null && sum.first_rent_month !== undefined" data-test="fact-first">{{ t('The first rent comes in :a. Everything is leased by :b.', { a: dateOf(start, sum.first_rent_month), b: dateOf(start, sum.fully_leased_month) }) }}</li>
                                <li data-test="fact-rent">{{ t('Total rent received: :n :c', { n: fmt(totals.rent_cash), c: cur$ }) }}</li>
                                <li v-if="totals.deposit_in > 0" data-test="fact-deposit">{{ t('Insurance received :a :c, paid back :b :d.', { a: fmt(totals.deposit_in), b: fmt(totals.deposit_out), c: cur$, d: cur$ }) }}</li>
                                <li v-if="totals.deposit_held > 0" class="rp-facts__warn" data-test="fact-held">{{ t(':n :c of insurance is still held when the rent duration ends.', { n: fmt(totals.deposit_held), c: cur$ }) }}</li>
                            </ul>
                        </div>
                    </div>

                    <div v-if="yearly.length" class="rp-table-wrap rp-years" data-test="years-table">
                        <table class="rp-table rp-table--plain">
                            <thead>
                                <tr>
                                    <th>{{ t('Year') }}</th>
                                    <th class="rp-num">{{ t('Rent earned') }}</th>
                                    <th class="rp-num">{{ t('Rent received') }}</th>
                                    <th class="rp-num">{{ t('Insurance received') }}</th>
                                    <th class="rp-num">{{ t('Insurance paid back') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="y in yearly" :key="y.year" data-test="year-row">
                                    <td :data-label="t('Year')"><strong>{{ y.year }}</strong></td>
                                    <td class="rp-num" :data-label="t('Rent earned')">{{ fmt(y.sales) }}</td>
                                    <td class="rp-num" :data-label="t('Rent received')">{{ fmt(y.collections) }}</td>
                                    <td class="rp-num" :data-label="t('Insurance received')">{{ fmt(y.deposit_in) }}</td>
                                    <td class="rp-num" :data-label="t('Insurance paid back')">{{ fmt(y.deposit_out) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="rp-actions">
                    <button type="button" class="mrp-btn mrp-btn--primary" :disabled="!canSave" data-test="save" @click="submit">
                        {{ form.processing ? t('Saving…') : t('Save Rent Plan') }}
                    </button>
                </div>
            </div>
        </div>

        <div v-if="expanded" v-window class="rp-modal" role="dialog" aria-modal="true" :aria-label="t('Rent and cash by year')" data-test="chart-modal" @click.self="expanded = false">
            <div class="rp-modal__box">
                <div class="rp-results__head">
                    <p class="mrp-form-section__title" style="margin: 0;">{{ t('Rent and cash by year') }}</p>
                    <button type="button" class="mrp-btn mrp-btn--secondary" data-test="chart-close" @click="expanded = false">
                        <i class="ti ti-x" aria-hidden="true"></i> {{ t('Close') }}
                    </button>
                </div>
                <SalesBars :years="yearly" :currency="cur$" size="xl" :first-label="t('Rent earned')" :second-label="t('Rent received')" :empty-text="t('Nothing to show yet — type the rent of the units.')" />
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
.rp-phase { display: flex; gap: var(--space-5); align-items: center; flex-wrap: wrap; padding: var(--space-3) var(--space-4); margin-bottom: var(--space-4); }
.rp-phase__name { margin: 0; }
.rp-others { margin: 0 0 var(--space-4); }
.rp-phase__field { display: flex; gap: var(--space-3); align-items: center; flex: 1 1 280px; }
.rp-phase__field > span:first-child { white-space: nowrap; }
.rp-phase__field .mrp-input { max-width: 360px; }

.rp-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: var(--space-4); }
.rp-kpi { padding: var(--space-3) var(--space-4); display: flex; flex-direction: column; gap: var(--space-1); min-width: 0; }
.rp-kpi__label { margin: 0; display: flex; align-items: center; gap: var(--space-2); }
.rp-kpi__value { font-size: var(--text-xl); font-weight: var(--fw-bold); margin: 0; overflow-wrap: anywhere; }
.rp-kpi__unit { font-size: var(--text-base); font-weight: var(--fw-medium); color: var(--mrp-text-secondary); }
.rp-kpi__sub { margin: 0; }

.rp-grid { margin-top: var(--space-5); }
.rp-main { min-width: 0; display: flex; flex-direction: column; gap: var(--space-5); }

.rp-card__head { display: flex; align-items: center; gap: var(--space-3); margin-bottom: var(--space-4); }
.rp-card__title { flex: 1; min-width: 0; }
.rp-card__title p { margin: 0; }
.rp-step {
    flex: none; width: 30px; height: 30px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center;
    background: var(--mrp-badge-bg); color: var(--mrp-badge-text); font-weight: var(--fw-bold);
}

.rp-choice { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-3); }
.rp-tile {
    display: flex; flex-direction: column; align-items: flex-start; gap: var(--space-1); text-align: start; cursor: pointer;
    padding: var(--space-3) var(--space-4); border-radius: var(--radius-lg); background: var(--mrp-surface);
    border: 1.5px solid var(--mrp-border-input); color: var(--mrp-text-primary);
    transition: border-color 0.15s ease, background 0.15s ease, box-shadow 0.15s ease;
}
.rp-tile:hover { border-color: var(--mrp-border-focus); }
.rp-tile:focus-visible { outline: 2px solid var(--mrp-border-focus); outline-offset: 2px; }
.rp-tile--on { border-color: var(--mrp-primary); background: var(--mrp-badge-bg); box-shadow: var(--shadow-card); }
.rp-tile__icon { font-size: 22px; color: var(--mrp-primary); }
.rp-tile__name { font-weight: var(--fw-semibold); }
.rp-tile__hint { font-size: var(--text-sm); color: var(--mrp-text-secondary); line-height: 1.45; }
.rp-tile { position: relative; padding: var(--space-4) var(--space-5); gap: var(--space-2); }
.rp-tile__name { font-size: var(--text-lg); }
.rp-tile__icon { font-size: 26px; }
.rp-tile::after {
    content: ''; position: absolute; top: var(--space-3); inset-inline-end: var(--space-3); width: 22px; height: 22px; border-radius: 50%;
    border: 2px solid var(--mrp-border-input); background: var(--mrp-surface);
}
.rp-tile--on::after {
    border-color: var(--mrp-primary); background: var(--mrp-primary);
    box-shadow: inset 0 0 0 4px var(--mrp-surface);
}
.rp-tile { --tc: var(--mrp-accent-1); border: 1px solid color-mix(in srgb, var(--tc) 45%, var(--mrp-border-input)); border-top: 4px solid var(--tc); }
.rp-tile:nth-child(2) { --tc: var(--mrp-accent-2); }
.rp-tile:nth-child(3) { --tc: var(--mrp-accent-4); }
.rp-tile:hover { border-color: var(--tc); }
.rp-tile__icon { color: var(--tc); }
.rp-tile--on { border-color: var(--tc); background: color-mix(in srgb, var(--tc) 10%, var(--mrp-surface)); }
.rp-tile--on::after { border-color: var(--tc); background: var(--tc); box-shadow: inset 0 0 0 4px var(--mrp-surface); }
.rp-table-wrap { margin-top: var(--space-4); border: 1px solid var(--mrp-border); border-radius: var(--radius-lg); overflow: hidden; }
.rp-table { width: 100%; border-collapse: collapse; font-size: var(--text-base); }
.rp-table th {
    background: var(--mrp-table-head-bg); color: var(--mrp-table-head-text); font-size: var(--text-sm); font-weight: var(--fw-semibold);
    text-align: start; padding: var(--space-2) var(--space-3); border-bottom: 2px solid var(--mrp-table-head-border); white-space: nowrap;
}
.rp-table td { padding: var(--space-2) var(--space-3); border-bottom: 1px solid var(--mrp-border-light); vertical-align: top; }
.rp-table tbody tr:last-child td { border-bottom: 0; }
.rp-num { text-align: end; font-variant-numeric: tabular-nums; }
.rp-table th.rp-num { text-align: end; }
.rp-sub { display: block; font-size: var(--text-sm); color: var(--mrp-text-secondary); margin-top: 2px; font-weight: var(--fw-regular); }
.rp-input { width: 112px; min-width: 96px; padding-inline: var(--space-2); max-width: 100%; margin-inline-start: auto; text-align: end; }
.rp-note { color: var(--mrp-text-secondary); margin: 0; }
.rp-note + .rp-note { margin-top: var(--space-1); }
@media (max-width: 760px) {
    .rp-table-wrap { border: 0; border-radius: 0; overflow: visible; }
    .rp-table thead { display: none; }
    .rp-table, .rp-table tbody, .rp-table tr, .rp-table td { display: block; width: 100%; }
    .rp-table tr {
        margin-bottom: var(--space-3); border: 1px solid var(--mrp-border); border-radius: var(--radius-lg);
        background: var(--mrp-surface); padding: var(--space-2) var(--space-3); box-shadow: var(--shadow-card);
    }
    .rp-table td { border: 0; padding: var(--space-2) 0; display: flex; justify-content: space-between; align-items: center; gap: var(--space-3); text-align: end; }
    .rp-table td:first-child { display: block; text-align: start; padding-bottom: var(--space-2); border-bottom: 1px solid var(--mrp-border-light); }
    .rp-table td[data-label]:not(:first-child)::before { content: attr(data-label); color: var(--mrp-text-secondary); font-weight: var(--fw-medium); font-size: var(--text-sm); text-align: start; flex: 1; }
    .rp-table td > :not(.rp-sub) { flex: none; }
    .rp-table td.rp-num { flex-wrap: wrap; }
}

.rp-spreads { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: var(--space-2); }
.rp-spread {
    display: flex; flex-direction: column; align-items: center; gap: var(--space-2); cursor: pointer; padding: var(--space-4) var(--space-2);
    border-radius: var(--radius-md); background: var(--mrp-surface); border: 1.5px solid var(--mrp-border-input); color: var(--mrp-text-secondary);
    transition: border-color 0.15s ease, background 0.15s ease, color 0.15s ease;
}
.rp-spread:hover { border-color: var(--mrp-border-focus); }
.rp-spread:focus-visible { outline: 2px solid var(--mrp-border-focus); outline-offset: 2px; }
.rp-spread--on { border-color: var(--mrp-primary); background: var(--mrp-badge-bg); color: var(--mrp-primary); }
.rp-spread__glyph { width: 100%; max-width: 88px; height: 38px; }
.rp-spread__name { font-size: var(--text-base); font-weight: var(--fw-semibold); color: var(--mrp-text-primary); text-align: center; }

.rp-actions { display: flex; gap: var(--space-3); flex-wrap: wrap; }

.rp-facts { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: var(--space-2); font-size: var(--text-base); color: var(--mrp-text-primary); }
.rp-facts li { padding-inline-start: var(--space-4); position: relative; line-height: 1.5; }
.rp-facts li::before { content: ''; position: absolute; inset-inline-start: 0; top: 0.6em; width: 6px; height: 6px; border-radius: 50%; background: var(--mrp-primary); }
.rp-facts__warn { color: var(--mrp-num-amber); }
.rp-facts__warn::before { background: var(--mrp-warning); }
.rp-panel__title { font-size: var(--text-lg); font-weight: var(--fw-semibold); color: var(--mrp-text-primary); margin: 0; }
.rp-planfact {
    display: flex; align-items: center; gap: var(--space-2); margin: var(--space-2) 0 0; padding: var(--space-3) var(--space-4);
    border-radius: var(--radius-md); background: var(--mrp-badge-bg); color: var(--mrp-text-primary); font-size: var(--text-base);
}
.rp-planfact .ti { color: var(--mrp-primary); font-size: 18px; }
.rp-planfact--strong { font-weight: var(--fw-semibold); margin-top: var(--space-4); }
.rp-results { margin-top: var(--space-5); padding: var(--space-5); }
.rp-results__head { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); margin-bottom: var(--space-4); }
.rp-expand { display: inline-flex; align-items: center; gap: var(--space-2); }
.rp-results__body { display: grid; grid-template-columns: minmax(0, 2fr) minmax(260px, 1fr); gap: var(--space-6); align-items: start; }
.rp-results__facts { border-inline-start: 1px solid var(--mrp-border-light); padding-inline-start: var(--space-5); }
.rp-results__facts .rp-panel__title { margin-bottom: var(--space-3); }

.rp-modal {
    position: fixed; inset: 0; z-index: 1000; display: flex; align-items: center; justify-content: center;
    padding: var(--space-4); background: rgba(10, 25, 48, 0.62);
}
.rp-modal__box {
    width: min(1200px, 100%); max-height: 100%; overflow: auto; background: var(--mrp-surface); border-radius: var(--radius-lg);
    padding: var(--space-5); box-shadow: var(--shadow-card);
}
@media (max-width: 900px) {
    .rp-results__body { grid-template-columns: minmax(0, 1fr); }
    .rp-results__facts { border-inline-start: 0; padding-inline-start: 0; border-top: 1px solid var(--mrp-border-light); padding-top: var(--space-4); }
}
.rp-src { display: block; font-size: var(--text-sm); font-weight: var(--fw-medium); margin-top: 2px; }
.rp-src--typed { color: var(--mrp-num-blue); }
.rp-src--none { color: var(--mrp-num-amber); }
@media (max-width: 1100px) {
    .rp-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 640px) {
    .rp-kpis { grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
    .rp-spreads { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}

/* The leasing and lease fields */
.rp-alert { margin-bottom: var(--space-4); }
.rp-results__chart { min-width: 0; }
.rp-lease { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: var(--space-4); margin-top: var(--space-4); }
.rp-years { margin-top: var(--space-5); }
@media (max-width: 700px) { .rp-lease { grid-template-columns: minmax(0, 1fr); } }
</style>
