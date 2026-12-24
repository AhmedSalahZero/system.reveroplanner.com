/**
 * Utils/landCost.js
 *
 * The small calculations behind the Land Cost page, kept apart from the page
 * so they can be tested with plain numbers. The server (LandCostService) does
 * the same counting when saving — the page only shows it live while typing.
 *
 * A "unit option" is one unit type inside one property:
 *   { key, phase_id, phase_name, building_id, building_name, unit_name,
 *     floor_type_id, floor_type_name, project_type, saleable_area_sqm, total }
 * A "swap row" is one line the user typed: a phase, a property, a unit type
 * (option_key) and a count of units.
 */

const num = (v) => {
    if (v === null || v === undefined || v === '') return 0;
    const n = Number(v);
    return Number.isFinite(n) ? n : 0;
};
const round2 = (n) => Math.round(n * 100) / 100;

/** The properties a phase has (all properties when there are no phases). */
export function propertiesOf(options, phaseId) {
    const seen = new Map();
    for (const o of options || []) {
        if (phaseId !== null && phaseId !== undefined && o.phase_id !== phaseId) continue;
        if (!seen.has(o.building_id)) {
            seen.set(o.building_id, { building_id: o.building_id, building_name: o.building_name, phase_id: o.phase_id });
        }
    }
    return [...seen.values()];
}

/** The unit types of one property. */
export function unitTypesOf(options, buildingId) {
    return (options || []).filter((o) => o.building_id === buildingId);
}

/** The option a swap row points to, or null while the row is not complete. */
export function optionOfRow(options, row) {
    return (options || []).find((o) => o.key === row?.option_key) || null;
}

/**
 * How many units this row may still take: all the units of its unit type,
 * minus what the OTHER rows already hand over.
 */
export function freeUnits(options, rows, index) {
    const row = rows[index];
    const option = optionOfRow(options, row);
    if (!option) return 0;
    const others = rows.reduce((sum, r, i) => (i !== index && r.option_key === row.option_key ? sum + num(r.units) : sum), 0);
    return Math.max(0, option.total - others);
}

/** Units and m² handed over by all complete rows. */
export function unitsSummary(options, rows) {
    let units = 0;
    let area = 0;
    for (const r of rows || []) {
        const o = optionOfRow(options, r);
        if (!o) continue;
        units += num(r.units);
        area += num(r.units) * num(o.saleable_area_sqm);
    }
    return { units, area: round2(area) };
}

/** A row is worth saving when it has a unit type and at least one unit. */
export function isCompleteSwap(options, row) {
    return optionOfRow(options, row) !== null && num(row.units) >= 1;
}

/**
 * Share of sales: each phase can give away at most 100% of its sales —
 * its own rows plus the all-phases rows.
 * Returns { state: 'ok' | 'over', all, perPhase: [{ id, name, own, total }] }.
 */
export function sharesStatus(rows, phases) {
    const all = (rows || []).filter((r) => r.phase_id === null || r.phase_id === undefined || r.phase_id === '')
        .reduce((s, r) => s + num(r.percent), 0);
    const perPhase = (phases || []).map((p) => {
        const own = (rows || []).filter((r) => r.phase_id === p.id).reduce((s, r) => s + num(r.percent), 0);
        return { id: p.id, name: p.name, own: round2(own), total: round2(own + all) };
    });
    const over = round2(all) > 100 || perPhase.some((p) => p.total > 100);

    return { state: over ? 'over' : 'ok', all: round2(all), perPhase };
}

/** The highest share of sales any phase gives away (the headline number). */
export function highestSharePercent(rows, phases) {
    const s = sharesStatus(rows, phases);
    if (!s.perPhase.length) return s.all;
    return Math.max(s.all, ...s.perPhase.map((p) => p.total));
}

/** Cash per m² of land (null until both numbers are known). */
export function cashPerSqm(cost, area) {
    const a = num(area);
    return a > 0 && cost !== null && cost !== '' && cost !== undefined ? round2(num(cost) / a) : null;
}
