/**
 * Utils/serviceAllocation.js
 *
 * Service & Common Areas (roads, clubhouse, mosque ...) are not sold, but
 * their land and their cost are shared between the activities that ARE
 * sold. This file does the sharing, so the page and the tests use the
 * very same numbers.
 *
 * Worked examples (also in the tests):
 *  - Land 100,000 m² for 500,000,000 = 5,000 per m². Residential 50%,
 *    Commercial 25%, Administrative 15%, Service 10%. The service land
 *    costs 10,000 m² x 5,000 = 50,000,000, shared by land area:
 *    Residential gets 50/90 = 27,777,778, so its adjusted land cost is
 *    250,000,000 + 27,777,778 = 277,777,778 (5,556 per m²).
 *  - An 8,000,000 clubhouse shared by sellable area 90,000 / 30,000 /
 *    20,000 m² = 5,142,857 / 1,714,286 / 1,142,857 (adds up to 8,000,000).
 *
 * Money is shared in whole units; the leftover units go to the largest
 * remainders, so the parts ALWAYS add up to the total.
 * Missing numbers are "not filled in yet" (a problem), never a silent 0.
 */

export const BASES = ['land_area', 'bua', 'sellable_area', 'equal', 'custom'];

export const BASIS_LABELS = {
    land_area:     'Land area',
    bua:           'Building area (BUA)',
    sellable_area: 'Sellable area',
    equal:         'Equal split',
    custom:        'Custom',
};

export const KIND_LABELS = {
    road:      'Roads',
    green:     'Green areas',
    landscape: 'Landscape',
    clubhouse: 'Clubhouse',
    mosque:    'Mosque',
    other:     'Other',
};

export const COST_METHODS = {
    lump_sum:      'Lump sum',
    per_built_sqm: 'Rate per m² built',
    per_land_sqm:  'Rate per m² of land',
};

const num = (v) => {
    if (v === null || v === undefined || v === '') return null;
    const n = Number(v);
    return Number.isFinite(n) ? n : null;
};
const round2 = (n) => Math.round(n * 100) / 100;

/** The activities that are sold (everything except the service line). */
export const soldRows = (rows) => (rows || []).filter((r) => r.category !== 'service');

/** m² of land an activity gets. */
export function landSqmOf(landArea, row) {
    const area = num(landArea);
    const share = num(row?.land_share_percent);
    return area !== null && share !== null ? round2(area * share / 100) : 0;
}

/** Cost of one m² of the land. */
export function costPerSqm(landArea, landCost) {
    const area = num(landArea);
    const cost = num(landCost);
    return area && cost !== null ? cost / area : null;
}

/** Share `amount` by `weights` in whole units; the parts add up to the total. null when there is nothing to share by. */
export function distribute(amount, weights) {
    const total = Math.round(num(amount) ?? 0);
    const sum = weights.reduce((s, w) => s + (num(w) ?? 0), 0);
    if (sum <= 0) return null;
    const exact = weights.map((w) => total * (num(w) ?? 0) / sum);
    const parts = exact.map(Math.floor);
    let left = total - parts.reduce((s, p) => s + p, 0);
    const order = exact.map((e, i) => [e - Math.floor(e), i]).sort((a, b) => b[0] - a[0] || a[1] - b[1]);
    for (let k = 0; left > 0 && k < order.length; k++, left--) parts[order[k][1]] += 1;
    return parts;
}

/** A custom split must add up to exactly 100%. */
export const customTotal = (shares) => round2(Object.values(shares || {}).reduce((s, v) => s + (num(v) ?? 0), 0));

/**
 * Share one amount between the sold activities.
 * Returns { shares: [{category, amount}], problem } — problem is null,
 * 'no_activities', 'missing_measure' (the chosen basis has no numbers yet) or 'custom_not_100'.
 */
export function allocateAmount(amount, basis, rows, landArea, customShares) {
    const sold = soldRows(rows);
    if (!sold.length) return { shares: [], problem: 'no_activities' };

    let weights;
    if (basis === 'custom') {
        if (customTotal(customShares) !== 100) return { shares: [], problem: 'custom_not_100' };
        weights = sold.map((r) => num(customShares?.[r.category]) ?? 0);
    } else if (basis === 'equal') {
        weights = sold.map(() => 1);
    } else if (basis === 'bua') {
        weights = sold.map((r) => num(r.planned_bua) ?? 0);
    } else if (basis === 'sellable_area') {
        weights = sold.map((r) => num(r.planned_sellable) ?? 0);
    } else {
        weights = sold.map((r) => landSqmOf(landArea, r));
    }

    const parts = distribute(amount, weights);
    if (!parts) return { shares: [], problem: 'missing_measure' };
    return { shares: sold.map((r, i) => ({ category: r.category, amount: parts[i] })), problem: null };
}

/**
 * A shared item (main gate, central clubhouse) is split between the phases by %.
 * Returns { phaseId: amount } in whole units that add up to the total.
 * Example: 10,000,000 split 60 / 40 = 6,000,000 and 4,000,000.
 */
export function phaseParts(total, phaseShares, phaseIds) {
    const parts = distribute(total, phaseIds.map((id) => num(phaseShares?.[id]) ?? 0));
    const out = {};
    phaseIds.forEach((id, i) => { out[id] = parts ? parts[i] : 0; });
    return out;
}

/** Default split of a new shared item: by each phase's land area (last phase takes the rounding). */
export function defaultPhaseShares(phases) {
    const total = phases.reduce((s, p) => s + (num(p.land_area_sqm) ?? 0), 0);
    const out = {};
    let given = 0;
    phases.forEach((p, i) => {
        const pct = i === phases.length - 1
            ? round2(100 - given)
            : (total > 0 ? round2((num(p.land_area_sqm) ?? 0) / total * 100) : round2(100 / phases.length));
        out[p.id] = pct;
        given = round2(given + pct);
    });
    return out;
}

/** What a service item costs in total. */
export function itemCost(item) {
    const amount = num(item?.amount) ?? 0;
    if (item?.cost_method === 'lump_sum' || !item?.cost_method) return amount;
    return round2(amount * (num(item?.quantity_sqm) ?? 0));
}

/** The basis an item really uses: its own, or the project default. */
export const effectiveBasis = (item, defaultBasis) => item?.basis || defaultBasis;

/** Each item with its total cost and how it is shared. */
export function itemShares(items, rows, landArea, defaultBasis) {
    return (items || []).map((item) => {
        const total = itemCost(item);
        const basis = effectiveBasis(item, defaultBasis);
        return { total, basis, ...allocateAmount(total, basis, rows, landArea, item.custom_shares) };
    });
}

/**
 * Land cost per sold activity: its own land at the land's cost per m², plus
 * its share of the land the service areas take (shared by the default basis).
 */
export function adjustedLand({ landArea, landCost, rows, defaultBasis }) {
    const perSqm = costPerSqm(landArea, landCost);
    const service = (rows || []).find((r) => r.category === 'service');
    const serviceSqm = service ? landSqmOf(landArea, service) : 0;
    const serviceLandCost = perSqm !== null ? Math.round(serviceSqm * perSqm) : 0;
    const split = serviceLandCost > 0
        ? allocateAmount(serviceLandCost, defaultBasis, rows, landArea, null)
        : { shares: soldRows(rows).map((r) => ({ category: r.category, amount: 0 })), problem: null };

    const lines = soldRows(rows).map((r) => {
        const sqm = landSqmOf(landArea, r);
        const direct = perSqm !== null ? Math.round(sqm * perSqm) : 0;
        const fromService = split.shares.find((s) => s.category === r.category)?.amount ?? 0;
        const adjusted = direct + fromService;
        return { category: r.category, sqm, direct, fromService, adjusted, adjustedPerSqm: sqm > 0 ? round2(adjusted / sqm) : null };
    });

    return { perSqm: perSqm !== null ? round2(perSqm) : null, serviceSqm, serviceLandCost, problem: split.problem, lines };
}

/** Per activity: its adjusted land cost + its share of every service item. */
export function totalsByCategory({ landArea, landCost, rows, defaultBasis, items }) {
    const land = adjustedLand({ landArea, landCost, rows, defaultBasis });
    const shared = itemShares(items, rows, landArea, defaultBasis);
    return soldRows(rows).map((r) => {
        const l = land.lines.find((x) => x.category === r.category);
        const service = shared.reduce((s, it) => s + (it.shares.find((x) => x.category === r.category)?.amount ?? 0), 0);
        return { category: r.category, land: l?.adjusted ?? 0, service, total: (l?.adjusted ?? 0) + service };
    });
}
