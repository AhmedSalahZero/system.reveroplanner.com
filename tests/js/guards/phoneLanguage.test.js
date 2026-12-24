// ══════════════════════════════════════════════════════════════════
//  The amounts and the months are written the same way whatever the language of the phone is. A page that asks the browser
//  for "its own" way (toLocaleString() with no language) writes ٥٬٠٠٠٬٠٠٠ on an Egyptian phone, next to pages that write 5,000,000.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { PAGES, openRealPage, closePage, textsOnScreen } from './_app.js';

afterEach(() => { closePage(); vi.restoreAllMocks(); });

describe('a phone set to Arabic (Egypt) shows the same amounts', () => {
    const number = Number.prototype.toLocaleString;
    const date = Date.prototype.toLocaleDateString;
    const setDevice = (language) => {
        Number.prototype.toLocaleString = function (l, o) { return number.call(this, l ?? language, o); };
        Date.prototype.toLocaleDateString = function (l, o) { return date.call(this, l ?? language, o); };
    };
    beforeEach(() => setDevice('en-US'));
    afterEach(() => { Number.prototype.toLocaleString = number; Date.prototype.toLocaleDateString = date; });

    it('the stand-in works', () => {
        setDevice('ar-EG');
        expect((5000000).toLocaleString()).toBe('٥٬٠٠٠٬٠٠٠');
        expect((5000000).toLocaleString('en-US')).toBe('5,000,000');
    });

    it.each(PAGES)('%s', async (name) => {
        const shown = {};
        for (const device of ['en-US', 'ar-EG']) {
            setDevice(device);
            shown[device] = textsOnScreen((await openRealPage(name)).el).map((t) => t.text);
        }
        expect(shown['ar-EG']).toEqual(shown['en-US']);
    });
});
