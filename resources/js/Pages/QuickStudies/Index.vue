<script setup>
/**
 * QuickStudies/Index.vue — the saved quick studies of the company: open, rename-by-opening, delete, start a new one.
 */
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ConfirmDelete from '@/Components/ConfirmDelete.vue';
import { fmt } from '@/Utils/salesPlan';
import { useTranslate } from '@/composables/useTranslate';

defineProps({ studies: { type: Array, required: true } });

const { t } = useTranslate();
const name = ref('');
const deleting = ref(null);        // the study asked about, while the box is open
const busy = ref(false);

const creating = ref(false);       // each press would start one more study
function create() {
    if (creating.value) return;
    creating.value = true;
    router.post(route('quick-studies.store'), { name: name.value }, { onFinish: () => { creating.value = false; } });
}
function destroy() {
    busy.value = true;
    router.delete(route('quick-studies.destroy', deleting.value.id), { onFinish: () => { deleting.value = null; busy.value = false; } });
}
</script>

<template>
    <Head :title="t('Quick Study')" />

    <AppLayout>
        <template #header>
            <h1 class="mrp-header-title">{{ t('Quick Study') }}</h1>
            <p class="mrp-header-sub">{{ t('Study a plot of land in minutes: what will be built, how it sells, the cost, the funding and the value to the owners.') }}</p>
        </template>

        <div class="mrp-card qs-card" data-test="card-new">
            <p class="mrp-form-section__title">{{ t('New quick study') }}</p>
            <div class="qs-new">
                <input v-model="name" type="text" maxlength="120" class="mrp-input" :placeholder="t('Study name (optional)')" data-test="new-name" @keyup.enter="create" />
                <button type="button" class="mrp-btn mrp-btn--primary" data-test="create" :disabled="creating" @click="create">
                    <i class="ti ti-bolt" aria-hidden="true"></i> {{ t('Start a quick study') }}
                </button>
            </div>
            <p class="mrp-body-sm qs-note">{{ t('It starts with typical Egypt inputs that you change to your own.') }}</p>
        </div>

        <div class="mrp-card qs-card" data-test="card-list">
            <p class="mrp-form-section__title">{{ t('Your quick studies') }}</p>
            <p v-if="!studies.length" class="mrp-body-sm qs-note" data-test="empty">{{ t('No quick study yet.') }}</p>
            <ul v-else class="qs-list">
                <li v-for="s in studies" :key="s.id" class="qs-item" data-test="study">
                    <div class="qs-item__main">
                        <Link :href="route('quick-studies.edit', s.id)" class="qs-item__name" data-test="open">{{ s.name }}</Link>
                        <p class="mrp-body-sm qs-note">{{ t(':a m² saleable · :b years · starts :c', { a: fmt(s.saleable_area), b: s.years, c: s.start_month }) }}</p>
                    </div>
                    <Link :href="route('quick-studies.results', s.id)" class="mrp-btn mrp-btn--sm mrp-btn--outline" data-test="results">{{ t('Results') }}</Link>
                    <Link :href="route('quick-studies.edit', s.id)" class="mrp-btn mrp-btn--sm mrp-btn--outline">{{ t('Edit') }}</Link>
                    <button type="button" class="mrp-btn mrp-btn--sm mrp-btn--outline" data-test="delete" :aria-label="t('Delete')" @click="deleting = s"><i class="ti ti-trash" aria-hidden="true"></i></button>
                </li>
            </ul>
        </div>

        <ConfirmDelete v-if="deleting" :title="t('Delete this study?')" :message="t('Quick study “:name” will be deleted.', { name: deleting.name })" :note="t('It is removed permanently, with everything entered in it. This cannot be undone.')" :busy="busy" @confirm="destroy" @cancel="deleting = null" />
    </AppLayout>
</template>

<style scoped>
.qs-card { margin-bottom: var(--space-4); padding: var(--space-4); }
.qs-new { display: flex; gap: var(--space-3); flex-wrap: wrap; }
.qs-new .mrp-input { flex: 1; min-width: 14rem; }
.qs-note { color: var(--mrp-text-secondary); margin: var(--space-1) 0; }
.qs-list { list-style: none; margin: var(--space-3) 0 0; padding: 0; display: grid; gap: var(--space-3); }
.qs-item { display: flex; gap: var(--space-2); align-items: center; padding: var(--space-3); border: 1px solid var(--mrp-border); border-radius: var(--radius-lg); background: var(--mrp-surface-alt); }
.qs-item__main { flex: 1; min-width: 0; }
.qs-item__name { font-weight: 600; color: var(--mrp-primary); text-decoration: none; }
</style>
