<script setup>
/**
 * Projects/CompoundBuildings/Edit.vue
 *
 * One building of a phase of a compound — the detail side of the
 * Properties list -> detail flow. The form is the shared PropertyForm, the
 * very same screen as the Property Bank; here it also has Count (identical
 * buildings) and the uniqueness price, and ends with "Save and Next".
 *
 * Saving is checked against the Land Use permit by BUA, use by use (the
 * server answers with form.errors.permit).
 */
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import PropertyForm from '@/Components/PropertyForm.vue';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    project: { type: Object, required: true },
    land: { type: Object, required: true },
    building: { type: Object, required: true },
    version: { type: String, default: undefined },
    categories: { type: Array, required: true },
    floorTypes: { type: Array, required: true },
    positions: { type: Array, required: true },
    propertyTypesByCategory: { type: Object, required: true },
    sectionStatus: { type: Object, default: () => ({}) },
});

const { t } = useTranslate();

const initial = { ...props.building, whole_unit: props.building.building_unit ?? {} };
</script>

<template>
    <Head :title="building.name" />

    <AppLayout>
        <template #header>
            <Link :href="route('projects.compound-lands.buildings.index', [project.id, land.id])" class="mrp-header-back">
                ← {{ t('Properties') }} — {{ land.name }}
            </Link>
            <h1 class="mrp-header-title">{{ building.name }}</h1>
            <p class="mrp-header-sub">{{ t('This building\'s footprint and how its floors are built up.') }}</p>
        </template>

        <ProjectNav :project="project" active="buildings" :section-status="sectionStatus" />

        <PropertyForm
            mode="project"
            :initial="initial"
            :version="version"
            :categories="categories"
            :floor-types="floorTypes"
            :positions="positions"
            :property-types-by-category="propertyTypesByCategory"
            :submit-url="route('projects.compound-lands.buildings.update', [project.id, land.id, building.id])"
            whole-key="building_unit"
        />
    </AppLayout>
</template>
