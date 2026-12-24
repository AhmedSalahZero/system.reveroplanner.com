// ══════════════════════════════════════════════════════════════════
//  What the pages share: the focus of a window, the names of the boxes, a statement on paper, zero without a
//  minus, the payback of owners who paid nothing in, and the term of a loan that is left empty.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick } from 'vue';
import { createPinia, setActivePinia } from 'pinia';
import { vWindow } from '@/composables/useWindowFocus';
import { linkFieldNames } from '@/Utils/fieldNames';
import { nothingToGetBack } from '@/Utils/financeFormat';
import { fundingPayload } from '@/Utils/funding';
import { loanNote } from '@/Utils/loanTypes';
import { fmt } from '@/Utils/salesPlan';
import { keepSign } from '@/Utils/bidi';
import FinancialTable from '@/Components/FinancialTable.vue';

beforeEach(() => { setActivePinia(createPinia()); document.body.innerHTML = ''; });

describe('the focus of a window', () => {
    const Page = { directives: { window: vWindow }, props: ['open', 'on'], template: '<div><button id="opener">Open</button><div v-if="open" v-window="on" id="win"><button id="a">A</button><input id="b"></div></div>' };
    let rects;
    beforeEach(() => { rects = vi.spyOn(Element.prototype, 'getClientRects').mockReturnValue([{}]); });   // jsdom draws nothing
    afterEach(() => rects.mockRestore());
    const key = (shiftKey = false) => { const e = new KeyboardEvent('keydown', { key: 'Tab', shiftKey, bubbles: true, cancelable: true }); document.activeElement.dispatchEvent(e); return e; };

    it('moves in, stays in, and goes back to the button', async () => {
        const w = mount(Page, { props: { open: false, on: true }, attachTo: document.body });
        document.getElementById('opener').focus();
        await w.setProps({ open: true });
        expect(document.activeElement.id).toBe('win');
        key(true);
        expect(document.activeElement.id).toBe('b');
        key();
        expect(document.activeElement.id).toBe('a');
        expect(key().defaultPrevented).toBe(false);          // from the first box the browser moves on by itself
        await w.setProps({ open: false });
        expect(document.activeElement.id).toBe('opener');
    });
    it('does nothing when it is switched off', async () => {
        const w = mount(Page, { props: { open: false, on: false }, attachTo: document.body });
        document.getElementById('opener').focus();
        await w.setProps({ open: true });
        expect(document.activeElement.id).toBe('opener');
    });
});

describe('the names of the boxes', () => {
    const page = (html) => { document.body.innerHTML = html; linkFieldNames(); };
    const boxOf = (text) => [...document.querySelectorAll('label')].find((l) => l.textContent === text).control?.name;

    it('a label is linked to the first box after it, also when the box is deeper', () => {
        page('<div><label>Area</label><input name="area"><p>m²</p></div><div><label>Password</label><div><input name="password"><button>x</button></div></div><div><label>Plan</label><select name="plan"></select></div>');
        expect(['Area', 'Password', 'Plan'].map(boxOf)).toEqual(['area', 'password', 'plan']);
    });
    it('leaves alone: a label with its own box, a box with its own name, a label over plain text', () => {
        page('<label for="x">Own</label><input id="x" name="own"><div><label>Calculated</label><p>5%</p></div><div><label>Said</label><input name="said" aria-label="Said by itself"></div><div><label>One</label><label>Two</label><input name="two"></div>');
        expect(boxOf('Own')).toBe('own');
        expect(boxOf('Calculated')).toBeUndefined();
        expect(boxOf('Said')).toBeUndefined();
        expect([boxOf('One'), boxOf('Two')]).toEqual([undefined, 'two']);
    });
    it('follows a box that was replaced, and every row gets its own link', () => {
        page('<div id="d"><label>Value</label><input name="a"></div><div><label>Value 2</label><input name="c"></div>');
        document.querySelector('[name=a]').outerHTML = '<select name="b"></select>';
        linkFieldNames();
        expect([boxOf('Value'), boxOf('Value 2')]).toEqual(['b', 'c']);
    });
});

describe('a statement on paper', () => {
    const years = ['2026', '2027', '2028', '2029', '2030', '2031', '2032', '2033', '2034', '2035'];
    const rows = [{ key: 'h', kind: 'header', label: 'Cash' }, { key: 'in', kind: 'line', label: 'In', values: years.map((_, i) => i + 1), total: 55 }];
    const heads = (w) => w.findAll('table').map((x) => x.findAll('thead th').map((c) => c.text()));

    it('is one wide table on the screen and two parts on paper; no year is lost or written twice, the total is last', async () => {
        const w = mount(FinancialTable, { props: { periods: years, rows, extraFrom: 8 } });
        expect(heads(w)).toEqual([['', ...years, 'Total']]);
        window.dispatchEvent(new Event('beforeprint'));
        await nextTick();
        expect(heads(w)).toEqual([['', ...years.slice(0, 5)], ['', ...years.slice(5), 'Total']]);
        expect(w.findAll('[data-key="in"]').map((r) => r.findAll('td').slice(1).map((c) => Number(c.text())))).toEqual([[1, 2, 3, 4, 5], [6, 7, 8, 9, 10, 55]]);
        expect(w.findAll('.ft__th--extra').map((c) => c.text())).toEqual(['2034', '2035']);
        expect(w.findAll('[data-test="section-row"] td').map((c) => c.attributes('colspan'))).toEqual(['6', '7']);
        window.dispatchEvent(new Event('afterprint'));
        await nextTick();
        expect(w.findAll('table').length).toBe(1);
    });
    it.each([[1, [1]], [6, [6]], [7, [4, 3]], [12, [6, 6]], [36, [6, 6, 6, 6, 6, 6]]])('%i periods are printed as %j', async (n, sizes) => {
        const w = mount(FinancialTable, { props: { periods: Array.from({ length: n }, (_, i) => 'P' + i), rows: [], showTotal: false } });
        window.dispatchEvent(new Event('beforeprint'));
        await nextTick();
        expect(heads(w).map((h) => h.length - 1)).toEqual(sizes);
    });
});

describe('small numbers and words', () => {
    it('a small negative that is rounded to zero has no minus; a real negative keeps it', () => {
        expect([fmt(-0.3), fmt(-0.004, 2), fmt(-0), fmt(-0.05, 2), fmt(-3), fmt(0)]).toEqual(['0', '0', '0', '-0.05', '-3', '0']);
        expect(['-0.0%', '-0.00×', '-0.5%', '-10'].map(keepSign)).toEqual(['0.0%', '0.00×', '-0.5%', '-10']);
    });
    it('there is nothing to get back only when the owners paid nothing in and are never below zero', () => {
        expect(nothingToGetBack({ discounted_payback: null, equity_put_in: 0, npv: 500 })).toBe(true);
        expect(nothingToGetBack({ discounted_payback: null, equity_put_in: 0, npv: -500 })).toBe(false);
        expect(nothingToGetBack({ discounted_payback: null, equity_put_in: 900, npv: 500 })).toBe(false);
        expect(nothingToGetBack({ discounted_payback: 0, equity_put_in: 0, npv: 500 })).toBe(false);
    });
    it('an empty loan term is sent empty; without a loan it does not stop the save', () => {
        const term = (loan_percent, loan_term_months) => fundingPayload({ loan_percent, loan_term_months, loan_rate_changes: [] }).loan_term_months;
        expect([term(60, ''), term(60, null), term(60, 0), term(60, 36), term(0, ''), term(0, 0), term(0, 36)]).toEqual([null, null, 0, 36, 1, 1, 36]);
    });
    it('the note of an adjusted last payment is translated and keeps its amount', () => {
        const t = (x) => `[${x}]`;
        expect([loanNote('Last — adjusted (+0.02)', t), loanNote('Installment', t), loanNote('', t)]).toEqual(['[Last — adjusted] (+0.02)', '[Installment]', '']);
    });
});

describe('a refused save of a long form', () => {
    it('goes to the messages; a save that works goes to the top', async () => {
        const { showErrors } = await import('@/Utils/showErrors');
        document.body.innerHTML = '<ul data-test="errors"></ul>';
        const into = vi.fn(), top = vi.spyOn(window, 'scrollTo').mockImplementation(() => {});
        document.querySelector('ul').scrollIntoView = into;
        await showErrors.onError();
        expect([into.mock.calls.length, top.mock.calls.length]).toEqual([1, 0]);
        showErrors.onSuccess();
        expect(into.mock.calls.length).toBe(1);
        expect(top).toHaveBeenCalledWith(0, 0);
        top.mockRestore();
    });
});
