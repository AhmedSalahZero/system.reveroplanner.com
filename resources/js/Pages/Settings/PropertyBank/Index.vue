<script setup>
/**
 * Settings/PropertyBank/Index.vue
 *
 * v2 per the confirmed field spec: Property Category (multi-select
 * chips) replaces the old Building Type dropdown entirely — no
 * Building Type field or quick-create modal anywhere on this page
 * anymore. Field widths sized to content (Land Plot Area / Permitted
 * % / Footprint are compact; Name and Category get the room) rather
 * than a uniform 2-column grid.
 */
import { ref, computed } from 'vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import SettingsModal from '@/Components/SettingsModal.vue';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    templates: { type: Array, required: true },
    categories: { type: Array, required: true },
});

const { t } = useTranslate();

const CATEGORY_LABELS = {
    residential: 'Residential', commercial: 'Commercial',
    administrative: 'Administrative', medical: 'Medical',
};

// ── Add Property modal ──────────────────────────────────────────
const modalOpen = ref(false);
const form = useForm({
    name: '',
    categories: [],
    plot_area_sqm: null,
    permitted_construction_percent: 60,
});

function openAdd() {
    form.reset();
    form.categories = [];
    form.permitted_construction_percent = 60;
    form.clearErrors();
    modalOpen.value = true;
}

function toggleCategory(cat) {
    const i = form.categories.indexOf(cat);
    if (i === -1) form.categories.push(cat);
    else form.categories.splice(i, 1);
}

const footprintPreview = computed(() => Math.round((form.plot_area_sqm || 0) * (form.permitted_construction_percent || 0) / 100 * 100) / 100);

function submit() {
    form.post(route('property-bank.store'), {
        onSuccess: () => { modalOpen.value = false; },
    });
}

function destroy(template) {
    if (confirm(t('Delete ":name"? This removes its full floor and unit composition too.', { name: template.name }))) {
        router.delete(route('property-bank.destroy', template.id));
    }
}
</script>

<template>
    <Head :title="t('Property Bank')" />

    <AppLayout>
        <template #header>
            <h1 class="mrp-header-title">{{ t('Property Bank') }}</h1>
            <p class="mrp-header-sub">{{ t('Complete, reusable building templates — build one once, use it on any project.') }}</p>
        </template>

        <div v-if="templates.length === 0" class="mrp-empty mrp-card" style="margin-top: var(--space-4);">
            <i class="ti ti-building-community mrp-empty__icon" aria-hidden="true"></i>
            <p class="mrp-empty__title">{{ t('No property templates yet') }}</p>
            <p class="mrp-empty__sub">{{ t('Add your first property to start building out its floors and units.') }}</p>
            <button type="button" class="mrp-btn mrp-btn--primary" style="margin-top: var(--space-4);" @click="openAdd">
                + {{ t('Add Property') }}
            </button>
        </div>

        <div v-else style="display: flex; flex-direction: column; gap: var(--space-3); margin-top: var(--space-4);">
            <div
                v-for="p in templates" :key="p.id"
                class="mrp-card mrp-table-row--link"
                style="display: flex; align-items: center; gap: var(--space-4); cursor: pointer;"
                @click="router.visit(route('property-bank.edit', p.id))"
            >
                <span class="mrp-avatar"><i class="ti ti-building-community" aria-hidden="true"></i></span>
                <div style="flex: 1;">
                    <div style="display: flex; align-items: center; gap: var(--space-2); flex-wrap: wrap;">
                        <Link :href="route('property-bank.edit', p.id)" class="mrp-row-open" @click.stop>{{ p.name }}</Link>
                        <span v-for="cat in p.categories" :key="cat" class="mrp-badge mrp-badge--info">{{ t(CATEGORY_LABELS[cat]) }}</span>
                    </div>
                    <p class="mrp-body-sm mrp-muted" style="margin: var(--space-1) 0 0;">
                        {{ t('Plot') }} {{ (p.plot_area_sqm || 0).toLocaleString('en-US') }} m² ·
                        {{ t('Footprint') }} {{ p.footprint_sqm.toLocaleString('en-US') }} m² ·
                        {{ p.floor_count }} {{ t('floors') }} ·
                        {{ p.unit_count }} {{ t('units') }}
                    </p>
                </div>
                <button type="button" class="mrp-icon-btn mrp-icon-btn--danger" :title="t('Delete')" @click.stop="destroy(p)">
                    <i class="ti ti-trash" aria-hidden="true"></i>
                </button>
                <i class="ti ti-chevron-right" style="color: var(--mrp-text-muted);" aria-hidden="true"></i>
            </div>

            <button type="button" class="mrp-btn mrp-btn--outline mrp-btn--full" @click="openAdd">
                + {{ t('Add Property') }}
            </button>
        </div>

        <SettingsModal :show="modalOpen" :title="t('Add Property')" :wide="true" @close="modalOpen = false">
            <div class="mrp-form-group">
                <label class="mrp-form-label">{{ t('Property Name') }} *</label>
                <input v-model="form.name" type="text" class="mrp-input" :placeholder="t('e.g. Topaz Residential Building Type A')" />
                <p v-if="form.errors.name" class="mrp-form-error">{{ form.errors.name }}</p>
            </div>

            <div class="mrp-form-group">
                <label class="mrp-form-label">{{ t('Property Category') }} *</label>
                <div style="display: flex; gap: var(--space-2); flex-wrap: wrap;">
                    <button
                        v-for="cat in categories" :key="cat" type="button"
                        class="mrp-btn" :class="form.categories.includes(cat) ? 'mrp-btn--primary' : 'mrp-btn--outline'"
                        style="padding: 6px 12px; font-size: 13px;"
                        @click="toggleCategory(cat)"
                    >
                        {{ t(CATEGORY_LABELS[cat]) }}
                    </button>
                </div>
                <p v-if="form.errors.categories" class="mrp-form-error">{{ form.errors.categories }}</p>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr 1.2fr; gap: var(--space-3);">
                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Land Plot Area (m²)') }} *</label>
                    <input v-model.number="form.plot_area_sqm" type="number" step="0.01" min="0.01" class="mrp-input" />
                    <p v-if="form.errors.plot_area_sqm" class="mrp-form-error">{{ form.errors.plot_area_sqm }}</p>
                </div>
                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Permitted Construction %') }} *</label>
                    <input v-model.number="form.permitted_construction_percent" type="number" step="0.01" min="0.01" max="100" class="mrp-input" />
                </div>
                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Property Footprint Area') }} <span class="mrp-muted">({{ t('auto') }})</span></label>
                    <div class="mrp-input" style="background: var(--mrp-surface-alt); color: var(--mrp-primary); font-weight: 600;">{{ footprintPreview.toLocaleString('en-US') }} m²</div>
                </div>
            </div>
            <template #footer>
                <button type="button" class="mrp-btn mrp-btn--outline" @click="modalOpen = false">{{ t('Cancel') }}</button>
                <button type="button" class="mrp-btn mrp-btn--primary" :disabled="form.processing" @click="submit">
                    {{ form.processing ? t('Saving…') : t('Create & Continue') }}
                </button>
            </template>
        </SettingsModal>
    </AppLayout>
</template>
