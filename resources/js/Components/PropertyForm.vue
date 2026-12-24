<script setup>
/**
 * PropertyForm.vue — THE property form.
 *
 * One form for a property wherever it lives: the Property Bank, a single /
 * multi-building study, and a phase of a compound. The three pages are thin
 * wrappers (header, navigation, where to save); every card, every rule and every
 * word on screen comes from here, so a property looks and behaves the same
 * whether it is created in the bank or directly in a project.
 *
 *  - A property has one or more uses (Residential, Commercial …); at least one.
 *  - A floor starts with all the property's uses and can drop some (at least one stays);
 *    it can never add a use the property does not have.
 *  - A unit has a use (from its floor), a Type of that use (Apartment, Shop …) and
 *    an optional Position (Front / Back / Side / Front-Corner).
 *  - A floor's units can never hold more saleable area than the floor can supply.
 *  - In a study the form also has Count (identical buildings) and the uniqueness price;
 *    in the bank it does not.
 *
 * The plot area stays: plot x permitted construction % = footprint, and the
 * footprint is what the building area is built from.
 */
import { computed, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import axios from 'axios';
import SettingsModal from '@/Components/SettingsModal.vue';
import { showErrors } from '@/Utils/showErrors';
import { useTranslate } from '@/composables/useTranslate';
import { USE_LABELS, POSITION_LABELS, blankUnit, blankFloor, normaliseProperty, toggleUse, toggleFloorUse, syncToPropertyUses, footprintOf, floorBua, floorSaleable, unitSaleable, floorUnitsTotal, floorUnitCount, floorRemaining, floorOver, typeOptionsFor } from '@/Utils/property';
import { problemText } from '@/Utils/serverProblem';

const props = defineProps({
    initial: { type: Object, required: true },
    mode: { type: String, default: 'project' },           // 'bank' | 'project'
    categories: { type: Array, required: true },          // the uses this property may have
    floorTypes: { type: Array, required: true },          // [{ id, name }]
    positions: { type: Array, required: true },
    propertyTypesByCategory: { type: Object, required: true },
    submitUrl: { type: String, required: true },
    version: { type: String, default: undefined },
    wholeKey: { type: String, default: 'building_unit' }, // key the server expects for the whole-building unit
    submitLabel: { type: String, default: '' },
});

const { t } = useTranslate();
const isProject = computed(() => props.mode === 'project');

const floorTypeOptions = ref([...props.floorTypes]);

// What was saved when this page was opened. A refused save brings newer props, so it is not read from them later.
const opened = props.version;
const form = useForm(normaliseProperty(props.initial, props.categories));
syncToPropertyUses(form);

const expanded = ref(form.floors.map(() => false));

function toggleExpanded(i) { expanded.value[i] = !expanded.value[i]; }

function addFloorRow() {
    form.floors.push(blankFloor(form.categories));
    expanded.value.push(true);
}
function removeFloorRow(i) {
    form.floors.splice(i, 1);
    expanded.value.splice(i, 1);
}
function addUnitRow(fi) { form.floors[fi].units.push(blankUnit(form.floors[fi].categories)); }
function removeUnitRow(fi, ui) { form.floors[fi].units.splice(ui, 1); }

function onUnitUseChange(unit) {
    if (!typeOptionsFor(props.propertyTypesByCategory, unit.category).some((o) => o.id === unit.property_type_id)) {
        unit.property_type_id = null;
    }
}

// ── live figures ──
const copies = computed(() => (isProject.value ? (Number(form.count) || 1) : 1));
const footprint = computed(() => footprintOf(form));
const totalPlot = computed(() => Math.round((form.plot_area_sqm || 0) * copies.value * 100) / 100);
const totalFootprint = computed(() => Math.round(footprint.value * copies.value * 100) / 100);

const totalBua = computed(() => form.floors.reduce((s, r) => s + floorBua(footprint.value, r), 0) * copies.value);
const perBuildingSaleable = computed(() => form.floors.reduce((s, r) => s + floorSaleable(footprint.value, r), 0));
const totalSaleableEstimate = computed(() => perBuildingSaleable.value * copies.value);
const totalUnitsSaleable = computed(() => {
    if (form.selling_structure === 'whole_building') return Math.round(copies.value * (form.whole_unit.saleable_area_sqm || 0) * 100) / 100;
    return form.floors.reduce((s, r) => s + floorUnitsTotal(r) * (Number(r.count) || 1), 0) * copies.value;
});
const totalUnitCount = computed(() => {
    if (form.selling_structure === 'whole_building') return copies.value;
    return form.floors.reduce((s, r) => s + floorUnitCount(r) * (Number(r.count) || 1), 0) * copies.value;
});

function recalculateWholeUnitArea() { form.whole_unit.saleable_area_sqm = perBuildingSaleable.value; }

function floorTypeName(id) {
    return floorTypeOptions.value.find((ft) => ft.id === id)?.name ?? t('Select a floor type');
}
const fmt = (n) => Number(n || 0).toLocaleString('en-US');

// ── "+ Add New Floor Type" without leaving the page ──
const newTypeOpen = ref(false);
const newTypeForm = useForm({ name: '' });
const pendingRow = ref(null);
function openNewType(i) {
    pendingRow.value = i;
    newTypeForm.reset();
    newTypeForm.clearErrors();
    newTypeOpen.value = true;
}
async function submitNewType() {
    try {
        const res = await axios.post(route('floor-types.quick-create'), { name: newTypeForm.name });
        floorTypeOptions.value.push(res.data.type);
        if (pendingRow.value !== null) form.floors[pendingRow.value].floor_type_id = res.data.type.id;
        newTypeOpen.value = false;
    } catch (e) {
        newTypeForm.errors = e.response?.data?.errors ?? { name: problemText(e, t) };
    }
}

// ── save ──
const errorList = computed(() => Object.entries(form.errors).filter(([k]) => k !== 'permit').map(([, v]) => v));

function submit(confirmed = false) {
    form.transform((d) => {
        const { whole_unit, ...rest } = d;
        if (!isProject.value) delete rest.count;
        return { version: opened, ...rest, [props.wholeKey]: whole_unit, ...(confirmed === true ? { confirm_removal: true } : {}) };
    }).put(props.submitUrl, {
        ...showErrors,
        // a unit type with prices, sales or rent typed for it is about to be removed: ask first
        onError: (errors) => {
            if (errors.links_in_use && confirmed !== true && window.confirm(errors.links_in_use)) submit(true);
            else showErrors.onError();
        },
    });
}
</script>

<template>
    <div data-test="property-form">
        <div v-if="form.errors.permit" class="mrp-card" data-test="permit-error" style="border: 1px solid var(--mrp-danger); background: color-mix(in srgb, var(--mrp-danger) 8%, transparent); margin-bottom: var(--space-4);">
            <p class="mrp-body" style="margin: 0; color: var(--mrp-danger); font-weight: 600;">
                <i class="ti ti-alert-triangle" aria-hidden="true"></i> {{ t('Over the Land Use permit') }}
            </p>
            <p class="mrp-body" style="margin: var(--space-1) 0 0; color: var(--mrp-text-primary);">{{ form.errors.permit }}</p>
        </div>

        <!-- 1. the property -->
        <div class="mrp-card">
            <div class="mrp-form-group">
                <label class="mrp-form-label">{{ t('Property Name') }} *</label>
                <input v-model="form.name" type="text" class="mrp-input" style="max-width: 420px;" data-test="name" />
                <p v-if="form.errors.name" class="mrp-form-error">{{ form.errors.name }}</p>
            </div>

            <div class="mrp-form-group">
                <label class="mrp-form-label">{{ t('Property Category') }} *</label>
                <div style="display: flex; gap: var(--space-2); flex-wrap: wrap;" data-test="uses">
                    <button
                        v-for="cat in categories" :key="cat" type="button" :data-test="`use-${cat}`"
                        class="mrp-btn" :class="form.categories.includes(cat) ? 'mrp-btn--primary' : 'mrp-btn--outline'"
                        :aria-pressed="form.categories.includes(cat)"
                        style="padding: 6px 12px; font-size: 13px;"
                        @click="toggleUse(form, cat)"
                    >
                        {{ t(USE_LABELS[cat]) }}
                    </button>
                </div>
                <p class="mrp-body-sm" style="margin: var(--space-1) 0 0; color: var(--mrp-text-secondary);">{{ t('Floors and units can only use the categories you pick here.') }}</p>
                <p v-if="form.errors.categories" class="mrp-form-error">{{ form.errors.categories }}</p>
            </div>

            <div class="mrp-form-grid-4">
                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Land Plot Area (m²)') }} *</label>
                    <input v-model.number="form.plot_area_sqm" type="number" step="0.01" min="0.01" class="mrp-input" data-test="plot" />
                    <p v-if="form.errors.plot_area_sqm" class="mrp-form-error">{{ form.errors.plot_area_sqm }}</p>
                </div>
                <div v-if="isProject" class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Count') }} *</label>
                    <input v-model.number="form.count" type="number" min="1" class="mrp-input" data-test="count" />
                    <p class="mrp-body-sm" style="margin: var(--space-1) 0 0; color: var(--mrp-text-secondary);">{{ t('How many identical buildings this row represents.') }}</p>
                    <p v-if="form.errors.count" class="mrp-form-error">{{ form.errors.count }}</p>
                </div>
                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Permitted Construction %') }} *</label>
                    <input v-model.number="form.permitted_construction_percent" type="number" step="0.01" min="0.01" max="100" class="mrp-input" data-test="percent" />
                    <p v-if="form.errors.permitted_construction_percent" class="mrp-form-error">{{ form.errors.permitted_construction_percent }}</p>
                </div>
                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Property Footprint Area') }} <span style="color: var(--mrp-text-secondary);">({{ t('auto') }})</span></label>
                    <div class="mrp-input" style="background: var(--mrp-surface-alt); color: var(--mrp-primary); font-weight: 600;" data-test="footprint">{{ fmt(footprint) }} m²</div>
                </div>
                <div v-if="isProject" class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Total Plot Area') }} <span style="color: var(--mrp-text-secondary);">({{ t('auto') }})</span></label>
                    <div class="mrp-input" style="background: var(--mrp-surface-alt); color: var(--mrp-text-primary);" data-test="total-plot">{{ fmt(totalPlot) }} m²</div>
                </div>
                <div v-if="isProject" class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Total Construction Area') }} <span style="color: var(--mrp-text-secondary);">({{ t('auto') }})</span></label>
                    <div class="mrp-input" style="background: var(--mrp-surface-alt); color: var(--mrp-primary); font-weight: 600;" data-test="total-footprint">{{ fmt(totalFootprint) }} m²</div>
                </div>
            </div>

            <div class="mrp-form-group" style="margin-top: var(--space-4); margin-bottom: 0;">
                <label class="mrp-form-label">{{ t('Selling Structure') }} *</label>
                <p class="mrp-body-sm" style="margin: 0 0 var(--space-2); color: var(--mrp-text-secondary);">
                    {{ t('A tower\'s floors are separate sales boundaries. A villa is sold as one whole unit, even though it still has multiple floors for construction costing.') }}
                </p>
                <div style="display: flex; gap: var(--space-2); flex-wrap: wrap;">
                    <label class="mrp-btn" :class="form.selling_structure === 'per_floor' ? 'mrp-btn--primary' : 'mrp-btn--outline'" style="cursor: pointer;" data-test="structure-per_floor">
                        <input v-model="form.selling_structure" type="radio" value="per_floor" style="display: none;" />
                        {{ t('Multiple Units per Floor') }}
                    </label>
                    <label class="mrp-btn" :class="form.selling_structure === 'whole_building' ? 'mrp-btn--primary' : 'mrp-btn--outline'" style="cursor: pointer;" data-test="structure-whole_building">
                        <input v-model="form.selling_structure" type="radio" value="whole_building" style="display: none;" />
                        {{ t('Whole Building is One Unit') }}
                    </label>
                </div>
            </div>
        </div>

        <!-- 2. the totals -->
        <div class="mrp-kpi-row-4" style="margin-top: var(--space-4);">
            <div class="mrp-card" style="padding: var(--space-3) var(--space-4);">
                <p class="mrp-body-sm" style="margin: 0; color: var(--mrp-text-secondary);">{{ t('Total Built-Up Area (BUA)') }}</p>
                <p class="mrp-num" style="font-size: 18px; font-weight: 600; margin: 0;" data-test="kpi-bua">{{ fmt(totalBua) }} m²</p>
            </div>
            <div class="mrp-card" style="padding: var(--space-3) var(--space-4);">
                <p class="mrp-body-sm" style="margin: 0; color: var(--mrp-text-secondary);">{{ t('Total Saleable (estimate)') }}</p>
                <p class="mrp-num" style="font-size: 18px; font-weight: 600; margin: 0;" data-test="kpi-estimate">{{ fmt(totalSaleableEstimate) }} m²</p>
            </div>
            <div class="mrp-card" style="padding: var(--space-3) var(--space-4);">
                <p class="mrp-body-sm" style="margin: 0; color: var(--mrp-text-secondary);">{{ t('Total Saleable (from units)') }}</p>
                <p class="mrp-num" style="font-size: 18px; font-weight: 600; margin: 0;" data-test="kpi-saleable">{{ fmt(totalUnitsSaleable) }} m²</p>
            </div>
            <div class="mrp-card" style="padding: var(--space-3) var(--space-4);">
                <p class="mrp-body-sm" style="margin: 0; color: var(--mrp-text-secondary);">{{ t('Total Units') }}</p>
                <p class="mrp-num" style="font-size: 18px; font-weight: 600; margin: 0;" data-test="kpi-units">{{ fmt(totalUnitCount) }}</p>
            </div>
        </div>

        <!-- 3. the floors -->
        <div class="mrp-card mrp-form-section" style="margin-top: var(--space-5);">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon mrp-form-section__icon--blue"><i class="ti ti-building-skyscraper" aria-hidden="true"></i></span>
                <p class="mrp-form-section__title">{{ t('Building Composition') }}</p>
            </div>
            <p class="mrp-body-sm" style="margin: -8px 0 var(--space-4); color: var(--mrp-text-secondary);">{{ t('One card per floor type — not every floor type covers the full footprint (a roof or basement often doesn\'t).') }}</p>

            <div style="display: flex; flex-direction: column; gap: var(--space-3);">
                <div v-for="(row, i) in form.floors" :key="i" class="mrp-card" style="margin: 0; padding: 0; overflow: hidden; display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center;" data-test="floor">
                    <div
                        role="button" tabindex="0" :aria-expanded="!!expanded[i]" data-test="floor-head"
                        style="display: flex; align-items: center; gap: var(--space-3); padding: var(--space-3) var(--space-4); background: transparent; border: none; cursor: pointer; text-align: start; flex-wrap: wrap;"
                        @click="toggleExpanded(i)"
                        @keydown.enter.self.prevent="toggleExpanded(i)"
                        @keydown.space.self.prevent="toggleExpanded(i)"
                    >
                        <i class="ti" :class="expanded[i] ? 'ti-chevron-down' : 'ti-chevron-right'" aria-hidden="true"></i>
                        <span style="font-weight: var(--fw-semibold); flex: 1;">{{ floorTypeName(row.floor_type_id) }}</span>
                        <span class="mrp-body-sm" style="color: var(--mrp-text-secondary);">{{ row.count }} × {{ row.construction_percent }}%</span>
                        <span class="mrp-body-sm" style="color: var(--mrp-text-secondary);">{{ fmt(floorBua(footprint, row)) }} m² {{ t('BUA') }}</span>
                        <span v-if="row.units.length" class="mrp-body-sm" style="color: var(--mrp-text-secondary);">{{ floorUnitCount(row) }} {{ t('units') }}</span>
                        <span v-for="cat in row.categories" :key="cat" class="mrp-badge mrp-badge--info">{{ t(USE_LABELS[cat]) }}</span>
                    </div>
                    <button type="button" class="mrp-icon-btn mrp-icon-btn--danger" style="margin-inline-end: var(--space-4);" :title="t('Remove')" data-test="remove-floor" @click.stop="removeFloorRow(i)">
                        <i class="ti ti-trash" aria-hidden="true"></i>
                    </button>

                    <div v-if="expanded[i]" style="grid-column: 1 / -1; min-width: 0; border-top: 1px solid var(--mrp-border-light); padding: var(--space-4);">
                        <div class="mrp-form-grid-4">
                            <div class="mrp-form-group">
                                <label class="mrp-form-label">{{ t('Floor Type') }} *</label>
                                <select v-model="row.floor_type_id" class="mrp-input mrp-select" data-test="floor-type">
                                    <option :value="null">{{ t('Select a floor type') }}</option>
                                    <option v-for="ft in floorTypeOptions" :key="ft.id" :value="ft.id">{{ ft.name }}</option>
                                </select>
                                <button type="button" class="mrp-link-btn" style="margin-top: var(--space-1); font-size: 12px;" data-test="add-floor-type" @click="openNewType(i)">
                                    + {{ t('Add New Floor Type') }}
                                </button>
                                <p v-if="form.errors[`floors.${i}.floor_type_id`]" class="mrp-form-error">{{ form.errors[`floors.${i}.floor_type_id`] }}</p>
                            </div>
                            <div class="mrp-form-group">
                                <label class="mrp-form-label">{{ t('Count') }} *</label>
                                <input v-model.number="row.count" type="number" min="1" class="mrp-input" data-test="floor-count" />
                            </div>
                            <div class="mrp-form-group">
                                <label class="mrp-form-label">{{ t('Construction % of Footprint') }} *</label>
                                <input v-model.number="row.construction_percent" type="number" step="0.01" min="0.01" max="100" class="mrp-input" data-test="floor-percent" />
                            </div>
                            <div class="mrp-form-group">
                                <label class="mrp-form-label">{{ t('Category (this floor)') }} *</label>
                                <div style="display: flex; gap: 6px; flex-wrap: wrap; padding: 6px; border: 1px solid var(--mrp-border-light); border-radius: var(--radius, 6px); min-height: 38px; box-sizing: border-box;">
                                    <button
                                        v-for="cat in form.categories" :key="cat" type="button" :data-test="`floor-use-${cat}`"
                                        class="mrp-badge" :class="row.categories.includes(cat) ? 'mrp-badge--info' : ''"
                                        :aria-pressed="row.categories.includes(cat)"
                                        style="cursor: pointer; border: 1px solid var(--mrp-border-light);"
                                        @click="toggleFloorUse(row, cat)"
                                    >
                                        {{ t(USE_LABELS[cat]) }}
                                    </button>
                                </div>
                                <p v-if="form.errors[`floors.${i}.categories`]" class="mrp-form-error">{{ form.errors[`floors.${i}.categories`] }}</p>
                            </div>

                            <div class="mrp-form-group">
                                <label class="mrp-form-label">{{ t('Saleable Conversion') }} *</label>
                                <select v-model="row.saleable_conversion_mode" class="mrp-input mrp-select">
                                    <option value="divide">{{ t('Divide by factor') }}</option>
                                    <option value="markup">{{ t('Add %') }}</option>
                                </select>
                            </div>
                            <div class="mrp-form-group">
                                <label class="mrp-form-label">{{ row.saleable_conversion_mode === 'markup' ? t('Markup %') : t('Efficiency Factor') }}</label>
                                <input v-model.number="row.saleable_conversion_value" type="number" step="0.01" min="0" class="mrp-input" :placeholder="row.saleable_conversion_mode === 'markup' ? '10' : '1.1'" />
                            </div>
                            <div class="mrp-form-group">
                                <label class="mrp-form-label">{{ t('Construction Area') }} <span style="color: var(--mrp-text-secondary);">({{ t('auto') }})</span></label>
                                <div class="mrp-input" style="background: var(--mrp-surface-alt); color: var(--mrp-text-primary);">{{ fmt(floorBua(footprint, row)) }} m²</div>
                            </div>
                            <div class="mrp-form-group" style="margin-bottom: 0;">
                                <label class="mrp-form-label">{{ t('Saleable Area') }} <span style="color: var(--mrp-text-secondary);">({{ t('auto') }})</span></label>
                                <div class="mrp-input" style="background: var(--mrp-surface-alt); color: var(--mrp-primary); font-weight: 600;" data-test="floor-saleable">{{ fmt(floorSaleable(footprint, row)) }} m²</div>
                            </div>
                        </div>

                        <div
                            v-if="row.units.length" data-test="capacity"
                            style="display: flex; justify-content: space-between; align-items: center; gap: var(--space-3); flex-wrap: wrap; border-radius: var(--radius, 6px); padding: 10px 14px; margin-top: var(--space-3); font-size: 13px;"
                            :style="floorOver(footprint, row) ? 'background: color-mix(in srgb, var(--mrp-danger) 12%, transparent);' : 'background: color-mix(in srgb, var(--mrp-primary) 10%, transparent);'"
                        >
                            <span :style="floorOver(footprint, row) ? 'color: var(--mrp-danger);' : ''">{{ t('Floor saleable capacity') }}: <strong>{{ fmt(floorSaleable(footprint, row)) }} m²</strong></span>
                            <span :style="floorOver(footprint, row) ? 'color: var(--mrp-danger);' : ''">{{ t('Allocated') }}: {{ fmt(floorUnitsTotal(row)) }} m²</span>
                            <span style="font-weight: 600;" :style="floorOver(footprint, row) ? 'color: var(--mrp-danger);' : 'color: var(--mrp-primary);'">
                                {{ floorOver(footprint, row) ? t('Over by') : t('Remaining') }}: {{ fmt(Math.abs(floorRemaining(footprint, row))) }} m²
                            </span>
                        </div>
                        <p v-if="form.errors[`floors.${i}.units`]" class="mrp-form-error">{{ form.errors[`floors.${i}.units`] }}</p>

                        <div v-if="form.selling_structure === 'per_floor'" style="margin-top: var(--space-4); padding-top: var(--space-4); border-top: 1px solid var(--mrp-border-light);">
                            <p class="mrp-form-label" style="margin-bottom: var(--space-1);">{{ t('Unit Description') }}</p>
                            <p class="mrp-body-sm" style="margin: 0 0 var(--space-3); color: var(--mrp-text-secondary);">{{ t('Describe the actual sellable units on this floor type.') }}</p>

                            <div style="display: flex; flex-direction: column; gap: var(--space-3);">
                                <div v-for="(unit, ui) in row.units" :key="ui" class="mrp-card" style="margin: 0; background: var(--mrp-surface-alt);" data-test="unit">
                                    <div style="display: flex; justify-content: flex-end; margin-bottom: var(--space-1);">
                                        <button type="button" class="mrp-icon-btn mrp-icon-btn--danger" :title="t('Remove')" data-test="remove-unit" @click="removeUnitRow(i, ui)">
                                            <i class="ti ti-trash" aria-hidden="true"></i>
                                        </button>
                                    </div>

                                    <div class="mrp-form-grid-4">
                                        <div class="mrp-form-group">
                                            <label class="mrp-form-label">{{ t('Category') }} *</label>
                                            <select v-model="unit.category" class="mrp-input mrp-select" data-test="unit-use" @change="onUnitUseChange(unit)">
                                                <option v-for="cat in row.categories" :key="cat" :value="cat">{{ t(USE_LABELS[cat]) }}</option>
                                            </select>
                                            <p v-if="form.errors[`floors.${i}.units.${ui}.category`]" class="mrp-form-error">{{ form.errors[`floors.${i}.units.${ui}.category`] }}</p>
                                        </div>
                                        <div class="mrp-form-group">
                                            <label class="mrp-form-label">{{ t('Type') }} *</label>
                                            <select v-model="unit.property_type_id" class="mrp-input mrp-select" data-test="unit-type">
                                                <option :value="null">{{ t('Select a type') }}</option>
                                                <option v-for="pt in typeOptionsFor(propertyTypesByCategory, unit.category)" :key="pt.id" :value="pt.id">{{ pt.name }}</option>
                                            </select>
                                            <p v-if="form.errors[`floors.${i}.units.${ui}.property_type_id`]" class="mrp-form-error">{{ form.errors[`floors.${i}.units.${ui}.property_type_id`] }}</p>
                                        </div>
                                        <div class="mrp-form-group">
                                            <label class="mrp-form-label">{{ t('Position') }} <span style="color: var(--mrp-text-secondary);">({{ t('Optional') }})</span></label>
                                            <select v-model="unit.position" class="mrp-input mrp-select" data-test="unit-position">
                                                <option :value="null">{{ t('None') }}</option>
                                                <option v-for="p in positions" :key="p" :value="p">{{ t(POSITION_LABELS[p]) }}</option>
                                            </select>
                                        </div>
                                        <div class="mrp-form-group">
                                            <label class="mrp-form-label">{{ t('Unit Type Name') }} *</label>
                                            <input v-model="unit.name" type="text" class="mrp-input" data-test="unit-name" :placeholder="t('e.g. 175m² Apartment')" />
                                            <p v-if="form.errors[`floors.${i}.units.${ui}.name`]" class="mrp-form-error">{{ form.errors[`floors.${i}.units.${ui}.name`] }}</p>
                                        </div>
                                    </div>

                                    <div class="mrp-form-grid-4" style="margin-top: var(--space-3);">
                                        <div class="mrp-form-group" style="margin-bottom: 0;">
                                            <label class="mrp-form-label">{{ t('Count') }} *</label>
                                            <input v-model.number="unit.count" type="number" min="1" class="mrp-input" data-test="unit-count" />
                                        </div>
                                        <div class="mrp-form-group" style="margin-bottom: 0;">
                                            <label class="mrp-form-label">{{ t('Unique') }}</label>
                                            <input v-model.number="unit.unique_count" type="number" min="0" :max="unit.count" class="mrp-input" />
                                            <p v-if="form.errors[`floors.${i}.units.${ui}.unique_count`]" class="mrp-form-error">{{ form.errors[`floors.${i}.units.${ui}.unique_count`] }}</p>
                                        </div>
                                        <div v-if="isProject" class="mrp-form-group" style="margin-bottom: 0;">
                                            <label class="mrp-form-label">{{ t('Uniqueness Price %') }}</label>
                                            <input v-model.number="unit.uniqueness_price_percent" type="number" step="0.01" class="mrp-input" placeholder="5" />
                                        </div>
                                        <div class="mrp-form-group" style="margin-bottom: 0;">
                                            <label class="mrp-form-label">{{ t('Saleable Area / unit (m²)') }} *</label>
                                            <input v-model.number="unit.saleable_area_sqm" type="number" step="0.01" min="0.01" class="mrp-input" data-test="unit-area" />
                                            <p v-if="form.errors[`floors.${i}.units.${ui}.saleable_area_sqm`]" class="mrp-form-error">{{ form.errors[`floors.${i}.units.${ui}.saleable_area_sqm`] }}</p>
                                        </div>
                                        <div class="mrp-form-group" style="margin-bottom: 0;">
                                            <label class="mrp-form-label">{{ t('Total Saleable') }} <span style="color: var(--mrp-text-secondary);">({{ t('auto') }})</span></label>
                                            <div class="mrp-input" style="background: var(--mrp-surface); color: var(--mrp-primary); font-weight: 600;">{{ fmt(unitSaleable(unit)) }} m²</div>
                                        </div>
                                    </div>

                                    <details style="margin-top: var(--space-3);">
                                        <summary style="cursor: pointer; color: var(--mrp-primary); font-size: 13px; font-weight: 600;">{{ t('Add-on areas') }} ({{ t('Optional') }})</summary>
                                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: var(--space-3); margin-top: var(--space-3);">
                                            <div class="mrp-form-group" style="margin-bottom: 0;">
                                                <label class="mrp-form-label">{{ t('Garden (m²)') }}</label>
                                                <input v-model.number="unit.garden_sqm" type="number" step="0.01" min="0" class="mrp-input" />
                                            </div>
                                            <div class="mrp-form-group" style="margin-bottom: 0;">
                                                <label class="mrp-form-label">{{ t('Roof Area (m²)') }}</label>
                                                <input v-model.number="unit.roof_sqm" type="number" step="0.01" min="0" class="mrp-input" />
                                            </div>
                                            <div class="mrp-form-group" style="margin-bottom: 0;">
                                                <label class="mrp-form-label">{{ t('Parking (m²)') }}</label>
                                                <input v-model.number="unit.parking_sqm" type="number" step="0.01" min="0" class="mrp-input" />
                                            </div>
                                            <div class="mrp-form-group" style="margin-bottom: 0;">
                                                <label class="mrp-form-label">{{ t('Parking Slots') }}</label>
                                                <input v-model.number="unit.parking_slot_count" type="number" min="0" class="mrp-input" />
                                            </div>
                                            <div class="mrp-form-group" style="margin-bottom: 0;">
                                                <label class="mrp-form-label">{{ t('Storage (m²)') }}</label>
                                                <input v-model.number="unit.storage_sqm" type="number" step="0.01" min="0" class="mrp-input" />
                                            </div>
                                            <div class="mrp-form-group" style="margin-bottom: 0;">
                                                <label class="mrp-form-label">{{ t('Other (m²)') }}</label>
                                                <input v-model.number="unit.other_sqm" type="number" step="0.01" min="0" class="mrp-input" style="margin-bottom: var(--space-1);" />
                                                <input v-if="unit.other_sqm" v-model="unit.other_label" type="text" class="mrp-input" :placeholder="t('Label, e.g. Roof terrace')" />
                                            </div>
                                        </div>
                                    </details>
                                </div>
                            </div>

                            <button
                                type="button" data-test="add-unit"
                                style="margin-top: var(--space-3); display: inline-flex; align-items: center; gap: 6px; padding: 8px 14px; font-size: 13px; font-weight: 600; background: transparent; border: 1.5px dashed var(--mrp-border-light); border-radius: var(--radius, 6px); color: var(--mrp-primary); cursor: pointer;"
                                @click="addUnitRow(i)"
                            >
                                <i class="ti ti-square-plus" aria-hidden="true"></i> {{ t('Add Unit Type') }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <button
            type="button" data-test="add-floor"
            style="width: 100%; margin-top: var(--space-4); display: flex; align-items: center; justify-content: center; gap: 8px; padding: 14px; font-size: 15px; font-weight: 600; background: var(--mrp-primary); color: var(--mrp-on-primary, #fff); border: none; border-radius: var(--radius, 6px); cursor: pointer;"
            @click="addFloorRow"
        >
            <i class="ti ti-building-skyscraper" aria-hidden="true"></i> {{ t('Add Floor') }}
        </button>

        <!-- 4. the whole building, when it is sold as one unit -->
        <div v-if="form.selling_structure === 'whole_building'" class="mrp-card mrp-form-section" style="margin-top: var(--space-5);" data-test="whole-unit">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon mrp-form-section__icon--green"><i class="ti ti-home" aria-hidden="true"></i></span>
                <p class="mrp-form-section__title">{{ t('Unit Description') }}</p>
            </div>
            <p class="mrp-body-sm" style="margin: -8px 0 var(--space-4); color: var(--mrp-text-secondary);">
                {{ t('This whole building is sold as one unit — how many identical copies get built is decided later, per project. Garden and Roof Area both apply here since there\'s no single floor context to gate them by.') }}
            </p>

            <div class="mrp-form-grid-4">
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Category') }} *</label>
                    <select v-model="form.whole_unit.category" class="mrp-input mrp-select" data-test="whole-use" @change="onUnitUseChange(form.whole_unit)">
                        <option v-for="cat in form.categories" :key="cat" :value="cat">{{ t(USE_LABELS[cat]) }}</option>
                    </select>
                    <p v-if="form.errors[`${wholeKey}.category`]" class="mrp-form-error">{{ form.errors[`${wholeKey}.category`] }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Type') }} *</label>
                    <select v-model="form.whole_unit.property_type_id" class="mrp-input mrp-select" data-test="whole-type">
                        <option :value="null">{{ t('Select a type') }}</option>
                        <option v-for="pt in typeOptionsFor(propertyTypesByCategory, form.whole_unit.category)" :key="pt.id" :value="pt.id">{{ pt.name }}</option>
                    </select>
                    <p v-if="form.errors[`${wholeKey}.property_type_id`]" class="mrp-form-error">{{ form.errors[`${wholeKey}.property_type_id`] }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Position') }} <span style="color: var(--mrp-text-secondary);">({{ t('Optional') }})</span></label>
                    <select v-model="form.whole_unit.position" class="mrp-input mrp-select" data-test="whole-position">
                        <option :value="null">{{ t('None') }}</option>
                        <option v-for="p in positions" :key="p" :value="p">{{ t(POSITION_LABELS[p]) }}</option>
                    </select>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Unit Name') }} *</label>
                    <input v-model="form.whole_unit.name" type="text" class="mrp-input" data-test="whole-name" :placeholder="t('e.g. Villa Type A')" />
                    <p v-if="form.errors[`${wholeKey}.name`]" class="mrp-form-error">{{ form.errors[`${wholeKey}.name`] }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Unique') }}</label>
                    <input v-model.number="form.whole_unit.unique_count" type="number" min="0" :max="isProject ? form.count : undefined" class="mrp-input" />
                    <p v-if="form.errors[`${wholeKey}.unique_count`]" class="mrp-form-error">{{ form.errors[`${wholeKey}.unique_count`] }}</p>
                </div>
                <div v-if="isProject" class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Uniqueness Price %') }}</label>
                    <input v-model.number="form.whole_unit.uniqueness_price_percent" type="number" step="0.01" class="mrp-input" placeholder="5" />
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Saleable Area (m²)') }} *</label>
                    <input v-model.number="form.whole_unit.saleable_area_sqm" type="number" step="0.01" min="0.01" class="mrp-input" data-test="whole-area" />
                    <button type="button" class="mrp-link-btn" style="margin-top: var(--space-1); font-size: 12px;" data-test="recalculate" @click="recalculateWholeUnitArea">
                        <i class="ti ti-refresh" aria-hidden="true"></i> {{ t('Recalculate from floor totals') }} ({{ fmt(perBuildingSaleable) }} m²)
                    </button>
                    <p v-if="form.errors[`${wholeKey}.saleable_area_sqm`]" class="mrp-form-error">{{ form.errors[`${wholeKey}.saleable_area_sqm`] }}</p>
                </div>
            </div>

            <details style="margin-top: var(--space-3);">
                <summary style="cursor: pointer; color: var(--mrp-primary); font-size: 13px; font-weight: 600;">{{ t('Add-on areas') }} ({{ t('Optional') }})</summary>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: var(--space-3); margin-top: var(--space-3);">
                    <div class="mrp-form-group" style="margin-bottom: 0;">
                        <label class="mrp-form-label">{{ t('Garden (m²)') }}</label>
                        <input v-model.number="form.whole_unit.garden_sqm" type="number" step="0.01" min="0" class="mrp-input" />
                    </div>
                    <div class="mrp-form-group" style="margin-bottom: 0;">
                        <label class="mrp-form-label">{{ t('Roof Area (m²)') }}</label>
                        <input v-model.number="form.whole_unit.roof_sqm" type="number" step="0.01" min="0" class="mrp-input" />
                    </div>
                    <div class="mrp-form-group" style="margin-bottom: 0;">
                        <label class="mrp-form-label">{{ t('Parking (m²)') }}</label>
                        <input v-model.number="form.whole_unit.parking_sqm" type="number" step="0.01" min="0" class="mrp-input" />
                    </div>
                    <div class="mrp-form-group" style="margin-bottom: 0;">
                        <label class="mrp-form-label">{{ t('Parking Slots') }}</label>
                        <input v-model.number="form.whole_unit.parking_slot_count" type="number" min="0" class="mrp-input" />
                    </div>
                    <div class="mrp-form-group" style="margin-bottom: 0;">
                        <label class="mrp-form-label">{{ t('Storage (m²)') }}</label>
                        <input v-model.number="form.whole_unit.storage_sqm" type="number" step="0.01" min="0" class="mrp-input" />
                    </div>
                    <div class="mrp-form-group" style="margin-bottom: 0;">
                        <label class="mrp-form-label">{{ t('Other (m²)') }}</label>
                        <input v-model.number="form.whole_unit.other_sqm" type="number" step="0.01" min="0" class="mrp-input" style="margin-bottom: var(--space-1);" />
                        <input v-if="form.whole_unit.other_sqm" v-model="form.whole_unit.other_label" type="text" class="mrp-input" :placeholder="t('Label, e.g. Roof terrace')" />
                    </div>
                </div>
            </details>
            <p class="mrp-body-sm" style="margin: var(--space-3) 0 0; color: var(--mrp-text-secondary);">
                {{ t('Add-on areas (garden/parking/storage/other) are priced separately later in Sales Projections.') }}
            </p>
        </div>

        <!-- 5. save -->
        <div v-if="errorList.length" class="mrp-card" data-test="errors" style="margin-top: var(--space-4); border: 1px solid var(--mrp-danger);">
            <p v-for="(e, i) in errorList" :key="i" class="mrp-form-error" style="margin: 0 0 var(--space-1);">{{ e }}</p>
        </div>

        <div style="display: flex; gap: var(--space-3); margin-top: var(--space-5);">
            <button type="button" class="mrp-btn mrp-btn--primary" data-test="save" :disabled="form.processing" @click="submit">
                {{ form.processing ? t('Saving…') : (submitLabel || (isProject ? t('Save and Next') : t('Save Template'))) }}
            </button>
        </div>

        <SettingsModal :show="newTypeOpen" :title="t('Add New Floor Type')" @close="newTypeOpen = false">
            <div class="mrp-form-group" style="margin-bottom: 0;">
                <label class="mrp-form-label">{{ t('Name') }} *</label>
                <input v-model="newTypeForm.name" type="text" class="mrp-input" data-test="new-type-name" :placeholder="t('e.g. Mezzanine')" @keyup.enter="submitNewType" />
                <p v-if="newTypeForm.errors.name" class="mrp-form-error">{{ newTypeForm.errors.name }}</p>
            </div>
            <template #footer>
                <button type="button" class="mrp-btn mrp-btn--outline" @click="newTypeOpen = false">{{ t('Cancel') }}</button>
                <button type="button" class="mrp-btn mrp-btn--primary" data-test="new-type-save" @click="submitNewType">{{ t('Save') }}</button>
            </template>
        </SettingsModal>
    </div>
</template>
