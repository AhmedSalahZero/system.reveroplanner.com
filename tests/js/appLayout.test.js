// ══════════════════════════════════════════════════════════════════
//  appLayout.test.js
//
//  The frame around every logged-in page (Layouts/AppLayout.vue):
//   - left menu per role (Super Admin / Company Admin / User), Users last
//   - the Study section in the left menu: opens/closes, remembers its state,
//     greyed-out "coming soon" steps, green dot for finished steps
//   - collapse button, language button, avatar menu, sign-out link
//   - subscription chip in the top bar and the warning / expired banner
//   - "Exit to Companies" banner for a Super Admin inside a company
//   - success / error toast after a save
//   - the dark-theme button is gone
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount } from '@vue/test-utils';
import { readFileSync } from 'node:fs';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);

import { router, setPage, setRoute, resetRecorders, flushPromises } from './_pageHelpers.js';
import { useAuthStore } from '@/stores/useAuthStore';
import AppLayout from '@/Layouts/AppLayout.vue';

const user = (role, name = 'Mona Samy') => ({ id: 1, name, role, locale: 'en', theme: 'navy' });
const project = { id: 7, name: 'Palm Heights', setup_type: 'single_building', currency: 'EGP' };

function open(props = {}, slots = {}) {
    setPage({ auth: { user: user('company_admin') }, ...props });
    return mount(AppLayout, { attachTo: document.body, slots, global: { mocks: { route: globalThis.route }, stubs: { Link: { props: ['href'], template: '<a :href="href"><slot /></a>' } } } });
}
const sideLabels = (w) => w.findAll('.l-sidebar .l-sb-label').map((l) => l.text());
const sideLinks = (w) => w.findAll('.l-sidebar a').map((a) => a.text().trim());

beforeEach(() => { resetRecorders(); });

describe('Left menu', () => {
    it('Company Admin sees Company, Tools, Settings and Team — with Users in the last section', () => {
        const w = open();
        expect(sideLabels(w)).toEqual(['Company', 'Tools', 'Settings', 'Team']);
        const links = sideLinks(w);
        expect(links.at(-1)).toBe('Users');
        expect(links).toContain('Loan Calculator');
        expect(links).toContain('Installment Plans');
        expect(links).toContain('Property Bank');
    });

    it('the Settings list is in the agreed order, without Manpower and Fixed Assets', () => {
        const w = open();
        const links = sideLinks(w);
        const start = links.indexOf('Statistica');
        expect(links.slice(start, start + 9)).toEqual([
            'Statistica', 'Installment Plans', 'Property Bank', 'Construction Activities', 'Service & Common Areas',
            'Governmental & Setup Expenses', 'Costs & Expenses', 'Property Categories & Types', 'Floor Types',
        ]);
        expect(links).not.toContain('Manpower Structure');
        expect(links).not.toContain('Fixed Assets');
    });

    it('the Settings menu has the same order in Arabic', async () => {
        const w = open();
        useAuthStore().locale = 'ar';
        await w.vm.$nextTick();
        const links = sideLinks(w);
        const start = links.indexOf('الإحصاءات والأسعار');
        expect(links.slice(start, start + 9)).toEqual([
            'الإحصاءات والأسعار', 'خطط التقسيط', 'بنك العقارات', 'أنشطة البناء', 'أنواع الخدمات والمرافق',
            'المصروفات الحكومية والتأسيسية', 'التكاليف والمصروفات', 'فئات وأنواع العقارات', 'أنواع الأدوار',
        ]);
        expect(links).not.toContain('الهيكل الوظيفي');
        expect(links).not.toContain('الأصول الثابتة');
    });

    it('a Super Admin outside a company sees only Platform → Companies', () => {
        const w = open({ auth: { user: user('super_admin') } });
        expect(sideLabels(w)).toEqual(['Platform']);
        expect(sideLinks(w)).toEqual(['Companies']);
    });

    it('a Super Admin who has opened a company sees the company menu too', () => {
        const w = open({ auth: { user: user('super_admin') }, activeCompany: { id: 2, name: 'Delta' } });
        expect(sideLabels(w)).toEqual(['Platform', 'Company', 'Tools', 'Settings', 'Team']);
    });

    it('the menu is in Arabic when the language is Arabic', async () => {
        const w = open();
        useAuthStore().locale = 'ar';
        await w.vm.$nextTick();
        expect(sideLabels(w)).toContain('الأدوات');
        expect(sideLinks(w)).toContain('حاسبة القروض');
        expect(sideLinks(w).at(-1)).toBe('المستخدمون');
    });

    it('the link of the page you are on is highlighted', () => {
        setRoute('loan-engine.index');
        const w = open();
        const active = w.findAll('.l-sidebar a.is-active, .l-sidebar a.active, .l-sidebar a[class*="active"]');
        expect(active.map((a) => a.text().trim())).toContain('Loan Calculator');
    });

    it('the collapse button hides the labels and remembers the choice', async () => {
        const w = open();
        expect(w.find('.l-sidebar').classes()).not.toContain('l-sidebar--collapsed');
        await w.find('.l-hdr-btn--menu').trigger('click');
        expect(w.find('.l-sidebar').classes()).toContain('l-sidebar--collapsed');
        expect(sideLabels(w)).toEqual([]);
        expect(localStorage.getItem('mrp_sidebar')).toBe('1');
        await w.find('.l-hdr-btn--menu').trigger('click');
        expect(localStorage.getItem('mrp_sidebar')).toBe('0');
    });

    it('starts collapsed when it was left collapsed last time', () => {
        localStorage.setItem('mrp_sidebar', '1');
        const w = open();
        return w.vm.$nextTick().then(() => expect(w.find('.l-sidebar').classes()).toContain('l-sidebar--collapsed'));
    });
});

describe('Study section in the left menu', () => {
    const study = (extra = {}) => open({ project, sectionStatus: { study_info: true, land: true }, ...extra });
    beforeEach(() => setRoute('projects.land.edit'));

    it('appears inside a study, showing its name and the three groups', () => {
        const w = study();
        expect(w.find('.l-sb-study').exists()).toBe(true);
        expect(w.find('.l-sb-study__name').text()).toBe('Palm Heights');
        expect(w.findAll('.l-sb-study__group-head').map((b) => b.text())).toEqual(['Study Setup', 'Revenue & Costs', 'Results']);
    });

    it('does not appear on a page that is not part of a study', () => {
        setRoute('companies.index');
        expect(open({ project }).find('.l-sb-study').exists()).toBe(false);
        setRoute('loan-engine.index');
        expect(open().find('.l-sb-study').exists()).toBe(false);
    });

    it('Study Setup starts open, the other two start closed', () => {
        const w = study();
        const stepTexts = w.findAll('.l-sb-study__label').map((l) => l.text());
        expect(stepTexts).toEqual(expect.arrayContaining(['Study Info', 'Land & Setup', 'Properties', 'Price Cards']));
        expect(stepTexts).not.toContain('Sales Plan');
    });

    it('the Results group has only built steps: BU P&L and Variance are gone', async () => {
        const w = study();
        await w.findAll('.l-sb-study__group-head')[2].trigger('click');
        const labels = w.findAll('.l-sb-study .l-sb-sub-link').map((a) => a.text());
        expect(labels.join('|')).not.toContain('BU P&L');
        expect(labels.join('|')).not.toContain('Variance');
        expect(w.findAll('.l-sb-sub-link--disabled')).toHaveLength(0);
    });

    it('the company menu calls the project list "Full Study"', () => {
        const w = study();
        expect(w.text()).toContain('Full Study');
    });

    it('Other Revenues is gone and Rent Plan is a real link right after Sales Plan', async () => {
        const w = study();
        await w.findAll('.l-sb-study__group-head')[1].trigger('click');
        const labels = w.findAll('.l-sb-study .l-sb-sub-link').map((a) => a.text());
        expect(labels.join('|')).not.toContain('Other Revenues');
        const sales = labels.findIndex((l) => l.includes('Sales Plan'));
        expect(labels[sales + 1]).toContain('Rent Plan');
        const rent = w.findAll('.l-sb-study a.l-sb-sub-link').find((a) => a.text().includes('Rent Plan'));
        expect(rent).toBeTruthy();
        expect(rent.attributes('href')).toContain('projects.rent-plan.index');
    });

    it('the Sales Plan step is a real link inside Revenue & Costs', async () => {
        const w = study();
        await w.findAll('.l-sb-study__group-head')[1].trigger('click');
        const sales = w.findAll('.l-sb-study a.l-sb-sub-link').find((a) => a.text().includes('Sales Plan'));
        expect(sales).toBeTruthy();
        expect(sales.attributes('href')).toBe('/projects.sales-plan.index/7');
    });

    it('built steps are links to the right pages, the current one is highlighted, finished ones have a dot', () => {
        const w = study();
        const hrefs = w.findAll('.l-sb-study a.l-sb-sub-link').map((a) => a.attributes('href'));
        expect(hrefs).toEqual(['/projects.edit/7', '/projects.land.edit/7', '/projects.land-use.edit/7', '/projects.properties/7', '/projects.land-cost.edit/7', '/projects.setup-expenses.edit/7', '/projects.price-cards.index/7']);
        const land = w.findAll('.l-sb-study a.l-sb-sub-link')[1];
        expect(land.classes().join(' ')).toMatch(/active/);
        expect(w.findAll('.l-sb-study__dot')).toHaveLength(2);
    });

    it('a Compound study sends Land to the compound lands list and Properties is a normal link', () => {
        const w = study({ project: { ...project, setup_type: 'compound' } });
        const hrefs = w.findAll('.l-sb-study a.l-sb-sub-link').map((a) => a.attributes('href'));
        expect(hrefs[1]).toBe('/projects.compound-lands.index/7');
        expect(w.findAll('.l-sb-study .l-sb-sub-link--disabled').some((s) => s.text().includes('Properties'))).toBe(false);
        expect(hrefs).toContain('/projects.properties/7');
    });

    it('clicking the study name folds the whole section; the choice is remembered', async () => {
        const w = study();
        await w.find('.l-sb-study__head').trigger('click');
        expect(w.find('.l-sb-study__group-head').exists()).toBe(false);
        expect(JSON.parse(localStorage.getItem('mrp_study_nav'))).toMatchObject({ open: false });
    });

    it('a saved open/closed state is restored on the next visit', async () => {
        localStorage.setItem('mrp_study_nav', JSON.stringify({ open: true, groups: { setup: false, revenue: true, results: false } }));
        const w = study();
        await flushPromises();
        const labels = w.findAll('.l-sb-study__label').map((l) => l.text());
        expect(labels).not.toContain('Study Info');
        expect(labels).toContain('Sales Plan');
    });

    it('survives broken saved state without crashing', () => {
        localStorage.setItem('mrp_study_nav', '{not json');
        expect(() => study()).not.toThrow();
    });
});

describe('Top bar', () => {
    it('shows the user\'s initials and name; the menu opens on click and closes on an outside click', async () => {
        const w = open();
        expect(w.find('.l-avatar').text()).toBe('MS');
        expect(w.find('.l-avatar-menu').exists()).toBe(false);
        await w.find('.l-avatar-btn').trigger('click');
        expect(w.find('.l-avatar-menu').text()).toContain('Mona Samy');
        expect(w.find('.l-avatar-menu').text()).toContain('Company Admin');
        document.body.click();
        await w.vm.$nextTick();
        expect(w.find('.l-avatar-menu').exists()).toBe(false);
    });

    it('the menu has a sign-out link that posts to logout', async () => {
        const w = open();
        await w.find('.l-avatar-btn').trigger('click');
        expect(w.find('.l-avatar-menu__item--danger').attributes('href')).toBe('/logout');
    });

    it('a one-word name gives two initials; no name gives RP', () => {
        expect(open({ auth: { user: user('user', 'Omar') } }).find('.l-avatar').text()).toBe('OM');
        expect(open({ auth: { user: user('user', '') } }).find('.l-avatar').text()).toBe('RP');
    });

    it('the language button switches to Arabic and saves the choice on the server', async () => {
        const w = open();
        const btn = w.findAll('.l-hdr-btn').find((b) => b.attributes('title') === 'Switch to Arabic');
        await btn.trigger('click');
        expect(useAuthStore().locale).toBe('ar');
        expect(router.patch).toHaveBeenCalledWith('/preferences.locale', { locale: 'ar' }, expect.any(Object));
        expect(document.documentElement.getAttribute('dir')).toBe('rtl');
    });

    it('there is no dark-theme button any more', () => {
        const w = open();
        expect(w.findAll('.l-hdr-btn').map((b) => b.attributes('title') ?? '')).not.toContain(expect.stringMatching(/dark|theme/i));
    });

    it('the page header slot is drawn with an icon', () => {
        setRoute('loan-engine.index');
        const w = open({}, { header: '<h1>My title</h1>', default: '<p>Body</p>' });
        expect(w.find('.l-page-header').text()).toContain('My title');
        expect(w.find('.l-page-header__icon i').classes()).toContain('ti-calculator');
        expect(w.find('.l-page-body').text()).toContain('Body');
    });

    it('a page with no header slot draws no header', () => {
        expect(open().find('.l-page-header').exists()).toBe(false);
    });
});

describe('Subscription chip and banner', () => {
    const sub = (days, state) => ({ start_date: '2026-01-01', end_date: '2026-12-31', remaining_days: days, state });

    it('no subscription → no chip and no banner', () => {
        const w = open();
        expect(w.find('.l-sub-chip').exists()).toBe(false);
        expect(w.find('.l-sub-banner').exists()).toBe(false);
    });

    it('a healthy subscription shows the chip only', () => {
        const w = open({ subscription: sub(200, 'ok') });
        expect(w.find('.l-sub-chip').text()).toContain('200 days left');
        expect(w.find('.l-sub-chip').text()).toContain('2026-12-31');
        expect(w.find('.l-sub-banner').exists()).toBe(false);
    });

    it('30 days or fewer shows the warning banner', () => {
        const w = open({ subscription: sub(12, 'warning') });
        expect(w.find('.l-sub-banner--warning').exists()).toBe(true);
        expect(w.find('.l-sub-banner').text()).toContain('12');
    });

    it('expired shows the expired banner and the chip says how long ago', () => {
        const w = open({ subscription: sub(-3, 'expired') });
        expect(w.find('.l-sub-banner--expired').exists()).toBe(true);
        expect(w.find('.l-sub-chip').text()).toContain('Expired 3 days ago');
    });

    it.each([[1, '1 day left'], [0, 'Ends today'], [-1, 'Expired 1 day ago']])('%s days reads "%s"', (d, label) => {
        expect(open({ subscription: sub(d, d > 0 ? 'warning' : 'expired') }).find('.l-sub-chip').text()).toContain(label);
    });

    it('is in Arabic when the language is Arabic', async () => {
        const w = open({ subscription: sub(20, 'warning') });
        useAuthStore().locale = 'ar';
        await w.vm.$nextTick();
        expect(w.find('.l-sub-chip').text()).toContain('باقي 20 يوم');
    });
});

describe('Company banner, toast', () => {
    it('a Super Admin inside a company sees the banner and Exit posts to company.exit', async () => {
        const w = open({ auth: { user: user('super_admin') }, activeCompany: { id: 2, name: 'Delta Real Estate' } });
        expect(w.find('.l-company-banner').text()).toContain('Delta Real Estate');
        await w.find('.l-company-banner__exit').trigger('click');
        expect(router.post).toHaveBeenCalledWith('/company.exit');
    });

    it('no company banner for an ordinary user', () => {
        expect(open().find('.l-company-banner').exists()).toBe(false);
    });

    it('shows the success message from the server in a green toast', async () => {
        const w = open({ flash: { success: 'Plan saved.' } });
        await flushPromises();
        expect(w.find('.l-toast--success').text()).toContain('Plan saved.');
    });

    it('shows an error message in a red toast', async () => {
        const w = open({ flash: { error: 'Something went wrong.' } });
        await flushPromises();
        expect(w.find('.l-toast--error').text()).toContain('Something went wrong.');
    });

    it('the toast goes away by itself after a few seconds', async () => {
        vi.useFakeTimers();
        const w = open({ flash: { success: 'Saved.' } });
        await vi.advanceTimersByTimeAsync(10);
        expect(w.find('.l-toast').exists()).toBe(true);
        await vi.advanceTimersByTimeAsync(4000);
        expect(w.find('.l-toast').exists()).toBe(false);
        vi.useRealTimers();
    });
});

describe('Company name in the top bar', () => {
    it('shows the name of the company the person works in, as plain text beside the logo', () => {
        const w = open({ currentCompany: { id: 3, name: 'Vero ER' } });
        const name = w.find('[data-test="company-name"]');
        expect(name.exists()).toBe(true);
        expect(name.text()).toBe('Vero ER');
        expect(name.element.tagName).toBe('SPAN');
        expect(w.find('.l-header').element.contains(name.element)).toBe(true);
    });

    it('shows the company a Super Admin has opened', () => {
        const w = open({ auth: { user: user('super_admin') }, activeCompany: { id: 2, name: 'Delta' } });
        expect(w.find('[data-test="company-name"]').text()).toBe('Delta');
    });

    it('shows nothing for a Super Admin outside any company', () => {
        const w = open({ auth: { user: user('super_admin') } });
        expect(w.find('[data-test="company-name"]').exists()).toBe(false);
    });

    it('keeps a long name whole in the page, with the full text as a hint', () => {
        const long = 'Al Nile Real Estate Development and Investment Company';
        const w = open({ currentCompany: { id: 3, name: long } });
        expect(w.find('[data-test="company-name"]').attributes('title')).toBe(long);
    });

    it('puts the name in the page text, not the markup (no HTML is run)', () => {
        const w = open({ currentCompany: { id: 3, name: '<b>Evil</b>' } });
        expect(w.find('[data-test="company-name"]').text()).toBe('<b>Evil</b>');
        expect(w.find('[data-test="company-name"] b').exists()).toBe(false);
    });
});

describe('Real-estate picture in the left menu', () => {
    it('sits at the top of the sidebar, above the menu, with a sharp 2x version', () => {
        const w = open();
        const art = w.find('[data-test="sidebar-art"]');
        expect(art.exists()).toBe(true);
        const img = art.find('img');
        expect(img.attributes('src')).toBe('/images/sidebar-realestate.jpg');
        expect(img.attributes('srcset')).toContain('/images/sidebar-realestate@2x.jpg 2x');
        expect(img.attributes('alt')).toBe('');
        expect(art.attributes('aria-hidden')).toBe('true');
        const side = w.find('.l-sidebar');
        expect(side.element.firstElementChild).toBe(art.element);
        expect(w.find('.l-sb-scroll').element.contains(art.element)).toBe(false);
        expect(w.find('.l-sb-scroll').find('.l-sb-label').exists()).toBe(true);
    });

    it('goes away when the menu is collapsed and comes back when it opens', async () => {
        const w = open();
        await w.find('.l-hdr-btn--menu').trigger('click');
        expect(w.find('[data-test="sidebar-art"]').exists()).toBe(false);
        await w.find('.l-hdr-btn--menu').trigger('click');
        expect(w.find('[data-test="sidebar-art"]').exists()).toBe(true);
    });
});

describe('The sidebar has no scroll bar of its own', () => {
    const src = readFileSync('resources/js/Layouts/AppLayout.vue', 'utf8');

    it('is one long menu that moves with the page', () => {
        expect(src).toContain('.l-sb-scroll { flex: 0 0 auto; }');
        expect(src).not.toMatch(/\.l-sb-scroll \{[^}]*overflow-y: auto/);
        expect(src).not.toContain('align-self: flex-start;');
        expect(src).toContain('.l-sidebar { display: flex; }');
    });

    it('fades the sky into the top bar and the lawn into the menu', () => {
        expect(src).toContain('.l-sb-art::before { top: 0;');
        expect(src).toContain('.l-sb-art::after { bottom: 0;');
    });
});
