// ══════════════════════════════════════════════════════════════════
//  priceFactorsLayout.test.js — Price Adjustment Factors: each factor card sits in its own row,
//  full width, one above the other, so its price chart has room.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';

const src = readFileSync('resources/js/Pages/Projects/PriceFactors/Index.vue', 'utf8');

describe('Price Adjustment Factors layout', () => {
    it('stacks the cards in one column', () => {
        expect(src).toContain('.pf-grid { display: grid; grid-template-columns: minmax(0, 1fr);');
        expect(src).not.toMatch(/\.pf-grid[^}]*auto-fill/);
    });

    it('gives the chart a taller drawing now that it has the full width', () => {
        expect(src).toContain(':height="260"');
    });
});
