// ══════════════════════════════════════════════════════════════════
//  _fieldExerciser.js
//
//  Two helpers that let a test "use" a whole page the way a person would,
//  without knowing the page in advance:
//
//    typeIntoEveryField(wrapper)  types into every box, ticks every tick box,
//                                 picks every choice of every drop-down
//    clickEveryButton(wrapper)    presses every button once (new buttons that
//                                 appear — "Add row" etc. — are pressed too)
//
//  Both return a report so the test can check that "something really
//  happened" and that nothing was skipped by accident.
//  Not a test itself.
// ══════════════════════════════════════════════════════════════════
import { flushPromises } from '@vue/test-utils';

const SAMPLE = {
    number: '7', month: '2027-05', date: '2027-05-01', email: 'a@b.test', url: 'https://x.test',
    password: 'Passw0rd1', tel: '+20100000000', range: '5', time: '10:30', color: '#ff0000',
    'datetime-local': '2027-05-01T10:30',
};
const SKIP_TYPES = ['hidden', 'file', 'submit', 'button', 'image', 'reset'];

function fieldType(node) {
    if (node.tagName === 'SELECT') return 'select';
    if (node.tagName === 'TEXTAREA') return 'textarea';
    return (node.getAttribute('type') || 'text').toLowerCase();
}

/** Type into every box. Returns how many fields were used and what they were. */
export async function typeIntoEveryField(wrapper, { skip } = {}) {
    const report = { fields: 0, choices: 0, byType: {}, failed: [] };
    const seen = new Set();

    // Fields can appear while others are used (a choice that opens more boxes), so go round again.
    for (let round = 0; round < 3; round++) {
        const fresh = wrapper.findAll('input, select, textarea').filter((f) => !seen.has(f.element));
        if (!fresh.length) break;

        for (const field of fresh) {
            const node = field.element;
            seen.add(node);
            const type = fieldType(node);
            if (SKIP_TYPES.includes(type) || node.disabled || node.readOnly) continue;
            if (!document.body.contains(node) && !wrapper.element.contains(node)) continue;
            if (skip?.(node)) continue;

            try {
                if (type === 'checkbox') {
                    await field.setValue(!node.checked);
                } else if (type === 'radio') {
                    await field.setValue();
                } else if (type === 'select') {
                    for (const option of Array.from(node.options)) {
                        if (option.disabled) continue;
                        await field.setValue(option.value);
                        report.choices++;
                    }
                } else {
                    await field.setValue(SAMPLE[type] ?? 'abc');
                }
                report.fields++;
                report.byType[type] = (report.byType[type] ?? 0) + 1;
            } catch (error) {
                report.failed.push(`${type}: ${error.message}`);
            }
        }
    }

    await flushPromises();
    return report;
}

const labelOf = (b) => (b.text().replace(/\s+/g, ' ').trim() || b.attributes('title') || b.attributes('aria-label') || b.classes().join('.') || 'button');

/** Press every button once. Returns the names of the buttons that were pressed. */
export async function clickEveryButton(wrapper, { skip, max = 150 } = {}) {
    const pressed = [];
    const seen = new Set();

    for (let round = 0; round < 4 && pressed.length < max; round++) {
        const fresh = wrapper.findAll('button').filter((b) => !seen.has(b.element));
        if (!fresh.length) break;

        for (const button of fresh) {
            seen.add(button.element);
            if (pressed.length >= max) break;
            if (!wrapper.element.contains(button.element) && !document.body.contains(button.element)) continue;
            if (button.element.disabled) continue;
            const label = labelOf(button);
            if (skip?.(label, button)) continue;

            await button.trigger('click');
            await flushPromises();
            pressed.push(label);
        }
    }

    return pressed;
}
