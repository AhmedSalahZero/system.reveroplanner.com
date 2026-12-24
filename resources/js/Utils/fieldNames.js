/**
 * Every box needs a name that a screen reader can say. Most pages write the name in a <label> above the box, so this
 * links the two for all of them: the label gets the id of the first box after it. A click on the name then goes to the
 * box as well. Labels that already have a box (for=… or around it) and boxes with an aria-label are left alone.
 */
const BOX = 'input:not([type="hidden"]), select, textarea';
let count = 0;

export function linkFieldNames(root = document) {
    for (const label of root.querySelectorAll('label')) {
        const ours = label.dataset.linked === '1';
        if ((label.htmlFor && !ours) || label.querySelector(BOX)) continue;
        if (ours && document.getElementById(label.htmlFor)) continue;     // still right

        const near = [...(label.parentElement?.querySelectorAll(`label, ${BOX}`) ?? [])];
        const next = near[near.indexOf(label) + 1];
        if (!next || next.tagName === 'LABEL' || next.hasAttribute('aria-label') || next.closest('label')) {
            if (ours) { label.removeAttribute('for'); delete label.dataset.linked; }
            continue;
        }
        if (!next.id) next.id = `field-${++count}`;
        label.htmlFor = next.id;
        label.dataset.linked = '1';
    }
}

/** Keeps the names right while pages, windows and rows come and go. */
export function watchFieldNames() {
    let waiting = false;
    const later = () => {
        if (waiting) return;
        waiting = true;
        requestAnimationFrame(() => { waiting = false; linkFieldNames(); });
    };
    new MutationObserver(later).observe(document.body, { childList: true, subtree: true });
    later();
}
