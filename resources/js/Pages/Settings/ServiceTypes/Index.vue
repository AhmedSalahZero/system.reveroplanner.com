<script setup>
/**
 * Settings/ServiceTypes/Index.vue
 *
 * ONE page — flat list, add/edit through a single modal. The standard
 * service & common area types are added to every company; the company
 * can rename, delete or add its own. The service plans of the
 * Construction step offer these names.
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
const editing = ref(null);

const form = useForm({ name: '' });

function openAdd() {
    editing.value = null;
    form.reset();
    form.clearErrors();
    modalOpen.value = true;
}

function openEdit(type) {
    editing.value = type;
    form.name = type.name;
    form.clearErrors();
    modalOpen.value = true;
}

function submit() {
    const onSuccess = () => { modalOpen.value = false; };

    if (editing.value) {
        form.put(route('service-types.update', editing.value.id), { onSuccess });
    } else {
        form.post(route('service-types.store'), { onSuccess });
    }
}

function destroy(type) {
    if (confirm(t('Delete ":name"? This cannot be undone.', { name: type.name }))) {
        form.delete(route('service-types.destroy', type.id));
    }
}
</script>

<template>
    <Head :title="t('Service & Common Area Types')" />

    <AppLayout>
        <template #header>
            <div class="mrp-header-row">
                <div>
                    <p class="mrp-header-eyebrow">{{ t('Settings') }}</p>
                    <h1 class="mrp-header-title">{{ t('Service & Common Area Types') }}</h1>
                    <p class="mrp-header-sub">{{ t('The names offered for roads, gates, fence, clubhouse … in a Construction plan. Add your own — or just type a new name in the plan and it is added here.') }}</p>
                </div>
            </div>
        </template>

        <div v-if="types.length === 0" class="mrp-empty mrp-card">
            <i class="ti ti-road mrp-empty__icon" aria-hidden="true"></i>
            <p class="mrp-empty__title">{{ t('No service types yet') }}</p>
            <p class="mrp-empty__sub">{{ t('Add one to pick it in a service plan of the Construction step.') }}</p>
            <button type="button" class="mrp-btn mrp-btn--primary" style="margin-top: var(--space-4);" @click="openAdd">
                + {{ t('Add Service Type') }}
            </button>
        </div>

        <div v-else class="mrp-table-wrap">
            <div class="mrp-table-scroll">
                <table class="mrp-table mrp-table--names">
                    <thead>
                        <tr>
                            <th>{{ t('Service Type Name') }}</th>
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
                    + {{ t('Add Service Type') }}
                </button>
            </div>
        </div>

        <SettingsModal
            :show="modalOpen"
            :title="editing ? t('Edit Service Type') : t('Add Service Type')"
            @close="modalOpen = false"
        >
            <div class="mrp-form-group" style="margin-bottom: 0;">
                <label class="mrp-form-label">{{ t('Name') }} *</label>
                <input v-model="form.name" type="text" class="mrp-input" :placeholder="t('e.g. Swimming pool')" @keyup.enter="submit" />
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
