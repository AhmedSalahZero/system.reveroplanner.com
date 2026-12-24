// ══════════════════════════════════════════════════════════════════
//  companiesAndUsersPages.test.js
//
//  Super-Admin screens for companies and the screens for a company's
//  users:  Companies list / Create / Edit, Users list / Create / Edit.
//  We open each page, fill the boxes, click the real buttons and check
//  what would be sent to the server (and that errors show up).
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);

import { saved, router, openPage, resetRecorders, findButton } from './_pageHelpers.js';
import CompaniesIndex from '@/Pages/Companies/Index.vue';
import CompanyCreate from '@/Pages/Companies/Create.vue';
import CompanyEdit from '@/Pages/Companies/Edit.vue';
import UsersIndex from '@/Pages/CompanyUsers/Index.vue';
import UserCreate from '@/Pages/CompanyUsers/Create.vue';
import UserEdit from '@/Pages/CompanyUsers/Edit.vue';
import { useAuthStore } from '@/stores/useAuthStore';

beforeEach(() => resetRecorders());

const textInputAt = (w, i) => w.findAll('input.mrp-input')[i];

// ─────────────────────────── Companies list ───────────────────────────
describe('Companies list', () => {
    const base = { id: 1, name: 'Cairo Nile Developments', status: 'active', user_count: 4, open_url: '/open/1' };

    it('shows each company with its status, user count and Open button', () => {
        const w = openPage(CompaniesIndex, { companies: [base, { ...base, id: 2, name: 'Giza Homes', status: 'suspended', user_count: 1, open_url: '/open/2' }] });
        expect(w.text()).toContain('Cairo Nile Developments');
        expect(w.text()).toContain('Deactivated');
        const open = w.findAll('a').filter((a) => a.text().trim().startsWith('Open'));
        expect(open.map((a) => a.attributes('href'))).toEqual(['/open/1', '/open/2']);
        // a plain link would let another website move the super admin to a company
        expect(open.map((a) => a.attributes('data-method'))).toEqual(['post', 'post']);
    });

    it('each row links to that company\'s Edit page', () => {
        const w = openPage(CompaniesIndex, { companies: [base] });
        expect(w.findAll('a').some((a) => a.attributes('href') === '/companies.edit/1')).toBe(true);
    });

    it('shows the empty message when there are no companies', () => {
        const w = openPage(CompaniesIndex, { companies: [] });
        expect(w.text()).toContain('No companies yet');
    });

    it.each([
        [30, '30 days left'], [1, '1 day left'], [0, 'Ends today'], [-1, 'Expired 1 day ago'], [-12, 'Expired 12 days ago'],
    ])('subscription with %s days remaining reads "%s"', (days, label) => {
        const sub = { start_date: '2026-01-01', end_date: '2026-12-31', remaining_days: days, state: 'ok' };
        const w = openPage(CompaniesIndex, { companies: [{ ...base, subscription: sub }] });
        expect(w.text()).toContain(label);
        expect(w.text()).toContain('2026-01-01 → 2026-12-31');
    });

    it('says "No subscription set" when there is none', () => {
        const w = openPage(CompaniesIndex, { companies: [{ ...base, subscription: null }] });
        expect(w.text()).toContain('No subscription set');
    });

    it('subscription days are written in Arabic when the language is Arabic', () => {
        const w = openPage(CompaniesIndex, { companies: [{ ...base, subscription: { start_date: 'a', end_date: 'b', remaining_days: 20, state: 'warning' } }] });
        useAuthStore().locale = 'ar';
        return w.vm.$nextTick().then(() => expect(w.text()).toContain('باقي 20 يوم'));
    });

    it('draws initials from the company name', () => {
        const w = openPage(CompaniesIndex, { companies: [base, { ...base, id: 3, name: 'Solo' }] });
        const av = w.findAll('.mrp-avatar').map((a) => a.text());
        expect(av).toEqual(['CN', 'SO']);
    });

    it('has a New Company button', () => {
        const w = openPage(CompaniesIndex, { companies: [] });
        expect(w.findAll('a').some((a) => a.attributes('href') === '/companies.create')).toBe(true);
    });
});

// ─────────────────────────── Company create / edit ─────────────────────
describe('Create Company', () => {
    it('Create Company button posts every field to companies.store', async () => {
        const w = openPage(CompanyCreate);
        await textInputAt(w, 0).setValue('Delta Real Estate S.A.E.');
        await w.find('input[type="date"]').setValue('2026-01-31');
        await w.find('input[type="number"][min="1"]').setValue('12');
        await findButton(w, 'Create Company').trigger('click');
        expect(saved).toHaveLength(1);
        expect(saved[0]).toMatchObject({ method: 'post', url: '/companies.store' });
        expect(saved[0].data).toMatchObject({
            name: 'Delta Real Estate S.A.E.', currency: 'EGP', status: 'active',
            subscription_start_date: '2026-01-31', subscription_duration_months: 12,
        });
    });

    it('shows the calculated end date, clamped to the last day of a short month', async () => {
        const w = openPage(CompanyCreate);
        expect(w.text()).not.toContain('Calculated End Date');
        await w.find('input[type="date"]').setValue('2026-01-31');
        await w.find('input[type="number"][min="1"]').setValue('1');
        expect(w.text()).toContain('2026-02-28');
        await w.find('input[type="number"][min="1"]').setValue('13');
        expect(w.text()).toContain('2027-02-28');
        await w.find('input[type="number"][min="1"]').setValue('12');
        expect(w.text()).toContain('2027-01-31');
    });

    it('hides the end date when the duration is zero or blank', async () => {
        const w = openPage(CompanyCreate);
        await w.find('input[type="date"]').setValue('2026-03-10');
        await w.find('input[type="number"][min="1"]').setValue('0');
        expect(w.text()).not.toContain('Calculated End Date');
    });

    it('server errors appear under the boxes', async () => {
        const w = openPage(CompanyCreate);
        w.vm.$.setupState.form.setError('name', 'The name field is required.');
        await w.vm.$nextTick();
        expect(w.text()).toContain('The name field is required.');
    });

    it('button reads Saving… and is disabled while the form is sending', async () => {
        const w = openPage(CompanyCreate);
        w.vm.$.setupState.form.processing = true;
        await w.vm.$nextTick();
        const b = findButton(w, 'Saving');
        expect(b).toBeTruthy();
        expect(b.attributes('disabled')).toBeDefined();
    });
});

describe('Edit Company', () => {
    const company = {
        id: 12, name: 'Old Name', trade_name: null, legal_structure: 'Branch', established_year: 2010, tax_type: 'zakat', currency: 'USD',
        fiscal_year_start: '07', registration_number: 'R1', tax_id: 'T1', subscription_start_date: '2026-02-01', subscription_duration_months: 6,
        country: 'Egypt', city: 'Cairo', address: '', phone: '', email: 'a@b.com', website: '', notes: '', status: 'active',
    };

    it('opens with the saved values', () => {
        const w = openPage(CompanyEdit, { company });
        expect(textInputAt(w, 0).element.value).toBe('Old Name');
        expect(w.find('input[type="date"]').element.value).toBe('2026-02-01');
        expect(w.text()).toContain('2026-08-01');          // end date = start + 6 months
    });

    it('Save Changes sends a PUT to that company with the edited name', async () => {
        const w = openPage(CompanyEdit, { company });
        await textInputAt(w, 0).setValue('New Name');
        await findButton(w, 'Save Changes').trigger('click');
        expect(saved).toHaveLength(1);
        expect(saved[0]).toMatchObject({ method: 'put', url: '/companies.update/12' });
        expect(saved[0].data).toMatchObject({ name: 'New Name', currency: 'USD', subscription_duration_months: 6, status: 'active' });
    });

    it('can suspend a company', async () => {
        const w = openPage(CompanyEdit, { company });
        const status = w.findAll('select').at(-1);
        await status.setValue('suspended');
        await findButton(w, 'Save Changes').trigger('click');
        expect(saved[0].data.status).toBe('suspended');
    });
});

// ─────────────────────────── Users list / create / edit ────────────────
describe('Company users list', () => {
    const company = { id: 1, name: 'Delta' };
    const users = [
        { id: 5, name: 'Ahmed', email: 'a@x.com', role: 'company_admin', is_active: true },
        { id: 6, name: 'Mona', email: 'm@x.com', role: 'user', is_active: false },
    ];

    it('shows names, roles and Active / Suspended', () => {
        const w = openPage(UsersIndex, { company, users, can_manage: true });
        ['Ahmed', 'Mona', 'Company Admin', 'Suspended', 'Active'].forEach((x) => expect(w.text()).toContain(x));
    });

    it('a manager sees New User and Edit; clicking a row opens the user', async () => {
        const w = openPage(UsersIndex, { company, users, can_manage: true });
        expect(w.findAll('a').some((a) => a.attributes('href') === '/company-users.create')).toBe(true);
        expect(w.findAll('a').filter((a) => a.text() === 'Edit')).toHaveLength(2);
        await w.findAll('tbody tr')[1].trigger('click');
        expect(router.visit).toHaveBeenCalledWith('/company-users.edit/6');
    });

    it('a normal user can look but not change anything', async () => {
        const w = openPage(UsersIndex, { company, users, can_manage: false });
        expect(w.findAll('a').some((a) => a.attributes('href') === '/company-users.create')).toBe(false);
        expect(w.findAll('a').filter((a) => a.text() === 'Edit')).toHaveLength(0);
        await w.findAll('tbody tr')[0].trigger('click');
        expect(router.visit).not.toHaveBeenCalled();
    });

    it('shows "No users yet." for an empty list', () => {
        expect(openPage(UsersIndex, { company, users: [], can_manage: true }).text()).toContain('No users yet.');
    });
});

describe('Create user', () => {
    const company = { id: 1, name: 'Delta' };

    it('Create User button posts the typed details', async () => {
        const w = openPage(UserCreate, { company });
        const inputs = w.findAll('input.mrp-input');
        await inputs[0].setValue('Sara Ali');
        await inputs[1].setValue('sara@delta.com');
        await w.find('input[type="password"]').setValue('Secret123!');
        await w.findAll('input[type="password"]')[1]?.setValue('Secret123!');
        await findButton(w, 'Create User').trigger('click');
        expect(saved).toHaveLength(1);
        expect(saved[0]).toMatchObject({ method: 'post', url: '/company-users.store' });
        expect(saved[0].data).toMatchObject({ name: 'Sara Ali', email: 'sara@delta.com', role: 'user', password: 'Secret123!' });
    });

    it('the admin-limit box appears only for the Company Admin role', async () => {
        const w = openPage(UserCreate, { company });
        expect(w.text()).not.toContain('Leave blank for unlimited');
        expect(w.html()).not.toContain('Leave blank for unlimited');
        await w.find('select').setValue('company_admin');
        expect(w.html()).toContain('Leave blank for unlimited');
        expect(w.text()).toContain('Full access');
    });

    it('a company admin (not a super admin) never sees the admin-limit box', async () => {
        const w = openPage(UserCreate, { company, can_set_user_limit: false });
        await w.find('select').setValue('company_admin');
        expect(w.html()).not.toContain('Leave blank for unlimited');
        expect(w.text()).toContain('Full access');
    });

    it('the Edit page hides the admin-limit box from a non-super admin and shows it to a super admin', () => {
        const admin = { id: 9, name: 'Omar', email: 'o@x.com', phone: '', job_title: '', role: 'company_admin', is_active: true, admin_user_limit: 3, users_created: 1 };
        expect(openPage(UserEdit, { company, user: admin, can_set_user_limit: false }).html()).not.toContain('Leave blank for unlimited');
        expect(openPage(UserEdit, { company, user: admin, can_set_user_limit: true }).html()).toContain('Leave blank for unlimited');
    });

    it('shows the server error under the email box', async () => {
        const w = openPage(UserCreate, { company });
        w.vm.$.setupState.form.setError('email', 'The email has already been taken.');
        await w.vm.$nextTick();
        expect(w.text()).toContain('The email has already been taken.');
    });

    it('has a Cancel link back to the list', () => {
        const w = openPage(UserCreate, { company });
        expect(w.findAll('a').some((a) => a.text() === 'Cancel' && a.attributes('href') === '/company-users.index')).toBe(true);
    });
});

describe('Edit user', () => {
    const company = { id: 1, name: 'Delta' };
    const user = { id: 9, name: 'Omar', email: 'o@x.com', phone: '0100', job_title: 'Analyst', role: 'user', is_active: true, admin_user_limit: null };

    it('opens with the saved values and says leave the password blank', () => {
        const w = openPage(UserEdit, { company, user });
        expect(textInputAt(w, 0).element.value).toBe('Omar');
        expect(w.text()).toContain('Leave blank to keep the current password.');
    });

    it('Save Changes sends a PUT to that user', async () => {
        const w = openPage(UserEdit, { company, user });
        await textInputAt(w, 0).setValue('Omar Hassan');
        await findButton(w, 'Save Changes').trigger('click');
        expect(saved[0]).toMatchObject({ method: 'put', url: '/company-users.update/9' });
        expect(saved[0].data).toMatchObject({ name: 'Omar Hassan', is_active: true, role: 'user', email: 'o@x.com' });
    });

    it('can suspend the user (active switch) before saving', async () => {
        const w = openPage(UserEdit, { company, user });
        await w.find('input[type="checkbox"]').setValue(false);
        await findButton(w, 'Save Changes').trigger('click');
        expect(saved[0].data.is_active).toBe(false);
    });
});

describe('deactivating and deleting a company', () => {
    const companies = [{ id: 4, name: 'Delta Homes', status: 'active', user_count: 2, open_url: '/open', subscription: null }];

    it('Deactivate asks first, then posts the new status', async () => {
        const w = openPage(CompaniesIndex, { companies });
        await w.find('[data-test="switch"]').trigger('click');
        expect(router.post).not.toHaveBeenCalled();
        await w.find('[data-test="confirm-delete"]').trigger('click');
        expect(router.post.mock.calls[0][1]).toEqual({ status: 'suspended' });
    });

    it('Delete stays locked until the company name is typed', async () => {
        const w = openPage(CompaniesIndex, { companies });
        await w.find('[data-test="delete"]').trigger('click');
        const yes = () => w.find('[data-test="confirm-delete"]');
        expect(yes().element.disabled).toBe(true);
        await w.find('[data-test="confirm-name"]').setValue('Delta');
        expect(yes().element.disabled).toBe(true);
        await w.find('[data-test="confirm-name"]').setValue('Delta Homes');
        await yes().trigger('click');
        expect(router.delete).toHaveBeenCalledTimes(1);
        expect(router.delete.mock.calls[0][1].data).toEqual({ confirm_name: 'Delta Homes' });
    });
});
