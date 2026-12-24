/**
 * Utils/propertyFit.js
 *
 * "Will this property fit?" — used when a Property Bank design is added to
 * a project. A design needs (plot area x how many copies) of land; the land
 * left is what the activity's permit land still has free. It is advice,
 * never a block: the user can add the property anyway.
 *
 * Example: Villa Super plot 500 m² x 20 copies = 10,000 m² needed; the
 * Residential land left is 8,000 m² -> over by 2,000 m².
 */
const round2 = (n) => Math.round(n * 100) / 100;

export function fitCheck({ template, count, landLeft }) {
    if (!template) return { state: 'none' };
    const copies = Math.max(1, Number(count) || 1);
    const needed = round2((Number(template.plot_area_sqm) || 0) * copies);
    const category = (template.categories || [])[0] || null;
    if (!category || !landLeft || !(category in landLeft)) {
        return { state: 'no_land', needed, category };
    }
    const left = round2(Number(landLeft[category]) || 0);
    return left + 0.01 >= needed
        ? { state: 'ok', needed, left, category, spare: round2(left - needed) }
        : { state: 'over', needed, left, category, over: round2(needed - left) };
}
