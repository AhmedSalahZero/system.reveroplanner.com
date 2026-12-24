<script setup>
/**
 * Settings/CostsExpenses/Index.vue
 *
 * Cost Centers are fixed (App\Enums\CostCenter) — 5 cards, always
 * shown, never added/edited/deleted. The only thing the user manages
 * here is Expense Items within each card, through one shared modal
 * (add/edit). No CoA code field (dropped per the workflow
 * discussion) — just the name.
 */
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import SettingsModal from '@/Components/SettingsModal.vue';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    costCenters: { type: Array, required: true },
});

const { t } = useTranslate();

const itemModalOpen = ref(false);
const editingItem = ref(null);
const itemCostCenter = ref(null); // the fixed cost-center card the item belongs/will belong to

const itemForm = useForm({ name: '', cost_center: '' });

function openAddItem(costCenter) {
    editingItem.value = null;
    itemCostCenter.value = costCenter;
    itemForm.reset();
    itemForm.cost_center = costCenter.value;
    itemForm.clearErrors();
    itemModalOpen.value = true;
}

function openEditItem(costCenter, item) {
    editingItem.value = item;
    itemCostCenter.value = costCenter;
    itemForm.name = item.name;
    itemForm.cost_center = costCenter.value;
    itemForm.clearErrors();
    itemModalOpen.value = true;
}

function submitItem() {
    const onSuccess = () => { itemModalOpen.value = false; };

    if (editingItem.value) {
        itemForm.put(route('expense-items.update', editingItem.value.id), { onSuccess });
    } else {
        itemForm.post(route('expense-items.store'), { onSuccess });
    }
}

function destroyItem(item) {
    if (confirm(t('Delete ":name"? This cannot be undone.', { name: item.name }))) {
        itemForm.delete(route('expense-items.destroy', item.id));
    }
}
</script>

<template>
    <Head :title="t('Costs & Expenses')" />

    <AppLayout>
        <template #header>
            <p class="mrp-header-eyebrow">{{ t('Settings') }}</p>
            <h1 class="mrp-header-title">{{ t('Costs & Expenses') }}</h1>
            <p class="mrp-header-sub">{{ t('Expense items grouped by cost center.') }}</p>
        </template>

        <div style="display: flex; flex-direction: column; gap: var(--space-5);">
            <div v-for="cc in costCenters" :key="cc.value" class="mrp-card">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: var(--space-3);">
                    <span class="mrp-badge mrp-badge--info">{{ t(cc.label) }}</span>
                </div>

                <div v-if="cc.items.length" class="mrp-table-wrap">
                    <div class="mrp-table-scroll">
                        <table class="mrp-table mrp-table--compact">
                            <thead>
                                <tr>
                                    <th>{{ t('Item Name') }}</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="item in cc.items" :key="item.id">
                                    <td>{{ item.name }}</td>
                                    <td>
                                        <div style="display: flex; gap: var(--space-2); justify-content: flex-end;">
                                            <button type="button" class="mrp-icon-btn" :title="t('Edit')" @click="openEditItem(cc, item)">
                                                <i class="ti ti-pencil" aria-hidden="true"></i>
                                            </button>
                                            <button type="button" class="mrp-icon-btn mrp-icon-btn--danger" :title="t('Delete')" @click="destroyItem(item)">
                                                <i class="ti ti-x" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <p v-else class="mrp-body-sm mrp-muted" style="margin: 0 0 var(--space-3);">{{ t('No items yet under this cost center.') }}</p>

                <button type="button" class="mrp-link-btn" style="margin-top: var(--space-3);" @click="openAddItem(cc)">
                    + {{ t('Add Expense Item') }}
                </button>
            </div>
        </div>

        <SettingsModal
            :show="itemModalOpen"
            :title="editingItem ? t('Edit Expense Item') : t('Add Expense Item')"
            @close="itemModalOpen = false"
        >
            <p class="mrp-body-sm mrp-muted" style="margin-top: 0;">{{ itemCostCenter ? t(itemCostCenter.label) : '' }}</p>
            <div class="mrp-form-group">
                <label class="mrp-form-label">{{ t('Item Name') }} *</label>
                <input v-model="itemForm.name" type="text" class="mrp-input" :placeholder="t('e.g. Media Monitoring')" />
                <p v-if="itemForm.errors.name" class="mrp-form-error">{{ itemForm.errors.name }}</p>
            </div>
            <template #footer>
                <button type="button" class="mrp-btn mrp-btn--outline" @click="itemModalOpen = false">{{ t('Cancel') }}</button>
                <button type="button" class="mrp-btn mrp-btn--primary" :disabled="itemForm.processing" @click="submitItem">
                    {{ itemForm.processing ? t('Saving…') : t('Save') }}
                </button>
            </template>
        </SettingsModal>
    </AppLayout>
</template>
