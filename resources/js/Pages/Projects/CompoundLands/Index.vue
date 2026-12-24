<script setup>
/**
 * Projects/CompoundLands/Index.vue
 *
 * List side of the Compound Lands flow — one land or several, each with
 * its own area. "+ Add Land" creates a shell (Name, Area) and sends the user
 * straight into that land's page. What the land costs and how it is paid is
 * the Land Cost step — same List -> Detail shape as Buildings.
 *
 * Fully separate from the singleton Land & Setup page/controller
 * used by Single/Multi-Building/Complex — by explicit decision, not
 * a shared code path, even though the page content looks familiar.
 */
import { ref, computed, watch } from 'vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import SettingsModal from '@/Components/SettingsModal.vue';
import { useTranslate } from '@/composables/useTranslate';
import { splitBetween, phaseShareStatus } from '@/Utils/landSplit';
import { fmtArea } from '@/Utils/landUse';

const props = defineProps({
    project: { type: Object, required: true },
    lands: { type: Array, required: true },
    wholeLand: { type: Object, default: null },
    modeLock: { type: String, default: null },
    totalArea: { type: Number, default: 0 },
    sectionStatus: { type: Object, default: () => ({}) },
});

const { t } = useTranslate();

const isWhole = computed(() => props.project.land_mode === 'whole');

function chooseMode(mode) {
    if (mode === props.project.land_mode || props.modeLock) return;
    router.put(route('projects.compound-lands.mode', props.project.id), { land_mode: mode }, { preserveScroll: true });
}

// The one land bought whole (Mode A)
const wholeForm = useForm({
    land_area_sqm: props.wholeLand?.land_area_sqm ?? null,
});
function saveWhole() {
    wholeForm.put(route('projects.compound-lands.whole', props.project.id), { preserveScroll: true });
}

// Each phase's share of it
const sharesOf = (lands) => lands.map((l) => ({ id: l.id, name: l.name, share: l.land_share_percent ?? 0 }));
const splitForm = useForm({
    shares: sharesOf(props.lands),
});
// Deleting a phase keeps this page open, so the table follows the saved phases.
// Watching their values (not the array) keeps what was typed when a save is refused.
watch(() => JSON.stringify(sharesOf(props.lands)), () => {
    splitForm.shares = sharesOf(props.lands);
    splitForm.clearErrors();
});
const liveWhole = computed(() => ({ land_area_sqm: wholeForm.land_area_sqm }));
const shareState = computed(() => phaseShareStatus(splitForm.shares));
const phaseParts = computed(() => splitBetween(liveWhole.value, splitForm.shares.map((r) => r.share)));
const totalSplit = computed(() => ({ area: phaseParts.value.reduce((sum, p) => sum + (p.area || 0), 0) }));
function saveSplit() {
    splitForm.transform((d) => ({ shares: d.shares.map(({ id, share }) => ({ id, share })) }))
        .put(route('projects.compound-lands.split', props.project.id), { preserveScroll: true });
}

const modalOpen = ref(false);
const form = useForm({ name: '', land_area_sqm: null });

function openAdd() {
    form.reset();
    form.clearErrors();
    modalOpen.value = true;
}

function submit() {
    form.post(route('projects.compound-lands.store', props.project.id), {
        onSuccess: () => { modalOpen.value = false; },
    });
}

// Whole-land mode: a phase has nothing to type here, so go straight to its Land Use & Permits.
function openPhase(land) {
    if (isWhole.value) {
        router.visit(route('projects.land-use.edit', { project: props.project.id, phase: land.id }));
    } else {
        router.visit(route('projects.compound-lands.edit', [props.project.id, land.id]));
    }
}

function destroy(land) {
    if (confirm(t('Delete ":name"? This removes everything entered for it.', { name: land.name }))) {
        router.delete(route('projects.compound-lands.destroy', [props.project.id, land.id]));
    }
}
</script>

<template>
    <Head :title="t('Compound Lands')" />

    <AppLayout>
        <template #header>
            <Link :href="route('projects.edit', project.id)" class="mrp-header-back">
                ← {{ project.name }}
            </Link>
            <h1 class="mrp-header-title">{{ t('Land & Setup') }}</h1>
            <p class="mrp-header-sub">{{ t('One land or several — the area of each. What it costs is set later, in Land Cost.') }}</p>
        </template>

        <ProjectNav :project="project" active="land" :section-status="sectionStatus" />

        <!-- How is the land bought? -->
        <div class="mrp-card mrp-form-section" data-test="land-mode">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon mrp-form-section__icon--blue"><i class="ti ti-map-2" aria-hidden="true"></i></span>
                <p class="mrp-form-section__title">{{ t('How is the land bought?') }}</p>
            </div>
            <div class="mrp-form-grid-2" role="radiogroup" :aria-label="t('How is the land bought?')">
                <button
                    type="button" role="radio" :aria-checked="!isWhole" data-test="mode-per-phase"
                    :class="['mrp-btn', !isWhole ? 'mrp-btn--primary' : 'mrp-btn--outline']"
                    style="height: auto; padding: var(--space-4); text-align: start; display: block; white-space: normal;"
                    :disabled="!!modeLock && isWhole" @click="chooseMode('per_phase')"
                >
                    <strong>{{ t('Each phase has its own land') }}</strong><br />
                    <span class="mrp-body-sm" style="color: inherit; opacity: 0.9;">{{ t('Every phase is bought separately, with its own area and its own cost.') }}</span>
                </button>
                <button
                    type="button" role="radio" :aria-checked="isWhole" data-test="mode-whole"
                    :class="['mrp-btn', isWhole ? 'mrp-btn--primary' : 'mrp-btn--outline']"
                    style="height: auto; padding: var(--space-4); text-align: start; display: block; white-space: normal;"
                    :disabled="!!modeLock && !isWhole" @click="chooseMode('whole')"
                >
                    <strong>{{ t('One land, split between phases') }}</strong><br />
                    <span class="mrp-body-sm" style="color: inherit; opacity: 0.9;">{{ t('The whole land is bought once, then shared between the phases by percentage — for example 60% and 40%.') }}</span>
                </button>
            </div>
            <p v-if="modeLock" class="mrp-body-sm mrp-muted" style="margin-top: var(--space-3);" data-test="mode-lock">
                <i class="ti ti-lock" aria-hidden="true"></i>
                {{ modeLock === 'land_use'
                    ? t('The land purchase method is locked because Land Use & Permits are already entered. Remove them to change it.')
                    : t('The land purchase method is locked because the phases already have shares. Set the shares to 0% to change it.') }}
            </p>
        </div>

        <!-- Mode A: the one whole land and how it is split -->
        <template v-if="isWhole">
            <div class="mrp-card mrp-form-section" style="margin-top: var(--space-5);" data-test="whole-land">
                <div class="mrp-form-section__header">
                    <span class="mrp-form-section__icon mrp-form-section__icon--green"><i class="ti ti-map-pin" aria-hidden="true"></i></span>
                    <p class="mrp-form-section__title">{{ t('The whole land') }}</p>
                </div>
                <div class="mrp-form-group" style="max-width: 320px;">
                    <label class="mrp-form-label">{{ t('Land Space (m²)') }} *</label>
                    <input v-model.number="wholeForm.land_area_sqm" type="number" step="0.01" min="0.01" class="mrp-input" placeholder="100000" />
                    <p v-if="wholeForm.errors.land_area_sqm" class="mrp-form-error">{{ wholeForm.errors.land_area_sqm }}</p>
                </div>
                <div style="display: flex; gap: var(--space-3); flex-wrap: wrap; align-items: center;">
                    <button type="button" class="mrp-btn mrp-btn--primary" :disabled="wholeForm.processing" data-test="save-whole" @click="saveWhole">
                        {{ wholeForm.processing ? t('Saving…') : t('Save whole land') }}
                    </button>
                </div>
                <p v-if="!wholeLand" class="mrp-body-sm mrp-muted" style="margin-top: var(--space-3);">
                    {{ t('Save the whole land first, then share it between the phases.') }}
                </p>
            </div>

            <div v-if="wholeLand && lands.length" class="mrp-card mrp-form-section" style="margin-top: var(--space-5);" data-test="split-card">
                <div class="mrp-form-section__header">
                    <span class="mrp-form-section__icon mrp-form-section__icon--amber"><i class="ti ti-chart-pie" aria-hidden="true"></i></span>
                    <p class="mrp-form-section__title">{{ t('Share of the land per phase') }}</p>
                </div>
                <div class="mrp-table-wrap">
                    <div class="mrp-table-scroll">
                        <table class="mrp-table" data-test="split-table">
                            <thead>
                                <tr>
                                    <th>{{ t('Phase') }}</th>
                                    <th class="mrp-table-num">{{ t('Share of the land (%)') }}</th>
                                    <th class="mrp-table-num">{{ t('Land Space (m²)') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(row, i) in splitForm.shares" :key="row.id" data-test="split-row">
                                    <td><strong>{{ row.name }}</strong></td>
                                    <td class="mrp-table-num">
                                        <input v-model.number="row.share" type="number" step="0.01" min="0" max="100" class="mrp-input" style="max-width: 120px; margin-inline-start: auto;" :aria-label="row.name" />
                                    </td>
                                    <td class="mrp-table-num" data-test="split-area">{{ phaseParts[i].area !== null ? fmtArea(phaseParts[i].area) : '—' }}</td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr data-test="split-total" style="font-weight: 600;">
                                    <td>{{ t('Total') }}</td>
                                    <td class="mrp-table-num">{{ shareState.total }}%</td>
                                    <td class="mrp-table-num">{{ fmtArea(totalSplit.area) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                <div style="display: flex; align-items: center; justify-content: space-between; gap: var(--space-4); flex-wrap: wrap; margin-top: var(--space-4); padding-top: var(--space-4); border-top: 1px solid var(--mrp-border-light);">
                    <p class="mrp-body" style="margin: 0;" data-test="split-status">
                        <span v-if="shareState.state === 'ok'" class="mrp-badge mrp-badge--success">{{ t('100% of the land is assigned.') }}</span>
                        <span v-else-if="shareState.state === 'short'" class="mrp-badge mrp-badge--danger">{{ t(':diff% of the land is still not given to any phase.', { diff: shareState.diff }) }}</span>
                        <span v-else class="mrp-badge mrp-badge--danger">{{ t('The shares add up to :total%, which is :diff% more than the land you have.', { total: shareState.total, diff: shareState.diff }) }}</span>
                    </p>
                    <p v-if="splitForm.errors?.shares" class="mrp-form-error" data-test="split-error">{{ splitForm.errors.shares }}</p>
                    <button type="button" class="mrp-btn mrp-btn--primary" :disabled="splitForm.processing" data-test="save-split" @click="saveSplit">
                        {{ splitForm.processing ? t('Saving…') : t('Save shares') }}
                    </button>
                </div>
            </div>
        </template>

        <div class="mrp-kpi-row-4" style="margin-top: var(--space-5);">
            <div class="mrp-card" style="padding: var(--space-3) var(--space-4);">
                <p class="mrp-body-sm mrp-muted" style="margin: 0;">{{ isWhole ? t('Land') : t('Lands') }}</p>
                <p class="mrp-num" style="font-size: 18px; font-weight: 600; margin: 0;" data-test="land-count">{{ isWhole ? t('1 land, split into :n phases', { n: lands.length }) : lands.length }}</p>
            </div>
            <div class="mrp-card" style="padding: var(--space-3) var(--space-4);">
                <p class="mrp-body-sm mrp-muted" style="margin: 0;">{{ t('Total Land Space (m²)') }}</p>
                <p class="mrp-num" style="font-size: 18px; font-weight: 700; margin: 0; color: var(--mrp-primary);" data-test="total-area">{{ totalArea.toLocaleString('en-US') }}</p>
            </div>
        </div>

        <div v-if="lands.length === 0" class="mrp-empty mrp-card" style="margin-top: var(--space-5);">
            <i class="ti ti-map-2 mrp-empty__icon" aria-hidden="true"></i>
            <p class="mrp-empty__title">{{ t('No lands yet') }}</p>
            <p class="mrp-empty__sub">{{ t('Add the first land in this compound to start its setup.') }}</p>
            <button type="button" class="mrp-btn mrp-btn--primary" style="margin-top: var(--space-4);" @click="openAdd">
                + {{ isWhole ? t('Add Phase') : t('Add Land') }}
            </button>
        </div>

        <div v-else style="display: flex; flex-direction: column; gap: var(--space-3); margin-top: var(--space-5);">
            <div
                v-for="l in lands" :key="l.id"
                class="mrp-card mrp-table-row--link"
                style="display: flex; align-items: center; gap: var(--space-4); cursor: pointer;"
                data-test="phase-row" @click="openPhase(l)"
            >
                <span class="mrp-avatar"><i class="ti ti-map-2" aria-hidden="true"></i></span>
                <div style="flex: 1;">
                    <div style="display: flex; align-items: center; gap: var(--space-2);">
                        <button type="button" class="mrp-row-open" @click.stop="openPhase(l)">{{ l.name }}</button>
                    </div>
                    <p class="mrp-body-sm mrp-muted" style="margin: var(--space-1) 0 0;">
                        <template v-if="isWhole">{{ Number(l.land_share_percent || 0) }}% · </template>{{ (l.land_area_sqm || 0).toLocaleString('en-US') }} m²
                    </p>
                </div>
                <button type="button" class="mrp-icon-btn mrp-icon-btn--danger" :title="t('Delete')" @click.stop="destroy(l)">
                    <i class="ti ti-trash" aria-hidden="true"></i>
                </button>
                <i class="ti ti-chevron-right" style="color: var(--mrp-text-muted);" aria-hidden="true"></i>
            </div>

            <button type="button" class="mrp-btn mrp-btn--outline mrp-btn--full" @click="openAdd">
                + {{ isWhole ? t('Add Phase') : t('Add Land') }}
            </button>
        </div>

        <SettingsModal :show="modalOpen" :title="isWhole ? t('Add Phase') : t('Add Land')" @close="modalOpen = false">
            <div class="mrp-form-group">
                <label class="mrp-form-label">{{ isWhole ? t('Phase Name') : t('Land Name') }} *</label>
                <input v-model="form.name" type="text" class="mrp-input" :placeholder="t('e.g. North Parcel')" />
                <p v-if="form.errors.name" class="mrp-form-error">{{ form.errors.name }}</p>
            </div>
            <template v-if="!isWhole">
                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Land Space (m²)') }} *</label>
                    <input v-model.number="form.land_area_sqm" type="number" step="0.01" min="0.01" class="mrp-input" />
                    <p v-if="form.errors.land_area_sqm" class="mrp-form-error">{{ form.errors.land_area_sqm }}</p>
                </div>
            </template>
            <p v-else class="mrp-body-sm mrp-muted">{{ t('Its area comes from the whole land and its share. Set the share after creating it.') }}</p>
            <template #footer>
                <button type="button" class="mrp-btn mrp-btn--outline" @click="modalOpen = false">{{ t('Cancel') }}</button>
                <button type="button" class="mrp-btn mrp-btn--primary" :disabled="form.processing" @click="submit">
                    {{ form.processing ? t('Saving…') : t('Create & Continue') }}
                </button>
            </template>
        </SettingsModal>

        <div v-if="lands.length" style="display: flex; gap: var(--space-3); margin-top: var(--space-5);">
            <Link :href="route('projects.land-use.edit', { project: project.id, phase: lands[0].id })" class="mrp-btn mrp-btn--primary" data-test="next-land-use">
                {{ t('Next: Land Use & Permits') }}
            </Link>
        </div>
    </AppLayout>
</template>
