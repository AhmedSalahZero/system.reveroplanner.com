<script setup>
/**
 * Projects/PriceCards/Form.vue
 *
 * One shared form for both Create (a matched signature with no card
 * yet) and Edit (an existing card) — `priceCard` is null on Create.
 * The signature itself (Unit Name / Floor Type / Type / Saleable
 * Area) is never editable here — it's fixed at the moment a card is
 * created from a match, shown read-only as page context.
 *
 * The one real decision on this page is the 3-way Pricing
 * Methodology toggle (Cost-Plus / Margin-on-Price / Direct) — a
 * single choice, not Calculated-vs-Direct with a nested toggle
 * underneath, confirmed explicitly in the design discussion. Every
 * input recalculates the "Price Breakdown" receipt live, mirroring
 * PriceCardEngine server-side exactly (same formulas, same rounding)
 * so what's shown while typing never drifts from what gets saved.
 *
 * Unique Price and the four add-on prices (Garden/Parking/Storage/
 * Other) are always derived off STANDARD price, never Unique price —
 * confirmed explicitly. Add-on rates live here on the card; the
 * actual sqm areas live on each matched unit row and get multiplied
 * in downstream (Sales Projections), not on this page.
 */
import { computed } from 'vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import FormattedNumberInput from '@/Components/FormattedNumberInput.vue';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    project: { type: Object, required: true },
    priceCard: { type: Object, default: null },
    signature: { type: Object, required: true },
    coverage: { type: Object, default: () => ({ building_count: 0, total_units: 0 }) },
    sectionStatus: { type: Object, default: () => ({}) },
});

const { t } = useTranslate();

const isEdit = computed(() => !!props.priceCard);

const TYPE_LABELS = {
    residential: 'Residential', commercial: 'Commercial',
    administrative: 'Administrative', medical: 'Medical',
};

const METHODS = [
    ['cost_plus', 'Cost-Plus'],
    ['margin_on_price', 'Margin-on-Price'],
    ['direct', 'Direct'],
];

const form = useForm({
    unit_name: props.signature.unit_name,
    floor_type_id: props.signature.floor_type_id,
    project_type: props.signature.project_type,
    saleable_area_sqm: props.signature.saleable_area_sqm,
    selling_structure: props.signature.selling_structure,

    pricing_method: props.priceCard?.pricing_method ?? 'cost_plus',
    construction_cost_per_sqm: props.priceCard?.construction_cost_per_sqm ?? null,
    marketing_percent: props.priceCard?.marketing_percent ?? null,
    sales_percent: props.priceCard?.sales_percent ?? null,
    admin_percent: props.priceCard?.admin_percent ?? null,
    markup_percent: props.priceCard?.markup_percent ?? null,
    margin_percent: props.priceCard?.margin_percent ?? null,
    tax_adjust_margin: props.priceCard?.tax_adjust_margin ?? false,
    manual_price_per_sqm: props.priceCard?.manual_price_per_sqm ?? null,

    unique_rate_percent: props.priceCard?.unique_rate_percent ?? null,
    garden_percent: props.priceCard?.garden_percent ?? null,
    parking_percent: props.priceCard?.parking_percent ?? null,
    storage_percent: props.priceCard?.storage_percent ?? null,
    other_percent: props.priceCard?.other_percent ?? null,
    market_price_per_sqm: props.priceCard?.market_price_per_sqm ?? null,
});

// ── Live math — mirrors PriceCardEngine exactly ────────────────
function n(v) { return Number(v) || 0; }
function round2(v) { return Math.round(v * 100) / 100; }

const costPlus = computed(() => {
    const cost = n(form.construction_cost_per_sqm);
    const marketingAmount = round2(cost * n(form.marketing_percent) / 100);
    const salesAmount = round2(cost * n(form.sales_percent) / 100);
    const adminAmount = round2(cost * n(form.admin_percent) / 100);
    const totalCost = round2(cost + marketingAmount + salesAmount + adminAmount);
    const markupAmount = round2(totalCost * n(form.markup_percent) / 100);
    const standardPrice = round2(totalCost + markupAmount);
    return { marketingAmount, salesAmount, adminAmount, totalCost, markupAmount, standardPrice };
});

const marginOnPrice = computed(() => {
    const cost = n(form.construction_cost_per_sqm);
    const taxRate = n(props.project.corporate_tax_rate);
    const rawMargin = n(form.margin_percent);
    const adjustedMargin = (form.tax_adjust_margin && taxRate < 100)
        ? Math.round((rawMargin / (1 - taxRate / 100)) * 10000) / 10000
        : rawMargin;
    const denominator = 1 - (n(form.marketing_percent) + n(form.sales_percent) + n(form.admin_percent) + adjustedMargin) / 100;
    const standardPrice = denominator > 0 ? round2(cost / denominator) : 0;
    return { adjustedMargin, denominator, standardPrice };
});

const standardPricePerSqm = computed(() => {
    if (form.pricing_method === 'cost_plus') return costPlus.value.standardPrice;
    if (form.pricing_method === 'margin_on_price') return marginOnPrice.value.standardPrice;
    return n(form.manual_price_per_sqm);
});

const uniquePricePerSqm = computed(() => round2(standardPricePerSqm.value * (1 + n(form.unique_rate_percent) / 100)));

function addonPricePerSqm(percent) {
    return round2(standardPricePerSqm.value * n(percent) / 100);
}

const variancePercent = computed(() => {
    if (!form.market_price_per_sqm || !standardPricePerSqm.value) return null;
    return round2((n(form.market_price_per_sqm) / standardPricePerSqm.value - 1) * 100);
});

function submit() {
    if (isEdit.value) {
        form.put(route('projects.price-cards.update', [props.project.id, props.priceCard.id]));
    } else {
        form.post(route('projects.price-cards.store', props.project.id));
    }
}

function destroy() {
    if (confirm(t('Delete this price card? This unit type will show as "Not priced yet" again.'))) {
        router.delete(route('projects.price-cards.destroy', [props.project.id, props.priceCard.id]));
    }
}
</script>

<template>
    <Head :title="t('Price Card')" />

    <AppLayout>
        <template #header>
            <Link :href="route('projects.price-cards.index', project.id)" class="mrp-header-back">
                ← {{ t('Price Cards') }}
            </Link>
            <h1 class="mrp-header-title">{{ signature.unit_name }}</h1>
            <p class="mrp-header-sub">
                <span class="mrp-badge mrp-badge--info" style="margin-inline-end: var(--space-2);">{{ t(TYPE_LABELS[signature.project_type] ?? signature.project_type) }}</span>
                <span v-if="signature.floor_type_name" class="mrp-badge mrp-badge--primary" style="margin-inline-end: var(--space-2);">{{ signature.floor_type_name }}</span>
                <span v-else class="mrp-badge mrp-badge--primary" style="margin-inline-end: var(--space-2);">{{ t('Whole Building') }}</span>
                {{ signature.saleable_area_sqm.toLocaleString('en-US') }} m² ·
                {{ t('Found in :buildings buildings · :units units', { buildings: coverage.building_count, units: coverage.total_units }) }}
            </p>
        </template>

        <ProjectNav :project="project" active="price_cards" :section-status="sectionStatus" />

        <div class="mrp-kpi-row-4">
            <div class="mrp-card" style="padding: var(--space-3) var(--space-4);">
                <p class="mrp-body-sm mrp-muted" style="margin: 0;">{{ t('Standard Price/m²') }}</p>
                <p class="mrp-num" style="font-size: 18px; font-weight: 600; margin: 0; color: var(--mrp-primary);">{{ standardPricePerSqm.toLocaleString('en-US') }} {{ project.currency }}</p>
            </div>
            <div class="mrp-card" style="padding: var(--space-3) var(--space-4);">
                <p class="mrp-body-sm mrp-muted" style="margin: 0;">{{ t('Unique Price/m²') }}</p>
                <p class="mrp-num" style="font-size: 18px; font-weight: 600; margin: 0;">{{ uniquePricePerSqm.toLocaleString('en-US') }} {{ project.currency }}</p>
            </div>
            <div class="mrp-card" style="padding: var(--space-3) var(--space-4);">
                <p class="mrp-body-sm mrp-muted" style="margin: 0;">{{ t('Market Price/m²') }}</p>
                <p class="mrp-num" style="font-size: 18px; font-weight: 600; margin: 0;">{{ form.market_price_per_sqm ? form.market_price_per_sqm.toLocaleString('en-US') + ' ' + project.currency : '—' }}</p>
            </div>
            <div class="mrp-card" style="padding: var(--space-3) var(--space-4);">
                <p class="mrp-body-sm mrp-muted" style="margin: 0;">{{ t('Variance') }}</p>
                <p class="mrp-num" style="font-size: 18px; font-weight: 600; margin: 0;" :style="variancePercent === null ? '' : (variancePercent >= 0 ? 'color: var(--mrp-success, #22a06b);' : 'color: var(--mrp-danger);')">
                    {{ variancePercent === null ? '—' : (variancePercent >= 0 ? '+' : '') + variancePercent + '%' }}
                </p>
            </div>
        </div>

        <!-- ── Pricing Methodology — one choice, page reshapes below ── -->
        <div class="mrp-card mrp-form-section" style="margin-top: var(--space-5);">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon"><i class="ti ti-calculator" aria-hidden="true"></i></span>
                <p class="mrp-form-section__title">{{ t('Pricing Methodology') }}</p>
            </div>
            <div style="display: flex; gap: var(--space-2); flex-wrap: wrap;">
                <label
                    v-for="m in METHODS" :key="m[0]"
                    class="mrp-btn" :class="form.pricing_method === m[0] ? 'mrp-btn--primary' : 'mrp-btn--outline'"
                    style="cursor: pointer;"
                >
                    <input type="radio" :value="m[0]" v-model="form.pricing_method" style="display: none;" />
                    {{ t(m[1]) }}
                </label>
            </div>
        </div>

        <!-- ── Cost-Plus / Margin-on-Price: inputs + live breakdown ── -->
        <div v-if="form.pricing_method !== 'direct'" style="display: grid; grid-template-columns: 1.1fr 0.9fr; gap: var(--space-4); margin-top: var(--space-4); align-items: start;">
            <div class="mrp-card mrp-form-section">
                <div class="mrp-form-section__header">
                    <span class="mrp-form-section__icon mrp-form-section__icon--green"><i class="ti ti-building-factory-2" aria-hidden="true"></i></span>
                    <p class="mrp-form-section__title">{{ t(form.pricing_method === 'cost_plus' ? 'Cost-Plus Inputs' : 'Margin-on-Price Inputs') }}</p>
                </div>
                <div class="mrp-form-grid-2">
                    <div class="mrp-form-group">
                        <label class="mrp-form-label">{{ t('Construction Cost/m²') }} *</label>
                        <FormattedNumberInput v-model="form.construction_cost_per_sqm" placeholder="8,000" />
                        <p v-if="form.errors.construction_cost_per_sqm" class="mrp-form-error">{{ form.errors.construction_cost_per_sqm }}</p>
                    </div>
                    <div></div>
                    <div class="mrp-form-group">
                        <label class="mrp-form-label">{{ t('Marketing %') }} <span class="mrp-muted">{{ t(form.pricing_method === 'cost_plus' ? '(of cost)' : '(of price)') }}</span></label>
                        <input v-model.number="form.marketing_percent" type="number" step="0.01" min="0" max="100" class="mrp-input" />
                        <p v-if="form.errors.marketing_percent" class="mrp-form-error">{{ form.errors.marketing_percent }}</p>
                    </div>
                    <div class="mrp-form-group">
                        <label class="mrp-form-label">{{ t('Sales %') }} <span class="mrp-muted">{{ t(form.pricing_method === 'cost_plus' ? '(of cost)' : '(of price)') }}</span></label>
                        <input v-model.number="form.sales_percent" type="number" step="0.01" min="0" max="100" class="mrp-input" />
                        <p v-if="form.errors.sales_percent" class="mrp-form-error">{{ form.errors.sales_percent }}</p>
                    </div>
                    <div class="mrp-form-group">
                        <label class="mrp-form-label">{{ t('Admin %') }} <span class="mrp-muted">{{ t(form.pricing_method === 'cost_plus' ? '(of cost)' : '(of price)') }}</span></label>
                        <input v-model.number="form.admin_percent" type="number" step="0.01" min="0" max="100" class="mrp-input" />
                        <p v-if="form.errors.admin_percent" class="mrp-form-error">{{ form.errors.admin_percent }}</p>
                    </div>

                    <template v-if="form.pricing_method === 'cost_plus'">
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Markup %') }} <span class="mrp-muted">{{ t('(of total cost)') }}</span></label>
                            <input v-model.number="form.markup_percent" type="number" step="0.01" min="0" class="mrp-input" />
                            <p v-if="form.errors.markup_percent" class="mrp-form-error">{{ form.errors.markup_percent }}</p>
                        </div>
                    </template>
                    <template v-else>
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Margin %') }} <span class="mrp-muted">{{ t('(of price)') }}</span></label>
                            <input v-model.number="form.margin_percent" type="number" step="0.01" min="0" max="100" class="mrp-input" />
                            <p v-if="form.errors.margin_percent" class="mrp-form-error">{{ form.errors.margin_percent }}</p>
                        </div>
                        <div class="mrp-form-group" style="align-self: end;">
                            <label style="display: flex; align-items: center; gap: var(--space-2); cursor: pointer;">
                                <input type="checkbox" v-model="form.tax_adjust_margin" />
                                <span class="mrp-body-sm">{{ t('Adjust for corporate tax') }} <span class="mrp-muted">({{ project.corporate_tax_rate ?? 0 }}%, {{ t('from Study Info') }})</span></span>
                            </label>
                        </div>
                    </template>
                </div>
            </div>

            <!-- ── Live receipt ── -->
            <div class="mrp-card" style="padding: var(--space-4);">
                <p class="mrp-body-sm mrp-muted" style="margin: 0 0 var(--space-3); font-weight: var(--fw-semibold);">{{ t('Price Breakdown') }}</p>

                <template v-if="form.pricing_method === 'cost_plus'">
                    <div style="display: flex; justify-content: space-between; padding: 4px 0;"><span class="mrp-body-sm">{{ t('Construction Cost/m²') }}</span><span class="mrp-num">{{ n(form.construction_cost_per_sqm).toLocaleString('en-US') }}</span></div>
                    <div style="display: flex; justify-content: space-between; padding: 4px 0;"><span class="mrp-body-sm mrp-muted">+ {{ t('Marketing') }} ({{ n(form.marketing_percent) }}%)</span><span class="mrp-num mrp-muted">{{ costPlus.marketingAmount.toLocaleString('en-US') }}</span></div>
                    <div style="display: flex; justify-content: space-between; padding: 4px 0;"><span class="mrp-body-sm mrp-muted">+ {{ t('Sales') }} ({{ n(form.sales_percent) }}%)</span><span class="mrp-num mrp-muted">{{ costPlus.salesAmount.toLocaleString('en-US') }}</span></div>
                    <div style="display: flex; justify-content: space-between; padding: 4px 0;"><span class="mrp-body-sm mrp-muted">+ {{ t('Admin') }} ({{ n(form.admin_percent) }}%)</span><span class="mrp-num mrp-muted">{{ costPlus.adminAmount.toLocaleString('en-US') }}</span></div>
                    <div style="display: flex; justify-content: space-between; padding: 6px 0; border-top: 1px solid var(--mrp-border-light); margin-top: 4px;"><span class="mrp-body-sm" style="font-weight: 600;">{{ t('Total Cost') }}</span><span class="mrp-num" style="font-weight: 600;">{{ costPlus.totalCost.toLocaleString('en-US') }}</span></div>
                    <div style="display: flex; justify-content: space-between; padding: 4px 0;"><span class="mrp-body-sm mrp-muted">+ {{ t('Markup') }} ({{ n(form.markup_percent) }}%)</span><span class="mrp-num mrp-muted">{{ costPlus.markupAmount.toLocaleString('en-US') }}</span></div>
                </template>

                <template v-else>
                    <div style="display: flex; justify-content: space-between; padding: 4px 0;"><span class="mrp-body-sm">{{ t('Construction Cost/m²') }}</span><span class="mrp-num">{{ n(form.construction_cost_per_sqm).toLocaleString('en-US') }}</span></div>
                    <div style="display: flex; justify-content: space-between; padding: 4px 0;"><span class="mrp-body-sm mrp-muted">{{ t('Marketing') }} ({{ n(form.marketing_percent) }}% {{ t('of price') }})</span></div>
                    <div style="display: flex; justify-content: space-between; padding: 4px 0;"><span class="mrp-body-sm mrp-muted">{{ t('Sales') }} ({{ n(form.sales_percent) }}% {{ t('of price') }})</span></div>
                    <div style="display: flex; justify-content: space-between; padding: 4px 0;"><span class="mrp-body-sm mrp-muted">{{ t('Admin') }} ({{ n(form.admin_percent) }}% {{ t('of price') }})</span></div>
                    <div style="display: flex; justify-content: space-between; padding: 4px 0;">
                        <span class="mrp-body-sm mrp-muted">
                            {{ t('Margin') }} ({{ n(form.margin_percent) }}%<template v-if="form.tax_adjust_margin"> → {{ t('adjusted') }} {{ marginOnPrice.adjustedMargin }}%</template> {{ t('of price') }})
                        </span>
                    </div>
                </template>

                <div style="display: flex; justify-content: space-between; padding: 8px 0; border-top: 2px solid var(--mrp-border); margin-top: 6px;">
                    <span style="font-weight: 700;">{{ t('Standard Price/m²') }}</span>
                    <span class="mrp-num" style="font-weight: 700; color: var(--mrp-primary);">{{ standardPricePerSqm.toLocaleString('en-US') }}</span>
                </div>
            </div>
        </div>

        <!-- ── Direct: single input, no breakdown ── -->
        <div v-else class="mrp-card mrp-form-section" style="margin-top: var(--space-4);">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon mrp-form-section__icon--green"><i class="ti ti-cash" aria-hidden="true"></i></span>
                <p class="mrp-form-section__title">{{ t('Direct Price') }}</p>
            </div>
            <div class="mrp-form-grid-2">
                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Manual Price/m²') }} *</label>
                    <FormattedNumberInput v-model="form.manual_price_per_sqm" placeholder="12,000" />
                    <p v-if="form.errors.manual_price_per_sqm" class="mrp-form-error">{{ form.errors.manual_price_per_sqm }}</p>
                </div>
            </div>
        </div>

        <!-- ── Unique Price (preview) ── -->
        <div class="mrp-card mrp-form-section" style="margin-top: var(--space-4);">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon"><i class="ti ti-sparkles" aria-hidden="true"></i></span>
                <p class="mrp-form-section__title">{{ t('Unique Price') }}</p>
            </div>
            <div class="mrp-form-grid-2">
                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Unique Rate %') }}</label>
                    <input v-model.number="form.unique_rate_percent" type="number" step="0.01" class="mrp-input" placeholder="7" />
                    <p v-if="form.errors.unique_rate_percent" class="mrp-form-error">{{ form.errors.unique_rate_percent }}</p>
                </div>
                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Unique Price/m²') }} <span class="mrp-muted">({{ t('preview') }})</span></label>
                    <div class="mrp-input" style="background: var(--mrp-surface-alt); color: var(--mrp-text-secondary);">{{ uniquePricePerSqm.toLocaleString('en-US') }} {{ project.currency }}</div>
                </div>
            </div>
            <p class="mrp-body-sm mrp-muted" style="margin: var(--space-3) 0 0;">
                {{ t('For reference only — actual revenue always uses each unit\'s own stored Uniqueness Price % from Building Composition, applied against the Standard Price above.') }}
            </p>
        </div>

        <!-- ── Add-ons — always off Standard Price ── -->
        <div class="mrp-card mrp-form-section" style="margin-top: var(--space-4);">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon"><i class="ti ti-plus" aria-hidden="true"></i></span>
                <p class="mrp-form-section__title">{{ t('Add-ons') }}</p>
            </div>
            <p class="mrp-body-sm mrp-muted" style="margin: -8px 0 var(--space-4);">
                {{ t('Each rate is a % of Standard Price/m² — e.g. a 5% Garden rate on a 10,000/m² unit prices the garden at 500/m².') }}
            </p>
            <div class="mrp-form-grid-4">
                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Garden %') }}</label>
                    <input v-model.number="form.garden_percent" type="number" step="0.01" min="0" max="100" class="mrp-input" />
                    <p v-if="form.errors.garden_percent" class="mrp-form-error">{{ form.errors.garden_percent }}</p>
                    <p class="mrp-body-sm mrp-muted" style="margin-top: var(--space-1);">→ {{ addonPricePerSqm(form.garden_percent).toLocaleString('en-US') }}/m²</p>
                </div>
                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Parking %') }}</label>
                    <input v-model.number="form.parking_percent" type="number" step="0.01" min="0" max="100" class="mrp-input" />
                    <p v-if="form.errors.parking_percent" class="mrp-form-error">{{ form.errors.parking_percent }}</p>
                    <p class="mrp-body-sm mrp-muted" style="margin-top: var(--space-1);">→ {{ addonPricePerSqm(form.parking_percent).toLocaleString('en-US') }}/m²</p>
                </div>
                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Storage %') }}</label>
                    <input v-model.number="form.storage_percent" type="number" step="0.01" min="0" max="100" class="mrp-input" />
                    <p v-if="form.errors.storage_percent" class="mrp-form-error">{{ form.errors.storage_percent }}</p>
                    <p class="mrp-body-sm mrp-muted" style="margin-top: var(--space-1);">→ {{ addonPricePerSqm(form.storage_percent).toLocaleString('en-US') }}/m²</p>
                </div>
                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Other %') }}</label>
                    <input v-model.number="form.other_percent" type="number" step="0.01" min="0" max="100" class="mrp-input" />
                    <p v-if="form.errors.other_percent" class="mrp-form-error">{{ form.errors.other_percent }}</p>
                    <p class="mrp-body-sm mrp-muted" style="margin-top: var(--space-1);">→ {{ addonPricePerSqm(form.other_percent).toLocaleString('en-US') }}/m²</p>
                </div>
            </div>
        </div>

        <!-- ── Market Comparison (optional) ── -->
        <div class="mrp-card mrp-form-section" style="margin-top: var(--space-4);">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon"><i class="ti ti-chart-bar" aria-hidden="true"></i></span>
                <p class="mrp-form-section__title">{{ t('Market Comparison') }} <span class="mrp-muted">({{ t('Optional') }})</span></p>
            </div>
            <div class="mrp-form-grid-2">
                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Market Price/m²') }}</label>
                    <FormattedNumberInput v-model="form.market_price_per_sqm" placeholder="13,000" />
                    <p v-if="form.errors.market_price_per_sqm" class="mrp-form-error">{{ form.errors.market_price_per_sqm }}</p>
                </div>
                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Variance %') }}</label>
                    <div class="mrp-input" style="background: var(--mrp-surface-alt); color: var(--mrp-text-secondary);">
                        {{ variancePercent === null ? '—' : (variancePercent >= 0 ? '+' : '') + variancePercent + '%' }}
                    </div>
                </div>
            </div>
        </div>

        <div style="display: flex; justify-content: space-between; margin-top: var(--space-5); margin-bottom: var(--space-6);">
            <button v-if="isEdit" type="button" class="mrp-btn mrp-btn--outline mrp-btn--danger" @click="destroy">
                <i class="ti ti-trash" aria-hidden="true"></i> {{ t('Delete Price Card') }}
            </button>
            <div v-else></div>
            <button type="button" class="mrp-btn mrp-btn--primary" :disabled="form.processing" @click="submit">
                {{ form.processing ? t('Saving…') : t('Save Price Card') }}
            </button>
        </div>
    </AppLayout>
</template>
