// ══════════════════════════════════════════════════════════════════
//  Two places seen in Chrome on the Arabic users pages. Both asked for a fixed side of the screen.
// ══════════════════════════════════════════════════════════════════
import { it, expect, afterEach, vi } from 'vitest';
import { openRealPage, closePage } from './_app.js';

afterEach(() => { closePage(); vi.restoreAllMocks(); });

it('the titles of the users table stand over their columns', async () => {
    const { el } = await openRealPage('company-users.index', { locale: 'ar' });
    const titles = [...el.querySelectorAll('main thead th')].filter((t) => t.textContent.trim());
    expect(titles).toHaveLength(4);
    // on the title itself: set on the row, the browser still puts a title in the middle
    expect(titles.map((t) => t.style.textAlign)).toEqual(['start', 'start', 'start', 'start']);
});

it('the "show password" button does not sit on the text of its box', async () => {
    const { el } = await openRealPage('company-users.create', { locale: 'ar' });
    const box = el.querySelector('main input[type=password]');
    expect(box.parentElement.querySelector('button').style.right).toBe('');
    expect(parseInt(box.style.paddingInlineEnd, 10)).toBeGreaterThanOrEqual(44);
});

it('the users table scrolls sideways in its card: on a phone it is wider than the screen', async () => {
    const { el } = await openRealPage('company-users.index', { locale: 'ar' });
    expect(el.querySelector('main table').parentElement.style.overflowX).toBe('auto');
});
