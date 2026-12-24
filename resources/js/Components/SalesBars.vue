<script setup>
/**
 * Components/SalesBars.vue
 *
 * Two bars per year — sales booked and cash collected — drawn with plain
 * HTML/CSS (no chart library), so it follows the REVERO colours, dark mode and
 * right-to-left reading by itself and is light enough for a phone.
 */
import { computed } from 'vue';
import { compact, fmt } from '@/Utils/salesPlan';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    years: { type: Array, default: () => [] },   // [{ year, sales, collections }]
    currency: { type: String, default: '' },
    size: { type: String, default: 'md' },   // md | lg | xl: how tall the chart is
    firstLabel: { type: String, default: '' },    // names of the two bars (default: sales booked / cash collected)
    secondLabel: { type: String, default: '' },
    emptyText: { type: String, default: '' },
});

const { t } = useTranslate();

const first = computed(() => props.firstLabel || t('Sales booked'));
const second = computed(() => props.secondLabel || t('Cash collected'));
const top = computed(() => Math.max(1, ...props.years.map((y) => Math.max(Number(y.sales) || 0, Number(y.collections) || 0))));
const pct = (v) => Math.max(0, Math.min(100, ((Number(v) || 0) / top.value) * 100));
// two bars of almost the same height would write their numbers over each other: the second goes one line up
const close = (y) => Number(y.sales) > 0 && Number(y.collections) > 0 && Math.abs(pct(y.sales) - pct(y.collections)) < 8;
const hasData = computed(() => props.years.some((y) => Number(y.sales) > 0 || Number(y.collections) > 0));
</script>

<template>
    <div class="sb" :class="'sb--' + size" data-test="sales-bars">
        <div class="sb__legend">
            <span class="sb__key"><i class="sb__dot sb__dot--sales"></i>{{ first }}</span>
            <span class="sb__key"><i class="sb__dot sb__dot--cash"></i>{{ second }}</span>
        </div>

        <p v-if="!hasData" class="mrp-body-sm sp-note sb__empty" data-test="sales-bars-empty">{{ emptyText || t('Nothing to show yet — set what is for sale and its price.') }}</p>

        <div v-else class="sb__plot" role="img" tabindex="0" :aria-label="t('Sales and cash by year')">
            <div v-for="y in years" :key="y.year" class="sb__col" data-test="sales-bars-year">
                <div class="sb__bars">
                    <div class="sb__bar sb__bar--sales" :style="{ height: pct(y.sales) + '%' }" :title="first + ': ' + fmt(y.sales) + ' ' + currency">
                        <span v-if="y.sales > 0" class="sb__val">{{ compact(y.sales) }}</span>
                    </div>
                    <div class="sb__bar sb__bar--cash" :style="{ height: pct(y.collections) + '%' }" :title="second + ': ' + fmt(y.collections) + ' ' + currency">
                        <span v-if="y.collections > 0" class="sb__val" :class="{ 'sb__val--up': close(y) }">{{ compact(y.collections) }}</span>
                    </div>
                </div>
                <span class="sb__year">{{ y.year }}</span>
            </div>
        </div>
    </div>
</template>

<style scoped>
.sb__legend { display: flex; gap: var(--space-4); flex-wrap: wrap; margin-bottom: var(--space-3); }
.sb__key { display: inline-flex; align-items: center; gap: var(--space-2); font-size: var(--text-base); color: var(--mrp-text-primary); }
.sb__dot { width: 10px; height: 10px; border-radius: 3px; display: inline-block; }
.sb__dot--sales { background: var(--mrp-accent-1); }
.sb__dot--cash { background: var(--mrp-accent-2); }
.sb__empty { color: var(--mrp-text-secondary); margin: 0; padding: var(--space-5) 0; text-align: center; }

.sb__plot {
    display: flex; align-items: flex-end; gap: var(--space-3); height: 190px; padding-top: 42px;
    border-bottom: 1px solid var(--mrp-border); overflow-x: auto;
}
.sb__plot:focus-visible { outline: 2px solid var(--mrp-border-focus); outline-offset: 2px; }
.sb__col { flex: 1 0 44px; min-width: 44px; height: 100%; display: flex; flex-direction: column; justify-content: flex-end; align-items: stretch; }
.sb__bars { flex: 1; display: flex; align-items: flex-end; justify-content: center; gap: 3px; }
.sb__bar { position: relative; flex: 1; max-width: 26px; min-height: 2px; border-radius: var(--radius-sm) var(--radius-sm) 0 0; transition: height 0.25s ease; }
.sb__bar--sales { background: var(--mrp-accent-1); }
.sb__bar--cash { background: var(--mrp-accent-2); }
.sb__val {
    position: absolute; bottom: 100%; inset-inline-start: 50%; transform: translateX(-50%); margin-bottom: 2px;
    font-size: 10px; font-weight: var(--fw-semibold); color: var(--mrp-text-secondary); white-space: nowrap;
}
.sb__val--up { margin-bottom: calc(1.3em + 2px); }
[dir="rtl"] .sb__val { transform: translateX(50%); }
.sb__year { text-align: center; font-size: var(--text-xs); color: var(--mrp-text-secondary); font-weight: var(--fw-medium); padding-top: var(--space-2); font-variant-numeric: tabular-nums; }
.sb--lg .sb__plot { height: 300px; }
.sb--xl .sb__plot { height: min(62vh, 560px); }
.sb--lg .sb__bar, .sb--xl .sb__bar { max-width: 54px; }
.sb--lg .sb__col, .sb--xl .sb__col { flex-basis: 80px; }
.sb--lg .sb__val, .sb--xl .sb__val { font-size: var(--text-sm); }
.sb--xl .sb__val { font-size: var(--text-base); }
.sb--xl .sb__year { font-size: var(--text-base); }
</style>
