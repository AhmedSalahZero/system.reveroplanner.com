<script setup>
/**
 * Components/PermitBox.vue
 *
 * "Permitted BUA / Used / Remaining" for each use of a study (or of one phase).
 * The numbers come from the server (PermitGuard::figures): the Land Use permit
 * is land x land share x construction % x max floors, and "used" is the building
 * area (BUA) of the properties of that use. A use with no permit entered shows
 * its used area only — it is never checked, never blocked.
 */
import { computed } from 'vue';
import { useTranslate } from '@/composables/useTranslate';
import { USE_LABELS } from '@/Utils/property';

const props = defineProps({
    permit: { type: Object, default: () => ({}) },
});
const { t } = useTranslate();

const fmt = (n) => Math.round(Number(n) || 0).toLocaleString('en-US');
const rows = computed(() => Object.entries(props.permit || {})
    .map(([use, f]) => ({ use, ...f }))
    .filter((r) => r.permit !== null || r.used > 0));
</script>

<template>
    <div v-if="rows.length" class="mrp-card" data-test="permit-box" style="padding: var(--space-3) var(--space-4);">
        <p class="mrp-form-label" style="margin: 0 0 var(--space-2);">{{ t('Building area (BUA) against the Land Use permit') }}</p>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: var(--space-3);">
            <div v-for="r in rows" :key="r.use" :data-test="`permit-${r.use}`">
                <p style="margin: 0; font-weight: var(--fw-semibold);">{{ t(USE_LABELS[r.use] || r.use) }}</p>
                <template v-if="r.permit !== null">
                    <p class="mrp-body-sm" style="margin: 0; color: var(--mrp-text-secondary);">
                        {{ t('Permitted') }} {{ fmt(r.permit) }} m² · {{ t('Used') }} {{ fmt(r.used) }} m²
                    </p>
                    <p class="mrp-num" style="margin: 0; font-size: 16px; font-weight: 600;" :style="r.over ? 'color: var(--mrp-danger);' : 'color: var(--mrp-primary);'">
                        {{ r.over ? t('Over by') : t('Remaining') }}: {{ fmt(Math.abs(r.left)) }} m²
                    </p>
                </template>
                <p v-else class="mrp-body-sm" style="margin: 0; color: var(--mrp-text-secondary);">
                    {{ t('Used') }} {{ fmt(r.used) }} m² · {{ t('No permit entered in Land Use, so no limit.') }}
                </p>
            </div>
        </div>
    </div>
</template>
