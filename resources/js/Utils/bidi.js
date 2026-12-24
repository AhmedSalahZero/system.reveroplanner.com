/**
 * Utils/bidi.js
 *
 * In the Arabic (right to left) view a minus sign can jump to the other side of its number
 * ("351.2M-"). A left-to-right mark in front keeps it where it belongs.
 */
export function keepSign(text) {
    const s = String(text).replace(/^-(0(\.0+)?)(?![\d.])/, '$1');   // a small negative rounded to zero is zero, not -0
    return s.startsWith('-') && typeof document !== 'undefined' && document.documentElement.dir === 'rtl' ? '\u200E' + s : s;
}
