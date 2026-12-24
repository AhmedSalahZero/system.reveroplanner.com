/**
 * Utils/salesPlan.js
 *
 * The small helpers of the Sales Plan page — kept out of the page so each can be
 * tested alone. The money numbers (sales, collections, commission) are NOT worked
 * out here: they come from the server (SalesPlanEngine) through the preview. What
 * lives here is only what the page needs to show at once, while typing:
 *
 *   • the three pricing modes, the spreads and their labels
 *   • month numbers → mm/yyyy
 *   • the shape (weights) of a spread, to draw its little curve — the same
 *     formulas as the server, used for drawing only
 *   • the "% per year" list: how many years, an even split, the total
 *   • the rows typed per unit type / property / use, and what is sent to the server
 */
import { keepSign } from '@/Utils/bidi';
import { addMonthsToYYYYMM, monthLabel } from '@/Utils/dateOffset';

export const MODES = [
    { key: 'unit',     icon: 'ti-home-2',      label: 'By unit',     hint: 'Each unit type has its own price per m². You type how many units are for sale; the rest is for rent.' },
    { key: 'property', icon: 'ti-building',    label: 'By property', hint: 'One average price per m² for the whole property, and the % of it that is for sale.' },
    { key: 'area',     icon: 'ti-ruler-measure', label: 'By area',   hint: 'A price per m² for each use (residential, commercial …) and the % of it that is for sale.' },
];

export const SPREADS = [
    { key: 's_curve', label: 'S-curve', hint: 'Slow start, busy middle, slow end — the most realistic.' },
    { key: 'even',    label: 'Even',    hint: 'The same amount every month.' },
    { key: 'front',   label: 'Front-loaded', hint: 'Most sales in the first months (a strong launch).' },
    { key: 'back',    label: 'Back-loaded',  hint: 'Most sales near the end.' },
    { key: 'yearly',  label: '% per year',   hint: 'You choose the share of the sales of each year.' },
];

export const RISE_EVERY = [3, 6, 12];

export const USE_LABELS = { residential: 'Residential', commercial: 'Commercial', administrative: 'Administrative', medical: 'Medical' };

/** 12,345 */
export function fmt(n, digits = 0) {
    const v = Number(n);
    if (!isFinite(v)) return '—';
    return keepSign(v.toLocaleString('en-US', { maximumFractionDigits: digits, minimumFractionDigits: 0 }));
}

/** 1.25M, 340K, 950 — for tight places (chart labels, tiles on a phone). */
export function compact(n) {
    const v = Number(n);
    if (!isFinite(v)) return '—';
    const a = Math.abs(v);
    if (a >= 1e9) return keepSign((v / 1e9).toFixed(2).replace(/\.?0+$/, '') + 'B');
    if (a >= 1e6) return keepSign((v / 1e6).toFixed(2).replace(/\.?0+$/, '') + 'M');
    if (a >= 1e3) return keepSign((v / 1e3).toFixed(1).replace(/\.?0+$/, '') + 'K');
    return keepSign(Math.round(v));
}

/** Month number from the study start → "mm/yyyy" ('—' while empty). */
export function dateOf(startMonth, month) {
    if (month === '' || month === null || month === undefined || isNaN(Number(month))) return '—';
    return monthLabel(startMonth, Number(month));
}

export function ymOf(startMonth, month) {
    return addMonthsToYYYYMM(startMonth, Number(month) || 0);
}

/** The calendar year of month number `m` (for the yearly chart labels). */
export function yearOf(startMonth, m) {
    const ym = addMonthsToYYYYMM(startMonth, m);
    return ym ? Number(ym.slice(0, 4)) : null;
}

/** The month sales start, when typed as a date: phase start + months after it. */
export function typedSalesStart(plan) {
    return (Number(plan.phase_start_month) || 0) + (Number(plan.sales_start_after) || 0);
}

// ── The shape of a spread (drawing only) ────────────────────────────

export function weightsOf(spread, period, yearly = []) {
    const n = Math.max(0, Math.floor(Number(period) || 0));
    if (n === 0) return [];
    let raw = [];
    if (spread === 'yearly') {
        const total = yearly.reduce((s, v) => s + (Number(v) || 0), 0);
        if (total > 0) {
            for (let i = 0; i < n; i++) {
                const y = Math.floor(i / 12);
                const inYear = Math.min(12, n - y * 12);
                raw.push((Number(yearly[y]) || 0) / inYear);
            }
        }
    } else {
        for (let i = 0; i < n; i++) {
            const x = (i + 0.5) / n;
            raw.push(
                spread === 's_curve' ? Math.sin(Math.PI * x) ** 1.2 + 0.08
                : spread === 'front' ? 1.8 - 1.6 * x
                : spread === 'back' ? 0.2 + 1.6 * x
                : 1,
            );
        }
    }
    const sum = raw.reduce((s, v) => s + v, 0);
    return sum > 0 ? raw.map((v) => v / sum) : Array(n).fill(1 / n);
}

/** Points "x,y x,y …" of a small area chart of the spread, inside a box of w × h. */
export function curvePoints(spread, period, yearly, w = 64, h = 28) {
    const wts = weightsOf(spread, Math.min(Math.max(Number(period) || 36, 6), 120), yearly);
    if (!wts.length) return '';
    const max = Math.max(...wts) || 1;
    const pts = wts.map((v, i) => [wts.length === 1 ? w / 2 : (i / (wts.length - 1)) * w, h - (v / max) * (h - 3) - 1]);
    return pts.map(([x, y]) => x.toFixed(1) + ',' + y.toFixed(1)).join(' ');
}

// ── The "% per year" list ───────────────────────────────────────────

export function yearsIn(period) {
    return Math.max(1, Math.ceil((Number(period) || 0) / 12));
}

/** Shares of `years` years that add up to exactly 100 (the rounding goes to the last year). */
export function evenYearly(years) {
    const n = Math.max(1, years);
    const base = Math.floor((100 / n) * 100) / 100;
    const list = Array(n).fill(base);
    list[n - 1] = Math.round((100 - base * (n - 1)) * 100) / 100;
    return list;
}

export function yearlyTotal(list) {
    return Math.round(list.reduce((s, v) => s + (Number(v) || 0), 0) * 100) / 100;
}

/** Keep what was typed, add or drop years so the list fits the selling period. */
export function fitYearly(list, years) {
    if (!list || list.length === 0) return evenYearly(years);
    if (list.length === years) return list;
    if (list.length > years) return list.slice(0, years);
    return [...list, ...Array(years - list.length).fill(0)];
}

// ── Rows typed per unit type / property / use ───────────────────────

/** One row per thing that exists, keeping anything already typed for it. */
export function unitRowsFor(inventory, saved = []) {
    const byKey = new Map(saved.map((r) => [r.key, r]));
    return inventory.unit_types.map((t) => ({
        key: t.key, units_for_sale: null, price_per_sqm: null, installment_plan_id: null, ...(byKey.get(t.key) || {}),
    }));
}

export function propertyRowsFor(inventory, saved = []) {
    const byId = new Map(saved.map((r) => [Number(r.building_id), r]));
    return inventory.properties.map((p) => ({
        building_id: p.building_id, sale_percent: null, price_per_sqm: null, installment_plan_id: null, ...(byId.get(Number(p.building_id)) || {}),
    }));
}

export function useRowsFor(inventory, saved = []) {
    const byCat = new Map(saved.map((r) => [r.category, r]));
    return inventory.uses.map((u) => ({
        category: u.category, sale_percent: null, price_per_sqm: null, installment_plan_id: null, ...(byCat.get(u.category) || {}),
    }));
}

/** What a brand-new sales plan starts with (the same values as SalesPlan::defaults() on the server). */
export const PLAN_DEFAULTS = {
    id: null, name: 'Sales plan 1', categories: null, building_ids: null,
    pricing_mode: 'unit', launch_mode: 'date', launch_progress_percent: 30, launch_wait_months: 0,
    phase_start_month: 0, sales_start_after: 0, sales_period_months: 36, spread: 's_curve', yearly_percents: [],
    sell_through_percent: 100, price_rise_percent: 0, price_rise_every_months: 12, installment_plan_id: null,
    agent_percent: 0, agent_base: 'sales', agent_pay: 'monthly', unit_rows: [], property_rows: [], use_rows: [],
};

/** One sales plan as the form holds it (saved values + a row for everything that exists in the phase). */
export function planForm(plan, inventory) {
    const p = { ...PLAN_DEFAULTS, ...plan };
    return {
        ...p,
        categories: Array.isArray(p.categories) ? [...p.categories] : null,
        building_ids: Array.isArray(p.building_ids) ? p.building_ids.map(Number) : null,
        yearly_percents: [...(p.yearly_percents || [])],
        unit_rows: unitRowsFor(inventory, p.unit_rows),
        property_rows: propertyRowsFor(inventory, p.property_rows),
        use_rows: useRowsFor(inventory, p.use_rows),
    };
}

/** A new plan for a phase. It sells nothing until the user ticks categories (so it never takes units from the others). */
export function newPlanForm(inventory, number, name) {
    return planForm({ ...PLAN_DEFAULTS, name: name || ('Sales plan ' + number), categories: [] }, inventory);
}

/** The whole phase as the form holds it: its sales plans. */
export function phaseForm(phase) {
    const plans = (phase.plans && phase.plans.length ? phase.plans : [PLAN_DEFAULTS]);
    return { phase_id: phase.id, version: phase.version, plans: plans.map((p) => planForm(p, phase.inventory)) };      // version: the plans as they were when the page was opened
}

/** Tick or untick one item of a scope list. null means "everything"; a list equal to everything goes back to null. */
export function toggleScope(current, all, item) {
    const base = current === null ? [...all] : [...current];
    const i = base.indexOf(item);
    if (i >= 0) base.splice(i, 1); else base.push(item);
    const next = all.filter((x) => base.includes(x));
    return next.length === all.length ? null : next;
}

export function inScope(current, item) {
    return current === null || current === undefined || current.includes(item);
}

/** What is sent to the server for one sales plan (empty boxes become null, numbers become numbers). */
export function payloadOf(form) {
    const num = (v) => (v === '' || v === null || v === undefined || isNaN(Number(v)) ? null : Number(v));
    const intOrNull = (v) => (v === '' || v === null || v === undefined || isNaN(Number(v)) ? null : Math.trunc(Number(v)));
    const one = (r) => ({ installment_plan_id: r.installment_plan_id || null });

    return {
        id: form.id ?? null,
        name: (form.name || '').trim() || 'Sales plan',
        categories: form.categories === null || form.categories === undefined ? null : [...form.categories],
        building_ids: form.building_ids === null || form.building_ids === undefined ? null : form.building_ids.map(Number),
        pricing_mode: form.pricing_mode,
        launch_mode: form.launch_mode,
        launch_progress_percent: num(form.launch_progress_percent) ?? 0,
        launch_wait_months: intOrNull(form.launch_wait_months) ?? 0,
        phase_start_month: intOrNull(form.phase_start_month) ?? 0,
        sales_start_after: intOrNull(form.sales_start_after) ?? 0,
        sales_period_months: intOrNull(form.sales_period_months) ?? 1,
        spread: form.spread,
        yearly_percents: (form.yearly_percents || []).map((v) => num(v) ?? 0),
        sell_through_percent: num(form.sell_through_percent) ?? 0,
        price_rise_percent: num(form.price_rise_percent) ?? 0,
        price_rise_every_months: Number(form.price_rise_every_months) || 12,
        installment_plan_id: form.installment_plan_id || null,
        agent_percent: num(form.agent_percent) ?? 0,
        agent_base: form.agent_base,
        agent_pay: form.agent_pay,
        unit_rows: form.unit_rows.map((r) => ({ key: r.key, units_for_sale: intOrNull(r.units_for_sale), price_per_sqm: num(r.price_per_sqm), ...one(r) })),
        property_rows: form.property_rows.map((r) => ({ building_id: r.building_id, sale_percent: num(r.sale_percent), price_per_sqm: num(r.price_per_sqm), ...one(r) })),
        use_rows: form.use_rows.map((r) => ({ category: r.category, sale_percent: num(r.sale_percent), price_per_sqm: num(r.price_per_sqm), ...one(r) })),
    };
}

/** What is sent for one phase: all its sales plans. */
export function phasePayload(phase) {
    return { phase_id: phase.phase_id ?? null, version: phase.version, plans: phase.plans.map(payloadOf) };
}

/** True when a price box holds something the user typed (so it is no longer the Price Card's price). */
export function isTyped(v) {
    return !(v === '' || v === null || v === undefined || isNaN(Number(v)));
}

/** How many units of a unit type are for sale (blank = all the free ones) and how many are left for rent. */
export function forSaleOf(type, row) {
    const free = Number(type.free) || 0;
    const v = row.units_for_sale;
    const n = v === '' || v === null || v === undefined || isNaN(Number(v)) ? free : Math.max(0, Math.min(free, Math.trunc(Number(v))));
    return { sale: n, rent: free - n };
}

/** The price per m² in use: the typed one, else the Price Card's, else nothing. */
export function priceOf(card, row) {
    const typed = row.price_per_sqm;
    if (typed !== '' && typed !== null && typed !== undefined && !isNaN(Number(typed))) return Number(typed);
    return card ?? null;
}

/** Rent share of a property/use row, from its % for sale (blank = all for sale). */
export function salePercentOf(row) {
    const v = row.sale_percent;
    if (v === '' || v === null || v === undefined || isNaN(Number(v))) return 100;
    return Math.max(0, Math.min(100, Number(v)));
}

/** The rise of the typed prices, up to month `m` (same rule as the server). */
export function priceFactor(m, rise, every) {
    const r = Number(rise) || 0;
    const e = Number(every) || 0;
    if (r === 0 || e <= 0) return 1;
    return (1 + r / 100) ** Math.floor(Math.max(0, m) / e);
}
