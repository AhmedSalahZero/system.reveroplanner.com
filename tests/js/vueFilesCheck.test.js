// ══════════════════════════════════════════════════════════════════
//  vueFilesCheck.test.js
//
//  Safety net over the whole front end:
//   1. every .vue file compiles (no broken template or script)
//   2. every "@/..." import points to a file that exists with EXACTLY the
//      same upper/lower case — Windows forgives a wrong case, the Linux
//      server does not (this caught Utils vs utils)
//   3. every page has at least one test file that opens it
//   4. every English text wrapped in t('...') is either translated in
//      lang/ar.js or listed below as "not translated yet"
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect } from 'vitest';
import fs from 'node:fs';
import path from 'node:path';
import { parse, compileScript, compileTemplate } from '@vue/compiler-sfc';
import { JS_DIR, ROOT, walk, read, rel } from './_helpers.js';
import ar from '@/lang/ar';

const vueFiles = walk(JS_DIR, '.vue');
const jsFiles = walk(JS_DIR, '.js');
const pages = vueFiles.filter((f) => rel(f).startsWith('resources/js/Pages/'));

/** True only if every folder and the file name match on disk with exact case. */
function existsExactCase(absNoExt) {
    const candidates = ['', '.vue', '.js', '/index.js', '/index.vue'];
    return candidates.some((ext) => {
        const full = absNoExt + ext;
        if (!fs.existsSync(full) || fs.statSync(full).isDirectory()) return false;
        const parts = path.relative(ROOT, full).split(path.sep);
        let dir = ROOT;
        return parts.every((p) => { const ok = fs.readdirSync(dir).includes(p); dir = path.join(dir, p); return ok; });
    });
}

describe('every Vue file compiles', () => {
    it('finds the pages', () => expect(pages.length).toBeGreaterThanOrEqual(40));

    it.each(vueFiles.map((f) => [rel(f), f]))('%s', (_n, file) => {
        const { descriptor, errors } = parse(read(file), { filename: file });
        expect(errors.map(String)).toEqual([]);
        if (descriptor.scriptSetup || descriptor.script) compileScript(descriptor, { id: 'x' });
        if (descriptor.template) {
            const r = compileTemplate({ source: descriptor.template.content, filename: file, id: 'x' });
            expect(r.errors.map(String)).toEqual([]);
        }
    });
});

describe('imports resolve with the exact upper/lower case', () => {
    const all = [...vueFiles, ...jsFiles];
    const bad = [];
    for (const file of all) {
        const src = read(file);
        for (const m of src.matchAll(/(?:from|import)\s*\(?\s*['"](@\/[^'"]+|\.{1,2}\/[^'"]+)['"]/g)) {
            const spec = m[1];
            if (/\.(css|scss|png|svg|jpg)$/.test(spec)) continue;
            if (spec.includes('/vendor/')) continue; // Composer packages (Ziggy) — not part of the front-end source
            const abs = spec.startsWith('@/') ? path.join(JS_DIR, spec.slice(2)) : path.resolve(path.dirname(file), spec);
            if (!existsExactCase(abs)) bad.push(`${rel(file)} → ${spec}`);
        }
    }
    it('no import is missing or has the wrong case', () => expect(bad).toEqual([]));
});

describe('every page is opened by a test', () => {
    const testText = walk(path.join(ROOT, 'tests/js'), '.test.js').map(read).join('\n');
    it.each(pages.map((f) => [rel(f).replace('resources/js/Pages/', ''), f]))('%s', (name, file) => {
        const importPath = rel(file).replace('resources/js/', '@/');
        // A page is "opened" when a test imports it, or when it is a form part
        // used inside another page that a test imports (Create/Edit → Form).
        const base = path.basename(file);
        const usedByTestedPage = pages.some((p) => p !== file && read(p).includes(base.replace('.vue', '.vue')) && testText.includes(rel(p).replace('resources/js/', '@/')));
        expect(testText.includes(importPath) || usedByTestedPage).toBe(true);
    });
});

describe('Arabic translations', () => {
    // English texts that are used in t('...') but have no Arabic yet. Keep this list
    // from growing: translate the text in resources/js/lang/ar.js instead.
    const used = new Map();
    for (const file of vueFiles) {
        const src0 = read(file);
        // Sign-in pages use their own dictionary (useAuthTranslations), not lang/ar.js
        if (!src0.includes('useTranslate')) continue;
        for (const m of read(file).matchAll(/\bt\(\s*'((?:[^'\\]|\\.)+)'/g)) {
            const key = m[1].replace(/\\'/g, "'");
            if (!used.has(key)) used.set(key, rel(file));
        }
    }
    it('finds the texts', () => expect(used.size).toBeGreaterThan(50));
    // Today 38 texts (mostly the Property Bank and Property Categories & Types pages) still
    // show in English on the Arabic screen. The number may only go DOWN: translate more
    // in lang/ar.js and lower it; a NEW untranslated text makes this test fail.
    const ALLOWED_UNTRANSLATED = 38;
    it('no new untranslated t() texts appear', () => {
        const missing = [...used.keys()].filter((k) => !(k in ar));
        expect(missing.length, 'Untranslated: ' + missing.join(' | ')).toBeLessThanOrEqual(ALLOWED_UNTRANSLATED);
    });
    it('no Arabic translation is empty', () => {
        expect(Object.entries(ar).filter(([, v]) => !String(v).trim()).map(([k]) => k)).toEqual([]);
    });
});
