// ══════════════════════════════════════════════════════════════════
//  colourCards.test.js
//  The choice cards of Construction, Soft Cost and Sales Plan carry a colour bar on top and a thin
//  border in their own colour (like the Project Set-up cards), and the selected one is tinted.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';

const pages = [
    ['Construction', 'resources/js/Pages/Projects/Construction/Edit.vue', 'cn'],
    ['Soft Cost', 'resources/js/Pages/Projects/SoftCosts/Edit.vue', 'cn'],
    ['Sales Plan', 'resources/js/Pages/Projects/SalesPlan/Edit.vue', 'sp'],
];

describe.each(pages)('%s choice cards', (_name, file, p) => {
    const css = readFileSync(file, 'utf8');

    it('has a colour bar on top in the card colour', () => {
        expect(css).toContain(`.${p}-tile { --tc: var(--mrp-accent-1);`);
        expect(css).toContain('border-top: 4px solid var(--tc);');
    });

    it('gives the second and third card of a group their own colours', () => {
        expect(css).toContain(`.${p}-tile:nth-child(2) { --tc: var(--mrp-accent-2); }`);
        expect(css).toContain(`.${p}-tile:nth-child(3) { --tc: var(--mrp-accent-4); }`);
    });

    it('colours the icon, the selected border, the tint and the radio dot', () => {
        expect(css).toContain(`.${p}-tile__icon { color: var(--tc); }`);
        expect(css).toMatch(new RegExp(`\\.${p}-tile--on \\{ border-color: var\\(--tc\\); background: color-mix\\(in srgb, var\\(--tc\\) 10%`));
        expect(css).toContain(`.${p}-tile--on::after { border-color: var(--tc); background: var(--tc);`);
    });

    it('uses the theme colours, so dark mode follows', () => {
        const block = css.slice(css.indexOf('Colour: each card'));
        expect(block).not.toMatch(/#[0-9a-fA-F]{3,6}/);
        expect(block).not.toContain('--mrp-text-muted');
    });
});
