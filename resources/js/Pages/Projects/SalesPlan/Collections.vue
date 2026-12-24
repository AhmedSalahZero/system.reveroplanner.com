<script setup>
/** Projects/SalesPlan/Collections.vue — Cash received from buyers in each period. */
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import PeriodTable from '@/Components/PeriodTable.vue';
import { useTranslate } from '@/composables/useTranslate';

defineProps({
    project: { type: Object, required: true },
    table: { type: Object, required: true },
    sectionStatus: { type: Object, default: () => ({}) },
});

const { t } = useTranslate();
</script>

<template>
    <Head :title="t('Sales collections')" />

    <AppLayout>
        <template #header>
            <div class="mrp-header-row">
                <div>
                    <Link :href="route('projects.edit', project.id)" class="mrp-header-back">← {{ project.name }}</Link>
                    <h1 class="mrp-header-title">{{ t('Sales collections') }}</h1>
                    <p class="mrp-header-sub">{{ t('Cash received from buyers in each period.') }}</p>
                </div>
                <div class="mrp-header-actions">
                    <Link :href="route('projects.sales-plan.index', project.id)" class="mrp-btn mrp-btn--outline" data-test="back">← {{ t('Back to the list') }}</Link>
                </div>
            </div>
        </template>

        <ProjectNav :project="project" active="sales_plan" :section-status="sectionStatus" />

        <PeriodTable :project="project" :table="table" base="sales-plan" report="collections" :note="t('Money that arrives after the study end date is included.')" />
    </AppLayout>
</template>
