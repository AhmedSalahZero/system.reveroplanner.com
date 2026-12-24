/**
 * Utils/landSplit.js
 *
 * One land bought as a whole, then split between phases by share.
 * Worked example: 100,000 m² for 500,000,000 -> 5,000 per m².
 * Phase 1 takes 60%: 60,000 m² for 300,000,000 (still 5,000 per m²).
 * Same numbers as the server (LandSplitService), so the screen can show
 * them live while typing, before anything is saved.
 */
import { shareStatus } from '@/Utils/landUse';

export const LAND_MODES = ['per_phase', 'whole'];

const num = (v) => {
    if (v === null || v === undefined || v === '') return null;
    const n = Number(v);
    return Number.isFinite(n) ? n : null;
};
const round2 = (n) => Math.round(n * 100) / 100;

/** What a phase gets of the whole land. null parts mean "not filled in yet". */
export function splitFor(whole, share) {
    const area = num(whole?.land_area_sqm);
    const cost = num(whole?.total_land_cost);
    const pct = num(share);
    return {
        area: area !== null && pct !== null ? round2(area * pct / 100) : null,
        cost: cost !== null && pct !== null ? round2(cost * pct / 100) : null,
    };
}

/**
 * What every phase gets, in the order of the phases. When the shares cover the whole land the last phase that has
 * one takes what the others leave, so the phases add up to the land.
 */
export function splitBetween(whole, shares) {
    const parts = (shares || []).map((share) => splitFor(whole, share));
    const last = (shares || []).reduce((found, share, i) => (Number(share) > 0 ? i : found), -1);
    const total = (shares || []).reduce((sum, share) => sum + (Number(share) || 0), 0);
    if (last < 0 || Math.abs(total - 100) > 0.01) return parts;
    const rest = (all, key) => (all === null ? null : round2(all - parts.reduce((sum, p, i) => sum + (i === last ? 0 : p[key] || 0), 0)));
    parts[last] = { area: rest(num(whole?.land_area_sqm), 'area'), cost: rest(num(whole?.total_land_cost), 'cost') };
    return parts;
}

/** Cost of one m² of the whole land. */
export function costPerSqm(whole) {
    const area = num(whole?.land_area_sqm);
    const cost = num(whole?.total_land_cost);
    return area && cost !== null ? round2(cost / area) : null;
}

/** 'ok' / 'short' / 'over' for the phase shares (same wording rules as Land Use). */
export function phaseShareStatus(phases) {
    return shareStatus((phases || []).map((p) => ({ land_share_percent: p.share })));
}
