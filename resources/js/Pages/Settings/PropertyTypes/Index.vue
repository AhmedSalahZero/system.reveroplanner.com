<script setup>
/**
 * Settings/PropertyTypes/Index.vue
 *
 * Category is FIXED (residential/commercial/administrative/medical)
 * — no add/rename/delete at that level, "Default" badge reflects
 * that. Only the Types nested under each category are company-
 * editable, shown as chips with inline edit (pencil) and delete (x),
 * matching the reference screenshot exactly. One shared modal serves
 * both Add and Edit, same "single form, two modes" pattern used
 * elsewhere in Settings.
 */
import { ref, computed } from 'vue';
import { Head, useForm, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import SettingsModal from '@/Components/SettingsModal.vue';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    categories: { type: Array, required: true },
    typesByCategory: { type: Object, required: true },
});

const { t } = useTranslate();

const CATEGORY_LABELS = {
    residential: 'Residential', commercial: 'Commercial',
    administrative: 'Administrative', medical: 'Medical',
};

const modalOpen = ref(false);
const editingType = ref(null); // null = adding, otherwise the type being renamed
const form = useForm({ category: null, name: '' });

function openAdd(category) {
    editingType.value = null;
    form.reset();
    form.category = category;
    form.clearErrors();
    modalOpen.value = true;
}

function openEdit(category, type) {
    editingType.value = type;
    form.category = category;
    form.name = type.name;
    form.clearErrors();
    modalOpen.value = true;
}

function submit() {
    if (editingType.value) {
        form.put(route('property-types.update', editingType.value.id), {
            onSuccess: () => { modalOpen.value = false; },
        });
    } else {
        form.post(route('property-types.store'), {
            onSuccess: () => { modalOpen.value = false; },
        });
    }
}

function destroy(type) {
    if (confirm(t('Delete ":name"?', { name: type.name }))) {
        router.delete(route('property-types.destroy', type.id));
    }
}
</script>

<template>
    <Head :title="t('Property Categories & Types')" />

    <AppLayout>
        <template #header>
            <h1 class="mrp-header-title">{{ t('Property Categories & Types') }}</h1>
            <p class="mrp-header-sub">{{ t('Categories are fixed. Add the Types your company actually builds under each one.') }}</p>
        </template>

        <div style="display: flex; flex-direction: column; gap: var(--space-3); margin-top: var(--space-4);">
            <div v-for="cat in categories" :key="cat" class="mrp-card">
                <div style="display: flex; align-items: center; gap: var(--space-2); margin-bottom: var(--space-3);">
                    <span style="width: 8px; height: 8px; border-radius: 50%; background: var(--mrp-amber, #ef9f27); flex-shrink: 0;"></span>
                    <span style="font-weight: var(--fw-semibold); font-size: 15px; flex: 1;">{{ t(CATEGORY_LABELS[cat]) }}</span>
                    <span class="mrp-badge mrp-badge--warning">{{ t('Default') }}</span>
                </div>

                <div style="display: flex; flex-wrap: wrap; gap: var(--space-2);">
                    <div
                        v-for="type in typesByCategory[cat]" :key="type.id"
                        class="mrp-badge"
                        style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 10px; border: 1px solid var(--mrp-border-light); background: transparent; font-weight: 400;"
                    >
                        <span>{{ type.name }}</span>
                        <button type="button" style="background: none; border: none; padding: 0; cursor: pointer; color: var(--mrp-text-muted); display: flex;" :title="t('Rename')" @click="openEdit(cat, type)">
                            <i class="ti ti-pencil" style="font-size: 13px;" aria-hidden="true"></i>
                        </button>
                        <button type="button" style="background: none; border: none; padding: 0; cursor: pointer; color: var(--mrp-text-muted); display: flex;" :title="t('Delete')" @click="destroy(type)">
                            <i class="ti ti-x" style="font-size: 13px;" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>

                <button type="button" class="mrp-link-btn" style="margin-top: var(--space-3);" @click="openAdd(cat)">
                    + {{ t('Add Type') }}
                </button>
            </div>
        </div>

        <SettingsModal :show="modalOpen" :title="editingType ? t('Rename Type') : t('Add Type')" @close="modalOpen = false">
            <div class="mrp-form-group" style="margin-bottom: 0;">
                <label class="mrp-form-label">{{ t('Name') }} *</label>
                <input v-model="form.name" type="text" class="mrp-input" :placeholder="t('e.g. Apartment')" @keyup.enter="submit" />
                <p v-if="form.errors.name" class="mrp-form-error">{{ form.errors.name }}</p>
            </div>
            <template #footer>
                <button type="button" class="mrp-btn mrp-btn--outline" @click="modalOpen = false">{{ t('Cancel') }}</button>
                <button type="button" class="mrp-btn mrp-btn--primary" :disabled="form.processing" @click="submit">
                    {{ t('Save') }}
                </button>
            </template>
        </SettingsModal>
    </AppLayout>
</template>
