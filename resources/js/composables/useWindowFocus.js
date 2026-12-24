/**
 * The focus of a window that opens over the page (v-window on its outer element; v-window="false" switches it off).
 *
 * When it opens, the focus moves into it; Tab stays inside it; when it closes, the focus goes back to where it was.
 * The window itself takes the focus, not its first box: on a phone that would open the keyboard over it.
 */
const CONTROLS = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex="0"]';
const kept = new WeakMap();

export const vWindow = {
    mounted(el, binding) {
        if (binding.value === false) return;
        const before = document.activeElement;
        const onKey = (e) => {
            if (e.key !== 'Tab') return;
            const list = [...el.querySelectorAll(CONTROLS)].filter((x) => x.getClientRects().length > 0);
            if (!list.length) { e.preventDefault(); return; }
            const first = list[0], last = list[list.length - 1], at = document.activeElement;
            if (e.shiftKey && (at === first || at === el)) { e.preventDefault(); last.focus(); }
            else if (!e.shiftKey && at === last) { e.preventDefault(); first.focus(); }
        };
        el.tabIndex = -1;
        el.style.outline = 'none';
        el.addEventListener('keydown', onKey);
        kept.set(el, { before, onKey });
        el.focus({ preventScroll: true });
    },
    beforeUnmount(el) {
        const k = kept.get(el);
        if (!k) return;
        el.removeEventListener('keydown', k.onKey);
        kept.delete(el);
        // only when the focus was still in the window: something else may have taken it on purpose
        if (el.contains(document.activeElement) && k.before?.isConnected) k.before.focus({ preventScroll: true });
    },
};
