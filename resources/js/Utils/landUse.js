/**
 * Utils/landUse.js
 *
 * The Land Use & Permits arithmetic, in one place so the page and the
 * tests use the very same numbers.
 *
 *   land share      = land area x share %
 *   footprint       = land share x permitted construction %
 *   permitted BUA   = footprint x max floors
 *
 * Worked example: 100,000 m² of land, Residential 50% -> 50,000 m²;
 * 60% construction -> 30,000 m² footprint; 4 floors -> 120,000 m² BUA.
 *
 * Nothing here blocks anything: it only describes. Empty or invalid
 * numbers count as "not filled in yet" (null), never as zero, so the
 * page can say "fill this in" instead of showing a wrong 0.
 */

export const LAND_USE_CATEGORIES = ['residential', 'commercial', 'administrative', 'medical', 'service'];

export const LAND_USE_LABELS = {
    residential:    'Residential',
    commercial:     'Commercial',
    administrative: 'Administrative',
    medical:        'Medical',
    service:        'Service & Common Areas',
};

function num(v) {
    if (v === null || v === undefined || v === '') return null;
    const n = Number(v);
    return Number.isFinite(n) ? n : null;
}

const round2 = (n) => Math.round(n * 100) / 100;

/** What the permit allows for one activity row on a land of `landArea` m². */
export function permitFor(landArea, row) {
    const area  = num(landArea);
    const share = num(row?.land_share_percent);
    const pct   = num(row?.construction_percent);
    const floors = num(row?.max_floors);

    const landSqm = area !== null && share !== null ? round2(area * share / 100) : null;
    const footprint = landSqm !== null && pct !== null ? round2(landSqm * pct / 100) : null;

    let permitBua = null;
    if (footprint !== null && floors !== null && floors > 0) permitBua = round2(footprint * floors);

    return { landSqm, footprint, floors, permitBua };
}

/** Sum of the land shares typed so far (empty counts as 0). */
export function totalShare(rows) {
    return round2((rows || []).reduce((sum, r) => sum + (num(r.land_share_percent) ?? 0), 0));
}

/** 'ok' = exactly 100%, 'short' = land left unassigned, 'over' = more than the whole land. */
export function shareStatus(rows) {
    const total = totalShare(rows);
    if (total === 100) return { state: 'ok', total, diff: 0 };
    if (total < 100) return { state: 'short', total, diff: round2(100 - total) };
    return { state: 'over', total, diff: round2(total - 100) };
}

/** Starting rows for a project that has none yet: its categories, sharing the land equally. */
export function defaultRows(categories) {
    const list = (categories || []).filter((c) => LAND_USE_CATEGORIES.includes(c));
    if (!list.length) return [];
    const each = Math.floor((100 / list.length) * 100) / 100;
    return list.map((category, i) => ({
        category,
        land_share_percent: i === 0 ? round2(100 - each * (list.length - 1)) : each,
        construction_percent: null,
        max_floors: null,
        count_basements: false,
        count_roofs: false,
    }));
}

/** Whole numbers with thousands commas: 120000 -> '120,000'. */
export function fmtArea(n) {
    return Number(n).toLocaleString('en-US', { maximumFractionDigits: 0 });
}

/** Service & Common Areas is the one activity where construction % and floors may stay empty. */
export function isOptionalCategory(category) {
    return category === 'service';
}

/** Rows that still miss construction above 0 or at least 1 floor (not counting Service & Common Areas). */
export function rowsMissingPermit(rows) {
    return (rows || []).filter((r) => !isOptionalCategory(r.category)
        && !(Number(r.construction_percent) > 0 && Number(r.max_floors) >= 1));
}
