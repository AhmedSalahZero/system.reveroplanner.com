<script setup>
/**
 * Projects/LandCost/Edit.vue
 *
 * Land Cost — how the company pays for the land. Three optional cards, any mix:
 *   1. Cash            the amount and its payment terms
 *   2. Units           units handed to the landowner (phase → property → unit type → count);
 *                      they leave the units available for sale or rent
 *   3. Share of sales  a % of the sales, for one phase or for all phases
 *
 * Each card has a switch. A card that is switched off folds away and is left
 * exactly as it was saved. The cost of the handed-over units is their
 * construction cost — shown in the Results once Construction is done.
 */
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import PaymentTermsPicker from '@/Components/PaymentTermsPicker.vue';
import FormattedNumberInput from '@/Components/FormattedNumberInput.vue';
import { monthLabel, addMonthsToYYYYMM } from '@/Utils/dateOffset';
import { splitBetween, costPerSqm } from '@/Utils/landSplit';
import {
    propertiesOf, unitTypesOf, optionOfRow, freeUnits, unitsSummary, isCompleteSwap,
    sharesStatus, highestSharePercent, cashPerSqm,
} from '@/Utils/landCost';
import { useTranslate } from '@/composables/useTranslate';
import { LAND_USE_LABELS } from '@/Utils/landUse';
import { BASIS_LABELS, adjustedLand, soldRows } from '@/Utils/serviceAllocation';

const props = defineProps({
    project: { type: Object, required: true },
    flags: { type: Object, required: true },
    lands: { type: Array, default: () => [] },
    version: { type: String, default: undefined },
    phases: { type: Array, default: () => [] },
    unitOptions: { type: Array, default: () => [] },
    swaps: { type: Array, default: () => [] },
    shares: { type: Array, default: () => [] },
    activityLand: { type: Array, default: () => [] },
    defaultBasis: { type: String, default: 'land_area' },
    installmentPlans: { type: Array, default: () => [] },
    sectionStatus: { type: Object, default: () => ({}) },
});

const { t } = useTranslate();

const isCompound = computed(() => props.project.setup_type === 'compound');
const isWhole = computed(() => isCompound.value && props.project.land_mode === 'whole');

const optionKeyOf = (s) => props.unitOptions.find((o) =>
    o.building_id === s.building_id && o.unit_name === s.unit_name && (o.floor_type_id ?? null) === (s.floor_type_id ?? null)
    && o.project_type === s.project_type && Math.abs(o.saleable_area_sqm - s.saleable_area_sqm) < 0.01)?.key ?? null;

// What was saved when this page was opened. A refused save brings newer props, so it is not read from them later.
const opened = props.version;
const form = useForm({
    pay_cash: props.flags.cash,
    pay_units: props.flags.units,
    pay_sales: props.flags.sales,
    lands: props.lands.map((l) => ({ ...l, customized_rows: [...(l.customized_rows || [])] })),
    swaps: props.swaps.map((s) => ({
        phase_id: props.unitOptions.find((o) => o.building_id === s.building_id)?.phase_id ?? null,
        building_id: s.building_id,
        option_key: optionKeyOf(s),
        units: s.units,
    })),
    shares: props.shares.map((s) => ({ phase_id: s.phase_id, percent: s.percent })),
});

// ── Live numbers ────────────────────────────────────────────────
const cashTotal = computed(() => (isWhole.value
    ? Number(form.lands[0]?.total_land_cost || 0)
    : form.lands.reduce((sum, l) => sum + Number(l.total_land_cost || 0), 0)));
const totalArea = computed(() => form.lands.reduce((sum, l) => sum + Number(l.land_area_sqm || 0), 0));
const cashSqm = computed(() => cashPerSqm(cashTotal.value, totalArea.value));
const unitsTotal = computed(() => unitsSummary(props.unitOptions, form.swaps));
const sharesState = computed(() => sharesStatus(form.shares, isCompound.value ? props.phases : []));
const salesPercent = computed(() => highestSharePercent(form.shares, isCompound.value ? props.phases : []));

const fmt = (n) => Number(n || 0).toLocaleString('en-US', { maximumFractionDigits: 2 });
const anchorOf = (land) => addMonthsToYYYYMM(props.project.start_month, land.land_purchase_month_offset);
const landTitle = (land) => land.name || t('The land');
const errorOf = (path) => form.errors[path];
// The save's messages for one land, by field name — the loan boxes show them.
const landErrors = (i) => Object.fromEntries(
    Object.entries(form.errors).filter(([k]) => k.startsWith('lands.' + i + '.')).map(([k, v]) => [k.slice(('lands.' + i + '.').length), v]),
);

// ── Units ───────────────────────────────────────────────────────
const hasProperties = computed(() => props.unitOptions.length > 0);

function addSwap() {
    form.swaps.push({
        phase_id: isCompound.value ? (props.phases[0]?.id ?? null) : null,
        building_id: null, option_key: null, units: 1,
    });
}
function removeSwap(i) { form.swaps.splice(i, 1); }
function changePhase(row) { row.building_id = null; row.option_key = null; }
function changeProperty(row) { row.option_key = null; }
function propertiesFor(row) { return propertiesOf(props.unitOptions, isCompound.value ? row.phase_id : null); }
function typesFor(row) { return unitTypesOf(props.unitOptions, row.building_id); }
function typeLabel(o) {
    return o.unit_name + ' · ' + fmt(o.saleable_area_sqm) + ' m²' + (o.floor_type_name ? ' · ' + o.floor_type_name : '');
}
function freeFor(i) { return freeUnits(props.unitOptions, form.swaps, i); }
function areaOf(row) {
    const o = optionOfRow(props.unitOptions, row);
    return o ? Number(row.units || 0) * Number(o.saleable_area_sqm) : 0;
}

// ── Share of sales ──────────────────────────────────────────────
function addShare() {
    form.shares.push({ phase_id: null, percent: null });
}
function removeShare(i) { form.shares.splice(i, 1); }

// ── Save ────────────────────────────────────────────────────────
function submit() {
    form.transform((d) => ({
        version: opened,
        pay_cash: d.pay_cash,
        pay_units: d.pay_units,
        pay_sales: d.pay_sales,
        lands: d.lands,
        swaps: d.swaps.filter((r) => isCompleteSwap(props.unitOptions, r)).map((r) => {
            const o = optionOfRow(props.unitOptions, r);
            return {
                phase_id: o.phase_id, building_id: o.building_id, unit_name: o.unit_name,
                floor_type_id: o.floor_type_id, project_type: o.project_type,
                saleable_area_sqm: o.saleable_area_sqm, units: Number(r.units),
            };
        }),
        shares: d.shares.filter((r) => Number(r.percent) > 0).map((r) => ({
            phase_id: isCompound.value ? (r.phase_id ?? null) : null, percent: Number(r.percent),
        })),
    })).put(route('projects.land-cost.update', props.project.id));
}

// ── What the land costs each activity (read-only, live) ──────────
// The land cost of the block: the whole land, one phase of a whole land (by its share), or one phase's own land.
const phaseCosts = computed(() => splitBetween(form.lands[0], props.phases.map((p) => p.land_share_percent)));
const phaseCost = (id) => phaseCosts.value[props.phases.findIndex((p) => p.id === id)]?.cost ?? null;
function blockCost(b) {
    if (b.phase_id === null) return Number(form.lands[0]?.total_land_cost || 0);
    if (isWhole.value) {
        return phaseCost(b.phase_id) ?? 0;
    }
    return Number(form.lands.find((l) => l.key === 'phase-' + b.phase_id)?.total_land_cost || 0);
}
const activityBlocks = computed(() => props.activityLand
    .filter((b) => soldRows(b.rows).length > 0)
    .map((b) => {
        const cost = blockCost(b);
        return { ...b, cost, result: adjustedLand({ landArea: b.land_area_sqm, landCost: cost, rows: b.rows, defaultBasis: props.defaultBasis }) };
    }));
const showActivityLand = computed(() => activityBlocks.value.length > 0 && form.pay_cash);
const activityLabel = (c) => t(LAND_USE_LABELS[c]);
const basisLabel = () => t(BASIS_LABELS[props.defaultBasis] || BASIS_LABELS.land_area);

const openHelp = ref(false);
</script>

<template>
    <Head :title="t('Land Cost')" />

    <AppLayout>
        <template #header>
            <Link :href="route('projects.edit', project.id)" class="mrp-header-back">
                ← {{ project.name }}
            </Link>
            <h1 class="mrp-header-title">{{ t('Land Cost') }}</h1>
            <p class="mrp-header-sub">{{ t('How the company pays for the land: in cash, with units, as a share of sales — or a mix.') }}</p>
        </template>

        <ProjectNav :project="project" active="land_cost" :section-status="sectionStatus" />

        <!-- The picture at a glance -->
        <div class="mrp-kpi-row-4" data-test="summary">
            <div class="mrp-card lc-kpi" :class="{ 'lc-kpi--off': !form.pay_cash }">
                <p class="mrp-body-sm mrp-muted lc-kpi__label"><i class="ti ti-cash" aria-hidden="true"></i> {{ t('Paid in cash') }}</p>
                <p class="mrp-num lc-kpi__value" data-test="kpi-cash">{{ form.pay_cash ? fmt(cashTotal) : '—' }}</p>
                <p class="mrp-body-sm mrp-muted lc-kpi__sub">{{ form.pay_cash && cashSqm !== null ? t(':cost per m²', { cost: fmt(cashSqm) }) : project.currency }}</p>
            </div>
            <div class="mrp-card lc-kpi" :class="{ 'lc-kpi--off': !form.pay_units }">
                <p class="mrp-body-sm mrp-muted lc-kpi__label"><i class="ti ti-building" aria-hidden="true"></i> {{ t('Paid with units') }}</p>
                <p class="mrp-num lc-kpi__value" data-test="kpi-units">{{ form.pay_units ? t(':n units', { n: fmt(unitsTotal.units) }) : '—' }}</p>
                <p class="mrp-body-sm mrp-muted lc-kpi__sub">{{ form.pay_units ? fmt(unitsTotal.area) + ' m²' : '' }}</p>
            </div>
            <div class="mrp-card lc-kpi" :class="{ 'lc-kpi--off': !form.pay_sales }">
                <p class="mrp-body-sm mrp-muted lc-kpi__label"><i class="ti ti-percentage" aria-hidden="true"></i> {{ t('Share of sales') }}</p>
                <p class="mrp-num lc-kpi__value" data-test="kpi-sales">{{ form.pay_sales ? fmt(salesPercent) + '%' : '—' }}</p>
                <p class="mrp-body-sm mrp-muted lc-kpi__sub">{{ form.pay_sales ? t('of the cash collected') : '' }}</p>
            </div>
            <div class="mrp-card mrp-card--soft lc-kpi">
                <p class="mrp-body-sm mrp-muted lc-kpi__label"><i class="ti ti-info-circle" aria-hidden="true"></i> {{ t('Total land cost') }}</p>
                <p class="mrp-body lc-kpi__formula" data-test="formula">{{ t('Cash + construction cost of the units + share of sales') }}</p>
                <button type="button" class="mrp-link-btn" data-test="help-toggle" @click="openHelp = !openHelp">{{ openHelp ? t('Hide') : t('How is this worked out?') }}</button>
            </div>
        </div>

        <div v-if="openHelp" class="mrp-alert mrp-alert--info" style="margin-top: var(--space-4);" data-test="help">
            <i class="ti ti-bulb mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body">
                <p class="mrp-alert__message">{{ t('What the company really pays for land bought with units is what it costs to build those units, not their selling price. That cost is worked out in the Results once Construction is done — it is never an extra payment, and those units bring no sales revenue.') }}</p>
            </div>
        </div>

        <!-- 1. CASH -->
        <div class="mrp-card mrp-form-section lc-card" :class="{ 'lc-card--off': !form.pay_cash }" style="margin-top: var(--space-5);" data-test="card-cash">
            <div class="lc-card__head">
                <span class="mrp-form-section__icon mrp-form-section__icon--green"><i class="ti ti-cash" aria-hidden="true"></i></span>
                <div class="lc-card__title">
                    <p class="mrp-form-section__title">{{ t('Pay part of the land in cash') }}</p>
                    <p class="mrp-body-sm mrp-muted">{{ t('The amount the owner receives in money, and when.') }}</p>
                </div>
                <button type="button" role="switch" class="lc-switch" :aria-checked="form.pay_cash" :aria-label="t('Pay part of the land in cash')" data-test="switch-cash" @click="form.pay_cash = !form.pay_cash">
                    <span class="lc-switch__dot"></span>
                </button>
            </div>

            <template v-if="form.pay_cash">
                <div v-if="lands.length === 0" class="mrp-alert mrp-alert--warning" data-test="no-land">
                    <i class="ti ti-alert-triangle mrp-alert__icon" aria-hidden="true"></i>
                    <div class="mrp-alert__body">
                        <p class="mrp-alert__message">{{ t('There is no land yet. Enter the land area first, then come back here.') }}</p>
                        <Link :href="isCompound ? route('projects.compound-lands.index', project.id) : route('projects.land.edit', project.id)" class="mrp-link-btn">{{ t('Go to Land & Setup') }} →</Link>
                    </div>
                </div>

                <div v-for="(land, i) in form.lands" :key="land.key" class="lc-land" data-test="land-block">
                    <p v-if="lands.length > 1 || land.name" class="lc-land__name"><i class="ti ti-map-2" aria-hidden="true"></i> {{ landTitle(land) }}</p>
                    <div class="mrp-form-grid-3">
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ isWhole ? t('Cost of the whole land') : t('Land cost') }} ({{ project.currency }}) *</label>
                            <FormattedNumberInput v-model="land.total_land_cost" placeholder="15,000,000" />
                            <p v-if="errorOf('lands.' + i + '.total_land_cost')" class="mrp-form-error">{{ errorOf('lands.' + i + '.total_land_cost') }}</p>
                        </div>
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Land Space (m²)') }}</label>
                            <p class="mrp-body lc-readonly" data-test="land-area">{{ fmt(land.land_area_sqm) }} m²</p>
                            <p v-if="cashPerSqm(land.total_land_cost, land.land_area_sqm) !== null" class="mrp-body-sm mrp-muted">{{ t(':cost per m²', { cost: fmt(cashPerSqm(land.total_land_cost, land.land_area_sqm)) }) }}</p>
                        </div>
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Land Purchase Date (offset)') }} *</label>
                            <input v-model.number="land.land_purchase_month_offset" type="number" min="0" class="mrp-input" />
                            <div><span class="mrp-computed-date">{{ monthLabel(project.start_month, land.land_purchase_month_offset) }}</span></div>
                            <p v-if="errorOf('lands.' + i + '.land_purchase_month_offset')" class="mrp-form-error">{{ errorOf('lands.' + i + '.land_purchase_month_offset') }}</p>
                        </div>
                    </div>

                    <p class="mrp-form-label" style="margin-top: var(--space-2);">{{ t('Land Payment Terms') }}</p>
                    <p class="mrp-body-sm mrp-muted">{{ t('Relative to the land purchase date above') }} ({{ monthLabel(project.start_month, land.land_purchase_month_offset) }})</p>
                    <PaymentTermsPicker
                        :terms="land"
                        :anchor-month="anchorOf(land)"
                        :total-amount="Number(land.total_land_cost) || 0"
                        :installment-plans="installmentPlans"
                        :allow-loan="true"
                        :errors="landErrors(i)"
                    />
                </div>

                <!-- One land shared by the phases: what each phase carries -->
                <div v-if="isWhole && lands.length && phases.length" class="mrp-table-wrap" style="margin-top: var(--space-4);" data-test="phase-split">
                    <div class="mrp-table-scroll">
                        <table class="mrp-table mrp-table--compact">
                            <thead>
                                <tr>
                                    <th>{{ t('Phase') }}</th>
                                    <th class="mrp-table-num">{{ t('Share of the land (%)') }}</th>
                                    <th class="mrp-table-num">{{ t('Land cost') }} ({{ project.currency }})</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="p in phases" :key="p.id" data-test="phase-split-row">
                                    <td>{{ p.name }}</td>
                                    <td class="mrp-table-num">{{ Number(p.land_share_percent || 0) }}%</td>
                                    <td class="mrp-table-num">{{ phaseCost(p.id) !== null ? fmt(phaseCost(p.id)) : '—' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-if="costPerSqm(form.lands[0]) !== null" class="mrp-body-sm mrp-muted" style="margin-top: var(--space-2);">{{ t(':cost per m² — the same in every phase.', { cost: fmt(costPerSqm(form.lands[0])) }) }}</p>
                </div>
            </template>
            <p v-else class="mrp-body-sm mrp-muted lc-card__off">{{ t('Not used. The land is not paid for in cash.') }}</p>
        </div>

        <!-- What the land costs each activity -->
        <div v-if="showActivityLand" class="mrp-card mrp-form-section" style="margin-top: var(--space-5);" data-test="activity-land">
            <div class="lc-card__head">
                <span class="mrp-form-section__icon mrp-form-section__icon--blue"><i class="ti ti-chart-pie" aria-hidden="true"></i></span>
                <div class="lc-card__title">
                    <p class="mrp-form-section__title">{{ t('What the land costs each activity') }}</p>
                    <p class="mrp-body-sm">{{ t('Each activity pays for its own land, plus its share of the land taken by roads, green areas and other service areas.') }}</p>
                </div>
            </div>

            <div v-for="b in activityBlocks" :key="b.phase_id ?? 'all'" class="lc-land" data-test="activity-block">
                <p v-if="b.name" class="lc-land__name"><i class="ti ti-map-2" aria-hidden="true"></i> {{ b.name }}</p>
                <p v-if="!(b.cost > 0)" class="mrp-body-sm" data-test="activity-no-cost">{{ t('Enter the land cost above to see what each activity pays.') }}</p>
                <div v-else class="mrp-table-wrap">
                    <div class="mrp-table-scroll">
                        <table class="mrp-table mrp-table--compact">
                            <thead>
                                <tr>
                                    <th>{{ t('Activity') }}</th>
                                    <th class="mrp-table-num">{{ t('Land (m²)') }}</th>
                                    <th class="mrp-table-num">{{ t('Own land') }}</th>
                                    <th class="mrp-table-num">{{ t('Share of service land') }}</th>
                                    <th class="mrp-table-num">{{ t('Land cost') }} ({{ project.currency }})</th>
                                    <th class="mrp-table-num">{{ t('Per m²') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="l in b.result.lines" :key="l.category" data-test="activity-row">
                                    <td>{{ activityLabel(l.category) }}</td>
                                    <td class="mrp-table-num">{{ fmt(l.sqm) }}</td>
                                    <td class="mrp-table-num">{{ fmt(l.direct) }}</td>
                                    <td class="mrp-table-num">{{ fmt(l.fromService) }}</td>
                                    <td class="mrp-table-num"><strong>{{ fmt(l.adjusted) }}</strong></td>
                                    <td class="mrp-table-num">{{ l.adjustedPerSqm !== null ? fmt(l.adjustedPerSqm) : '—' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-if="b.result.serviceSqm > 0 && !b.result.problem" class="mrp-body-sm" style="margin-top: var(--space-2);" data-test="activity-service-line">
                        {{ t('Service areas take :sqm m² of land, which costs :cost. It is shared between the activities by :basis.', { sqm: fmt(b.result.serviceSqm), cost: fmt(b.result.serviceLandCost), basis: basisLabel() }) }}
                    </p>
                    <p v-if="b.result.problem === 'missing_measure'" class="mrp-body-sm" data-test="activity-problem">
                        {{ t('The service land cannot be shared yet: the areas of the activities are missing.') }}
                        <Link :href="route('projects.land-use.edit', { project: project.id, phase: b.phase_id ?? undefined })" class="mrp-link-btn">{{ t('Go to Land Use & Permits') }} →</Link>
                    </p>
                </div>
            </div>
            <p class="mrp-body-sm" style="margin-top: var(--space-3);">{{ t('This is the cash land cost only. Units handed to the owner and a share of sales are added in the Results.') }}</p>
        </div>

        <!-- 2. UNITS -->
        <div class="mrp-card mrp-form-section lc-card" :class="{ 'lc-card--off': !form.pay_units }" style="margin-top: var(--space-5);" data-test="card-units">
            <div class="lc-card__head">
                <span class="mrp-form-section__icon mrp-form-section__icon--blue"><i class="ti ti-building" aria-hidden="true"></i></span>
                <div class="lc-card__title">
                    <p class="mrp-form-section__title">{{ t('Pay part of the land with units') }}</p>
                    <p class="mrp-body-sm mrp-muted">{{ t('Units handed to the owner. They are taken out of the units available for sale or rent.') }}</p>
                </div>
                <button type="button" role="switch" class="lc-switch" :aria-checked="form.pay_units" :aria-label="t('Pay part of the land with units')" data-test="switch-units" @click="form.pay_units = !form.pay_units">
                    <span class="lc-switch__dot"></span>
                </button>
            </div>

            <template v-if="form.pay_units">
                <div v-if="!hasProperties" class="mrp-alert mrp-alert--info" data-test="no-properties">
                    <i class="ti ti-info-circle mrp-alert__icon" aria-hidden="true"></i>
                    <div class="mrp-alert__body">
                        <p class="mrp-alert__message">{{ t('There are no properties yet. Add the properties first, then choose the units to hand over.') }}</p>
                        <Link :href="route('projects.properties', project.id)" class="mrp-link-btn">{{ t('Go to Properties') }} →</Link>
                    </div>
                </div>

                <template v-else>
                    <div v-if="form.swaps.length" class="mrp-table-wrap">
                        <div class="mrp-table-scroll">
                            <table class="mrp-table" data-test="swap-table">
                                <thead>
                                    <tr>
                                        <th v-if="isCompound">{{ t('Phase') }}</th>
                                        <th>{{ t('Property') }}</th>
                                        <th>{{ t('Unit type') }}</th>
                                        <th class="mrp-table-num">{{ t('Units') }}</th>
                                        <th class="mrp-table-num">{{ t('Area (m²)') }}</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(row, i) in form.swaps" :key="i" data-test="swap-row">
                                        <td v-if="isCompound">
                                            <select v-model="row.phase_id" class="mrp-select" data-test="swap-phase" :aria-label="t('Phase')" @change="changePhase(row)">
                                                <option v-for="p in phases" :key="p.id" :value="p.id">{{ p.name }}</option>
                                            </select>
                                        </td>
                                        <td>
                                            <select v-model="row.building_id" class="mrp-select" data-test="swap-property" :aria-label="t('Property')" @change="changeProperty(row)">
                                                <option :value="null" disabled>{{ t('Choose a property') }}</option>
                                                <option v-for="b in propertiesFor(row)" :key="b.building_id" :value="b.building_id">{{ b.building_name }}</option>
                                            </select>
                                        </td>
                                        <td>
                                            <select v-model="row.option_key" class="mrp-select" data-test="swap-unit" :aria-label="t('Unit type')" :disabled="!row.building_id">
                                                <option :value="null" disabled>{{ t('Choose a unit type') }}</option>
                                                <option v-for="o in typesFor(row)" :key="o.key" :value="o.key">{{ typeLabel(o) }}</option>
                                            </select>
                                            <p v-if="errorOf('swaps.' + i + '.unit_name')" class="mrp-form-error">{{ errorOf('swaps.' + i + '.unit_name') }}</p>
                                        </td>
                                        <td class="mrp-table-num">
                                            <input v-model.number="row.units" type="number" min="1" :max="freeFor(i) || undefined" class="mrp-input lc-count" data-test="swap-count" :aria-label="t('Units')" />
                                            <p v-if="row.option_key" class="mrp-body-sm mrp-muted" data-test="swap-free">{{ t('up to :n', { n: fmt(freeFor(i)) }) }}</p>
                                            <p v-if="errorOf('swaps.' + i + '.units')" class="mrp-form-error">{{ errorOf('swaps.' + i + '.units') }}</p>
                                        </td>
                                        <td class="mrp-table-num" data-test="swap-area">{{ row.option_key ? fmt(areaOf(row)) : '—' }}</td>
                                        <td>
                                            <button type="button" class="mrp-icon-btn mrp-icon-btn--danger" :title="t('Delete')" data-test="swap-remove" @click="removeSwap(i)">
                                                <i class="ti ti-trash" aria-hidden="true"></i>
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                                <tfoot>
                                    <tr style="font-weight: 600;" data-test="swap-total">
                                        <td :colspan="isCompound ? 3 : 2">{{ t('Total') }}</td>
                                        <td class="mrp-table-num">{{ fmt(unitsTotal.units) }}</td>
                                        <td class="mrp-table-num">{{ fmt(unitsTotal.area) }}</td>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                    <p v-else class="mrp-body-sm mrp-muted" data-test="no-swaps">{{ t('No units handed over yet.') }}</p>

                    <button type="button" class="mrp-btn mrp-btn--outline" style="margin-top: var(--space-3);" data-test="add-swap" @click="addSwap">+ {{ t('Add units') }}</button>
                    <p class="mrp-body-sm mrp-muted" style="margin-top: var(--space-3);">
                        <i class="ti ti-info-circle" aria-hidden="true"></i>
                        {{ t('Their cost is their construction cost — it appears once Construction is set.') }}
                    </p>
                </template>
            </template>
            <p v-else class="mrp-body-sm mrp-muted lc-card__off">{{ t('Not used. No units are handed to the owner.') }}</p>
        </div>

        <!-- 3. SHARE OF SALES -->
        <div class="mrp-card mrp-form-section lc-card" :class="{ 'lc-card--off': !form.pay_sales }" style="margin-top: var(--space-5);" data-test="card-sales">
            <div class="lc-card__head">
                <span class="mrp-form-section__icon mrp-form-section__icon--amber"><i class="ti ti-percentage" aria-hidden="true"></i></span>
                <div class="lc-card__title">
                    <p class="mrp-form-section__title">{{ t('Pay part of the land as a share of sales') }}</p>
                    <p class="mrp-body-sm mrp-muted">{{ t('The owner receives a percentage of the cash collected from sales.') }}</p>
                </div>
                <button type="button" role="switch" class="lc-switch" :aria-checked="form.pay_sales" :aria-label="t('Pay part of the land as a share of sales')" data-test="switch-sales" @click="form.pay_sales = !form.pay_sales">
                    <span class="lc-switch__dot"></span>
                </button>
            </div>

            <template v-if="form.pay_sales">
                <div v-if="form.shares.length" class="mrp-table-wrap">
                    <div class="mrp-table-scroll">
                        <table class="mrp-table" data-test="share-table">
                            <thead>
                                <tr>
                                    <th v-if="isCompound">{{ t('Applies to') }}</th>
                                    <th class="mrp-table-num">{{ t('Share of sales (%)') }}</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(row, i) in form.shares" :key="i" data-test="share-row">
                                    <td v-if="isCompound">
                                        <select v-model="row.phase_id" class="mrp-select" data-test="share-phase" :aria-label="t('Applies to')">
                                            <option :value="null">{{ t('All phases') }}</option>
                                            <option v-for="p in phases" :key="p.id" :value="p.id">{{ p.name }}</option>
                                        </select>
                                    </td>
                                    <td class="mrp-table-num">
                                        <input v-model.number="row.percent" type="number" min="0" max="100" step="0.01" class="mrp-input lc-count" data-test="share-percent" :aria-label="t('Share of sales (%)')" />
                                        <p v-if="errorOf('shares.' + i + '.percent')" class="mrp-form-error">{{ errorOf('shares.' + i + '.percent') }}</p>
                                        <p v-if="errorOf('shares.' + i + '.phase_id')" class="mrp-form-error">{{ errorOf('shares.' + i + '.phase_id') }}</p>
                                    </td>
                                    <td>
                                        <button type="button" class="mrp-icon-btn mrp-icon-btn--danger" :title="t('Delete')" data-test="share-remove" @click="removeShare(i)">
                                            <i class="ti ti-trash" aria-hidden="true"></i>
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <p v-else class="mrp-body-sm mrp-muted" data-test="no-shares">{{ t('No share of sales yet.') }}</p>

                <button type="button" class="mrp-btn mrp-btn--outline" style="margin-top: var(--space-3);" data-test="add-share" @click="addShare">+ {{ t('Add a share') }}</button>

                <p v-if="form.shares.length" class="mrp-body" style="margin-top: var(--space-3);" data-test="shares-status">
                    <span v-if="sharesState.state === 'ok'" class="mrp-badge mrp-badge--success">{{ t('Within 100% of the sales of every phase.') }}</span>
                    <span v-else class="mrp-badge mrp-badge--danger">{{ t('A phase gives away more than 100% of its sales. Lower the shares.') }}</span>
                </p>
                <ul v-if="isCompound && form.shares.length" class="lc-phase-list" data-test="shares-per-phase">
                    <li v-for="p in sharesState.perPhase" :key="p.id" class="mrp-body-sm"><strong>{{ p.name }}</strong>: {{ fmt(p.total) }}%</li>
                </ul>
                <p v-if="errorOf('shares')" class="mrp-form-error">{{ errorOf('shares') }}</p>
            </template>
            <p v-else class="mrp-body-sm mrp-muted lc-card__off">{{ t('Not used. The owner gets no share of the sales.') }}</p>
        </div>

        <div style="display: flex; gap: var(--space-3); margin-top: var(--space-5); flex-wrap: wrap;">
            <button type="button" class="mrp-btn mrp-btn--primary" :disabled="form.processing || sharesState.state === 'over'" data-test="save" @click="submit">
                {{ form.processing ? t('Saving…') : t('Save and Next: Governmental & Setup Expenses') }}
            </button>
        </div>
    </AppLayout>
</template>

<style scoped>
/* Only the tokens of the REVERO Blueprint design (resources/css/app.css) — no colours of their own. */
.lc-kpi { padding: var(--space-3) var(--space-4); display: flex; flex-direction: column; gap: var(--space-1); }
.lc-kpi--off { opacity: 0.55; }
.lc-kpi__label { margin: 0; display: flex; align-items: center; gap: var(--space-2); }
.lc-kpi__value { font-size: 20px; font-weight: 700; margin: 0; }
.lc-kpi__sub { margin: 0; min-height: 1.2em; }
.lc-kpi__formula { margin: 0; font-weight: 600; }

.lc-card__head { display: flex; align-items: center; gap: var(--space-3); }
.lc-card__title { flex: 1; min-width: 0; }
.lc-card__title p { margin: 0; }
.lc-card--off { background: var(--mrp-surface-alt); }
.lc-card__off { margin: var(--space-3) 0 0; }

.lc-switch {
    position: relative; flex: none; width: 44px; height: 24px; border-radius: 999px; cursor: pointer; padding: 0;
    border: 1px solid var(--mrp-border-input); background: var(--mrp-surface-alt); transition: background 0.15s ease, border-color 0.15s ease;
}
.lc-switch[aria-checked="true"] { background: var(--mrp-primary); border-color: var(--mrp-primary); }
.lc-switch:focus-visible { outline: 2px solid var(--mrp-border-focus); outline-offset: 2px; }
.lc-switch__dot {
    position: absolute; top: 2px; inset-inline-start: 2px; width: 18px; height: 18px; border-radius: 50%;
    background: var(--mrp-surface); border: 1px solid var(--mrp-border-input); transition: inset-inline-start 0.15s ease;
}
.lc-switch[aria-checked="true"] .lc-switch__dot { inset-inline-start: 22px; }

.lc-land { margin-top: var(--space-4); padding-top: var(--space-4); border-top: 1px solid var(--mrp-border-light); }
.lc-land__name { font-weight: var(--fw-semibold); margin: 0 0 var(--space-3); display: flex; align-items: center; gap: var(--space-2); }
.lc-readonly { margin: 0; padding: var(--space-2) 0; font-weight: 600; }
.lc-count { min-width: 84px; max-width: 110px; padding-inline: var(--space-2); margin-inline-start: auto; }
.lc-phase-list { list-style: none; padding: 0; margin: var(--space-2) 0 0; display: flex; gap: var(--space-4); flex-wrap: wrap; }
</style>
