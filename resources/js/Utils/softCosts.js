/**
 * Utils/softCosts.js
 *
 * Small helpers for the Soft Cost & Expenses page (no Vue, no server): the choices a plan offers for
 * each category, turning a saved plan into a form and back into what is sent, the payment-rows check,
 * the words that describe a plan, and the yearly bars.
 * The monthly numbers themselves are worked out by the server.
 */
import { addMonthsToYYYYMM } from '@/Utils/dateOffset';

/** Soft Cost and Other OPEX join the cost of the buildings (cost of service); the rest are SG&A. */
export const SERVICE_CATEGORIES = ['cost_of_service', 'other_opex'];

export const SOFT_TYPES = [
    { key: 'lump_sum', icon: 'ti-cash', name: 'Lump sum', hint: 'One amount, spread over the months it lasts.' },
    { key: 'pct_construction', icon: 'ti-hammer', name: '% of construction cost', hint: 'A % of the construction cost of the scope.' },
    { key: 'pct_sales', icon: 'ti-chart-line', name: '% of sales / rent', hint: 'A % of the sales, the rent or both: see "This cost belongs to".' },
    { key: 'pct_land', icon: 'ti-map-pin', name: '% of land cost', hint: 'A % of the land cost of the scope.' },
    { key: 'pct_collection', icon: 'ti-wallet', name: '% of collection', hint: 'A % of the cash collected from buyers, from rent or both.' },
];

export const RUNNING_TYPES = [
    { key: 'monthly', icon: 'ti-calendar-repeat', name: 'Monthly recurring amount', hint: 'The same amount every month.' },
    { key: 'pct_sales', icon: 'ti-chart-line', name: '% of sales / rent', hint: 'A % of each month\'s sales, rent or both.' },
    { key: 'pct_construction', icon: 'ti-hammer', name: '% of construction cost', hint: 'A % of the construction work of each month.' },
    { key: 'pct_collection', icon: 'ti-wallet', name: '% of collection', hint: 'A % of the cash collected in each month, from buyers, from rent or both.' },
    { key: 'one_time', icon: 'ti-flag', name: 'One time', hint: 'One amount, spread over the months it is amortized.' },
];

export const BASES = [
    { key: 'land', name: 'Land area' },
    { key: 'bua', name: 'Built-up area' },
    { key: 'sellable', name: 'Saleable area' },
    { key: 'units', name: 'Number of units' },
    { key: 'sales', name: 'Sales value' },
    { key: 'manual', name: 'My own %' },
];

const num = (v) => (v === '' || v === null || v === undefined || isNaN(Number(v)) ? 0 : Number(v));

export const isSoft = (category) => category === 'cost_of_service';
export const isService = (category) => SERVICE_CATEGORIES.includes(category);

/** The ways to enter the amount of a category. */
export const amountTypes = (category) => (isSoft(category) ? SOFT_TYPES : RUNNING_TYPES);

/** A % (not money)? */
export const isPercent = (type) => String(type).startsWith('pct_');

/** The payment choices that make sense for this category and amount type. */
export function paymentModes(category, type) {
    if (isSoft(category) || type === 'one_time') {
        return [
            { key: 'cash', icon: 'ti-cash', name: 'Cash', hint: isSoft(category) ? 'Paid in the month it is incurred.' : 'All paid in the first month.' },
            { key: 'custom', icon: 'ti-adjustments', name: 'Customized', hint: 'Rates and due days of your own.' },
        ];
    }

    return [
        { key: 'monthly', icon: 'ti-calendar-month', name: 'Monthly', hint: 'Paid in the month it is incurred.' },
        { key: 'quarterly_advance', icon: 'ti-calendar-stats', name: 'Quarterly in advance', hint: 'Every 3 months, the next 3 months paid at the start.' },
        { key: 'annual_advance', icon: 'ti-calendar-event', name: 'Annually in advance', hint: 'Every 12 months, the next 12 months paid at the start.' },
        { key: 'custom', icon: 'ti-adjustments', name: 'Customized', hint: 'Rates and due days of your own.' },
    ];
}

/** Keep the amount type and the payment mode valid after the category or the amount type changed. */
export function normalise(p) {
    const types = amountTypes(p.category).map((x) => x.key);
    if (!types.includes(p.amount_type)) p.amount_type = types[0];
    const modes = paymentModes(p.category, p.amount_type).map((x) => x.key);
    if (!modes.includes(p.payment_mode)) p.payment_mode = modes[0];
    if (p.payment_mode === 'custom' && p.payment_rows.length === 0) p.payment_rows = [{ percent: 50, days: 0 }, { percent: 50, days: 30 }];
    return p;
}

/** Choosing a category drops an item that belongs to another one. */
export function chooseCategory(p, category, items) {
    p.category = category;
    const it = items.find((x) => x.id === Number(p.expense_item_id));
    if (!it || it.category !== category) p.expense_item_id = '';
    return normalise(p);
}

export function planForm(p) {
    return {
        id: p.id ?? null,
        category: p.category ?? 'cost_of_service',
        expense_item_id: p.expense_item_id ?? '',
        scope: p.scope ?? 'phase',
        compound_land_id: p.compound_land_id ?? null,
        building_id: p.building_id ?? null,
        allocation_base: p.allocation_base ?? 'bua',
        manual_split: { ...(p.manual_split || {}) },
        amount_type: p.amount_type ?? 'lump_sum',
        amount: p.amount ?? 0,
        start_month: p.start_month ?? 0,
        duration_months: p.duration_months ?? 12,
        payment_mode: p.payment_mode ?? 'cash',
        payment_rows: (p.payment_rows || []).map((r) => ({ percent: r.percent, days: r.days })),
        applies_to: p.applies_to ?? 'both',
        notes: p.notes ?? '',
    };
}

/** A new plan: a Soft Cost on the first phase. */
export function newPlan(defaults, phases, category = 'cost_of_service') {
    const first = phases[0] || { id: null };
    return normalise(planForm({ ...defaults, category, scope: 'phase', compound_land_id: first.id ?? null }));
}

/** What is sent to the server (numbers as numbers, empty things as null). */
export function payload(p) {
    return {
        ...p,
        id: p.id || null,
        expense_item_id: p.expense_item_id === '' || p.expense_item_id === null ? null : Number(p.expense_item_id),
        compound_land_id: p.scope === 'project' ? null : (p.compound_land_id ?? null),
        building_id: p.scope === 'property' ? (p.building_id ?? null) : null,
        amount: num(p.amount),
        start_month: Math.round(num(p.start_month)), duration_months: p.duration_months === '' || p.duration_months === null ? null : Math.round(num(p.duration_months)),
        payment_rows: p.payment_mode === 'custom' ? p.payment_rows.map((r) => ({ percent: num(r.percent), days: Math.round(num(r.days)) })) : [],
        manual_split: p.allocation_base === 'manual' && p.scope !== 'property' ? Object.fromEntries(Object.entries(p.manual_split).map(([k, v]) => [k, num(v)])) : {},
    };
}

/** The custom payment rows added up. Must be 100 when the payment is customized. */
export function rowsTotal(p) {
    return Math.round(p.payment_rows.reduce((s, r) => s + num(r.percent), 0) * 10000) / 10000;
}

export function manualTotal(p) {
    return Object.values(p.manual_split).reduce((s, v) => s + num(v), 0);
}

/** The payment is fine: not customized, or rows adding up to 100. */
export const paymentOk = (p) => p.payment_mode !== 'custom' || Math.abs(rowsTotal(p) - 100) < 0.001;

/** The things this plan is shared between: phases for an all-phases plan, properties for a one-phase plan. */
export function manualTargets(p, phases) {
    if (p.scope === 'project') return phases.map((ph) => ({ key: String(ph.id ?? 0), name: ph.name }));
    if (p.scope === 'phase') {
        const ph = phases.find((x) => x.id === (p.compound_land_id ?? null)) || phases[0];
        return (ph?.properties || []).map((x) => ({ key: String(x.id), name: x.name }));
    }
    return [];
}

/** "Architectural design" or "New plan". */
export function planName(p, items, fallback = 'New plan') {
    const it = items.find((x) => x.id === Number(p.expense_item_id));
    return it ? it.name : fallback;
}

/** One line per payment row for a customized payment. */
export function paymentLines(p, t) {
    if (p.payment_mode !== 'custom') return [];
    return p.payment_rows.map((r, i) => ({ key: 'r' + i, text: t(':p% — :d days after it is incurred', { p: num(r.percent), d: num(r.days) }) }));
}

/** Expense and cash paid, added up by calendar year (for the bars). */
export function yearly(monthly, startYm) {
    const years = new Map();
    const pick = (k, m) => monthly?.[k]?.[m] || 0;
    const len = Math.max(...['service_expense', 'sga_expense', 'service_cash', 'sga_cash'].map((k) => monthly?.[k]?.length || 0), 0);
    for (let m = 0; m < len; m++) {
        const ym = addMonthsToYYYYMM(startYm, m);
        const y = ym ? Number(ym.slice(0, 4)) : m;
        const row = years.get(y) || { year: y, sales: 0, collections: 0 };
        row.sales += pick('service_expense', m) + pick('sga_expense', m);
        row.collections += pick('service_cash', m) + pick('sga_cash', m);
        years.set(y, row);
    }
    return [...years.values()].sort((a, b) => a.year - b.year);
}
