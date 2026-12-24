<script setup>
/**
 * Projects/Land/Edit.vue
 *
 * Land & Setup — the land AREA. What the land costs and how it is paid
 * (cash, units, share of sales) is the Land Cost step, after the Properties.
 */
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    project: { type: Object, required: true },
    land: { type: Object, default: null },
    sectionStatus: { type: Object, default: () => ({}) },
});

const { t } = useTranslate();

const form = useForm({
    land_area_sqm: props.land?.land_area_sqm ?? null,
});

function submit() {
    form.put(route('projects.land.update', props.project.id));
}
</script>

<template>
    <Head :title="t('Land & Setup')" />

    <AppLayout>
        <template #header>
            <Link :href="route('projects.edit', project.id)" class="mrp-header-back">
                ← {{ project.name }}
            </Link>
            <h1 class="mrp-header-title">{{ t('Land & Setup') }}</h1>
            <p class="mrp-header-sub">{{ t('The land area. What it costs is set later, in Land Cost.') }}</p>
        </template>

        <ProjectNav :project="project" active="land" :section-status="sectionStatus" />

        <div class="mrp-card mrp-form-section">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon mrp-form-section__icon--blue"><i class="ti ti-map-2" aria-hidden="true"></i></span>
                <p class="mrp-form-section__title">{{ t('Land Details') }}</p>
            </div>
            <div class="mrp-form-group" style="max-width: 320px;">
                <label class="mrp-form-label">{{ t('Land Space (m²)') }} *</label>
                <input v-model.number="form.land_area_sqm" type="number" step="0.01" min="0" class="mrp-input" placeholder="1000" />
                <p v-if="form.errors.land_area_sqm" class="mrp-form-error">{{ form.errors.land_area_sqm }}</p>
            </div>
            <p class="mrp-body-sm mrp-muted" data-test="cost-later">
                <i class="ti ti-info-circle" aria-hidden="true"></i>
                {{ t('The land cost and how it is paid — cash, units or a share of sales — is set in the Land Cost step, after the Properties.') }}
            </p>
        </div>

        <div style="display: flex; gap: var(--space-3); margin-top: var(--space-5);">
            <button type="button" class="mrp-btn mrp-btn--primary" :disabled="form.processing" data-test="save-next" @click="submit">
                {{ form.processing ? t('Saving…') : t('Save and Next') }}
            </button>
        </div>
    </AppLayout>
</template>
