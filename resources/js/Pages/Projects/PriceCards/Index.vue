<script setup>
/**
 * Projects/PriceCards/Index.vue
 *
 * Price Cards aren't created by hand — each row here is a matching
 * signature (Unit Name + Saleable Area + Floor Type + Type) that
 * PriceCardSignatureResolver found across Building Composition
 * (both the regular Buildings tree and the parallel Compound
 * Buildings tree), deliberately blind to which physical building it
 * came from — that's what lets one card cover the same unit-spec
 * repeated across many buildings. Clicking a row that's already
 * priced opens its Edit page; clicking an unpriced row opens Create
 * with the signature pre-filled from this row.
 */
import { computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    project: { type: Object, required: true },
    groups: { type: Array, required: true },
    sectionStatus: { type: Object, default: () => ({}) },
});

const { t } = useTranslate();

const TYPE_LABELS = {
    residential: 'Residential', commercial: 'Commercial',
    administrative: 'Administrative', medical: 'Medical',
};

const pricedCount = computed(() => props.groups.filter((g) => g.price_card_id).length);
const unpricedCount = computed(() => props.groups.length - pricedCount.value);
const totalUnits = computed(() => props.groups.reduce((sum, g) => sum + (g.total_units || 0), 0));

function openGroup(g) {
    if (g.price_card_id) {
        router.visit(route('projects.price-cards.edit', [props.project.id, g.price_card_id]));
        return;
    }
    router.visit(route('projects.price-cards.create', {
        project: props.project.id,
        unit_name: g.unit_name,
        floor_type_id: g.floor_type_id,
        project_type: g.project_type,
        saleable_area_sqm: g.saleable_area_sqm,
        selling_structure: g.selling_structure,
    }));
}
</script>

<template>
    <Head :title="t('Price Cards')" />

    <AppLayout>
        <template #header>
            <h1 class="mrp-header-title">{{ t('Price Cards') }}</h1>
            <p class="mrp-header-sub">{{ t('One card per unit type — found automatically from Building Composition, priced once, and reused everywhere that unit repeats.') }}</p>
        </template>

        <ProjectNav :project="project" active="price_cards" :section-status="sectionStatus" />

        <div class="mrp-kpi-row-4">
            <div class="mrp-card" style="padding: var(--space-3) var(--space-4);">
                <p class="mrp-body-sm mrp-muted" style="margin: 0;">{{ t('Unit Types') }}</p>
                <p class="mrp-num" style="font-size: 18px; font-weight: 600; margin: 0;">{{ groups.length }}</p>
            </div>
            <div class="mrp-card" style="padding: var(--space-3) var(--space-4);">
                <p class="mrp-body-sm mrp-muted" style="margin: 0;">{{ t('Priced') }}</p>
                <p class="mrp-num" style="font-size: 18px; font-weight: 600; margin: 0; color: var(--mrp-primary);">{{ pricedCount }}</p>
            </div>
            <div class="mrp-card" style="padding: var(--space-3) var(--space-4);">
                <p class="mrp-body-sm mrp-muted" style="margin: 0;">{{ t('Not Priced Yet') }}</p>
                <p class="mrp-num" style="font-size: 18px; font-weight: 600; margin: 0;" :style="unpricedCount ? 'color: var(--mrp-danger);' : ''">{{ unpricedCount }}</p>
            </div>
            <div class="mrp-card" style="padding: var(--space-3) var(--space-4);">
                <p class="mrp-body-sm mrp-muted" style="margin: 0;">{{ t('Total Units Covered') }}</p>
                <p class="mrp-num" style="font-size: 18px; font-weight: 600; margin: 0;">{{ totalUnits.toLocaleString('en-US') }}</p>
            </div>
        </div>

        <div v-if="groups.length === 0" class="mrp-empty mrp-card" style="margin-top: var(--space-5);">
            <i class="ti ti-tag mrp-empty__icon" aria-hidden="true"></i>
            <p class="mrp-empty__title">{{ t('No unit types found yet') }}</p>
            <p class="mrp-empty__sub">{{ t('Build out Building Composition first — every unit description you add there shows up here to be priced.') }}</p>
        </div>

        <div v-else style="display: flex; flex-direction: column; gap: var(--space-3); margin-top: var(--space-5);">
            <div
                v-for="g in groups" :key="`${g.unit_name}|${g.floor_type_id}|${g.project_type}|${g.saleable_area_sqm}`"
                class="mrp-card mrp-table-row--link"
                style="display: flex; align-items: center; gap: var(--space-4); cursor: pointer;"
                @click="openGroup(g)"
            >
                <span class="mrp-avatar"><i class="ti ti-tag" aria-hidden="true"></i></span>
                <div style="flex: 1;">
                    <div style="display: flex; align-items: center; gap: var(--space-2); flex-wrap: wrap;">
                        <button type="button" class="mrp-row-open" @click.stop="openGroup(g)">{{ g.unit_name }}</button>
                        <span class="mrp-badge mrp-badge--info">{{ t(TYPE_LABELS[g.project_type] ?? g.project_type) }}</span>
                        <span v-if="g.floor_type_name" class="mrp-badge mrp-badge--primary">{{ g.floor_type_name }}</span>
                        <span v-else class="mrp-badge mrp-badge--primary">{{ t('Whole Building') }}</span>
                        <span class="mrp-badge">{{ g.saleable_area_sqm.toLocaleString('en-US') }} m²</span>
                    </div>
                    <p class="mrp-body-sm mrp-muted" style="margin: var(--space-1) 0 0;">
                        {{ t('Found in :buildings buildings · :units units', { buildings: g.building_count, units: g.total_units }) }}
                    </p>
                    <p v-if="g.frozen_units > 0" class="mrp-body-sm" style="margin: var(--space-1) 0 0; color: var(--mrp-warning);" data-test="frozen-line">
                        <i class="ti ti-lock" aria-hidden="true"></i>
                        {{ t(':frozen of them are handed to the landowner — :free left to sell or rent.', { frozen: g.frozen_units, free: g.available_units }) }}
                    </p>
                </div>
                <div style="text-align: end;">
                    <p v-if="g.price_card_id" class="mrp-num" style="font-weight: 600; margin: 0;">
                        {{ g.standard_price_per_sqm.toLocaleString('en-US') }} {{ project.currency }}/m²
                    </p>
                    <span v-else class="mrp-badge mrp-badge--warning">{{ t('Not priced yet') }}</span>
                </div>
                <i class="ti ti-chevron-right" style="color: var(--mrp-text-muted);" aria-hidden="true"></i>
            </div>
        </div>
    </AppLayout>
</template>
