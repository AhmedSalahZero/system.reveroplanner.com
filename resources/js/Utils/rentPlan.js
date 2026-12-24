/**
 * Utils/rentPlan.js
 *
 * The small pure helpers behind the Rent Plan page (no screen in here, so each can be tested alone).
 * The money maths is on the server (RentPlanEngine); this file only shapes the form and the little
 * numbers the page shows while the user types.
 */

export const SPREADS = [
    { key: 's_curve', label: 'S-curve',      hint: 'Slow start, busy middle, slow end — the most realistic.' },
    { key: 'even',    label: 'Even',         hint: 'The same number of units is leased every month.' },
    { key: 'front',   label: 'Front-loaded', hint: 'Most units are leased in the first months.' },
    { key: 'back',    label: 'Back-loaded',  hint: 'Most units are leased near the end.' },
];

export const COLLECTIONS = [
    { key: 'monthly',   icon: 'ti-calendar-month', label: 'Monthly in advance',   hint: 'The rent of each month is paid on its first day.' },
    { key: 'quarterly', icon: 'ti-calendar-event', label: 'Quarterly in advance', hint: 'Three months of rent are paid together, on the first day of each quarter of the lease.' },
];

/** What a phase starts with (the same values as RentPlan::defaults() on the server). */
export const PLAN_DEFAULTS = {
    rent_start_after: 3, leasing_period_months: 12, rent_duration_months: null, spread: 's_curve',
    collection: 'monthly', lease_years: 1, insurance_months: 2, rent_increase_percent: 0, unit_rows: [],
};

/** One row per unit type that has units for rent, keeping anything already typed for it. */
export function rowsFor(inventory, saved = []) {
    const byKey = new Map((saved || []).map((r) => [r.key, r]));
    return inventory.unit_types.map((t) => ({
        key: t.key, units_for_rent: null, rent_per_unit: null, rent_per_sqm: null, ...(byKey.get(t.key) || {}),
    }));
}

export function planForm(plan, inventory) {
    const p = { ...PLAN_DEFAULTS, ...plan };
    return { ...p, unit_rows: rowsFor(inventory, p.unit_rows) };
}

/** The whole phase as the form holds it. */
export function phaseForm(phase) {
    return { phase_id: phase.id, plan: planForm(phase.plan || {}, phase.inventory) };
}

/** What is sent to the server (the same shape for the preview and for Save). */
export function phasePayload(phase) {
    return { phase_id: phase.phase_id, plan: { ...phase.plan, unit_rows: phase.plan.unit_rows.map((r) => ({ ...r })) } };
}

export function isTyped(v) {
    return v !== null && v !== undefined && v !== '' && !Number.isNaN(Number(v));
}

/** The units of a type that are rented: the number typed, or all that are left. */
export function unitsRented(type, row) {
    if (!isTyped(row?.units_for_rent)) return Number(type.for_rent) || 0;
    return Math.max(0, Math.min(Number(type.for_rent) || 0, Number(row.units_for_rent)));
}

/** The monthly rent of ONE unit: typed per unit, else typed per m² × its area, else 0. */
export function unitRent(type, row) {
    const perUnit = Number(row?.rent_per_unit) || 0;
    if (perUnit > 0) return perUnit;
    return Math.max(0, Number(row?.rent_per_sqm) || 0) * (Number(type.saleable_area_sqm) || 0);
}

/** Which rent counts: 'unit' (typed per unit), 'sqm' (typed per m²) or 'none'. */
export function rentSource(row) {
    if ((Number(row?.rent_per_unit) || 0) > 0) return 'unit';
    if ((Number(row?.rent_per_sqm) || 0) > 0) return 'sqm';
    return 'none';
}

/** How many months are left to the end of the lease term (used for the plain-words line). */
export function leaseMonths(years) {
    return Math.max(1, Number(years) || 1) * 12;
}
