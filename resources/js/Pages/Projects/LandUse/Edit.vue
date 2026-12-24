<script setup>
/**
 * Projects/LandUse/Edit.vue
 *
 * Land Use & Permits — splits one land between activities
 * (Residential, Commercial, ... and Service & Common Areas) and shows,
 * in plain sentences that update as you type, what the permit allows.
 * A project with phases has one set per phase (phase buttons on top).
 *
 * Advice, never a wall: shares not adding to 100% only show a warning.
 * Everything is chosen with buttons or typed as a plain number.
 */
import { computed } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import FormattedNumberInput from '@/Components/FormattedNumberInput.vue';
import { showErrors } from '@/Utils/showErrors';
import { useTranslate } from '@/composables/useTranslate';
import { BASIS_LABELS, soldRows, landSqmOf } from '@/Utils/serviceAllocation';
import {
    LAND_USE_LABELS, permitFor, shareStatus, defaultRows, fmtArea, isOptionalCategory,
} from '@/Utils/landUse';

const props = defineProps({
    project: { type: Object, required: true },
    landArea: { type: Number, default: null },
    phases: { type: Array, default: () => [] },
    phaseId: { type: Number, default: null },
    rows: { type: Array, default: () => [] },
    version: { type: String, default: undefined },
    suggested: { type: Array, default: () => [] },
    allowed: { type: Array, default: () => ['service'] },
    defaultBasis: { type: String, default: 'land_area' },
    fromProperties: { type: Object, default: () => ({}) },
    sectionStatus: { type: Object, default: () => ({}) },
});

const { t } = useTranslate();

// What was saved when this page was opened. A refused save brings newer props, so it is not read from them later.
const opened = props.version;
const form = useForm({
    default_basis: props.defaultBasis,
    rows: props.rows.length ? props.rows.map((r) => ({ planned_bua: null, planned_sellable: null, ...r })) : defaultRows(props.suggested),
});

const status = computed(() => shareStatus(form.rows));
// The sold activities first, Service & Common Areas always last (whatever order they were saved in).
// `index` stays the position in form.rows, so removing a row and the error messages still hit the right one.
const displayRows = computed(() => form.rows
    .map((row, index) => ({ row, index }))
    .sort((a, b) => (a.row.category === 'service') - (b.row.category === 'service') || a.index - b.index));
// Only the activities chosen in Study Info, plus Service & Common Areas (and any row already saved).
const offered = computed(() => [...new Set([...props.allowed, ...props.rows.map((r) => r.category)])]);
const unusedCategories = computed(() =>
    offered.value.filter((c) => !form.rows.some((r) => r.category === c))
);
const hasLand = computed(() => props.landArea !== null && props.landArea > 0);
const landRoute = computed(() =>
    props.project.setup_type === 'compound'
        ? route('projects.compound-lands.index', props.project.id)
        : route('projects.land.edit', props.project.id)
);

const label = (category) => t(LAND_USE_LABELS[category]);

function addRow(category) {
    const left = Math.max(0, Math.round((100 - status.value.total) * 100) / 100);
    form.rows.push({
        category, land_share_percent: left, construction_percent: null, max_floors: null,
        count_basements: false, count_roofs: false, planned_bua: null, planned_sellable: null,
    });
}

function removeRow(index) {
    form.rows.splice(index, 1);
}

function permit(row) {
    return permitFor(props.landArea, row);
}

/** One plain sentence describing what this row's permit allows. */
function sentence(row) {
    const p = permit(row);
    if (p.landSqm === null) return t('Type the land share to see how much land this gets.');
    let s = t(':name gets :land m² of the land.', { name: label(row.category), land: fmtArea(p.landSqm) });
    if (p.footprint === null) return s + ' ' + t('Add the permitted construction % to see the ground footprint.');
    s += ' ' + t('At :pct% construction that is :foot m² on the ground.', { pct: row.construction_percent, foot: fmtArea(p.footprint) });
    if (p.permitBua === null) return s + ' ' + t('Add the maximum floors to see the permitted building area.');
    return s + ' ' + (Number(p.floors) === 1
        ? t('On 1 floor the permit allows up to :bua m² of building area.', { bua: fmtArea(p.permitBua) })
        : t('Over :floors floors the permit allows up to :bua m² of building area.', { floors: p.floors, bua: fmtArea(p.permitBua) }));
}

// ── Service land: how it is shared between the sold activities ──
const baseBases = ['land_area', 'bua', 'sellable_area', 'equal'];
const basisLabel = (b) => t(BASIS_LABELS[b]);
const serviceRow = computed(() => form.rows.find((r) => r.category === 'service'));
const serviceSqm = computed(() => (serviceRow.value ? landSqmOf(props.landArea, serviceRow.value) : 0));
const soldNow = computed(() => soldRows(form.rows));
const showService = computed(() => serviceSqm.value > 0 && soldNow.value.length > 0);
// Areas are only asked for when the chosen basis needs them and the activity has no properties yet.
const measureKey = computed(() => (form.default_basis === 'bua' ? 'bua' : form.default_basis === 'sellable_area' ? 'sellable' : null));
const fromProps = (cat) => {
    const v = props.fromProperties?.[cat]?.[measureKey.value];
    return v > 0 ? v : null;
};
const measureRows = computed(() => (measureKey.value ? soldNow.value : []));
const planKey = computed(() => (measureKey.value === 'bua' ? 'planned_bua' : 'planned_sellable'));

function switchPhase(id) {
    router.get(route('projects.land-use.edit', props.project.id), { phase: id }, { preserveScroll: true });
}

function submit() {
    form.transform((d) => ({ version: opened, ...d })).put(route('projects.land-use.update', { project: props.project.id, phase: props.phaseId ?? undefined }), {
        ...showErrors,
        preserveState: 'errors',      // the save goes on to the next phase on this same page: it opens with its own rows
    });
}
</script>

<template>
    <Head :title="t('Land Use & Permits')" />

    <AppLayout>
        <template #header>
            <Link :href="route('projects.edit', project.id)" class="mrp-header-back">
                ← {{ project.name }}
            </Link>
            <h1 class="mrp-header-title">{{ t('Land Use & Permits') }}</h1>
            <p class="mrp-header-sub">{{ t('Split the land between activities and see what the permit allows on each share.') }}</p>
        </template>

        <ProjectNav :project="project" active="land_use" :section-status="sectionStatus" />

        <!-- Phases: one land use set per phase -->
        <div v-if="phases.length" class="mrp-card mrp-form-section">
            <p class="mrp-form-label">{{ t('Phase') }}</p>
            <div style="display: flex; flex-wrap: wrap; gap: var(--space-2);">
                <button
                    v-for="ph in phases" :key="ph.id" type="button"
                    :class="['mrp-btn', ph.id === phaseId ? 'mrp-btn--primary' : 'mrp-btn--outline']"
                    @click="switchPhase(ph.id)"
                >{{ ph.name }}</button>
            </div>
        </div>

        <!-- No land yet: a friendly way forward, not a dead end -->
        <div v-if="!hasLand" class="mrp-card mrp-form-section" data-test="no-land">
            <p class="mrp-body">{{ t('Enter the land space first, then come back here to split it between activities.') }}</p>
            <Link :href="landRoute" class="mrp-btn mrp-btn--primary">{{ t('Go to Land & Setup') }}</Link>
        </div>

        <template v-else>
            <div class="mrp-card mrp-form-section">
                <div class="mrp-form-section__header">
                    <span class="mrp-form-section__icon mrp-form-section__icon--blue"><i class="ti ti-layout-board" aria-hidden="true"></i></span>
                    <p class="mrp-form-section__title">{{ t('Land split') }}</p>
                </div>
                <p class="mrp-body">
                    {{ t('Land space:') }} <strong class="mrp-num">{{ fmtArea(landArea) }} m²</strong>
                </p>
                <p v-if="status.state === 'ok'" class="mrp-body" data-test="share-status">
                    <span class="mrp-badge mrp-badge--success">{{ t('100% of the land is assigned.') }}</span>
                </p>
                <p v-else-if="status.state === 'short'" class="mrp-body" data-test="share-status">
                    <span class="mrp-badge mrp-badge--danger">{{ t(':diff% of the land is still not assigned to any activity.', { diff: status.diff }) }}</span>
                </p>
                <p v-else class="mrp-body" data-test="share-status">
                    <span class="mrp-badge mrp-badge--danger">{{ t('The shares add up to :total%, which is :diff% more than the land you have.', { total: status.total, diff: status.diff }) }}</span>
                </p>
            </div>

            <div
                v-for="{ row, index } in displayRows" :key="row.category"
                class="mrp-card mrp-form-section" style="margin-top: var(--space-4);" data-test="land-use-row"
            >
                <div class="mrp-form-section__header" style="justify-content: space-between;">
                    <p class="mrp-form-section__title">{{ label(row.category) }}</p>
                    <button type="button" class="mrp-link-btn" :aria-label="t('Remove')" @click="removeRow(index)">{{ t('Remove') }}</button>
                </div>
                <p v-if="row.category === 'service'" class="mrp-body-sm mrp-muted">
                    {{ t('Roads, green areas, clubhouse, mosque… Not sold — they take land and cost money.') }}
                </p>

                <div class="mrp-form-grid-3">
                    <div class="mrp-form-group">
                        <label class="mrp-form-label">{{ t('Share of the land (%)') }}</label>
                        <input v-model.number="row.land_share_percent" type="number" step="0.01" min="0" max="100" class="mrp-input" />
                        <p v-if="form.errors[`rows.${index}.land_share_percent`]" class="mrp-form-error">{{ form.errors[`rows.${index}.land_share_percent`] }}</p>
                    </div>
                    <div class="mrp-form-group">
                        <label class="mrp-form-label">{{ t('Permitted construction (%)') }}<template v-if="!isOptionalCategory(row.category)"> *</template></label>
                        <input v-model.number="row.construction_percent" type="number" step="0.01" min="0" max="100" class="mrp-input" />
                        <p v-if="form.errors[`rows.${index}.construction_percent`]" class="mrp-form-error">{{ form.errors[`rows.${index}.construction_percent`] }}</p>
                    </div>
                    <div class="mrp-form-group">
                        <label class="mrp-form-label">{{ t('Maximum floors') }}<template v-if="!isOptionalCategory(row.category)"> *</template></label>
                        <input v-model.number="row.max_floors" type="number" min="1" class="mrp-input" />
                        <p v-if="form.errors[`rows.${index}.max_floors`]" class="mrp-form-error">{{ form.errors[`rows.${index}.max_floors`] }}</p>
                    </div>
                </div>

                <div class="mrp-form-grid-2">
                    <div class="mrp-form-group">
                        <label class="mrp-form-label">&nbsp;</label>
                        <label class="mrp-tick" style="display: flex; align-items: center; gap: var(--space-3); cursor: pointer; min-height: 44px;">
                            <input v-model="row.count_basements" type="checkbox" style="width: 20px; height: 20px; flex-shrink: 0; cursor: pointer;" />
                            <span class="mrp-body">{{ t('Basements count in the permit') }}</span>
                        </label>
                    </div>
                    <div class="mrp-form-group">
                        <label class="mrp-form-label">&nbsp;</label>
                        <label class="mrp-tick" style="display: flex; align-items: center; gap: var(--space-3); cursor: pointer; min-height: 44px;">
                            <input v-model="row.count_roofs" type="checkbox" style="width: 20px; height: 20px; flex-shrink: 0; cursor: pointer;" />
                            <span class="mrp-body">{{ t('Roofs count in the permit') }}</span>
                        </label>
                    </div>
                </div>

                <div
                    style="display: flex; gap: var(--space-3); align-items: flex-start; padding: var(--space-3) var(--space-4); border-radius: var(--radius-md, 10px); background: var(--mrp-badge-bg); color: var(--mrp-badge-text);"
                >
                    <i class="ti ti-info-circle" aria-hidden="true" style="font-size: 20px; flex-shrink: 0; margin-top: 1px;"></i>
                    <p class="mrp-body" style="margin: 0; font-weight: 500;" data-test="sentence">{{ sentence(row) }}</p>
                </div>
            </div>

            <!-- The land the service areas take, and how it is shared between the sold activities -->
            <div v-if="showService" class="mrp-card mrp-form-section" style="margin-top: var(--space-4);" data-test="service-card">
                <div class="mrp-form-section__header">
                    <span class="mrp-form-section__icon mrp-form-section__icon--blue"><i class="ti ti-trees" aria-hidden="true"></i></span>
                    <p class="mrp-form-section__title">{{ t('Sharing the service land') }}</p>
                </div>
                <p class="mrp-body" data-test="service-sentence">
                    {{ t('The service areas take :sqm m² of the :area m² of land. That land is shared between the sold activities.', { sqm: fmtArea(serviceSqm), area: fmtArea(landArea) }) }}
                </p>
                <p class="mrp-form-label">{{ t('Share the service land between the sold activities by') }}</p>
                <div style="display: flex; flex-wrap: wrap; gap: var(--space-2);">
                    <button
                        v-for="b in baseBases" :key="b" type="button" data-test="default-basis"
                        :class="['mrp-btn', form.default_basis === b ? 'mrp-btn--primary' : 'mrp-btn--outline']"
                        @click="form.default_basis = b"
                    >{{ basisLabel(b) }}</button>
                </div>

                <div v-if="measureRows.length" data-test="measures" style="margin-top: var(--space-4);">
                    <p class="mrp-body-sm">{{ t('Where an activity has properties in this project, its area comes from them and updates by itself. Where it has none yet, type the planned area.') }}</p>
                    <div class="mrp-form-grid-3">
                        <div v-for="r in measureRows" :key="r.category" class="mrp-form-group" data-test="measure-row">
                            <label class="mrp-form-label">{{ label(r.category) }} — {{ measureKey === 'bua' ? t('Planned building area (BUA) m²') : t('Planned sellable area m²') }}</label>
                            <p v-if="fromProps(r.category) !== null" class="mrp-body" style="margin: 0; padding: var(--space-2) 0;" data-test="from-properties">
                                <strong class="mrp-num">{{ fmtArea(fromProps(r.category)) }} m²</strong>
                                <span class="mrp-body-sm"> · {{ t('From your properties') }}</span>
                            </p>
                            <template v-else>
                                <FormattedNumberInput v-model="r[planKey]" />
                                <p v-if="form.errors[`rows.${form.rows.indexOf(r)}.${planKey}`]" class="mrp-form-error">{{ form.errors[`rows.${form.rows.indexOf(r)}.${planKey}`] }}</p>
                            </template>
                        </div>
                    </div>
                </div>
                <p class="mrp-body-sm" style="margin-top: var(--space-3);">{{ t('The land cost of each activity is worked out in Land Cost.') }}</p>
            </div>

            <div v-if="unusedCategories.length" class="mrp-card mrp-form-section" style="margin-top: var(--space-4);">
                <p class="mrp-form-label">{{ t('Add back an activity') }}</p>
                <div style="display: flex; flex-wrap: wrap; gap: var(--space-2);">
                    <button
                        v-for="c in unusedCategories" :key="c" type="button"
                        class="mrp-btn mrp-btn--outline" data-test="add-activity" @click="addRow(c)"
                    >+ {{ label(c) }}</button>
                </div>
            </div>
            <p class="mrp-body-sm mrp-muted" style="margin-top: var(--space-3);" data-test="activity-note">
                <i class="ti ti-info-circle" aria-hidden="true"></i>
                {{ t('Need another activity, such as Administrative or Medical? Add it in Study Info and it will appear here.') }}
                <Link :href="route('projects.edit', project.id)" class="mrp-link-btn" style="font-size: inherit;">{{ t('Go to Study Info') }}</Link>
            </p>

            <div style="display: flex; gap: var(--space-3); margin-top: var(--space-5);">
                <button type="button" class="mrp-btn mrp-btn--primary" :disabled="form.processing" data-test="save" @click="submit">
                    {{ form.processing ? t('Saving…') : t('Save and Next') }}
                </button>
            </div>
        </template>
    </AppLayout>
</template>
