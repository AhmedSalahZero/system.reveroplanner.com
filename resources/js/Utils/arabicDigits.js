/**
 * Utils/arabicDigits.js
 *
 * Numbers typed or pasted with an Arabic keyboard (٥٠٠٬٠٠٠٫٧٥) are the same
 * numbers. The browser drops these characters from a number box without a
 * word, so they are turned into 0-9 before the box sees them. One listener
 * for the whole app: no box needs to know about it.
 */
export function latinDigits(text) {
    return String(text ?? '')
        .replace(/[٠-٩]/g, (d) => d.charCodeAt(0) - 0x0660)
        .replace(/[۰-۹]/g, (d) => d.charCodeAt(0) - 0x06f0)
        .replace(/٫/g, '.')
        .replace(/[٬،]/g, ',')
        .replace(/[\u200e\u200f\u061c]/g, '');
}

const ARABIC = /[٠-٩۰-۹٫٬]/;
const isNumberBox = (el) => el?.tagName === 'INPUT' && (el.type === 'number' || el.inputMode === 'decimal' || el.inputMode === 'numeric');

function put(el, text) {
    const clean = el.type === 'number' ? latinDigits(text).replace(/[,\s]/g, '') : latinDigits(text);
    document.execCommand('insertText', false, clean);
}

export function acceptArabicDigits(root = document) {
    root.addEventListener('beforeinput', (e) => {
        if (!isNumberBox(e.target) || !e.cancelable || e.inputType !== 'insertText' || !ARABIC.test(e.data ?? '')) return;
        e.preventDefault();
        put(e.target, e.data);
    }, true);
    root.addEventListener('paste', (e) => {
        const text = e.clipboardData?.getData('text') ?? '';
        if (!isNumberBox(e.target) || !ARABIC.test(text)) return;
        e.preventDefault();
        put(e.target, text.trim());
    }, true);
}
