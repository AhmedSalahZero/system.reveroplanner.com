/**
 * resources/js/utils/dateOffset.js
 *
 * Every timing field in the app is a month-offset from some anchor
 * (project start, land purchase date, etc.), never an absolute date
 * — see the "everything shifts from one anchor" rule from the
 * workflow discussion. These two helpers are the single place that
 * turns an (anchor, offset) pair into a real calendar month:
 *
 *   addMonthsToYYYYMM('2026-01', 6)  -> '2026-07'   (chain anchors)
 *   monthLabel('2026-01', 6)          -> '07/2026'   (display, MM/YYYY)
 *
 * Non-negotiable per the workflow discussion: any UI showing a
 * month-offset field must show its resolved monthLabel() next to it.
 */

export function addMonthsToYYYYMM(anchorYYYYMM, offset) {
    if (!anchorYYYYMM || offset === null || offset === undefined || offset === '') return null;

    const [y, m] = anchorYYYYMM.split('-').map(Number);
    const total = (y * 12 + (m - 1)) + Number(offset);
    const year = Math.floor(total / 12);
    const month = (total % 12) + 1;

    return `${year}-${String(month).padStart(2, '0')}`;
}

export function monthLabel(anchorYYYYMM, offset) {
    const resolved = addMonthsToYYYYMM(anchorYYYYMM, offset);
    if (!resolved) return '—';

    const [y, m] = resolved.split('-');
    return `${m}/${y}`;
}

const ARABIC_MONTHS = { Jan: 'يناير', Feb: 'فبراير', Mar: 'مارس', Apr: 'أبريل', May: 'مايو', Jun: 'يونيو', Jul: 'يوليو', Aug: 'أغسطس', Sep: 'سبتمبر', Oct: 'أكتوبر', Nov: 'نوفمبر', Dec: 'ديسمبر' };

/** 'Jan 2026', as the server writes it → 'يناير 2026' on an Arabic page. */
export function monthInWords(label, locale = 'en') {
    return locale === 'ar' ? String(label ?? '').replace(/\b(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\b/g, (m) => ARABIC_MONTHS[m]) : label;
}

/** '2026-01' or '2026-01-15' → 'Jan 2026' / 'January 2026' (long) / 'يناير 2026', the same on every device. */
export function monthAndYear(date, locale = 'en', long = false) {
    if (!date) return '—';
    const [y, m] = String(date).split('-').map(Number);
    if (locale !== 'ar' && long) return new Date(Date.UTC(y, m - 1, 1)).toLocaleDateString('en-US', { month: 'long', year: 'numeric', timeZone: 'UTC' });
    return monthInWords(`${Object.keys(ARABIC_MONTHS)[m - 1]} ${y}`, locale);
}
