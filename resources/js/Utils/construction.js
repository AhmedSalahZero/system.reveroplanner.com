/**
 * Utils/construction.js
 *
 * Small helpers for the Construction page (no Vue, no server): turning a saved plan into a form,
 * the form back into what is sent, the payment-rows check, the area a plan builds, the money of each
 * payment row, the words that describe a plan, and the yearly bars.
 * The monthly numbers themselves are worked out by the server.
 */
import { addMonthsToYYYYMM } from '@/Utils/dateOffset';

export const COST_MODES = [
    { key: 'per_m2', icon: 'ti-ruler-measure', name: 'Per built m²', hint: 'A cost for each m² built. The most common way.' },
    { key: 'lump_sum', icon: 'ti-cash', name: 'One lump sum', hint: 'One total amount for the whole scope.' },
    { key: 'per_unit', icon: 'ti-home-dollar', name: 'Per unit', hint: 'A cost for each unit (flat, shop, villa).' },
];

export const CURVES = [
    { key: 's_curve', name: 'S-curve', hint: 'Slow start, busiest in the middle, slow finish' },
    { key: 'even', name: 'Even', hint: 'The same amount every month' },
    { key: 'front', name: 'Front-loaded', hint: 'Most of the work early' },
    { key: 'back', name: 'Back-loaded', hint: 'Most of the work late' },
];

export const BASES = [
    { key: 'bua', name: 'Built-up area' },
    { key: 'sellable', name: 'Saleable area' },
    { key: 'land', name: 'Land area' },
    { key: 'units', name: 'Number of units' },
    { key: 'sales', name: 'Sales value' },
    { key: 'equal', name: 'Equal shares' },
    { key: 'manual', name: 'My own %' },
];

const num = (v) => (v === '' || v === null || v === undefined || isNaN(Number(v)) ? 0 : Number(v));

/** Share of the work in each month — only used to draw the small curve pictures. */
export function curveWeights(curve, months = 24) {
    const shape = { s_curve: [2, 2], front: [2, 3], back: [3, 2] }[curve];
    if (!shape) return Array(months).fill(1 / months);
    const raw = Array.from({ length: months }, (_, i) => {
        const t = (i + 0.5) / months;
        return Math.pow(t, shape[0] - 1) * Math.pow(1 - t, shape[1] - 1);
    });
    const sum = raw.reduce((a, b) => a + b, 0);
    return raw.map((v) => v / sum);
}

/** A small SVG path (0..100 wide, 0..36 high) of the monthly work. */
export function curvePath(curve) {
    const w = curveWeights(curve, 24);
    const top = Math.max(...w);
    return w.map((v, i) => `${i === 0 ? 'M' : 'L'}${((i + 0.5) / 24 * 100).toFixed(1)},${(34 - (v / top) * 30).toFixed(1)}`).join(' ');
}

export function planForm(p) {
    return {
        id: p.id ?? null,
        kind: p.kind ?? 'building',
        service_name: p.service_name ?? '',
        quantity_sqm: p.quantity_sqm ?? null,
        construction_activity_id: p.construction_activity_id ?? '',
        sub_activity: p.sub_activity ?? '',
        scope: p.scope ?? 'phase',
        compound_land_id: p.compound_land_id ?? null,
        building_id: p.building_id ?? null,
        allocation_base: p.allocation_base ?? 'bua',
        manual_split: { ...(p.manual_split || {}) },
        cost_mode: p.cost_mode ?? 'per_m2',
        rate: p.rate ?? 0,
        contingency_percent: p.contingency_percent ?? 0,
        inflation_percent: p.inflation_percent ?? 0,
        start_month: p.start_month ?? 0,
        duration_months: p.duration_months ?? 12,
        curve: p.curve ?? 's_curve',
        down_percent: p.down_percent ?? 0,
        balance_rows: (p.balance_rows || []).map((r) => ({ percent: r.percent, days: r.days })),
        retention_percent: p.retention_percent ?? 0,
        retention_release_months: p.retention_release_months ?? 12,
        adjust_prices: !!p.adjust_prices,
        adjust_weights: (p.adjust_weights || []).map((w) => ({ factor_id: w.factor_id, weight: w.weight })),
        notes: p.notes ?? '',
    };
}

/** A new plan: the company's payment rows, on the first phase. */
export function newPlan(defaults, inventory, activityId = '') {
    const first = inventory[0] || { id: null };
    return planForm({ ...defaults, kind: 'building', construction_activity_id: activityId, scope: 'phase', compound_land_id: first.id ?? null });
}

/** What is sent to the server (numbers as numbers, empty things as null). */
export function payload(p) {
    const service = p.kind === 'service';
    return {
        ...p,
        id: p.id || null,
        kind: service ? 'service' : 'building',
        service_name: service ? String(p.service_name || '').trim() : '',
        quantity_sqm: service && p.cost_mode === 'per_m2' && p.quantity_sqm !== null && p.quantity_sqm !== '' ? num(p.quantity_sqm) : null,
        construction_activity_id: service || p.construction_activity_id === '' || p.construction_activity_id === null ? null : Number(p.construction_activity_id),
        compound_land_id: p.scope === 'project' ? null : (p.compound_land_id ?? null),
        building_id: p.scope === 'property' ? (p.building_id ?? null) : null,
        rate: num(p.rate), contingency_percent: num(p.contingency_percent), inflation_percent: num(p.inflation_percent),
        start_month: Math.round(num(p.start_month)), duration_months: p.duration_months === '' || p.duration_months === null ? null : Math.round(num(p.duration_months)),
        down_percent: num(p.down_percent),
        balance_rows: p.balance_rows.map((r) => ({ percent: num(r.percent), days: Math.round(num(r.days)) })),
        retention_percent: num(p.retention_percent), retention_release_months: Math.round(num(p.retention_release_months)),
        adjust_weights: p.adjust_prices ? p.adjust_weights.filter((w) => w.factor_id !== '' && w.factor_id !== null).map((w) => ({ factor_id: Number(w.factor_id), weight: num(w.weight) })) : [],
        manual_split: p.scope === 'project' ? Object.fromEntries(Object.entries(p.manual_split).map(([k, v]) => [k, num(v)])) : {},
    };
}

/** Down payment + every balance rate. Must be 100. */
export function paymentTotal(p) {
    return Math.round((num(p.down_percent) + p.balance_rows.reduce((s, r) => s + num(r.percent), 0)) * 10000) / 10000;
}

export function weightsTotal(p) {
    return p.adjust_weights.reduce((s, w) => s + num(w.weight), 0);
}

export function manualTotal(p) {
    return Object.values(p.manual_split).reduce((s, v) => s + num(v), 0);
}

/** The area and units this plan builds, from the study's phases and properties. */
export function scopeNumbers(p, inventory) {
    let props = [];
    inventory.forEach((ph) => {
        if (p.scope === 'project') props = props.concat(ph.properties);
        else if (ph.id === (p.compound_land_id ?? null)) props = props.concat(p.scope === 'property' ? ph.properties.filter((x) => x.id === Number(p.building_id)) : ph.properties);
    });
    return { bua: props.reduce((s, x) => s + x.bua, 0), units: props.reduce((s, x) => s + x.units, 0), properties: props.length };
}

/** The cost before contingency: rate × area, a lump sum, or rate × units. */
export function baseCost(p, inventory) {
    const n = scopeNumbers(p, inventory);
    const rate = num(p.rate);
    // A service item is typed as an area and a rate (or one lump sum), whatever the phase builds.
    if (p.kind === 'service') return p.cost_mode === 'lump_sum' ? rate : rate * num(p.quantity_sqm);
    if (p.cost_mode === 'lump_sum') return rate;
    if (p.cost_mode === 'per_unit') return rate * n.units;
    return rate * n.bua;
}

/** "Masonry · Mas-Sub-1" or "New plan". */
export function planName(p, activities, fallback = 'New plan') {
    if (p.kind === 'service') return String(p.service_name || '').trim() || fallback;
    const a = activities.find((x) => x.id === Number(p.construction_activity_id));
    if (!a) return fallback;
    return p.sub_activity ? `${a.name} · ${p.sub_activity}` : a.name;
}

/** One line per payment row: "Down payment 20%", "40% — 30 days after delivery" … */
export function paymentLines(p, t) {
    const out = [];
    if (num(p.down_percent) > 0) out.push({ key: 'down', text: t('Down payment :p%', { p: num(p.down_percent) }) });
    p.balance_rows.forEach((r, i) => out.push({ key: 'b' + i, text: t(':p% — :d days after delivery', { p: num(r.percent), d: num(r.days) }) }));
    if (num(p.retention_percent) > 0) out.push({ key: 'ret', text: t('Retention :p%, released :m months after the end', { p: num(p.retention_percent), m: num(p.retention_release_months) }) });
    return out;
}

/** Work done and cash paid, added up by calendar year (for the bars). */
export function yearly(monthly, startYm) {
    const years = new Map();
    const len = Math.max(monthly?.work?.length || 0, monthly?.cash?.length || 0);
    for (let m = 0; m < len; m++) {
        const ym = addMonthsToYYYYMM(startYm, m);
        const y = ym ? Number(ym.slice(0, 4)) : m;
        const row = years.get(y) || { year: y, sales: 0, collections: 0 };
        row.sales += monthly.work?.[m] || 0;
        row.collections += monthly.cash?.[m] || 0;
        years.set(y, row);
    }
    return [...years.values()].sort((a, b) => a.year - b.year);
}
