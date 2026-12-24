// ══════════════════════════════════════════════════════════════════
//  _press.js — finds every button of a page that sends something to the server (also the ones inside a box that another
//  button opens), and presses it again under other conditions. Not a test itself.
// ══════════════════════════════════════════════════════════════════
import { openRealPage, requests, settle } from './_app.js';

const inLayout = (el) => el.closest('aside, nav, header');
export const buttons = () => [...document.body.querySelectorAll('button, a[data-method], input[type=submit]')].filter((b) => !b.disabled && !inLayout(b));
export const nameOf = (b) => (b.textContent.trim().replace(/\s+/g, ' ') || b.title || b.getAttribute('aria-label') || '?').slice(0, 40);
export const writes = () => requests.filter((r) => r.method !== 'GET' && r.inertia);

/** Fill what is empty, so that the browser lets the form go. */
export async function fill() {
    const sample = { number: '7', month: '2027-05', date: '2027-05-01', email: 'a@b.test', password: 'Passw0rd1x', url: 'https://x.test' };
    for (const f of document.querySelectorAll('input, textarea, select')) {
        if (f.disabled || f.readOnly || f.value || inLayout(f) || ['checkbox', 'radio', 'file', 'hidden'].includes(f.type)) continue;
        if (f.tagName === 'SELECT') f.value = [...f.options].find((o) => o.value && !o.disabled)?.value ?? '';
        else f.value = sample[f.type] ?? 'abc';
        f.dispatchEvent(new Event('input', { bubbles: true }));
        f.dispatchEvent(new Event('change', { bubbles: true }));
    }
    await settle();
}

/** Open the page and press the buttons of `path` (their places on the page), one after the other. Gives the last button. */
export async function press(page, path, options) {
    const opened = await openRealPage(page, options);
    await fill();
    let last = null;
    for (const at of path) {
        last = buttons()[at];
        if (!last) return { ...opened, last: null };
        last.click();
        await settle();
        if (at !== path.at(-1) || path.length === 1) await (writes().length ? settle() : fill());
    }
    return { ...opened, last };
}

/** Every button that sends something: [{ path, name, method, url }]. Rows of a list give the same button: the first one is enough. */
export async function savesOf(page) {
    await openRealPage(page);
    await fill();
    const first = buttons();
    const found = [];
    const names = new Set();
    for (let i = 0; i < first.length; i++) {
        const name = nameOf(first[i]);
        if (names.has(name)) continue;
        names.add(name);
        await openRealPage(page);
        await fill();
        const before = new Set(buttons());
        buttons()[i]?.click();
        await settle();
        const seen = (path, label) => { const w = writes()[0]; if (w) found.push({ path, name: label, method: w.method, url: w.url, data: w.data }); return Boolean(w); };
        if (seen([i], name)) continue;
        await fill();
        const inside = buttons().map((b, at) => [b, at]).filter(([b]) => !before.has(b));
        if (inside.length > 12) continue;
        const labels = new Set();
        for (const [b, at] of inside) {
            if (labels.has(nameOf(b))) continue;
            labels.add(nameOf(b));
            const label = `${name} > ${nameOf(b)}`;
            await press(page, [i, at]);
            seen([i, at], label);
        }
    }
    return found;
}
