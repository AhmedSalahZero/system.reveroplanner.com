// ══════════════════════════════════════════════════════════════════
//  An Arabic page has no English left, except names, codes and what a person typed. Every page, as the server gives it
//  to somebody who works in Arabic, and the boxes its buttons open. The leftovers known today are in _known.js: a new one fails.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, afterEach, vi } from 'vitest';
import { PAGES, openRealPage, closePage, textsOnScreen, pageData, settle } from './_app.js';
import { buttons, nameOf } from './_press.js';
import { KNOWN_ENGLISH, IN_THE_LAYOUT } from './_known.js';

afterEach(() => { closePage(); vi.restoreAllMocks(); });

//  Names, codes and examples that are the same in both languages.
const SAME_IN_BOTH = [/^REVERO$/, /^Excel$/, /Real Estate Vero Planner \(REVERO\)/, /^https:\/\/$/, /^name@company\.com$/, /^\+20 10 xxxx xxxx$/, /^English$/, /^Switch to English$/, /^[A-Z]{3}$/,
    /^#[0-9a-f]{6}$/,
    /^[=·\s]*-?[\d,.]*\s*[A-Z]{3}(\s*\/\s*m²)?[\s·]*$/];

/** Everything the server sent that a person of the company typed: their studies, lists, units, people. */
function typedByPeople(name) {
    const names = new Set();
    const KEYS = /(^|_)(name|email|unit|series_name|title|vendor)$/;
    const walk = (v, key) => {
        if (typeof v === 'string' && KEYS.test(key)) names.add(v);
        else if (v && typeof v === 'object') Object.entries(v).forEach(([k, x]) => walk(x, Array.isArray(v) ? key : k));
    };
    const { props } = pageData(name, 'ar');
    walk({ ...props, flash: { name: Object.values(props.flash ?? {}).filter(Boolean) } }, '');
    names.add('Palm').add('Palm plan').add('Sales plan').add('Rent plan').add(' one').add(' two');      // the names the test study was given
    return [...names].filter((n) => n.length > 2).sort((a, b) => b.length - a.length);
}

describe('an Arabic page has no English left', () => {
    const found = {};
    it.each(PAGES)('%s', async (name) => {
        const { el } = await openRealPage(name, { locale: 'ar' });
        const people = typedByPeople(name);
        const left = new Set();
        const look = () => {
            for (const { text } of textsOnScreen(el)) {
                if (/[؀-ۿ]/.test(text) || SAME_IN_BOTH.some((r) => r.test(text))) continue;
                const rest = people.reduce((s, n) => s.split(n).join(''), text);
                if (/[A-Za-z]{3,}/.test(rest) && !SAME_IN_BOTH.some((r) => r.test(rest.trim()))) left.add(text);
            }
        };
        look();
        const pressed = new Set();       // then every button once: the boxes it opens and the words it changes
        for (const b of buttons()) {
            if (pressed.has(nameOf(b)) || !b.isConnected || /^(English|EN)$/.test(nameOf(b))) continue;
            pressed.add(nameOf(b));
            b.click();
            await settle();
            look();
        }
        const known = KNOWN_ENGLISH[pageData(name).component] ?? [];
        found[pageData(name).component] = new Set([...(found[pageData(name).component] ?? []), ...left]);
        expect([...left].filter((t) => !known.includes(t) && !IN_THE_LAYOUT.includes(t))).toEqual([]);
    });

    it('the known leftovers are still there (take out of _known.js what was translated)', () => {
        const gone = Object.entries(KNOWN_ENGLISH).flatMap(([page, texts]) => texts.filter((t) => !found[page]?.has(t)).map((t) => `${page}: ${t}`));
        expect([...gone, ...IN_THE_LAYOUT.filter((t) => !Object.values(found).some((f) => f.has(t)))]).toEqual([]);
    });
});
