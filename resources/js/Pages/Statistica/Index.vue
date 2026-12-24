<script setup>
/**
 * Statistica/Index.vue
 *
 * The company's price library: one card per series (cement, steel,
 * USD/EGP …) with its latest value, the last change and a small line.
 * Only the company admin can add, change or delete; everyone can look.
 * The prices typed here by hand are the ones a study uses.
 */
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import SettingsModal from '@/Components/SettingsModal.vue';
import { useTranslate } from '@/composables/useTranslate';
import {
    SERIES_COLOURS, DEFAULT_SERIES_COLOUR, CATEGORY_KEYS, FREQUENCY_KEYS,
    formatValue, formatPercent, formatDate, sparkPath,
} from '@/Utils/statistica';

const props = defineProps({
    series: { type: Array, required: true },
    canEdit: { type: Boolean, default: false },
});

const { t, locale } = useTranslate();

const categoryLabel = (key) => ({
    commodities: t('Materials & commodities'),
    fx_rates: t('Exchange rates'),
    oil_energy: t('Fuel & energy'),
    interest_rates: t('Interest rates'),
    custom: t('Custom'),
}[key] ?? key);

const frequencyLabel = (key) => ({
    daily: t('Daily'),
    weekly: t('Weekly'),
    monthly: t('Monthly'),
    quarterly: t('Quarterly'),
}[key] ?? key);

// ── filter ────────────────────────────────────────────────────────
const search = ref('');
const category = ref('all');

const shown = computed(() => props.series.filter((s) => (
    (category.value === 'all' || s.category === category.value)
    && (!search.value.trim() || s.name.toLowerCase().includes(search.value.trim().toLowerCase()))
)));

const categoriesPresent = computed(() => CATEGORY_KEYS.filter((k) => props.series.some((s) => s.category === k)));

const withData = computed(() => props.series.filter((s) => s.entry_count > 0).length);

// ── add / edit ────────────────────────────────────────────────────
const modalOpen = ref(false);
const editing = ref(null);

const form = useForm({
    name: '', category: 'commodities', frequency: 'monthly', unit: '', source: '', description: '', color: DEFAULT_SERIES_COLOUR,
});

function openAdd() {
    editing.value = null;
    form.reset();
    form.clearErrors();
    modalOpen.value = true;
}

function openEdit(s) {
    editing.value = s;
    form.name = s.name;
    form.category = s.category;
    form.frequency = s.frequency;
    form.unit = s.unit ?? '';
    form.source = s.source ?? '';
    form.description = s.description ?? '';
    form.color = s.color || DEFAULT_SERIES_COLOUR;
    form.clearErrors();
    modalOpen.value = true;
}

function submit() {
    const onSuccess = () => { modalOpen.value = false; };
    if (editing.value) {
        form.put(route('statistica.update', editing.value.id), { onSuccess, preserveScroll: true });
    } else {
        form.post(route('statistica.store'), { onSuccess });
    }
}

function destroy(s) {
    if (confirm(t('Delete ":name" and all its values? This cannot be undone.', { name: s.name }))) {
        form.delete(route('statistica.destroy', s.id), { preserveScroll: true });
    }
}

const trend = (s) => (s.change_pct === null ? 'flat' : s.change_pct > 0 ? 'up' : s.change_pct < 0 ? 'down' : 'flat');
</script>

<template>
    <Head :title="t('Statistica')" />

    <AppLayout>
        <template #header>
            <div class="mrp-header-row">
                <div>
                    <p class="mrp-header-eyebrow">{{ t('Settings') }}</p>
                    <h1 class="mrp-header-title">{{ t('Statistica') }}</h1>
                    <p class="mrp-header-sub">{{ t('The prices and rates your company follows — cement, steel, fuel, exchange rates. The prices you type here by hand are the ones a study uses.') }}</p>
                </div>
                <div class="st-actions">
                    <Link :href="route('statistica.compare')" class="mrp-btn mrp-btn--outline" data-test="to-compare">
                        <i class="ti ti-chart-line" aria-hidden="true"></i> {{ t('Compare') }}
                    </Link>
                    <Link :href="route('statistica.multivariate')" class="mrp-btn mrp-btn--outline" data-test="to-forecast">
                        <i class="ti ti-chart-dots" aria-hidden="true"></i> {{ t('Forecast') }}
                    </Link>
                    <button v-if="canEdit" type="button" class="mrp-btn mrp-btn--primary" data-test="add-series" @click="openAdd">
                        + {{ t('New series') }}
                    </button>
                </div>
            </div>
        </template>

        <div v-if="$page.props.flash?.success" class="mrp-alert mrp-alert--success" data-test="flash">
            <i class="ti ti-circle-check mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body"><p class="mrp-alert__message">{{ $page.props.flash.success }}</p></div>
        </div>

        <div v-if="series.length === 0" class="mrp-empty mrp-card" data-test="empty">
            <i class="ti ti-chart-line mrp-empty__icon" aria-hidden="true"></i>
            <p class="mrp-empty__title">{{ t('No series yet') }}</p>
            <p class="mrp-empty__sub">{{ canEdit ? t('Add a series such as "Reinforcement steel", then type or import its prices.') : t('Your company admin has not added any series yet.') }}</p>
            <button v-if="canEdit" type="button" class="mrp-btn mrp-btn--primary" style="margin-top: var(--space-4);" @click="openAdd">
                + {{ t('New series') }}
            </button>
        </div>

        <template v-else>
            <div class="st-toolbar">
                <div class="st-chips" role="group" :aria-label="t('Category')">
                    <button type="button" class="st-chip" :class="{ 'st-chip--on': category === 'all' }" :aria-pressed="category === 'all'" data-test="cat-all" @click="category = 'all'">
                        {{ t('All') }} <span class="st-chip__n">{{ series.length }}</span>
                    </button>
                    <button
                        v-for="k in categoriesPresent" :key="k" type="button" class="st-chip"
                        :class="{ 'st-chip--on': category === k }" :aria-pressed="category === k" :data-test="`cat-${k}`" @click="category = k"
                    >
                        {{ categoryLabel(k) }}
                    </button>
                </div>
                <input v-model="search" type="search" class="mrp-input st-search" :placeholder="t('Search a series')" data-test="search" />
            </div>

            <p class="mrp-body-sm mrp-muted st-count" data-test="count">
                {{ t(':n series, :m with values', { n: series.length, m: withData }) }}
            </p>

            <p v-if="shown.length === 0" class="mrp-muted" data-test="none-found">{{ t('No series match your search.') }}</p>

            <div class="st-grid">
                <article v-for="s in shown" :key="s.id" class="mrp-card st-card" :style="{ '--series': s.color }" data-test="series-card">
                    <header class="st-card__head">
                        <i class="st-dot" aria-hidden="true"></i>
                        <Link :href="route('statistica.show', s.id)" class="st-card__name">{{ s.name }}</Link>
                        <span class="st-badge">{{ categoryLabel(s.category) }}</span>
                    </header>

                    <div class="st-card__body">
                        <div>
                            <p class="st-card__value mrp-num" data-test="latest">
                                {{ s.latest_value !== null ? formatValue(s.latest_value) : '—' }}
                                <span v-if="s.unit && s.latest_value !== null" class="st-card__unit">{{ s.unit }}</span>
                            </p>
                            <p class="st-change" :class="`st-change--${trend(s)}`" data-test="change">
                                <i :class="trend(s) === 'up' ? 'ti ti-trending-up' : trend(s) === 'down' ? 'ti ti-trending-down' : 'ti ti-minus'" aria-hidden="true"></i>
                                {{ s.change_pct !== null ? formatPercent(s.change_pct) : t('No change yet') }}
                            </p>
                        </div>
                        <svg class="st-spark" viewBox="0 0 120 36" aria-hidden="true">
                            <path v-if="sparkPath(s.sparkline.map((p) => p.value)) !== ''" :d="sparkPath(s.sparkline.map((p) => p.value))" data-test="spark" />
                        </svg>
                    </div>

                    <footer class="st-card__foot">
                        <span class="mrp-body-sm mrp-muted">
                            {{ frequencyLabel(s.frequency) }} · {{ t(':n values', { n: s.entry_count }) }}
                            <template v-if="s.latest_date"> · {{ formatDate(s.latest_date, locale) }}</template>
                        </span>
                        <span v-if="canEdit" class="st-card__tools">
                            <button type="button" class="mrp-icon-btn" :title="t('Edit')" data-test="edit-series" @click="openEdit(s)"><i class="ti ti-pencil" aria-hidden="true"></i></button>
                            <button type="button" class="mrp-icon-btn mrp-icon-btn--danger" :title="t('Delete')" data-test="delete-series" @click="destroy(s)"><i class="ti ti-x" aria-hidden="true"></i></button>
                        </span>
                    </footer>
                </article>
            </div>
        </template>

        <SettingsModal :show="modalOpen" :title="editing ? t('Edit series') : t('New series')" wide @close="modalOpen = false">
            <div class="mrp-form-group">
                <label class="mrp-form-label">{{ t('Name') }} *</label>
                <input v-model="form.name" type="text" class="mrp-input" :placeholder="t('e.g. Reinforcement steel')" data-test="f-name" />
                <p v-if="form.errors.name" class="mrp-form-error">{{ form.errors.name }}</p>
            </div>
            <div class="st-two">
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Category') }} *</label>
                    <select v-model="form.category" class="mrp-input mrp-select" data-test="f-category">
                        <option v-for="k in CATEGORY_KEYS" :key="k" :value="k">{{ categoryLabel(k) }}</option>
                    </select>
                    <p v-if="form.errors.category" class="mrp-form-error">{{ form.errors.category }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('How often is it updated?') }} *</label>
                    <select v-model="form.frequency" class="mrp-input mrp-select" data-test="f-frequency">
                        <option v-for="k in FREQUENCY_KEYS" :key="k" :value="k">{{ frequencyLabel(k) }}</option>
                    </select>
                    <p v-if="form.errors.frequency" class="mrp-form-error">{{ form.errors.frequency }}</p>
                </div>
            </div>
            <div class="st-two">
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Unit') }}</label>
                    <input v-model="form.unit" type="text" class="mrp-input" :placeholder="t('e.g. EGP / ton')" data-test="f-unit" />
                    <p v-if="form.errors.unit" class="mrp-form-error">{{ form.errors.unit }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Source') }}</label>
                    <input v-model="form.source" type="text" class="mrp-input" :placeholder="t('e.g. Central statistics office')" data-test="f-source" />
                    <p v-if="form.errors.source" class="mrp-form-error">{{ form.errors.source }}</p>
                </div>
            </div>
            <div class="mrp-form-group">
                <label class="mrp-form-label">{{ t('Chart colour') }}</label>
                <div class="st-colours" role="radiogroup" :aria-label="t('Chart colour')">
                    <button
                        v-for="c in SERIES_COLOURS" :key="c" type="button" class="st-colour" :class="{ 'st-colour--on': form.color === c }"
                        role="radio" :aria-checked="form.color === c" :aria-label="c" :style="{ background: c }" data-test="f-colour" @click="form.color = c"
                    ></button>
                </div>
            </div>
            <div class="mrp-form-group" style="margin-bottom: 0;">
                <label class="mrp-form-label">{{ t('Notes') }}</label>
                <textarea v-model="form.description" class="mrp-input mrp-textarea" rows="2" data-test="f-description"></textarea>
                <p v-if="form.errors.description" class="mrp-form-error">{{ form.errors.description }}</p>
            </div>
            <template #footer>
                <button type="button" class="mrp-btn mrp-btn--outline" @click="modalOpen = false">{{ t('Cancel') }}</button>
                <button type="button" class="mrp-btn mrp-btn--primary" :disabled="form.processing" data-test="f-save" @click="submit">
                    {{ form.processing ? t('Saving…') : t('Save') }}
                </button>
            </template>
        </SettingsModal>
    </AppLayout>
</template>

<style scoped>
/* Only the tokens of the REVERO Blueprint design; the dot and line take the colour saved with each series. */
.st-actions { display: flex; gap: var(--space-2); flex-wrap: wrap; align-items: center; }
.st-toolbar { display: flex; gap: var(--space-3); align-items: center; justify-content: space-between; flex-wrap: wrap; margin-top: var(--space-4); }
.st-chips { display: flex; gap: var(--space-2); flex-wrap: wrap; }
.st-chip {
    display: inline-flex; align-items: center; gap: var(--space-2); cursor: pointer;
    padding: var(--space-1) var(--space-3); border-radius: var(--radius-pill);
    border: 1px solid var(--mrp-border-input); background: var(--mrp-surface); color: var(--mrp-text-secondary);
    font: inherit; font-size: var(--text-sm); font-weight: var(--fw-medium);
}
.st-chip:hover { background: var(--mrp-surface-hover); }
.st-chip--on { background: var(--mrp-primary); border-color: var(--mrp-primary); color: var(--mrp-text-on-primary); }
.st-chip__n { opacity: 0.8; }
.st-search { max-width: 260px; }
.st-count { margin: var(--space-3) 0; }

.st-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: var(--space-4); }
.st-card { --ca: var(--series); display: flex; flex-direction: column; gap: var(--space-3); }
.st-card__head { display: flex; align-items: flex-start; flex-wrap: wrap; gap: var(--space-2); }
.st-dot { flex: none; margin-top: 6px; width: 10px; height: 10px; border-radius: 50%; background: var(--series); }
.st-card__name { flex: 1; min-width: 0; font-weight: var(--fw-semibold); color: var(--mrp-text-primary); text-decoration: none; overflow-wrap: anywhere; }
.st-card__name:hover { color: var(--mrp-primary); }
.st-badge { flex: none; font-size: var(--text-xs); padding: 2px var(--space-2); border-radius: var(--radius-pill); background: var(--mrp-badge-bg); color: var(--mrp-badge-text); }
.st-card__body { display: flex; align-items: flex-end; justify-content: space-between; gap: var(--space-3); }
.st-card__value { margin: 0; display: flex; align-items: baseline; flex-wrap: wrap; column-gap: var(--space-2); font-size: var(--text-xl); font-weight: var(--fw-bold); }
.st-card__unit { white-space: nowrap; font-size: var(--text-sm); font-weight: var(--fw-regular); color: var(--mrp-text-muted); }
.st-change { margin: 0; display: inline-flex; align-items: center; gap: var(--space-1); font-size: var(--text-sm); font-weight: var(--fw-semibold); color: var(--mrp-text-muted); }
.st-change--up { color: var(--mrp-success); }
.st-change--down { color: var(--mrp-danger); }
.st-spark { flex: none; width: 120px; height: 36px; }
.st-spark path { fill: none; stroke: var(--series); stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
.st-card__foot { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); border-top: 1px solid var(--mrp-border-light); padding-top: var(--space-2); }
.st-card__tools { display: inline-flex; gap: var(--space-1); }

.st-two { display: grid; grid-template-columns: 1fr 1fr; gap: var(--space-4); }
@media (max-width: 560px) { .st-two { grid-template-columns: 1fr; } }
.st-colours { display: flex; gap: var(--space-2); flex-wrap: wrap; }
.st-colour { width: 28px; height: 28px; border-radius: 50%; cursor: pointer; border: 2px solid var(--mrp-surface); box-shadow: 0 0 0 1px var(--mrp-border-input); padding: 0; }
.st-colour--on { box-shadow: 0 0 0 2px var(--mrp-primary); }
.st-colour:focus-visible { outline: 2px solid var(--mrp-border-focus); outline-offset: 2px; }
</style>
