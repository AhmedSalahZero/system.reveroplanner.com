<script setup>
/**
 * Components/BankPicker.vue
 *
 * "Add from Property Bank": pick a saved design, say how many copies, and add it.
 * The save is checked against the Land Use permit by building area (BUA), use by use;
 * when it is over, the server refuses with a plain message shown here.
 * The property in the project is a COPY — editing it never changes the bank.
 */
import { Link, useForm } from '@inertiajs/vue3';
import SettingsModal from '@/Components/SettingsModal.vue';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    show: { type: Boolean, default: false },
    templates: { type: Array, default: () => [] },
    postUrl: { type: String, required: true },
});
const emit = defineEmits(['close']);
const { t } = useTranslate();

const form = useForm({ property_bank_id: null, count: 1 });

function submit() {
    form.post(props.postUrl, { onSuccess: () => emit('close') });
}
</script>

<template>
    <SettingsModal :show="show" :title="t('Add from Property Bank')" :wide="true" @close="emit('close')">
        <div v-if="!templates.length" data-test="bank-empty">
            <p class="mrp-body">{{ t('Your Property Bank is empty. Create a property design there first, then pick it here.') }}</p>
            <Link :href="route('property-bank.index')" class="mrp-btn mrp-btn--primary">{{ t('Open Property Bank') }}</Link>
        </div>
        <template v-else>
            <div class="mrp-form-grid-2">
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Property design') }} *</label>
                    <select v-model="form.property_bank_id" class="mrp-input mrp-select" data-test="bank-select">
                        <option :value="null">{{ t('Choose a design…') }}</option>
                        <option v-for="x in templates" :key="x.id" :value="x.id">{{ x.name }}</option>
                    </select>
                    <p v-if="form.errors.property_bank_id" class="mrp-form-error">{{ form.errors.property_bank_id }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('How many copies?') }} *</label>
                    <input v-model.number="form.count" type="number" min="1" class="mrp-input" data-test="bank-count" />
                    <p v-if="form.errors.count" class="mrp-form-error">{{ form.errors.count }}</p>
                </div>
            </div>

            <p v-if="form.errors.permit" class="mrp-form-error" data-test="permit-error" style="margin: 0 0 var(--space-3); font-weight: 600;">{{ form.errors.permit }}</p>
            <p class="mrp-body-sm" style="margin-top: var(--space-3); color: var(--mrp-text-secondary);">{{ t('The property is copied into this project. Changing it here never changes the bank design.') }}</p>
        </template>
        <template #footer>
            <button type="button" class="mrp-btn mrp-btn--outline" @click="emit('close')">{{ t('Cancel') }}</button>
            <button v-if="templates.length" type="button" class="mrp-btn mrp-btn--primary" :disabled="form.processing || !form.property_bank_id" data-test="bank-add" @click="submit">
                {{ form.processing ? t('Saving…') : t('Add property') }}
            </button>
        </template>
    </SettingsModal>
</template>
