<script setup>
/**
 * Components/StaleNumbers.vue
 *
 * Under a form whose numbers follow the typing: says that the server did not
 * work out the last change, so the numbers on the page are the ones before it.
 */
import { useTranslate } from '@/composables/useTranslate';

defineProps({ problem: { type: String, default: '' } });
const { t } = useTranslate();
</script>

<template>
    <div v-if="problem" class="mrp-alert mrp-alert--warning stale-numbers" role="status" data-test="stale-numbers">
        <i class="ti ti-alert-triangle mrp-alert__icon" aria-hidden="true"></i>
        <div>{{ t('The numbers on this page do not include your last change.') }} {{ problem }}</div>
    </div>
</template>

<style scoped>
.stale-numbers { position: sticky; top: 72px; z-index: 5; margin-bottom: var(--space-4); }
/* the study steps stay under the header there */
@media (max-width: 767px) { .stale-numbers { top: 132px; } }
</style>
