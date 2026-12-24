<script setup>
/**
 * Projects/CompoundLands/Edit.vue
 *
 * One specific compound land (phase): its Name and Land Space. What the
 * land costs and how it is paid is the Land Cost step, after the Properties.
 */
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    project: { type: Object, required: true },
    land: { type: Object, required: true },
    sectionStatus: { type: Object, default: () => ({}) },
});

const { t } = useTranslate();

const form = useForm({
    name: props.land.name,
    land_area_sqm: props.land.land_area_sqm,
});

function submit() {
    form.put(route('projects.compound-lands.update', [props.project.id, props.land.id]));
}
</script>

<template>
    <Head :title="land.name" />

    <AppLayout>
        <template #header>
            <Link :href="route('projects.compound-lands.index', project.id)" class="mrp-header-back">
                ← {{ t('Land & Setup') }}
            </Link>
            <h1 class="mrp-header-title">{{ land.name }}</h1>
            <p class="mrp-header-sub">{{ t('The land area. What it costs is set later, in Land Cost.') }}</p>
        </template>

        <ProjectNav :project="project" active="land" :section-status="sectionStatus" />

        <div v-if="project.land_mode === 'whole'" class="mrp-card mrp-form-section" data-test="whole-notice">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon mrp-form-section__icon--blue"><i class="ti ti-chart-pie" aria-hidden="true"></i></span>
                <p class="mrp-form-section__title">{{ t('Part of the whole land') }}</p>
            </div>
            <div class="mrp-form-group">
                <label class="mrp-form-label">{{ t('Land Name') }} *</label>
                <input v-model="form.name" type="text" class="mrp-input" data-test="phase-name" />
                <p v-if="form.errors.name" class="mrp-form-error">{{ form.errors.name }}</p>
                <button type="button" class="mrp-btn mrp-btn--primary" style="margin-top: var(--space-2);" :disabled="form.processing" data-test="save-name" @click="submit">
                    {{ t('Save name') }}
                </button>
            </div>
            <p class="mrp-body">
                {{ t(':name takes :share% of the whole land: :area m².', { name: land.name, share: Number(land.land_share_percent || 0), area: Number(land.land_area_sqm || 0).toLocaleString('en-US') }) }}
            </p>
            <Link :href="route('projects.compound-lands.index', project.id)" class="mrp-btn mrp-btn--outline">{{ t('Change the shares') }}</Link>
        </div>

        <div v-if="project.land_mode !== 'whole'" class="mrp-card mrp-form-section">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon mrp-form-section__icon--blue"><i class="ti ti-map-2" aria-hidden="true"></i></span>
                <p class="mrp-form-section__title">{{ t('Land Details') }}</p>
            </div>
            <div class="mrp-form-grid-2">
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Land Name') }} *</label>
                    <input v-model="form.name" type="text" class="mrp-input" />
                    <p v-if="form.errors.name" class="mrp-form-error">{{ form.errors.name }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Land Space (m²)') }} *</label>
                    <input v-model.number="form.land_area_sqm" type="number" step="0.01" min="0" class="mrp-input" placeholder="1000" />
                    <p v-if="form.errors.land_area_sqm" class="mrp-form-error">{{ form.errors.land_area_sqm }}</p>
                </div>
            </div>
            <p class="mrp-body-sm mrp-muted">
                <i class="ti ti-info-circle" aria-hidden="true"></i>
                {{ t('The land cost and how it is paid — cash, units or a share of sales — is set in the Land Cost step, after the Properties.') }}
            </p>
        </div>

        <div style="display: flex; gap: var(--space-3); margin-top: var(--space-5);">
            <button v-if="project.land_mode !== 'whole'" type="button" class="mrp-btn mrp-btn--primary" :disabled="form.processing" data-test="save-next" @click="submit">
                {{ form.processing ? t('Saving…') : t('Save and Next: Land Use & Permits') }}
            </button>
            <Link
                v-else :href="route('projects.land-use.edit', { project: project.id, phase: land.id })"
                class="mrp-btn mrp-btn--primary" data-test="next-land-use"
            >{{ t('Next: Land Use & Permits') }} <i class="ti ti-arrow-right" aria-hidden="true"></i></Link>
        </div>
    </AppLayout>
</template>
