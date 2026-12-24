<script setup>
/**
 * Settings/GovernmentalExpenseTypes/Index.vue
 *
 * ONE page — flat list, add/edit through a single modal. Read by
 * the Land & Setup page's Governmental & Setup Expenses selector.
 */
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import SettingsModal from '@/Components/SettingsModal.vue';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    types: { type: Array, required: true },
});

const { t } = useTranslate();

const modalOpen = ref(false);
const editingType = ref(null);

const form = useForm({ name: '' });

function openAdd() {
    editingType.value = null;
    form.reset();
    form.clearErrors();
    modalOpen.value = true;
}

function openEdit(type) {
    editingType.value = type;
    form.name = type.name;
    form.clearErrors();
    modalOpen.value = true;
}

function submit() {
    const onSuccess = () => { modalOpen.value = false; };

    if (editingType.value) {
        form.put(route('governmental-expense-types.update', editingType.value.id), { onSuccess });
    } else {
        form.post(route('governmental-expense-types.store'), { onSuccess });
    }
}

function destroy(type) {
    if (confirm(t('Delete ":name"? This cannot be undone.', { name: type.name }))) {
        form.delete(route('governmental-expense-types.destroy', type.id));
    }
}
</script>

<template>
    <Head :title="t('Governmental & Setup Expenses')" />

    <AppLayout>
        <template #header>
            <div class="mrp-header-row">
                <div>
                    <p class="mrp-header-eyebrow">{{ t('Settings') }}</p>
                    <h1 class="mrp-header-title">{{ t('Governmental & Setup Expenses') }}</h1>
                    <p class="mrp-header-sub">{{ t('Reusable names for government fees on the Land & Setup page — permits, licences, registrations and taxes.') }}</p>
                </div>
            </div>
        </template>

        <div v-if="types.length === 0" class="mrp-empty mrp-card">
            <i class="ti ti-file-invoice mrp-empty__icon" aria-hidden="true"></i>
            <p class="mrp-empty__title">{{ t('No expense types yet') }}</p>
            <p class="mrp-empty__sub">{{ t('Add one to start reusing it across projects.') }}</p>
            <button type="button" class="mrp-btn mrp-btn--primary" style="margin-top: var(--space-4);" @click="openAdd">
                + {{ t('Add Expense Type') }}
            </button>
        </div>

        <div v-else class="mrp-table-wrap">
            <div class="mrp-table-scroll">
                <table class="mrp-table mrp-table--names">
                    <thead>
                        <tr>
                            <th>{{ t('Expense Type Name') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="type in types" :key="type.id">
                            <td>{{ type.name }}</td>
                            <td>
                                <div style="display: flex; gap: var(--space-2); justify-content: flex-end;">
                                    <button type="button" class="mrp-icon-btn" :title="t('Edit')" @click="openEdit(type)">
                                        <i class="ti ti-pencil" aria-hidden="true"></i>
                                    </button>
                                    <button type="button" class="mrp-icon-btn mrp-icon-btn--danger" :title="t('Delete')" @click="destroy(type)">
                                        <i class="ti ti-x" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div style="padding: var(--space-4);">
                <button type="button" class="mrp-btn mrp-btn--outline mrp-btn--full" @click="openAdd">
                    + {{ t('Add Expense Type') }}
                </button>
            </div>
        </div>

        <SettingsModal
            :show="modalOpen"
            :title="editingType ? t('Edit Expense Type') : t('Add Expense Type')"
            @close="modalOpen = false"
        >
            <div class="mrp-form-group" style="margin-bottom: 0;">
                <label class="mrp-form-label">{{ t('Name') }} *</label>
                <input v-model="form.name" type="text" class="mrp-input" :placeholder="t('e.g. Building Permit')" @keyup.enter="submit" />
                <p v-if="form.errors.name" class="mrp-form-error">{{ form.errors.name }}</p>
            </div>
            <template #footer>
                <button type="button" class="mrp-btn mrp-btn--outline" @click="modalOpen = false">{{ t('Cancel') }}</button>
                <button type="button" class="mrp-btn mrp-btn--primary" :disabled="form.processing" @click="submit">
                    {{ form.processing ? t('Saving…') : t('Save') }}
                </button>
            </template>
        </SettingsModal>
    </AppLayout>
</template>
