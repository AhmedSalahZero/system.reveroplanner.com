<script setup>
import { vWindow } from '@/composables/useWindowFocus';
import { computed, onMounted, ref, watch } from 'vue';

const props = defineProps({
    storageKey: { type: String, default: '' },
    title:      { type: String, required: true },
    body:       { type: String, required: true },
    confirm:    { type: String, default: 'Got it' },
    controlled: { type: Boolean, default: false },
    open:       { type: Boolean, default: false },
    persist:    { type: Boolean, default: true },
});

const emit = defineEmits(['close', 'ready']);

const autoVisible = ref(false);

const visible = computed(() => (props.controlled ? props.open : autoVisible.value));

function dismiss() {
    if (props.persist && props.storageKey) {
        try {
            localStorage.setItem(props.storageKey, '1');
        } catch (_) {}
    }

    if (!props.controlled) {
        autoVisible.value = false;
    }

    emit('close');
    emit('ready');
}

onMounted(() => {
    if (props.controlled) {
        if (!props.open) {
            emit('ready');
        }
        return;
    }

    try {
        autoVisible.value = props.storageKey ? !localStorage.getItem(props.storageKey) : true;
    } catch (_) {
        autoVisible.value = true;
    }

    if (!visible.value) {
        emit('ready');
    }
});

watch(
    () => props.open,
    (isOpen) => {
        if (props.controlled && !isOpen) {
            emit('ready');
        }
    },
);
</script>

<template>
    <Teleport to="body">
        <Transition name="mrp-intro">
            <div v-if="visible" v-window class="mrp-intro-overlay" role="dialog" aria-modal="true" :aria-label="title" @click.self="dismiss">
                <div class="mrp-intro-card">
                    <p class="mrp-intro-eyebrow">REVERO</p>
                    <h2 class="mrp-intro-title">{{ title }}</h2>
                    <p class="mrp-intro-body">{{ body }}</p>
                    <button type="button" class="mrp-intro-btn" @click="dismiss">{{ confirm }}</button>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.mrp-intro-overlay {
    position: fixed;
    inset: 0;
    z-index: 560;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 24px 16px;
    background: rgba(4, 10, 22, 0.72);
    backdrop-filter: blur(8px);
}

.mrp-intro-card {
    width: 100%;
    max-width: 420px;
    padding: 28px 24px 24px;
    border-radius: 18px;
    background: var(--mrp-surface, rgba(8, 18, 40, 0.97));
    border: 1px solid var(--mrp-border, rgba(130, 185, 255, 0.18));
    box-shadow: 0 24px 64px rgba(0, 0, 0, 0.55);
    text-align: center;
}

.mrp-intro-eyebrow {
    font-size: 10px;
    letter-spacing: 2px;
    color: var(--mrp-primary, #C1552C);
    margin: 0 0 16px;
    text-transform: uppercase;
    font-weight: 700;
}

.mrp-intro-title {
    font-size: 1.35rem;
    font-weight: 700;
    color: var(--mrp-text, rgba(245, 240, 228, 0.95));
    margin: 0 0 14px;
}

.mrp-intro-body {
    font-size: 0.95rem;
    line-height: 1.75;
    color: var(--mrp-text-muted, rgba(210, 205, 190, 0.82));
    margin: 0 0 22px;
}

.mrp-intro-btn {
    width: 100%;
    padding: 12px 20px;
    border-radius: 12px;
    border: 1px solid var(--mrp-primary, #C1552C);
    background: rgba(29, 158, 117, 0.12);
    color: var(--mrp-primary, #C1552C);
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.18s, border-color 0.18s;
}

.mrp-intro-btn:hover {
    background: rgba(29, 158, 117, 0.22);
}

.mrp-intro-enter-active,
.mrp-intro-leave-active {
    transition: opacity 0.2s ease;
}

.mrp-intro-enter-from,
.mrp-intro-leave-to {
    opacity: 0;
}
</style>
