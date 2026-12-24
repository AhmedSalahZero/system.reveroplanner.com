/**
 * Utils/statistica.js
 *
 * Small pure helpers for the Statistica pages (list, one series, compare,
 * forecast): number and date text, chart scales and paths, range buttons,
 * summary numbers. No Vue in here, so every one of them is tested alone.
 *
 * Dates are plain 'YYYY-MM-DD' text. A date is turned into a day number
 * (days since 1970) so that a chart spaces points by real time, and a gap
 * of three months looks like three months.
 */

/** Colours a series can be drawn in (the user picks one; it is saved with the series). */
export const SERIES_COLOURS = [
    '#2563eb', '#0d9488', '#d97706', '#7c3aed', '#16a34a',
    '#db2777', '#dc2626', '#0891b2', '#4b5563', '#ea580c',
];
export const DEFAULT_SERIES_COLOUR = SERIES_COLOURS[0];

/** The range buttons above the chart: key → months back from the last entry (null = everything). */
export const RANGES = [
    { key: '1m', months: 1, label: '1M' },
    { key: '3m', months: 3, label: '3M' },
    { key: '6m', months: 6, label: '6M' },
    { key: '1y', months: 12, label: '1Y' },
    { key: 'all', months: null, label: 'All' },
];

const DAY = 86400000;

/** 'YYYY-MM-DD' → days since 1970 (whole number). */
export function dayNumber(date) {
    const [y, m, d] = String(date).slice(0, 10).split('-').map(Number);
    return Math.round(Date.UTC(y, (m || 1) - 1, d || 1) / DAY);
}

/** days since 1970 → 'YYYY-MM-DD'. */
export function dayToDate(day) {
    return new Date(day * DAY).toISOString().slice(0, 10);
}

/** The date `months` before `date`, as 'YYYY-MM-DD' (clamped to the month's last day). */
export function monthsBefore(date, months) {
    const [y, m, d] = date.slice(0, 10).split('-').map(Number);
    const target = new Date(Date.UTC(y, m - 1 - months, 1));
    const lastDay = new Date(Date.UTC(target.getUTCFullYear(), target.getUTCMonth() + 1, 0)).getUTCDate();
    target.setUTCDate(Math.min(d, lastDay));
    return target.toISOString().slice(0, 10);
}

/** First day of a range button, counted back from the last entry; '' for "All". */
export function rangeStart(key, lastDate) {
    const range = RANGES.find((r) => r.key === key);
    if (!range || range.months === null || !lastDate) return '';
    return monthsBefore(lastDate, range.months);
}

/** 1234.5 → '1,234.5'. Up to 4 decimals for small numbers, 2 for big ones; no trailing zeros. */
export function formatValue(value) {
    if (value === null || value === undefined || Number.isNaN(Number(value))) return '—';
    const n = Number(value);
    const decimals = Math.abs(n) >= 1000 ? 2 : 4;
    return n.toLocaleString('en-US', { maximumFractionDigits: decimals });
}

/** '+1.25%' / '-0.4%'. */
export function formatPercent(value, decimals = 2) {
    if (value === null || value === undefined || Number.isNaN(Number(value))) return '—';
    const n = Number(value);
    return `${n >= 0 ? '+' : ''}${n.toFixed(decimals)}%`;
}

/** '12 Mar 2026' (English) or the Arabic spelling of it. */
export function formatDate(date, locale = 'en') {
    if (!date) return '—';
    const d = new Date(`${String(date).slice(0, 10)}T00:00:00Z`);
    return d.toLocaleDateString(locale === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'UTC' });
}

/** 'Mar 26' — short form for the bottom of a chart. */
export function formatDateShort(date, locale = 'en') {
    if (!date) return '';
    const d = new Date(`${String(date).slice(0, 10)}T00:00:00Z`);
    return d.toLocaleDateString(locale === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB', { month: 'short', year: '2-digit', timeZone: 'UTC' });
}

/** Round, even tick values that cover [min, max] — about `count` of them. */
export function niceTicks(min, max, count = 5) {
    if (!Number.isFinite(min) || !Number.isFinite(max)) return [];
    if (min === max) {
        const pad = Math.abs(min) * 0.05 || 1;
        min -= pad;
        max += pad;
    }
    const span = max - min;
    const rough = span / Math.max(1, count - 1);
    const magnitude = 10 ** Math.floor(Math.log10(rough));
    const step = [1, 2, 2.5, 5, 10].map((m) => m * magnitude).find((s) => s >= rough) ?? rough;
    const first = Math.floor(min / step) * step;
    const ticks = [];
    for (let v = first; v <= max + step * 0.999; v += step) {
        ticks.push(Number(v.toFixed(10)));
    }
    return ticks;
}

/** A function that maps a value from [a, b] to [c, d]. */
export function linear(a, b, c, d) {
    const span = b - a || 1;
    return (v) => c + ((v - a) / span) * (d - c);
}

/** 'M x,y L x,y …' for points that already have x and y; breaks at a null y. */
export function pathOf(points) {
    let d = '';
    let pen = false;
    for (const p of points) {
        if (p.y === null || p.y === undefined || Number.isNaN(p.y)) { pen = false; continue; }
        d += `${pen ? 'L' : 'M'}${p.x.toFixed(2)},${p.y.toFixed(2)} `;
        pen = true;
    }
    return d.trim();
}

/** Closed shape between an upper and a lower edge (the forecast band). */
export function bandPath(upper, lower) {
    if (!upper.length) return '';
    const top = upper.map((p, i) => `${i ? 'L' : 'M'}${p.x.toFixed(2)},${p.y.toFixed(2)}`).join(' ');
    const bottom = [...lower].reverse().map((p) => `L${p.x.toFixed(2)},${p.y.toFixed(2)}`).join(' ');
    return `${top} ${bottom} Z`;
}

/** Latest, lowest, highest, average and total change of a list of {value}. */
export function seriesStats(entries) {
    if (!entries.length) {
        return { count: 0, latest: null, min: null, max: null, avg: null, totalChange: null, totalChangePct: null };
    }
    const values = entries.map((e) => Number(e.value));
    const first = values[0];
    const latest = values[values.length - 1];
    return {
        count: values.length,
        latest,
        min: Math.min(...values),
        max: Math.max(...values),
        avg: values.reduce((a, b) => a + b, 0) / values.length,
        totalChange: latest - first,
        totalChangePct: first !== 0 ? ((latest - first) / Math.abs(first)) * 100 : null,
    };
}

/** Change of the last entry against the one before it: { change, pct } or nulls. */
export function lastChange(entries) {
    if (entries.length < 2) return { change: null, pct: null };
    const prev = Number(entries[entries.length - 2].value);
    const last = Number(entries[entries.length - 1].value);
    return { change: last - prev, pct: prev !== 0 ? ((last - prev) / Math.abs(prev)) * 100 : null };
}

/**
 * Put every series on a common scale: 100 at its first value inside the
 * window. Lets series with different units be read side by side.
 */
export function rebase(points) {
    const first = points.find((p) => Number(p.value) !== 0);
    if (!first) return points.map((p) => ({ ...p }));
    return points.map((p) => ({ ...p, value: (Number(p.value) / Number(first.value)) * 100 }));
}

/** Keep the points between two dates (either may be '' for open). */
export function between(points, from, to) {
    return points.filter((p) => (!from || p.date >= from) && (!to || p.date <= to));
}

/** The series (by id) whose unit differs from the first one: they get the right-hand axis. */
export function axisOf(seriesList) {
    const unit = seriesList.length ? seriesList[0].unit : '';
    return Object.fromEntries(seriesList.map((s) => [s.id, s.unit === unit ? 'left' : 'right']));
}

/** A tiny line for a card: 'M x,y L …' inside a w × h box (2px of breathing room). */
export function sparkPath(values, w = 120, h = 36) {
    const v = values.map(Number).filter(Number.isFinite);
    if (v.length < 2) return '';
    const min = Math.min(...v);
    const max = Math.max(...v);
    const x = linear(0, v.length - 1, 2, w - 2);
    const y = max === min ? () => h / 2 : linear(max, min, 2, h - 2);
    return pathOf(v.map((value, i) => ({ x: x(i), y: y(value) })));
}

/** Categories offered when a series is made (value → English label; the page translates it). */
export const CATEGORY_KEYS = ['commodities', 'fx_rates', 'oil_energy', 'interest_rates', 'custom'];
export const FREQUENCY_KEYS = ['daily', 'weekly', 'monthly', 'quarterly'];
