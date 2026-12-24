// What a person would see wrong on a page, measured in the browser: text cut by its box, things over each other,
// parts outside the screen, a page that moves sideways, a picture that did not load.
export function layoutProblems() {
    const out = [];
    const W = document.documentElement.clientWidth;
    const name = (el) => {
        const text = (el.textContent || el.value || el.getAttribute('aria-label') || el.placeholder || '').trim().replace(/\s+/g, ' ').slice(0, 40);
        return `${el.tagName.toLowerCase()}${[...el.classList].slice(0, 2).map((c) => '.' + c).join('')} "${text}"`;
    };
    const style = new Map();
    const css = (el) => { if (!style.has(el)) style.set(el, getComputedStyle(el)); return style.get(el); };
    const seen = (el) => el.checkVisibility({ opacityProperty: true, visibilityProperty: true });
    const ancestors = function* (el) { for (let p = el.parentElement; p && p !== document.documentElement; p = p.parentElement) yield p; };
    const moves = (el) => ['auto', 'scroll'].includes(css(el).overflowX);
    const inScroller = (el) => { for (const p of ancestors(el)) if (moves(p) && p.scrollWidth > p.clientWidth + 1) return true; return false; };
    const fixed = (el) => { for (let p = el; p && p !== document.documentElement; p = p.parentElement) if (['fixed', 'sticky'].includes(css(p).position)) return true; return false; };

    if (document.documentElement.scrollWidth > window.innerWidth + 1) out.push(`the page moves sideways by ${document.documentElement.scrollWidth - window.innerWidth}px`);

    const texts = [];
    const walk = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    while (walk.nextNode()) {
        const node = walk.currentNode, el = node.parentElement;
        if (!node.textContent.trim() || !el || ['SCRIPT', 'STYLE', 'OPTION', 'NOSCRIPT'].includes(el.tagName) || !seen(el)) continue;
        const range = document.createRange(); range.selectNodeContents(node);
        const boxes = [...range.getClientRects()].filter((r) => r.width > 1 && r.height > 1);
        if (!boxes.length) continue;
        const r = { left: Math.min(...boxes.map((b) => b.left)), right: Math.max(...boxes.map((b) => b.right)), top: Math.min(...boxes.map((b) => b.top)), bottom: Math.max(...boxes.map((b) => b.bottom)) };
        texts.push({ el, r });
        if (css(el).clip !== 'auto' || css(el).clipPath !== 'none') continue;   // text for screen readers only
        let cut = null;
        for (const p of [el, ...ancestors(el)]) {
            const s = css(p);
            if (moves(p)) break;                                                // the person can reach it
            if (['hidden', 'clip'].includes(s.overflowX)) {
                const b = p.getBoundingClientRect();
                if (r.left < b.left - 2 || r.right > b.right + 2) { cut = s.textOverflow === 'ellipsis' ? 'shortened with …' : 'cut'; break; }
            }
            if (s.position === 'fixed') break;
        }
        if (cut && !el.closest('.l-sb-study__name')) out.push(`${cut}: ${name(el)}`);
        else if (!inScroller(el) && (r.left < -2 || r.right > W + 2)) out.push(`outside the screen: ${name(el)}`);
    }

    // a number or a chosen name that does not fit its box
    const pen = document.createElement('canvas').getContext('2d');
    for (const el of document.querySelectorAll('input:not([type=checkbox]):not([type=radio]):not([type=hidden]):not([type=range]):not([type=file]), select')) {
        if (!seen(el)) continue;
        const s = css(el), text = el.tagName === 'SELECT' ? el.selectedOptions[0]?.text ?? '' : ['date', 'month', 'color'].includes(el.type) ? '' : el.value;
        pen.font = `${s.fontWeight} ${s.fontSize} ${s.fontFamily}`;
        const arrow = el.tagName === 'SELECT' && s.appearance !== 'none' ? 20 : 0;       // the browser's own arrow takes room, ours is in the padding
        const room = el.clientWidth - parseFloat(s.paddingLeft) - parseFloat(s.paddingRight) - arrow;
        const need = pen.measureText(text).width;
        const typedName = el.tagName === 'INPUT' && !/^[\d.,\-\s%]*$/.test(text);       // a long name is read by moving inside its box
        if (text && !typedName && need > room + 2) out.push(`does not fit its box (${Math.round(need)} in ${Math.round(room)}): ${name(el).replace(/".*"/, '')}"${text.slice(0, 50)}"`);
    }

    // texts and buttons over each other
    const inner = (el) => {                                                    // the part of a box where its text is: an eye button in the padding is fine
        const r = el.getBoundingClientRect(), s = css(el);
        return ['INPUT', 'SELECT', 'TEXTAREA'].includes(el.tagName) ? { left: r.left + parseFloat(s.paddingLeft), right: r.right - parseFloat(s.paddingRight), top: r.top + parseFloat(s.paddingTop), bottom: r.bottom - parseFloat(s.paddingBottom) } : r;
    };
    // letters are shorter than their line
    texts.forEach((t) => { const h = Math.min(parseFloat(css(t.el).fontSize), t.r.bottom - t.r.top), extra = Math.max(0, (Math.min(t.r.bottom - t.r.top, parseFloat(css(t.el).fontSize) * 1.9) - h) / 2); t.r = { ...t.r, top: t.r.top + extra, bottom: t.r.bottom - extra }; });
    const controls = [...document.querySelectorAll('button, a[href], input:not([type=hidden]), select, textarea')].filter((e) => seen(e) && !fixed(e) && css(e).opacity !== '0').map((el) => ({ el, r: inner(el), control: true }));
    const things = [...controls, ...texts.filter((t) => !fixed(t.el) && !t.el.closest('button, a, select, svg'))].filter((t) => t.r.right - t.r.left > 2);
    things.sort((a, b) => a.r.top - b.r.top);
    const shown = (t) => {                                                     // the part not hidden by a scrolling or clipping box
        let { left, right, top, bottom } = t.r;
        for (const p of ancestors(t.el)) if (css(p).overflowX !== 'visible' || css(p).overflowY !== 'visible') { const b = p.getBoundingClientRect(); left = Math.max(left, b.left); right = Math.min(right, b.right); top = Math.max(top, b.top); bottom = Math.min(bottom, b.bottom); }
        return { left, right, top, bottom };
    };
    things.forEach((t) => { t.s = shown(t); });
    for (let i = 0; i < things.length; i++) for (let j = i + 1; j < things.length && things[j].r.top < things[i].r.bottom; j++) {
        const a = things[i], b = things[j];
        if (!a.control && !b.control) { if (a.el === b.el) continue; }
        if (a.el.contains(b.el) || b.el.contains(a.el)) continue;
        const w = Math.min(a.s.right, b.s.right) - Math.max(a.s.left, b.s.left), h = Math.min(a.s.bottom, b.s.bottom) - Math.max(a.s.top, b.s.top);
        if (w > 3 && h > 6) out.push(`over each other (${Math.round(w)}×${Math.round(h)}): ${name(a.el)} and ${name(b.el)}`);
    }

    for (const img of document.images) if (img.complete && !img.naturalWidth && seen(img)) out.push(`picture did not load: ${img.getAttribute('src')}`);
    return [...new Set(out)];
}
