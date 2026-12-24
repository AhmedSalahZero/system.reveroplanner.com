/**
 * Utils/property.js — the rules and arithmetic of the ONE property form.
 *
 * Used by Components/PropertyForm.vue (Property Bank, single/multi-building
 * studies and compound phases all share it) and unit-tested on their own.
 *
 *  - a property has 1+ uses; a floor keeps a non-empty subset of them;
 *    a unit's use always comes from its floor;
 *  - footprint = plot x permitted construction %;
 *  - floor BUA = footprint x floor % x floor count;
 *  - floor saleable = BUA divided by an efficiency factor, or BUA plus a mark-up %;
 *  - a floor's units may not hold more saleable area than the floor supplies.
 */
export const USE_LABELS = {
    residential: 'Residential', commercial: 'Commercial',
    administrative: 'Administrative', medical: 'Medical',
};

export const POSITION_LABELS = {
    front: 'Front', back: 'Back', side: 'Side', front_corner: 'Front-Corner',
};

const r2 = (n) => Math.round(n * 100) / 100;

export function blankUnit(floorUses = [], u = {}) {
    return {
        ...(u.id ? { id: u.id } : {}),
        category: u.category ?? (floorUses[0] ?? null),
        property_type_id: u.property_type_id ?? null,
        position: u.position ?? null,
        name: u.name ?? '',
        count: u.count ?? 1,
        unique_count: u.unique_count ?? 0,
        uniqueness_price_percent: u.uniqueness_price_percent ?? null,
        saleable_area_sqm: u.saleable_area_sqm ?? null,
        garden_sqm: u.garden_sqm ?? null,
        roof_sqm: u.roof_sqm ?? null,
        parking_sqm: u.parking_sqm ?? null,
        parking_slot_count: u.parking_slot_count ?? null,
        storage_sqm: u.storage_sqm ?? null,
        other_sqm: u.other_sqm ?? null,
        other_label: u.other_label ?? '',
    };
}

export function blankFloor(propertyUses = [], row = {}) {
    const categories = (row.categories && row.categories.length ? row.categories : propertyUses).slice();
    return {
        floor_type_id: row.floor_type_id ?? null,
        count: row.count ?? 1,
        construction_percent: row.construction_percent ?? 100,
        categories,
        saleable_conversion_mode: row.saleable_conversion_mode ?? 'divide',
        saleable_conversion_value: row.saleable_conversion_value ?? 1,
        units: (row.units ?? []).map((u) => blankUnit(categories, u)),
    };
}

/** What the server sent -> the form's data. `initial.whole_unit` is the whole-building unit (any key). */
export function normaliseProperty(p, allowedUses = []) {
    const uses = (p.categories && p.categories.length ? p.categories : allowedUses.slice(0, 1)).slice();
    return {
        name: p.name ?? '',
        categories: uses,
        plot_area_sqm: p.plot_area_sqm ?? null,
        count: p.count ?? 1,
        permitted_construction_percent: p.permitted_construction_percent ?? null,
        selling_structure: p.selling_structure ?? 'per_floor',
        whole_unit: blankUnit(uses, p.whole_unit ?? {}),
        floors: (p.floors ?? []).map((f) => blankFloor(uses, f)),
    };
}

/** Floors and units may only use what the property itself has. */
export function syncToPropertyUses(form) {
    const allowed = form.categories;
    (form.floors || []).forEach((row) => {
        row.categories = row.categories.filter((c) => allowed.includes(c));
        if (!row.categories.length) row.categories = [...allowed];
        row.units.forEach((u) => {
            if (!row.categories.includes(u.category)) {
                u.category = row.categories[0] ?? null;
                u.property_type_id = null;
            }
        });
    });
    const w = form.whole_unit;
    if (w && !allowed.includes(w.category)) {
        w.category = allowed[0] ?? null;
        w.property_type_id = null;
    }
}

/** Add or remove a use on the property — it always keeps at least one. */
export function toggleUse(form, use) {
    const i = form.categories.indexOf(use);
    if (i === -1) {
        form.categories.push(use);
    } else {
        if (form.categories.length === 1) return;
        form.categories.splice(i, 1);
    }
    syncToPropertyUses(form);
}

/** Add or remove a use on a floor — at least one stays, and only the property's uses are offered. */
export function toggleFloorUse(row, use) {
    const i = row.categories.indexOf(use);
    if (i === -1) {
        row.categories.push(use);
    } else {
        if (row.categories.length === 1) return;
        row.categories.splice(i, 1);
    }
    row.units.forEach((u) => {
        if (!row.categories.includes(u.category)) {
            u.category = row.categories[0] ?? null;
            u.property_type_id = null;
        }
    });
}

export function typeOptionsFor(byCategory, use) {
    return (byCategory && byCategory[use]) || [];
}

export function footprintOf(p) {
    if (!p.plot_area_sqm || !p.permitted_construction_percent) return 0;
    return r2(p.plot_area_sqm * p.permitted_construction_percent / 100);
}

export function floorBua(footprint, row) {
    return r2(footprint * (row.construction_percent || 0) / 100 * (row.count || 0));
}

export function floorSaleable(footprint, row) {
    const bua = floorBua(footprint, row);
    if (row.saleable_conversion_mode === 'markup') return r2(bua * (1 + (row.saleable_conversion_value || 0) / 100));
    return row.saleable_conversion_value > 0 ? r2(bua / row.saleable_conversion_value) : 0;
}

export function unitSaleable(u) {
    return r2((u.count || 0) * (u.saleable_area_sqm || 0));
}

export function floorUnitsTotal(row) {
    return row.units.reduce((s, u) => s + unitSaleable(u), 0);
}

export function floorUnitCount(row) {
    return row.units.reduce((s, u) => s + (Number(u.count) || 0), 0);
}

export function floorRemaining(footprint, row) {
    return r2(floorSaleable(footprint, row) - floorUnitsTotal(row));
}

export function floorOver(footprint, row) {
    return floorRemaining(footprint, row) < -0.01;
}
