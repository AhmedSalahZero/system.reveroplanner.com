/**
 * Utils/quickStudy.js
 *
 * The small sums the Quick Study page shows while you type (the real calculation is done on the server, on "Calculate"):
 * how many years of selling there are, the even yearly split of the sales, the built-up area, the number of units.
 * They follow QuickStudyBuilder exactly.
 */

export const USE_KEYS = ['res', 'com', 'adm', 'med'];
export const USE_NAMES = { res: 'Residential', com: 'Commercial', adm: 'Administrative', med: 'Medical' };
export const EVERY_OPTIONS = [{ value: 1, label: 'Monthly' }, { value: 3, label: 'Quarterly' }, { value: 6, label: 'Semi-annually' }];
export const LAND_MODES = [{ value: 'cash', label: 'Paid in full at the start' }, { value: 'installments', label: 'Instalments' }, { value: 'loan', label: 'Bank loan' }];
export const LOAN_INTERVALS = [{ value: 'monthly', label: 'Monthly' }, { value: 'quarterly', label: 'Quarterly' }, { value: 'semi_annual', label: 'Semi-annually' }];
export const STEP_INTERVALS = [{ value: 'quarterly', label: 'Quarterly' }, { value: 'semi_annual', label: 'Semi-annually' }, { value: 'annual', label: 'Annually' }];
export const CURVES = [{ value: 's_curve', label: 'S-curve' }, { value: 'even', label: 'Even' }, { value: 'front', label: 'Front-loaded' }, { value: 'back', label: 'Back-loaded' }];
export const LINE_TYPES = [
    { value: 'setup', label: 'Government & setup' }, { value: 'service', label: 'Soft cost' }, { value: 'marketing', label: 'Marketing' },
    { value: 'sales', label: 'Sales' }, { value: 'general', label: 'General expenses' },
];
export const BASES = [
    { value: 'fixed', label: 'A fixed amount' }, { value: 'land_pct', label: '% of the land price' }, { value: 'per_built', label: 'Per built-up m²' },
    { value: 'per_unit', label: 'Per unit' }, { value: 'build_pct', label: '% of construction' }, { value: 'sales_pct', label: '% of sales' }, { value: 'monthly', label: 'Every month' },
];

/** a one-time government or setup expense cannot be a % of sales or a monthly amount */
export function basesFor(type) {
    return type === 'setup' ? BASES.filter((b) => !['sales_pct', 'monthly'].includes(b.value)) : BASES;
}

/** What a % of marketing, sales or general expenses follows from its first month to its last (null: the line has its own start and months). */
export function followedBase(l) {
    if (!['marketing', 'sales', 'general'].includes(l.type)) return null;
    return { sales_pct: 'sales', build_pct: 'construction' }[l.basis] ?? null;
}

const num = (v) => (Number.isFinite(Number(v)) ? Number(v) : 0);

export function sellMonths(q) { return Math.max(1, num(q.years) * 12 - num(q.sales_start)); }
export function sellYears(q) { return Math.max(1, Math.ceil(sellMonths(q) / 12)); }

/** 100% spread evenly over the selling months, per year of selling (the last year takes the rounding) */
export function evenSales(salesStart, years) {
    const months = Math.max(1, num(years) * 12 - num(salesStart));
    const n = Math.ceil(months / 12);
    const out = [];
    let sum = 0;
    for (let y = 0; y < n; y++) {
        const m = Math.min(12, months - y * 12);
        out[y] = Math.round((m / months) * 1000) / 10;
        sum += out[y];
    }
    out[n - 1] = Math.round((out[n - 1] + 100 - sum) * 10) / 10;
    return out;
}

export function usedUses(q) {
    const ks = USE_KEYS.filter((k) => num(q.uses[k].area) > 0);
    return ks.length ? ks : ['res'];
}
export const unitCount = (q, k) => Math.max(1, Math.round(num(q.uses[k].area) / Math.max(1, num(q.uses[k].unit_size))));
export const saleableTotal = (q) => usedUses(q).reduce((s, k) => s + num(q.uses[k].area), 0);
/** The built-up m² of one use: typed, or its saleable area ÷ its efficiency. */
export const builtAreaOf = (q, k) => { const c = q.uses[k].cons; return num(c.built) > 0 ? num(c.built) : num(q.uses[k].area) / (Math.max(1, num(c.eff)) / 100); };
export const builtArea = (q) => usedUses(q).reduce((s, k) => s + builtAreaOf(q, k), 0);
export const unitsTotal = (q) => usedUses(q).reduce((s, k) => s + unitCount(q, k), 0);
export const constructionCostOf = (q, k) => builtAreaOf(q, k) * num(q.uses[k].cons.rate);
export const constructionCost = (q) => usedUses(q).reduce((s, k) => s + constructionCostOf(q, k), 0);
export const salesTotal = (u) => (u.sales || []).reduce((s, v) => s + num(v), 0);
export const payTotal = (cons) => cons.pay.reduce((s, r) => s + num(r.p), 0);

/** The parts of an installment plan, as short lines for the page: [label, value]. Labels are English keys the page translates. */
export function planParts(plan, t = (x) => x) {
    if (!plan) return [];
    const out = [];
    const f = (v) => String(Math.round(num(v) * 100) / 100);
    if (num(plan.signing_pct) > 0) out.push(['Down payment', f(plan.signing_pct) + '%']);
    if (num(plan.reservation_pct) > 0) out.push(['Reservation', f(plan.reservation_pct) + '%']);
    (plan.installment_rows || []).forEach((r) => {
        if (num(r.pct) > 0) out.push(['Instalments', f(r.pct) + '% · ' + num(r.count) + ' × ' + t(String(r.interval || 'monthly').replace(/_/g, ' '))]);
    });
    if (plan.has_annual && num(plan.annual_pct) > 0) out.push(['Yearly payments', f(plan.annual_pct) + '% · ' + num(plan.annual_count) + ' ×']);
    if (plan.has_delivery && num(plan.delivery_pct) > 0) out.push(['On delivery', f(plan.delivery_pct) + '%']);
    if (plan.has_maintenance && num(plan.maintenance_pct) > 0) out.push(['Maintenance deposit', f(plan.maintenance_pct) + '%']);
    return out;
}
