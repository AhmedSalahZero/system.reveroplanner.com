<script setup>
/**
 * Components/ConfirmDelete.vue — the "are you sure?" box in the middle of the screen. It names what will be
 * deleted and what that means; nothing happens until "Yes, delete" is pressed. Escape or a click outside closes it.
 */
import { onBeforeUnmount, onMounted } from 'vue';
import { useTranslate } from '@/composables/useTranslate';
import { vWindow } from '@/composables/useWindowFocus';

defineProps({
    title: { type: String, required: true },
    message: { type: String, default: '' },
    note: { type: String, default: '' },
    busy: { type: Boolean, default: false },
    // the same box also asks before other things: its own button words, and no red when nothing is removed
    confirmLabel: { type: String, default: '' },
    harmless: { type: Boolean, default: false },
    blocked: { type: Boolean, default: false },
});
const emit = defineEmits(['confirm', 'cancel']);
const { t } = useTranslate();

function onKey(e) { if (e.key === 'Escape') emit('cancel'); }
onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => window.removeEventListener('keydown', onKey));
</script>

<template>
    <div v-window class="mrp-modal-overlay" data-test="confirm-box" @click.self="emit('cancel')">
        <div class="mrp-modal-card" role="alertdialog" aria-modal="true" :aria-label="title">
            <p class="mrp-modal-card__title"><i v-if="!harmless" class="ti ti-trash ls-confirm__icon" aria-hidden="true"></i> {{ title }}</p>
            <p class="ls-confirm__message">{{ message }}</p>
            <p v-if="note" class="mrp-body-sm ls-confirm__note">{{ note }}</p>
            <slot />
            <div class="ls-confirm__actions">
                <button type="button" class="mrp-btn mrp-btn--outline" data-test="cancel-delete" @click="emit('cancel')">{{ t('Cancel') }}</button>
                <button type="button" class="mrp-btn" :class="harmless ? 'mrp-btn--primary' : 'mrp-btn--danger'" data-test="confirm-delete"
                    :disabled="busy || blocked" @click="emit('confirm')">{{ confirmLabel || t('Yes, delete') }}</button>
            </div>
        </div>
    </div>
</template>
