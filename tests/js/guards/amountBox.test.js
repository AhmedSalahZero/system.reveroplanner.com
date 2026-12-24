// ══════════════════════════════════════════════════════════════════
//  The amount box (5,000,000 with its commas), used the way people use it: typed, pasted, reached with the Tab key.
//  Seen the same in a real Chrome, on a computer set to English and to Arabic (Egypt).
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, afterEach } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick } from 'vue';
import FormattedNumberInput from '@/Components/FormattedNumberInput.vue';
import { acceptArabicDigits, latinDigits } from '@/Utils/arabicDigits';

let box;
afterEach(() => box?.unmount());

async function type(text, start = null) {
    box = mount(FormattedNumberInput, { attachTo: document.body, props: { modelValue: start, 'onUpdate:modelValue': (v) => box.setProps({ modelValue: v }) } });
    const input = box.find('input');
    input.element.focus();
    await nextTick();
    await input.setValue(text);
    input.element.blur();
    await nextTick();
    return [box.props('modelValue'), input.element.value];
}

describe('typed or pasted', () => {
    it.each([['500000', 500000, '500,000'], ['500,000', 500000, '500,000'], [' 500000 ', 500000, '500,000'], ['1250.75', 1250.75, '1,250.75'], ['', null, '']])('"%s"', async (text, value, shown) => {
        expect(await type(text)).toEqual([value, shown]);
    });

    it.each([['٥٠٠٠٠٠', 500000], ['٥٠٠٬٠٠٠', 500000], ['١٢٥٠٫٧٥', 1250.75]])('Arabic digits: %s', async (text, value) => {
        expect((await type(text))[0]).toBe(value);
    });
});

describe('reached with the Tab key, which selects what is in the box', () => {
    async function tabInto(value) {
        box = mount(FormattedNumberInput, { attachTo: document.body, props: { modelValue: value } });
        const el = box.find('input').element;
        el.select();
        el.focus();
        for (let i = 0; i < 4; i++) await nextTick();
        return el.value.slice(el.selectionStart, el.selectionEnd);
    }

    it('a small amount stays selected, so typing replaces it', async () => expect(await tabInto(750)).toBe('750'));

    // the box takes its commas out at that moment; with the selection lost, 777777 typed over 5,000,000 gave 5,000,000,777,777
    it('an amount with commas', async () => expect(await tabInto(5000000)).toBe('5000000'));

    it('focus() and select() called together', async () => {
        box = mount(FormattedNumberInput, { attachTo: document.body, props: { modelValue: 5000000 } });
        const el = box.find('input').element;
        el.focus();
        el.select();
        for (let i = 0; i < 4; i++) await nextTick();
        expect(el.value.slice(el.selectionStart, el.selectionEnd)).toBe('5000000');
    });

    it('left at once: the commas come back', async () => {
        box = mount(FormattedNumberInput, { attachTo: document.body, props: { modelValue: 5000000 } });
        const el = box.find('input').element;
        el.focus();
        el.blur();
        for (let i = 0; i < 4; i++) await nextTick();
        expect(el.value).toBe('5,000,000');
    });

    it('a click in the middle of the amount selects nothing', async () => {
        box = mount(FormattedNumberInput, { attachTo: document.body, props: { modelValue: 5000000 } });
        const el = box.find('input').element;
        el.setSelectionRange(3, 3);
        el.focus();
        for (let i = 0; i < 4; i++) await nextTick();
        expect(el.selectionStart).toBe(el.selectionEnd);
    });
});

// The plain number boxes: the browser itself drops Arabic digits, so they are changed on their way in. Typing for real is
// checked in Chrome; here, what is handed to the browser.
describe('a plain number box', () => {
    const typed = [];
    let field;
    acceptArabicDigits(document);
    const open = (html) => { document.body.innerHTML = html; field = document.body.firstElementChild; typed.length = 0; document.execCommand = (_c, _u, text) => typed.push(text); };
    const key = (data) => { const e = new InputEvent('beforeinput', { data, inputType: 'insertText', bubbles: true, cancelable: true }); field.dispatchEvent(e); return e.defaultPrevented; };
    const paste = (text) => { const e = new Event('paste', { bubbles: true, cancelable: true }); e.clipboardData = { getData: () => text }; field.dispatchEvent(e); return e.defaultPrevented; };

    it('typed and pasted', () => {
        open('<input type="number">');
        expect([key('٥'), key('٫'), paste('٥٠٠٬٠٠٠'), paste(' ١٢٫٥ ')]).toEqual([true, true, true, true]);
        expect(typed).toEqual(['5', '.', '500000', '12.5']);
    });
    it('leaves the rest alone', () => {
        open('<input type="number">');
        expect([key('5'), paste('500')]).toEqual([false, false]);
        open('<input type="text">');
        expect([key('٥'), paste('شارع ٩٠')]).toEqual([false, false]);
        expect(typed).toEqual([]);
        expect(latinDigits('۵۰۰٫۵')).toBe('500.5');
    });
});
