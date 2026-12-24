// ══════════════════════════════════════════════════════════════════
//  _setup.js — runs before every JS test file.
//  Gives every page the things the real app provides globally:
//  a fresh Pinia store, a route() helper, and a quiet console for
//  expected warnings. Not a test itself.
// ══════════════════════════════════════════════════════════════════
import { beforeEach, vi } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';

// Newer Node versions (24/25) ship their own experimental localStorage that hides the
// browser one and breaks (no .clear(), "--localstorage-file" warning). Use a plain
// in-memory one so the tests behave the same on every Node version.
function makeStorage() {
    let data = new Map();
    return {
        getItem: (k) => (data.has(String(k)) ? data.get(String(k)) : null),
        setItem: (k, v) => { data.set(String(k), String(v)); },
        removeItem: (k) => { data.delete(String(k)); },
        clear: () => { data = new Map(); },
        key: (i) => Array.from(data.keys())[i] ?? null,
        get length() { return data.size; },
    };
}
for (const name of ['localStorage', 'sessionStorage']) {
    const store = makeStorage();
    Object.defineProperty(globalThis, name, { value: store, configurable: true, writable: true });
    if (typeof window !== 'undefined' && window !== globalThis) {
        Object.defineProperty(window, name, { value: store, configurable: true, writable: true });
    }
}

beforeEach(() => {
    setActivePinia(createPinia());
    localStorage.clear();
    document.documentElement.setAttribute('lang', 'en');
    document.documentElement.setAttribute('dir', 'ltr');
    globalThis.__currentRoute = '';
    // Like Ziggy: route('name', params) builds an address, route() with nothing
    // gives an object whose current('a.*') says whether we are on that page.
    globalThis.route = (name, params) => {
        if (name === undefined) {
            return {
                current: (pattern) => {
                    const here = globalThis.__currentRoute || '';
                    if (!pattern) return here;
                    const re = new RegExp('^' + pattern.replace(/[.+?^${}()|[\]\\]/g, '\\$&').replace(/\*/g, '.*') + '$');
                    return re.test(here);
                },
            };
        }
        if (params === undefined) return `/${name}`;
        if (typeof params !== 'object') return `/${name}/${params}`;
        if (Array.isArray(params)) return `/${name}?${params.map((v, i) => `${i}=${v}`).join('&')}`;
        const clean = Object.fromEntries(Object.entries(params).filter(([, v]) => v !== undefined && v !== null));
        const q = new URLSearchParams(clean).toString();
        return q ? `/${name}?${q}` : `/${name}`;
    };
    globalThis.confirm = vi.fn(() => true);
    globalThis.alert = vi.fn();
});
