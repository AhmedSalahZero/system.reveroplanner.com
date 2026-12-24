// ══════════════════════════════════════════════════════════════════
//  _pageHelpers.js
//
//  Shared stand-ins that let a test open a whole REVERO page:
//    - inertiaMock : replaces @inertiajs/vue3 (Head, Link, router, useForm,
//                    usePage). useForm keeps typed values like the real one
//                    and RECORDS every save (post / put / patch / delete) in
//                    `saved`, applying form.transform() first, so a test can
//                    check exactly what would be sent to the server.
//    - openPage    : mounts a page with AppLayout and heavy children stubbed.
//    - fakeFetch   : answers fetch() calls from a table of url -> json.
//    - findButton  : finds a button by its visible text.
//
//  Not a test itself.
// ══════════════════════════════════════════════════════════════════
import { reactive, h } from 'vue';
import { vi } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';

/** every save the pages made: { method, url, data, options } */
export const saved = [];

export function makeForm(data) {
    const initial = JSON.parse(JSON.stringify(data));
    let transformer = (d) => d;
    const send = (method) => (url, options) => {
        const plain = JSON.parse(JSON.stringify(form));
        for (const k of ['errors', 'processing', 'hasErrors', 'isDirty', 'wasSuccessful', 'recentlySuccessful']) delete plain[k];
        saved.push({ method, url, data: transformer(plain), options });
        // Pretend the server said "OK" so onSuccess / onFinish run, like a real save.
        options?.onSuccess?.({ props: {} });
        options?.onFinish?.();
    };
    const form = reactive({
        ...data,
        errors: {},
        processing: false,
        hasErrors: false,
        isDirty: false,
        wasSuccessful: false,
        recentlySuccessful: false,
        post: send('post'),
        put: send('put'),
        patch: send('patch'),
        delete: send('delete'),
        submit: (method, url, options) => send(method)(url, options),
        transform: (fn) => { transformer = fn; return form; },
        reset: (...f) => { (f.length ? f : Object.keys(initial)).forEach((k) => { form[k] = JSON.parse(JSON.stringify(initial[k] ?? null)); }); },
        clearErrors: (...f) => { if (f.length) f.forEach((k) => delete form.errors[k]); else form.errors = {}; },
        setError: (k, v) => { form.errors[k] = v; },
        defaults: () => form,
        data: () => { const p = JSON.parse(JSON.stringify(form)); for (const k of ['errors', 'processing', 'hasErrors', 'isDirty', 'wasSuccessful', 'recentlySuccessful']) delete p[k]; return p; },
    });
    return form;
}

export const page = { props: { auth: { user: { id: 1, role: 'company_admin', name: 'Test User' } }, flash: {}, errors: {} }, url: '/' };

export const router = {
    get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn(),
    reload: vi.fn(), visit: vi.fn(), on: vi.fn(() => () => {}),
};

export const inertiaMock = {
    Head: { props: ['title'], render: () => null },
    Link: { props: ['href', 'method', 'as'], render() { return h('a', { href: this.href, 'data-method': this.method }, this.$slots.default?.()); } },
    router,
    usePage: () => page,
    useForm: makeForm,
};

export const layoutStub = { default: { template: '<div class="layout"><slot name="header" /><slot /></div>' } };

/** Replace what usePage().props holds (user, flash, project, subscription …) before opening a page. */
export function setPage(props = {}) {
    Object.keys(page.props).forEach((k) => delete page.props[k]);
    Object.assign(page.props, { flash: {}, errors: {}, ...props });
}
export function setRoute(name) { globalThis.__currentRoute = name; }

export function resetRecorders() {
    saved.length = 0;
    Object.values(router).forEach((fn) => fn.mockClear?.());
}

export function openPage(component, props = {}, options = {}) {
    return mount(component, {
        props,
        attachTo: document.body,
        global: {
            ...(options.global ?? {}),
            stubs: { AppLayout: { template: '<div class="layout"><slot name="header" /><slot /></div>' }, Teleport: true, ...(options.stubs ?? {}), ...(options.global?.stubs ?? {}) },
            mocks: { route: globalThis.route, $page: page, $inertia: { visit: router.visit }, ...(options.global?.mocks ?? {}) },
        },
    });
}

/** Button (or link) whose visible text contains `text`. */
export function findButton(wrapper, text) {
    return wrapper.findAll('button, a').find((b) => b.text().replace(/\s+/g, ' ').includes(text));
}
/** Button (or link) whose visible text is exactly `text`. */
export function findExact(wrapper, text) {
    return wrapper.findAll('button, a').find((b) => b.text().replace(/\s+/g, ' ').trim() === text);
}
export function buttonTexts(wrapper) {
    return wrapper.findAll('button').map((b) => b.text().replace(/\s+/g, ' ').trim()).filter(Boolean);
}

/** Replace fetch() with a table: url fragment → json (or function). */
export function fakeFetch(table = {}) {
    const calls = [];
    globalThis.fetch = vi.fn(async (url, init) => {
        calls.push({ url, init });
        const key = Object.keys(table).find((k) => String(url).includes(k));
        const value = key ? (typeof table[key] === 'function' ? table[key](url, init) : table[key]) : {};
        return { ok: true, status: 200, json: async () => value };
    });
    globalThis.fetch.calls = calls;
    return globalThis.fetch;
}

export { flushPromises };
