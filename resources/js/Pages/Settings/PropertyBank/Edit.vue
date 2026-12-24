<script setup>
/**
 * Settings/PropertyBank/Edit.vue
 *
 * One Property Bank design. The form itself is the shared PropertyForm —
 * the same screen a property has inside a study — so a design copied into
 * a project (or saved from one) looks and behaves identically. A design is
 * exactly one instance of itself: no Count here.
 */
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import PropertyForm from '@/Components/PropertyForm.vue';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    template: { type: Object, required: true },
    version: { type: String, default: undefined },
    categories: { type: Array, required: true },
    floorTypes: { type: Array, required: true },
    positions: { type: Array, required: true },
    propertyTypesByCategory: { type: Object, required: true },
});

const { t } = useTranslate();

const initial = { ...props.template, whole_unit: props.template.template_unit ?? {} };
</script>

<template>
    <Head :title="template.name" />

    <AppLayout>
        <template #header>
            <Link :href="route('property-bank.index')" class="mrp-header-back">
                ← {{ t('Property Bank') }}
            </Link>
            <h1 class="mrp-header-title">{{ template.name }}</h1>
            <p class="mrp-header-sub">{{ t('This template\'s footprint and how its floors are built up.') }}</p>
        </template>

        <PropertyForm
            mode="bank"
            :initial="initial"
            :version="version"
            :categories="categories"
            :floor-types="floorTypes"
            :positions="positions"
            :property-types-by-category="propertyTypesByCategory"
            :submit-url="route('property-bank.update', template.id)"
            whole-key="template_unit"
        />
    </AppLayout>
</template>
