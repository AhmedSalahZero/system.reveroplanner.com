// ══════════════════════════════════════════════════════════════════
//  A date is the same day wherever the computer is: Cairo (with its summer time), New York, Auckland. A date built in the
//  wrong way shows 31 December for 1 January to somebody west of London.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, afterEach, vi } from 'vitest';
import { openRealPage, closePage, textsOnScreen, serverSays, settle } from './_app.js';
import { dayNumber, dayToDate, monthsBefore, formatDate, formatDateShort } from '@/Utils/statistica';
import { addMonthsToYYYYMM, monthLabel } from '@/Utils/dateOffset';

const HERE = process.env.TZ;
const ZONES = ['Africa/Cairo', 'America/New_York', 'Pacific/Auckland', 'UTC'];
afterEach(() => { process.env.TZ = HERE ?? ''; if (HERE === undefined) delete process.env.TZ; closePage(); vi.restoreAllMocks(); });

describe.each(ZONES)('in %s', (zone) => {
    it('the clock of the test really moved', () => {
        process.env.TZ = zone;
        expect(new Date(2026, 0, 1).getTimezoneOffset()).toBe({ 'Africa/Cairo': -120, 'America/New_York': 300, 'Pacific/Auckland': -780, UTC: 0 }[zone]);
    });

    it('the helpers', () => {
        process.env.TZ = zone;
        for (const day of ['2026-01-01', '2026-02-28', '2028-02-29', '2026-04-24', '2026-10-30', '2026-12-31']) expect(dayToDate(dayNumber(day))).toBe(day);
        expect(monthsBefore('2026-03-31', 1)).toBe('2026-02-28');
        expect(monthsBefore('2026-01-01', 1)).toBe('2025-12-01');
        expect(formatDate('2026-01-01')).toBe('01 Jan 2026');
        expect(formatDateShort('2026-01-01')).toBe('Jan 26');
        expect(addMonthsToYYYYMM('2026-11', 14)).toBe('2028-01');
        expect(monthLabel('2026-01', 0)).toBe('01/2026');
    });

    it('the pages', async () => {
        process.env.TZ = zone;
        const texts = (r) => textsOnScreen(r.el).map((t) => t.text).join('\n');
        expect(texts(await openRealPage('projects.edit-buildings'))).toContain('December 2028');       // 36 months from 01/2026
        const company = await openRealPage('companies.create');
        const set = async (el, v) => { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); await settle(); };
        await set(company.el.querySelector('input[type=date]'), '2026-01-31');
        await set(company.el.querySelector('input[placeholder="12"]'), '1');
        expect(texts(company)).toContain('2026-02-28');

        serverSays(() => ({ status: 200, data: { success: true, rows: [{ type: 'signing', label: 'Signing', due_date: '2026-01-01', amount: 1000, percent: 10 }] } }));
        const { el } = await openRealPage('installment-calculator.index');
        [...el.querySelectorAll('main button.mrp-btn--primary')].at(-1).click();
        await settle(20);
        expect(el.textContent).toContain('Jan 2026');
        expect(el.textContent).not.toContain('Dec 2025');
    });
});
