<script setup>
/**
 * Projects/PriceFactors/Index.vue
 *
 * Price Factors of ONE study: the prices its construction cost can follow (cement, steel, fuel,
 * a currency, or any Statistica series). One card per factor with its price line, the base
 * price and the tolerance band, and a plain message of where it stands. Add / edit in one modal.
 * Only the prices typed in Statistica are used.
 */
import { ref, computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import SettingsModal from '@/Components/SettingsModal.vue';
import StatChart from '@/Components/StatChart.vue';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    project: { type: Object, required: true },
    sectionStatus: { type: Object, default: () => ({}) },
    factors: { type: Array, required: true },
    series: { type: Array, required: true },
});

const { t } = useTranslate();

const modalOpen = ref(false);
const editing = ref(null);

const form = useForm({
    name: '', unit: '', statistica_series_id: '', base_price: '', base_date: '', tolerance_percent: 5,
});

const pickedSeries = computed(() => props.series.find((s) => s.id === Number(form.statistica_series_id)) ?? null);

function openAdd() {
    editing.value = null;
    // After a save, Inertia makes the saved values the form's "starting" values, so reset() alone would
    // bring the last factor back. Set the empty form explicitly.
    form.defaults({ name: '', unit: '', statistica_series_id: '', base_price: '', base_date: '', tolerance_percent: 5 });
    form.reset();
    form.clearErrors();
    modalOpen.value = true;
}

function openEdit(f) {
    editing.value = f;
    form.name = f.name;
    form.unit = f.unit;
    form.statistica_series_id = f.statistica_series_id ?? '';
    form.base_price = f.base_price;
    form.base_date = f.base_date ?? '';
    form.tolerance_percent = f.tolerance_percent;
    form.clearErrors();
    modalOpen.value = true;
}

/** Choosing a series fills what is still empty: name, unit, and today's price as the base. */
function onSeries() {
    const s = pickedSeries.value;
    if (!s) return;
    if (!form.name) form.name = s.name;
    if (!form.unit) form.unit = s.unit ?? '';
    if (!form.base_price && s.latest_value !== null) form.base_price = s.latest_value;
    if (!form.base_date && s.latest_date) form.base_date = s.latest_date;
}

function submit() {
    const onSuccess = () => { modalOpen.value = false; };
    if (editing.value) form.put(route('projects.price-factors.update', [props.project.id, editing.value.id]), { onSuccess });
    else form.post(route('projects.price-factors.store', props.project.id), { onSuccess });
}

function destroy(f) {
    if (confirm(t('Delete ":name"? This cannot be undone.', { name: f.name }))) {
        form.delete(route('projects.price-factors.destroy', [props.project.id, f.id]));
    }
}

const num = (v) => (v === null || v === undefined ? '—' : Number(v).toLocaleString('en-US', { maximumFractionDigits: 2 }));
const signed = (v) => `${v > 0 ? '+' : ''}${Number(v).toFixed(1)}%`;

/** The price line, the base price, and the band around it. */
function lines(f) {
    const pts = f.points;
    if (!pts.length) return [];
    const a = pts[0].date;
    const b = pts[pts.length - 1].date;
    const flat = (v) => (a === b ? [{ date: a, value: v }] : [{ date: a, value: v }, { date: b, value: v }]);
    const band = f.base_price * f.tolerance_percent / 100;
    return [
        { id: `p${f.id}`, name: f.series_name ?? f.name, color: f.series_color ?? '#3b82f6', unit: f.unit, axis: 'left', dashed: false, points: pts },
        { id: `b${f.id}`, name: t('Base price'), color: '#64748b', unit: f.unit, axis: 'left', dashed: true, points: flat(f.base_price) },
        { id: `u${f.id}`, name: `+${f.tolerance_percent}%`, color: '#d97706', unit: f.unit, axis: 'left', dashed: true, points: flat(f.base_price + band) },
        { id: `l${f.id}`, name: `−${f.tolerance_percent}%`, color: '#d97706', unit: f.unit, axis: 'left', dashed: true, points: flat(f.base_price - band) },
    ];
}
</script>

<template>
    <Head :title="t('Price Adjustment Factors')" />

    <AppLayout>
        <template #header>
            <div class="mrp-header-row">
                <div>
                    <Link :href="route('projects.edit', project.id)" class="mrp-header-back">← {{ project.name }}</Link>
                    <h1 class="mrp-header-title">{{ t('Price Adjustment Factors') }}</h1>
                    <p class="mrp-header-sub">{{ t('The prices this study\'s construction cost follows — cement, steel, fuel, a currency, or any price you keep in Statistica. Base prices belong to this study only.') }}</p>
                </div>
                <button v-if="factors.length" type="button" class="mrp-btn mrp-btn--primary" data-test="add-factor" @click="openAdd">
                    + {{ t('Add Price Factor') }}
                </button>
            </div>
        </template>

        <ProjectNav :project="project" active="price_factors" :section-status="sectionStatus" />

        <section class="pf-how mrp-card" data-test="how">
            <i class="ti ti-info-circle pf-how__icon" aria-hidden="true"></i>
            <div>
                <p class="pf-how__title">{{ t('How a price factor works') }}</p>
                <ul class="pf-how__list">
                    <li>{{ t('You set a base price and a tolerance. While the price stays inside the band, nothing changes.') }}</li>
                    <li>{{ t('Once the price leaves the band, the full change from the base price counts on the part of the cost that follows it.') }}</li>
                    <li>{{ t('Only the prices you type in Statistica are used. A month with no price keeps the last one you typed.') }}</li>
                </ul>
            </div>
        </section>

        <div v-if="factors.length === 0" class="mrp-empty mrp-card" data-test="empty">
            <i class="ti ti-trending-up mrp-empty__icon" aria-hidden="true"></i>
            <p class="mrp-empty__title">{{ t('No price factors yet') }}</p>
            <p class="mrp-empty__sub">{{ series.length ? t('Add one and link it to a price you keep in Statistica.') : t('First add the price (cement, steel, fuel…) in Statistica, then come back and link it here.') }}</p>
            <button v-if="series.length" type="button" class="mrp-btn mrp-btn--primary" style="margin-top: var(--space-4);" @click="openAdd">
                + {{ t('Add Price Factor') }}
            </button>
            <Link v-else :href="route('statistica.index')" class="mrp-btn mrp-btn--primary" style="margin-top: var(--space-4);">{{ t('Open Statistica') }}</Link>
        </div>

        <div v-else class="pf-grid">
            <article v-for="f in factors" :key="f.id" class="pf-card mrp-card" :data-test="`factor-${f.id}`">
                <header class="pf-card__head">
                    <div>
                        <h2 class="pf-card__name">{{ f.name }}</h2>
                        <p class="pf-card__sub">{{ f.series_name ?? t('No Statistica price linked') }}<span v-if="f.unit"> · {{ f.unit }}</span></p>
                    </div>
                    <div class="pf-card__actions">
                        <button type="button" class="mrp-icon-btn" :title="t('Edit')" @click="openEdit(f)"><i class="ti ti-pencil" aria-hidden="true"></i></button>
                        <button type="button" class="mrp-icon-btn mrp-icon-btn--danger" :title="t('Delete')" @click="destroy(f)"><i class="ti ti-x" aria-hidden="true"></i></button>
                    </div>
                </header>

                <p class="pf-status" :class="`pf-status--${f.status}`" data-test="status">
                    <i class="ti" :class="f.status === 'adjusting' ? 'ti-alert-triangle' : f.status === 'inside' ? 'ti-circle-check' : 'ti-circle-dashed'" aria-hidden="true"></i>
                    <span v-if="f.status === 'adjusting'">{{ t('Adjusting — :change from the base price counts', { change: signed(f.change_percent) }) }}</span>
                    <span v-else-if="f.status === 'inside'">{{ t('Inside the band — no adjustment yet (:change)', { change: signed(f.change_percent) }) }}</span>
                    <span v-else>{{ t('No price typed in Statistica yet') }}</span>
                </p>

                <dl class="pf-nums">
                    <div><dt>{{ t('Base price') }}</dt><dd class="mrp-num">{{ num(f.base_price) }}</dd></div>
                    <div><dt>{{ t('Price now') }}</dt><dd class="mrp-num">{{ num(f.price_now) }}</dd></div>
                    <div><dt>{{ t('Tolerance') }}</dt><dd class="mrp-num">± {{ f.tolerance_percent }}%</dd></div>
                </dl>

                <StatChart v-if="f.points.length" :lines="lines(f)" :height="260" :label="f.name" />
            </article>
        </div>

        <SettingsModal :show="modalOpen" :title="editing ? t('Edit Price Factor') : t('Add Price Factor')" @close="modalOpen = false">
            <div class="mrp-form-group">
                <label class="mrp-form-label">{{ t('Price in Statistica') }} *</label>
                <select v-model="form.statistica_series_id" class="mrp-input mrp-select" data-test="series" @change="onSeries">
                    <option value="">{{ t('Choose a price…') }}</option>
                    <option v-for="s in series" :key="s.id" :value="s.id">{{ s.name }}{{ s.unit ? ` (${s.unit})` : '' }}</option>
                </select>
                <p v-if="form.errors.statistica_series_id" class="mrp-form-error">{{ form.errors.statistica_series_id }}</p>
            </div>
            <div class="mrp-form-grid-2">
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Name') }} *</label>
                    <input v-model="form.name" type="text" class="mrp-input" :placeholder="t('e.g. Cement')" data-test="name" />
                    <p v-if="form.errors.name" class="mrp-form-error">{{ form.errors.name }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Unit') }}</label>
                    <input v-model="form.unit" type="text" class="mrp-input" :placeholder="t('e.g. EGP / ton')" />
                    <p v-if="form.errors.unit" class="mrp-form-error">{{ form.errors.unit }}</p>
                </div>
            </div>
            <div class="mrp-form-grid-3">
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Base price') }} *</label>
                    <input v-model="form.base_price" type="number" step="any" min="0" class="mrp-input" data-test="base-price" />
                    <p v-if="form.errors.base_price" class="mrp-form-error">{{ form.errors.base_price }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Base date') }}</label>
                    <input v-model="form.base_date" type="date" class="mrp-input" data-test="base-date" />
                    <p v-if="form.errors.base_date" class="mrp-form-error">{{ form.errors.base_date }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Tolerance (±%)') }} *</label>
                    <input v-model="form.tolerance_percent" type="number" step="0.1" min="0" max="50" class="mrp-input" data-test="tolerance" />
                    <p v-if="form.errors.tolerance_percent" class="mrp-form-error">{{ form.errors.tolerance_percent }}</p>
                </div>
            </div>
            <p class="pf-hint">{{ t('The base price is the price the contract was priced at. No adjustment is made before the base date.') }}</p>
            <template #footer>
                <button type="button" class="mrp-btn mrp-btn--outline" @click="modalOpen = false">{{ t('Cancel') }}</button>
                <button type="button" class="mrp-btn mrp-btn--primary" :disabled="form.processing" data-test="save" @click="submit">
                    {{ form.processing ? t('Saving…') : t('Save') }}
                </button>
            </template>
        </SettingsModal>
    </AppLayout>
</template>

<style scoped>
.pf-how { display: flex; gap: var(--space-4); align-items: flex-start; padding: var(--space-4) var(--space-5); margin-bottom: var(--space-5); }
.pf-how__icon { font-size: 22px; color: var(--mrp-blue); margin-top: 2px; }
.pf-how__title { margin: 0 0 var(--space-1); font-weight: 600; color: var(--mrp-text-primary); }
.pf-how__list { margin: 0; padding-inline-start: var(--space-5); color: var(--mrp-text-secondary); display: grid; gap: var(--space-1); }

/* One card per row, full width, so the price chart has room to be read. */
.pf-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.pf-card { padding: var(--space-5); display: grid; gap: var(--space-4); align-content: start; min-width: 0; }
.pf-card__head { display: flex; justify-content: space-between; gap: var(--space-3); align-items: flex-start; }
.pf-card__name { margin: 0; font-size: var(--text-lg); color: var(--mrp-text-primary); }
.pf-card__sub { margin: 2px 0 0; color: var(--mrp-text-secondary); font-size: 13px; }
.pf-card__actions { display: flex; gap: var(--space-2); }

.pf-status { display: flex; gap: var(--space-2); align-items: center; margin: 0; padding: var(--space-2) var(--space-3); border-radius: var(--radius-md); font-weight: 600; font-size: 13px; }
.pf-status--inside { background: var(--mrp-success-soft); color: var(--mrp-success); }
.pf-status--adjusting { background: var(--mrp-warning-soft); color: var(--mrp-warning); }
.pf-status--no_price { background: var(--mrp-info-soft); color: var(--mrp-text-primary); }

.pf-nums { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: var(--space-3); margin: 0; }
.pf-nums dt { font-size: 12px; color: var(--mrp-text-secondary); }
.pf-nums dd { margin: 2px 0 0; font-size: 17px; font-weight: 700; color: var(--mrp-text-primary); }
.pf-hint { margin: 0; color: var(--mrp-text-secondary); font-size: 13px; }
</style>
