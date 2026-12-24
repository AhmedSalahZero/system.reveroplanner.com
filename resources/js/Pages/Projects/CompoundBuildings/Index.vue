<script setup>
/**
 * Projects/CompoundBuildings/Index.vue
 *
 * Same List -> Detail flow as the regular Buildings Index, scoped to
 * one specific Compound land (`land` prop) instead of a project
 * directly — every route call carries both project.id and land.id.
 * The PermitBox shows THIS phase's own permit (building area by use), not the whole
 * project's — each phase is its own independent allocation.
 */
import { ref, computed } from 'vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import SettingsModal from '@/Components/SettingsModal.vue';
import BankPicker from '@/Components/BankPicker.vue';
import PermitBox from '@/Components/PermitBox.vue';
import { USE_LABELS, toggleUse } from '@/Utils/property';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    project: { type: Object, required: true },
    land: { type: Object, required: true },
    buildings: { type: Array, required: true },
    bankTemplates: { type: Array, default: () => [] },
    permit: { type: Object, default: () => ({}) },
    landUseFilled: { type: Boolean, default: true },
    phases: { type: Array, default: () => [] },
    nextPhaseId: { type: Number, default: null },
    sectionStatus: { type: Object, default: () => ({}) },
});

const { t } = useTranslate();



const modalOpen = ref(false);
const allowedUses = computed(() => props.project.project_types || []);
const form = useForm({
    name: '',
    categories: [],
    plot_area_sqm: null,
    count: 1,
    permitted_construction_percent: 60,
});

function openAdd() {
    form.reset();
    form.categories = allowedUses.value.slice(0, 1);
    form.count = 1;
    form.permitted_construction_percent = 60;
    form.clearErrors();
    modalOpen.value = true;
}

const totalPlotAreaPreview = computed(() => Math.round((form.plot_area_sqm || 0) * (form.count || 1) * 100) / 100);
const constructionPerBuildingPreview = computed(() => Math.round((form.plot_area_sqm || 0) * (form.permitted_construction_percent || 0) / 100 * 100) / 100);
const totalConstructionPreview = computed(() => Math.round(constructionPerBuildingPreview.value * (form.count || 1) * 100) / 100);

function submit() {
    form.post(route('projects.compound-lands.buildings.store', [props.project.id, props.land.id]), {
        onSuccess: () => { modalOpen.value = false; },
    });
}

const bankOpen = ref(false);
const bankUrl = computed(() => route('projects.compound-lands.buildings.from-bank', [props.project.id, props.land.id]));
const savingToBank = ref(false);        // each press would make one more copy
function saveToBank(b) {
    if (savingToBank.value) return;
    savingToBank.value = true;
    router.post(route('projects.compound-lands.buildings.to-bank', [props.project.id, props.land.id, b.id]), {}, { onFinish: () => { savingToBank.value = false; } });
}

function destroy(building) {
    const warning = building.used_in?.length
        ? '\n\n' + t('It is in use in: :list. What was typed there for it will stop applying.', { list: building.used_in.join(', ') })
        : '';
    if (confirm(t('Delete ":name"? This removes its full floor and unit composition too.', { name: building.name }) + warning)) {
        router.delete(route('projects.compound-lands.buildings.destroy', [props.project.id, props.land.id, building.id]));
    }
}

</script>

<template>
    <Head :title="t('Properties') + ' — ' + land.name" />

    <AppLayout>
        <template #header>
            <Link :href="route('projects.land-use.edit', { project: project.id, phase: land.id })" class="mrp-header-back">
                ← {{ land.name }}
            </Link>
            <h1 class="mrp-header-title">{{ t('Properties') }} — {{ land.name }}</h1>
            <p class="mrp-header-sub">{{ t('Every building on this land — name each one, then build out its own structure.') }}</p>
        </template>

        <ProjectNav :project="project" active="buildings" :section-status="sectionStatus" />

        <!-- Move between the phases' properties -->
        <div v-if="phases.length > 1" class="mrp-card" style="padding: var(--space-3) var(--space-4); margin-bottom: var(--space-4); display: flex; flex-wrap: wrap; gap: var(--space-2); align-items: center;" data-test="phase-switcher">
            <span class="mrp-form-label" style="margin: 0;">{{ t('Phase') }}</span>
            <Link
                v-for="ph in phases" :key="ph.id" data-test="phase-link"
                :href="route('projects.compound-lands.buildings.index', [project.id, ph.id])"
                :class="['mrp-btn', 'mrp-btn--sm', ph.id === land.id ? 'mrp-btn--primary' : 'mrp-btn--outline']"
            >{{ ph.name }}</Link>
        </div>

        <div v-if="!landUseFilled" class="mrp-alert mrp-alert--warning" data-test="land-use-first" style="display: flex; align-items: center; justify-content: space-between; gap: var(--space-4); flex-wrap: wrap; margin-bottom: var(--space-4);">
            <span>{{ t('Fill in Land Use & Permits first — it tells us how much land and building area each activity may use.') }}</span>
            <Link :href="route('projects.land-use.edit', { project: project.id, phase: land.id })" class="mrp-btn mrp-btn--primary mrp-btn--sm">{{ t('Go to Land Use & Permits') }} <i class="ti ti-arrow-right" aria-hidden="true"></i></Link>
        </div>

        <PermitBox :permit="permit" />

        <div v-if="buildings.length === 0" class="mrp-empty mrp-card" style="margin-top: var(--space-5);">
            <i class="ti ti-building-skyscraper mrp-empty__icon" aria-hidden="true"></i>
            <p class="mrp-empty__title">{{ t('No properties yet') }}</p>
            <p class="mrp-empty__sub">{{ t('Add the first property on this land to start its structure.') }}</p>
            <button type="button" class="mrp-btn mrp-btn--primary" style="margin-top: var(--space-4);" @click="openAdd">
                + {{ t('Add Property') }}
            </button>
            <button type="button" class="mrp-btn mrp-btn--outline" style="margin-top: var(--space-2);" data-test="open-bank" @click="bankOpen = true">{{ t('Add from Property Bank') }}</button>
        </div>

        <div v-else style="display: flex; flex-direction: column; gap: var(--space-3); margin-top: var(--space-5);">
            <div
                v-for="b in buildings" :key="b.id"
                class="mrp-card mrp-table-row--link"
                style="display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3) var(--space-4); cursor: pointer;" data-test="property-row"
                @click="router.visit(route('projects.compound-lands.buildings.edit', [project.id, land.id, b.id]))"
            >
                <span class="mrp-avatar"><i class="ti ti-building-skyscraper" aria-hidden="true"></i></span>
                <div style="flex: 1 1 220px; min-width: 0;">
                    <div style="display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2);">
                        <Link :href="route('projects.compound-lands.buildings.edit', [project.id, land.id, b.id])" class="mrp-row-open" @click.stop>{{ b.name }}</Link>
                        <span v-if="b.count > 1" class="mrp-badge mrp-badge--warning">× {{ b.count }}</span>
                    </div>
                    <p class="mrp-body-sm" style="margin: var(--space-1) 0 0; color: var(--mrp-text-secondary);">
                        {{ t('Plot') }} {{ (b.plot_area_sqm || 0).toLocaleString('en-US') }} m² ({{ t('total') }} {{ b.total_plot_area_sqm.toLocaleString('en-US') }} m²) ·
                        {{ t('Construction') }} {{ b.footprint_sqm.toLocaleString('en-US') }} m² ({{ t('total') }} {{ b.total_footprint_sqm.toLocaleString('en-US') }} m²) ·
                        {{ b.unit_count }} {{ t('units') }}
                    </p>
                </div>
                <!-- on a phone these three drop under the text instead of squeezing it -->
                <div style="display: flex; align-items: center; gap: var(--space-3); margin-inline-start: auto;" data-test="property-actions">
                    <button type="button" class="mrp-link-btn" data-test="save-to-bank" :disabled="savingToBank" @click.stop="saveToBank(b)">{{ t('Save to Property Bank') }}</button>
                    <button type="button" class="mrp-icon-btn mrp-icon-btn--danger" :title="t('Delete')" @click.stop="destroy(b)">
                        <i class="ti ti-trash" aria-hidden="true"></i>
                    </button>
                    <i class="ti ti-chevron-right" style="color: var(--mrp-text-secondary);" aria-hidden="true"></i>
                </div>
            </div>

            <button type="button" class="mrp-btn mrp-btn--outline mrp-btn--full" @click="openAdd">
                + {{ t('Add Property') }}
            </button>
            <button type="button" class="mrp-btn mrp-btn--outline mrp-btn--full" data-test="open-bank-list" @click="bankOpen = true">{{ t('Add from Property Bank') }}</button>
        </div>

        <BankPicker :show="bankOpen" :templates="bankTemplates" :post-url="bankUrl" @close="bankOpen = false" />

        <SettingsModal :show="modalOpen" :title="t('Add Property')" :wide="true" @close="modalOpen = false">
            <div class="mrp-form-grid-2">
                <div class="mrp-form-group" style="grid-column: 1 / -1;">
                    <label class="mrp-form-label">{{ t('Building Name') }} *</label>
                    <input v-model="form.name" type="text" class="mrp-input" :placeholder="t('e.g. Villa Type A')" />
                    <p v-if="form.errors.name" class="mrp-form-error">{{ form.errors.name }}</p>
                </div>

                <div class="mrp-form-group" style="grid-column: 1 / -1;">
                    <label class="mrp-form-label">{{ t('Property Category') }} *</label>
                    <div style="display: flex; gap: var(--space-2); flex-wrap: wrap;" data-test="add-uses">
                        <button
                            v-for="cat in allowedUses" :key="cat" type="button" :data-test="`add-use-${cat}`"
                            class="mrp-btn" :class="form.categories.includes(cat) ? 'mrp-btn--primary' : 'mrp-btn--outline'"
                            :aria-pressed="form.categories.includes(cat)" style="padding: 6px 12px; font-size: 13px;"
                            @click="toggleUse(form, cat)"
                        >{{ t(USE_LABELS[cat]) }}</button>
                    </div>
                    <p v-if="form.errors.categories" class="mrp-form-error">{{ form.errors.categories }}</p>
                </div>

                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Plot Area (m²)') }} *</label>
                    <input v-model.number="form.plot_area_sqm" type="number" step="0.01" min="0.01" class="mrp-input" />
                    <p v-if="form.errors.plot_area_sqm" class="mrp-form-error">{{ form.errors.plot_area_sqm }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Count') }} *</label>
                    <input v-model.number="form.count" type="number" min="1" class="mrp-input" />
                    <p v-if="form.errors.count" class="mrp-form-error">{{ form.errors.count }}</p>
                    <p class="mrp-body-sm" style="margin-top: var(--space-1); color: var(--mrp-text-secondary);">{{ t('How many identical buildings this row represents.') }}</p>
                </div>

                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Total Plot Area') }} <span style="color: var(--mrp-text-secondary);">({{ t('auto') }})</span></label>
                    <div class="mrp-input" style="background: var(--mrp-surface-alt); color: var(--mrp-text-primary);">{{ totalPlotAreaPreview.toLocaleString('en-US') }} m²</div>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Permitted Construction %') }} *</label>
                    <input v-model.number="form.permitted_construction_percent" type="number" step="0.01" min="0.01" max="100" class="mrp-input" />
                    <p v-if="form.errors.permitted_construction_percent" class="mrp-form-error">{{ form.errors.permitted_construction_percent }}</p>
                    <p class="mrp-body-sm" style="margin-top: var(--space-1); color: var(--mrp-text-secondary);">{{ t('Of this building\'s plot, not the total land.') }}</p>
                </div>

                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Construction Area Per Building') }} <span style="color: var(--mrp-text-secondary);">({{ t('auto') }})</span></label>
                    <div class="mrp-input" style="background: var(--mrp-surface-alt); color: var(--mrp-text-primary);">{{ constructionPerBuildingPreview.toLocaleString('en-US') }} m²</div>
                </div>
                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Total Construction Area') }} <span style="color: var(--mrp-text-secondary);">({{ t('auto') }})</span></label>
                    <div class="mrp-input" style="background: var(--mrp-surface-alt); color: var(--mrp-primary); font-weight: 600;">{{ totalConstructionPreview.toLocaleString('en-US') }} m²</div>
                </div>
            </div>
            <template #footer>
                <button type="button" class="mrp-btn mrp-btn--outline" @click="modalOpen = false">{{ t('Cancel') }}</button>
                <button type="button" class="mrp-btn mrp-btn--primary" :disabled="form.processing" @click="submit">
                    {{ form.processing ? t('Saving…') : t('Create & Continue') }}
                </button>
            </template>
        </SettingsModal>

        <div style="display: flex; gap: var(--space-3); margin-top: var(--space-5);">
            <Link
                v-if="nextPhaseId" data-test="next"
                :href="route('projects.compound-lands.buildings.index', [project.id, nextPhaseId])"
                class="mrp-btn mrp-btn--primary"
            >{{ t('Next: Properties of the next phase') }}</Link>
            <Link v-else data-test="next" :href="route('projects.land-cost.edit', project.id)" class="mrp-btn mrp-btn--primary">{{ t('Next: Land Cost') }}</Link>
        </div>
    </AppLayout>
</template>
