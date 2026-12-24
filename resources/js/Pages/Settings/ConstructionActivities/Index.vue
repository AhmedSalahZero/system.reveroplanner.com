<script setup>
/**
 * Settings/ConstructionActivities/Index.vue
 *
 * ONE page — flat list, add/edit through a single modal. The seven
 * standard activities are added to every company; the company can
 * rename, delete or add its own. The Construction step uses them.
 */
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import SettingsModal from '@/Components/SettingsModal.vue';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    activities: { type: Array, required: true },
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

function openEdit(activity) {
    editing.value = activity;
    form.name = activity.name;
    form.clearErrors();
    modalOpen.value = true;
}

function submit() {
    const onSuccess = () => { modalOpen.value = false; };

    if (editing.value) {
        form.put(route('construction-activities.update', editing.value.id), { onSuccess });
    } else {
        form.post(route('construction-activities.store'), { onSuccess });
    }
}

function destroy(activity) {
    if (confirm(t('Delete ":name"? This cannot be undone.', { name: activity.name }))) {
        form.delete(route('construction-activities.destroy', activity.id));
    }
}
</script>

<template>
    <Head :title="t('Construction Activities')" />

    <AppLayout>
        <template #header>
            <div class="mrp-header-row">
                <div>
                    <p class="mrp-header-eyebrow">{{ t('Settings') }}</p>
                    <h1 class="mrp-header-title">{{ t('Construction Activities') }}</h1>
                    <p class="mrp-header-sub">{{ t('The work divisions the Construction step spends against — Structure, Masonry, Finishing, or your own. Every company starts with the standard seven.') }}</p>
                </div>
            </div>
        </template>

        <div v-if="activities.length === 0" class="mrp-empty mrp-card">
            <i class="ti ti-hammer mrp-empty__icon" aria-hidden="true"></i>
            <p class="mrp-empty__title">{{ t('No construction activities yet') }}</p>
            <p class="mrp-empty__sub">{{ t('Add one to start spending against it in the Construction step.') }}</p>
            <button type="button" class="mrp-btn mrp-btn--primary" style="margin-top: var(--space-4);" @click="openAdd">
                + {{ t('Add Construction Activity') }}
            </button>
        </div>

        <div v-else class="mrp-table-wrap">
            <div class="mrp-table-scroll">
                <table class="mrp-table mrp-table--names">
                    <thead>
                        <tr>
                            <th>{{ t('Construction Activity Name') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="activity in activities" :key="activity.id">
                            <td>{{ activity.name }}</td>
                            <td>
                                <div style="display: flex; gap: var(--space-2); justify-content: flex-end;">
                                    <button type="button" class="mrp-icon-btn" :title="t('Edit')" @click="openEdit(activity)">
                                        <i class="ti ti-pencil" aria-hidden="true"></i>
                                    </button>
                                    <button type="button" class="mrp-icon-btn mrp-icon-btn--danger" :title="t('Delete')" @click="destroy(activity)">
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
                    + {{ t('Add Construction Activity') }}
                </button>
            </div>
        </div>

        <SettingsModal
            :show="modalOpen"
            :title="editing ? t('Edit Construction Activity') : t('Add Construction Activity')"
            @close="modalOpen = false"
        >
            <div class="mrp-form-group" style="margin-bottom: 0;">
                <label class="mrp-form-label">{{ t('Name') }} *</label>
                <input v-model="form.name" type="text" class="mrp-input" :placeholder="t('e.g. Facades')" @keyup.enter="submit" />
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
