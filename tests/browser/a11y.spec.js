// ══════════════════════════════════════════════════════════════════
//  People who do not use a mouse or do not see the screen well: axe on every page, everything that can be
//  clicked can be reached with the Tab key, and the place of the focus is always drawn.
// ══════════════════════════════════════════════════════════════════
import { readFileSync, existsSync, appendFileSync } from 'node:fs';
import { test, expect, goTo, ready } from './kit/index.js';
import { screens } from './kit/screens.js';
import { fresh } from './kit/known.js';
import { ids, RUN, ROOT } from './kit/env.js';

const list = existsSync(`${RUN}/ids.json`) ? screens() : [];
const { buildings: b, big } = existsSync(`${RUN}/ids.json`) ? ids() : { buildings: {}, big: {} };
const AXE = readFileSync(`${ROOT}/node_modules/axe-core/axe.min.js`, 'utf8');
const note = (row) => appendFileSync(`${RUN}/a11y.jsonl`, JSON.stringify(row) + '\n');

/** What has a click handler (Vue keeps it on the element) but cannot be reached with the keyboard. */
const mouseOnly = () => {
    const shown = (el) => el.getClientRects().length > 0, reach = 'a[href], button, input, select, textarea, summary, label, [tabindex="0"]', out = [];
    for (const el of document.querySelectorAll('body *')) {
        const key = Object.getOwnPropertySymbols(el).find((s) => String(s) === 'Symbol(_vei)'), events = key && el[key];
        if (!events?.onClick || !shown(el) || el.matches(reach) || el.closest(reach)) continue;
        if (/backdrop|overlay|modal/.test(el.className)) continue;
        if (el.querySelector('a.mrp-row-open, button.mrp-row-open') || el.matches('td') && el.querySelector('button')) continue;   // its name opens it; the cell only keeps the click of its button
        out.push(`${el.tagName.toLowerCase()}.${String(el.className).split(' ')[0]} "${el.innerText.trim().replace(/\s+/g, ' ').slice(0, 40)}"${el.querySelector('a[href]') ? ' (has a link inside)' : ''}`);
    }
    return out;
};

for (const s of list) {
    test(`axe and mouse only: ${s.name}`, async ({ open }) => {
        const { page } = await open({ role: s.role, lang: 'ar' });
        await goTo(page, s.url);
        await page.evaluate(AXE);
        const found = await page.evaluate(async () => (await window.axe.run(document, { runOnly: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'], resultTypes: ['violations'] })).violations
            .map((v) => ({ id: v.id, impact: v.impact, nodes: v.nodes.map((n) => ({ html: n.html.slice(0, 170), why: (n.any[0] ?? n.all[0] ?? n.none[0])?.message.slice(0, 160) })) })));
        const mouse = await page.evaluate(mouseOnly);
        note({ check: 'axe', page: s.name, found, mouse });
        expect.soft(fresh(s.name, found.map((v) => `${v.id} × ${v.nodes.length}`))).toEqual([]);
        expect.soft(fresh(s.name, mouse)).toEqual([]);
    });
}

for (const [name, url, role] of [['projects', '/projects'], ['sales plan', `/projects/${big.project}/sales-plan/edit`], ['funding', `/projects/${big.project}/funding`], ['cash flow', `/projects/${big.project}/cash-flow`], ['property', `/projects/${b.project}/buildings/${b.building}/edit`], ['login', '/login', 'guest'], ['user', '/company/users/create'], ['quick studies', '/quick-studies'], ['loan calculator', '/loan-engine']]) {
    test(`the focus is always seen: ${name}`, async ({ open }) => {
        test.setTimeout(150000);
        const { page } = await open({ role });
        await goTo(page, url);
        const bad = [];
        let seen = 0;
        for (let i = 0; i < 90; i++) {
            await page.keyboard.press('Tab');
            await page.waitForTimeout(40);
            const r = await page.evaluate(async () => {
                const el = document.activeElement;
                if (!el || el === document.body) return null;
                const again = el.dataset.tabbed; el.dataset.tabbed = '1';
                if (again) return { end: true };
                await new Promise((d) => setTimeout(d, 260));
                const near = [el, el.parentElement, el.closest('label')].filter(Boolean), look = () => near.map((e) => { const c = getComputedStyle(e); return [c.outlineStyle === 'none' ? '' : c.outlineStyle + c.outlineWidth + c.outlineColor, c.boxShadow, c.borderColor, c.backgroundColor].join(); }).join('|');
                for (let last = null; last !== el.getBoundingClientRect().top;) { last = el.getBoundingClientRect().top; await new Promise((d) => setTimeout(d, 120)); }   // the page scrolls smoothly
                const box = el.getBoundingClientRect(), on = look();
                el.blur(); await new Promise((d) => setTimeout(d, 260));
                const off = look(); el.focus({ preventScroll: true });
                const mid = document.elementFromPoint(Math.min(Math.max(box.x + box.width / 2, 0), innerWidth - 1), Math.min(Math.max(box.y + box.height / 2, 0), innerHeight - 1));
                return { what: `${el.tagName.toLowerCase()}.${String(el.className).split(' ')[0]} ${el.dataset.test ?? ''} "${(el.innerText || el.getAttribute('aria-label') || el.type || '').trim().slice(0, 30)}"`, same: on === off, out: box.bottom < 0 || box.top > innerHeight || box.right < 0 || box.left > innerWidth, tiny: box.width < 2, covered: mid && !el.contains(mid) && !mid.contains(el) && !mid.closest('label') };
            });
            if (r?.end) break;
            if (!r) continue;
            seen++;
            if (r.same) bad.push(`no mark of the focus: ${r.what}`);
            if (r.tiny) continue;
            if (r.out) bad.push(`outside the screen: ${r.what}`);
            else if (r.covered) bad.push(`under something else: ${r.what}`);
        }
        note({ check: 'focus', page: name, seen, bad });
        expect(seen).toBeGreaterThan(3);
        expect(fresh(name, bad)).toEqual([]);
    });
}

test('a study is opened with the keyboard only', async ({ open }) => {
    const { page } = await open({});
    await goTo(page, '/projects');
    for (let i = 0; i < 70; i++) {
        await page.keyboard.press('Tab');
        if (await page.evaluate(() => /Palm buildings/.test(document.activeElement?.closest('tr')?.innerText ?? '') && !document.activeElement.closest('button'))) { await page.keyboard.press('Enter'); await ready(page); break; }
    }
    expect(new URL(page.url()).pathname).toMatch(/^\/projects\/\d+/);
});
