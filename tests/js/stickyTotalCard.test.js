// ══════════════════════════════════════════════════════════════════
//  stickyTotalCard.test.js
//
//  The "Total collected so far" card of an Installment Plan floats under the top
//  bar while the user scrolls. A sticky card only follows the page when NO parent
//  around it clips scrolling. AppLayout's .l-body used overflow: hidden and .l-main
//  overflow-y: auto — each made a scroll box that never scrolled, so the card stayed at
//  the top of the page and left the screen. Both are checked here so it cannot come back.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect } from 'vitest';
import fs from 'fs';
import path from 'path';

const ROOT = path.resolve(__dirname, '../..');
const layout = fs.readFileSync(path.join(ROOT, 'resources/js/Layouts/AppLayout.vue'), 'utf8');
const css = fs.readFileSync(path.join(ROOT, 'resources/css/app.css'), 'utf8');
const rule = (src, selector) => {
    const i = src.indexOf(`${selector} {`);
    return src.slice(i, src.indexOf('}', i));
};

describe('the floating total card', () => {
    it('is sticky just under the top bar', () => {
        const r = rule(css, '.mrp-plan-total');
        expect(r).toContain('position: sticky');
        expect(r).toContain('top: 72px');
    });
    it('has no scroll-clipping parent in the app shell', () => {
        const body = rule(layout, '.l-body');
        const main = rule(layout, '.l-main');
        expect(body).not.toMatch(/overflow:\s*hidden/);
        expect(body).toMatch(/overflow:\s*clip/);
        expect(main).not.toMatch(/overflow-y:\s*(auto|scroll|hidden)/);
    });
});
