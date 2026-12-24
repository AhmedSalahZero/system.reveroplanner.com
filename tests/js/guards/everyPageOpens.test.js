// ══════════════════════════════════════════════════════════════════
//  Every page of the system is opened with what the server really gives it (see _app.js), in English and in Arabic.
//  New pages are picked up by themselves. Nothing may break: no error, no Vue warning, every address the page builds exists.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, afterEach, vi } from 'vitest';
import { PAGES, openRealPage, closePage } from './_app.js';

afterEach(() => { closePage(); vi.restoreAllMocks(); });

describe('every page opens, in both languages', () => {
    it('finds the pages', () => expect(PAGES.length).toBeGreaterThan(90));
    it.each(PAGES)('%s', async (name) => {
        for (const locale of ['en', 'ar']) {      // password.confirm has no Arabic (see _known.js), and no page leads to it
            const { el, problems } = await openRealPage(name, { locale });
            expect(problems, locale).toEqual([]);
            expect(el.textContent.trim().length, `${locale}: the page is empty`).toBeGreaterThan(100);
            if (name !== 'password.confirm') expect(document.documentElement.dir).toBe(locale === 'ar' ? 'rtl' : 'ltr');
            expect(el.textContent).not.toMatch(/\bundefined\b|\bNaN\b|\[object Object\]|\{\{/);
        }
    });
});
