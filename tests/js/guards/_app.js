// ══════════════════════════════════════════════════════════════════
//  _app.js — opens a page of the system the way the browser does: the real Inertia app, the real layout, the real
//  addresses (route()) and the real translations, with what the server gave that page (tests/Fixtures/pages, written by
//  tests/Feature/PagesForTheScreensTest.php). Only the server is made up: every request lands in `requests`, and the
//  test decides the answer with `serverSays`. Not a test itself.
// ══════════════════════════════════════════════════════════════════
import { readFileSync, readdirSync } from 'node:fs';
import { resolve, basename } from 'node:path';
import { vi } from 'vitest';
import { createApp, h, Fragment, nextTick } from 'vue';
import { createPinia, setActivePinia } from 'pinia';
import axios from 'axios';
import { createInertiaApp, router } from '@inertiajs/vue3';
import ProblemNotice from '@/Components/ProblemNotice.vue';
import { ZiggyVue, route as ziggyRoute } from '../../../vendor/tightenco/ziggy';

const FIXTURES = resolve(__dirname, '../../Fixtures');
export const PAGES = readdirSync(`${FIXTURES}/pages`).map((f) => basename(f, '.json')).filter((f) => !f.endsWith('.ar'));
const ARABIC = new Set(readdirSync(`${FIXTURES}/pages`).filter((f) => f.endsWith('.ar.json')));
export const pageData = (name, locale = 'en') => JSON.parse(readFileSync(`${FIXTURES}/pages/${name}${locale === 'ar' && ARABIC.has(`${name}.ar.json`) ? '.ar' : ''}.json`, 'utf8'));
export const Ziggy = JSON.parse(readFileSync(`${FIXTURES}/routes.json`, 'utf8'));
const components = import.meta.glob('../../../resources/js/Pages/**/*.vue');

/** every request the page sent: { method, url, data, inertia } */
export const requests = [];
let answer = () => new Promise(() => {});       // by default the server is slow: it has not answered yet

/** fn(request) gives { status, data, headers }, or throws 'network' (no connection). */
export function serverSays(fn) { answer = fn; }

function send(config) {
    const method = config.method.toUpperCase();
    const inertia = Boolean(config.headers?.['X-Inertia']);
    let data = config.data;
    if (typeof data === 'string') { try { data = JSON.parse(data); } catch { /* not JSON */ } }
    const request = { method, url: String(config.url).replace(/^https?:\/\/[^/]+/, ''), data, inertia };
    requests.push(request);
    return Promise.resolve().then(() => answer(request)).then((r) => {
        const response = { status: r.status, statusText: '', data: r.data, headers: r.headers ?? {}, config, request: { responseURL: String(config.url) } };
        if (r.status >= 200 && r.status < 300) return response;
        throw new axios.AxiosError(`Request failed with status code ${r.status}`, 'ERR_BAD_REQUEST', config, response.request, response);
    }, () => { throw new axios.AxiosError('Network Error', 'ERR_NETWORK', config, {}); });
}
axios.defaults.adapter = send;

export const wait = (ms = 0) => new Promise((r) => setTimeout(r, ms));
export async function settle(ms = 0) { await nextTick(); await wait(ms); await nextTick(); }

/** an Inertia answer that shows the same page again, with these errors or flash message */
export function samePage(name, { errors = {}, flash = {} } = {}) {
    const page = pageData(name);
    page.props = { ...page.props, errors, flash: { ...page.props.flash, ...flash } };
    return { status: 200, headers: { 'x-inertia': 'true' }, data: { version: null, ...page } };
}

let opened = null;
export function closePage() {
    opened?.app.unmount();
    opened = null;
    document.body.innerHTML = '';
}

/** Open a page. Gives { el, problems }: problems = every error and warning of Vue and the console. */
export async function openRealPage(name, { locale = 'en', props = {} } = {}) {
    closePage();
    requests.length = 0;
    const problems = [];
    const page = { version: null, ...pageData(name, locale) };
    page.props = { ...page.props, ...props, locale };
    document.documentElement.setAttribute('lang', locale);
    document.documentElement.setAttribute('dir', locale === 'ar' ? 'rtl' : 'ltr');
    if (page.props.auth?.user) page.props.auth.user = { ...page.props.auth.user, locale, language: locale };
    localStorage.clear();
    localStorage.setItem('rvp_locale', locale);
    window.history.replaceState({}, '', page.url);
    const config = { ...Ziggy, location: new URL(`http://localhost${page.url}`) };
    globalThis.Ziggy = config;
    globalThis.route = (n, p, a) => ziggyRoute(n, p, a, config);
    window.matchMedia ??= () => ({ matches: false, addEventListener() {}, removeEventListener() {} });
    window.scrollTo = () => {};
    Element.prototype.scrollIntoView ??= () => {};
    Element.prototype.scrollTo ??= () => {};
    vi.spyOn(console, 'error').mockImplementation((...a) => problems.push(a.map(String).join(' ').slice(0, 300)));
    vi.spyOn(console, 'warn').mockImplementation((...a) => problems.push(a.map(String).join(' ').slice(0, 300)));

    const el = document.createElement('div');
    el.id = 'app';
    document.body.append(el);
    await createInertiaApp({
        page,
        resolve: async (n) => (await components[`../../../resources/js/Pages/${n}.vue`]()).default,
        setup({ App, props: p, plugin }) {
            const pinia = createPinia();
            setActivePinia(pinia);
            const app = createApp({ render: () => h(Fragment, null, [h(App, p), h(ProblemNotice)]) }).use(plugin).use(ZiggyVue, config).use(pinia);
            app.config.errorHandler = (e) => problems.push(`error: ${e.message}`);
            opened = { app };
            app.mount(el);
        },
    });
    await settle();
    return { el: document.body, problems };
}

/** what a person reads on the page: the texts, the placeholders, the button names and the tooltips */
export function textsOnScreen(root) {
    const out = [];
    const walk = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    while (walk.nextNode()) {
        const node = walk.currentNode;
        const text = node.textContent.replace(/\s+/g, ' ').trim();
        if (text && !node.parentElement.closest('script, style')) out.push({ text, node: node.parentElement });
    }
    for (const node of root.querySelectorAll('[placeholder], [title], [aria-label]')) {
        for (const a of ['placeholder', 'title', 'aria-label']) if (node.getAttribute(a)) out.push({ text: node.getAttribute(a).trim(), node, attribute: a });
    }
    return out;
}

export { router };
