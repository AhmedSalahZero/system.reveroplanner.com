<script setup>
/**
 * Components/SettingsModal.vue
 *
 * Shared modal shell for the single-page Settings CRUD screens
 * (Expense Categories, Manpower, Fixed Assets) — one form serves
 * both "add" and "edit" per the workflow discussion, so this is
 * just the overlay/card/title chrome; the caller supplies the form
 * fields via the default slot and buttons via the #footer slot.
 * Not the same component as Components/Modal.vue (that one is the
 * unstyled Breeze scaffold dialog, unused elsewhere in the app —
 * this one uses the app's own mrp-modal-* theme classes so it
 * matches navy/dark themes instead of hard-coded Tailwind grays).
 */
import { vWindow } from '@/composables/useWindowFocus';
import { onMounted, onUnmounted } from 'vue';

const props = defineProps({
    show: { type: Boolean, default: false },
    title: { type: String, default: '' },
    wide: { type: Boolean, default: false },
});

const emit = defineEmits(['close']);

function onKeydown(e) {
    if (e.key === 'Escape' && props.show) emit('close');
}

onMounted(() => document.addEventListener('keydown', onKeydown));
onUnmounted(() => document.removeEventListener('keydown', onKeydown));
</script>

<template>
    <div v-if="show" v-window class="mrp-modal-overlay" role="dialog" aria-modal="true" :aria-label="title || null" @click.self="$emit('close')">
        <div class="mrp-modal-card" :style="wide ? 'max-width: 680px;' : ''">
            <p v-if="title" class="mrp-modal-card__title">{{ title }}</p>
            <slot />
            <div style="display: flex; gap: var(--space-3); margin-top: var(--space-5);">
                <slot name="footer" />
            </div>
        </div>
    </div>
</template>
