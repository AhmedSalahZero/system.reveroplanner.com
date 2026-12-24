// ══════════════════════════════════════════════════════════════════
//  Whole journeys, from the first screen to the number the person came for.
//  Everything is typed and pressed in the browser; nothing is written into the database.
// ══════════════════════════════════════════════════════════════════
import { readFileSync, existsSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { test, expect, goTo, ready } from './kit/index.js';
import { ids, password, ROOT, RUN, MAIL_LOG, URL_BASE } from './kit/env.js';

const T = (page, name) => page.locator(`[data-test="${name}"]`);
/** The box under a label, as a person finds it. */
const box = (page, label) => page.locator('.mrp-form-group').filter({ has: page.locator('label', { hasText: label }) }).last().locator('input:visible, select:visible').first();
const press = (page, name) => page.getByRole('button', { name }).last().click();
const saved = (page) => page.locator('.l-toast--success').waitFor({ timeout: 20000 });
/** Choose by the start of the text: "Flat" */
const choose = async (select, text) => select.selectOption(await select.locator('option').filter({ hasText: text }).first().getAttribute('value') ?? { label: text });

async function signIn(page, email, word) {
    await page.goto('/login');
    await page.fill('input[type=email]', email);
    await page.fill('input[type=password]', word);
    await page.click('button[type=submit]');
    await page.waitForURL((u) => !u.pathname.includes('/login'));
    await ready(page);
}

/** Every row of an Excel file whose first or second cell is the label, from all its sheets. */
function excelRows(path, label) {
    const code = 'require $argv[1]."/vendor/autoload.php"; $out=[]; foreach(PhpOffice\\PhpSpreadsheet\\IOFactory::load($argv[2])->getAllSheets() as $sheet) foreach($sheet->toArray(null,true,false) as $r) if(in_array($argv[3],[trim((string)($r[0]??"")),trim((string)($r[1]??""))],true)) $out[]=["sheet"=>$sheet->getTitle(),"numbers"=>array_values(array_map(fn($v)=>round($v),array_filter($r,"is_numeric")))]; echo json_encode($out);';
    return JSON.parse(execFileSync('php', ['-d', 'memory_limit=1G', '-r', code, '--', ROOT, path, label], { encoding: 'utf8' }));
}

const lastMail = (to) => { const log = existsSync(MAIL_LOG) ? readFileSync(MAIL_LOG, 'utf8') : ''; const i = log.lastIndexOf(`To: ${to}`); return i < 0 ? '' : log.slice(i).replace(/=\r?\n/g, '').replace(/=3D/g, '=').replace(/&amp;/g, '&'); };

/** The first sign-in of an account: it is told to type the code of the email, and the code opens the account. */
async function activate(page, email) {
    await page.goto('/login');
    await page.fill('input[type=email]', email);
    await page.fill('input[type=password]', password());
    await page.click('button[type=submit]');
    await page.locator('a[href*="verify-email"]').click();
    await page.waitForURL(/verify-email/); await ready(page);
    const code = lastMail(email).match(/\b(\d{6})\b/)?.[1];
    expect(code, 'the code in the email').toBeTruthy();
    const boxes = page.locator('form input:visible:not([type=email])');
    if (await boxes.count() > 1) for (let i = 0; i < code.length; i++) await boxes.nth(i).fill(code[i]); else await boxes.fill(code);
    await page.locator('button[type=submit]').click();
    await page.waitForURL((u) => !u.pathname.includes('verify-email')); await ready(page);
    if (page.url().includes('/login')) await signIn(page, email, password());
}

test('Super Admin opens a new company, its admin types study G1 and reads 4,260,000', async ({ open }) => {
    test.setTimeout(240000);
    const tag = Date.now().toString().slice(-7), email = `nile${tag}@browser.test`;

    // ── the platform: a company and its first person ──
    const boss = await open({ role: 'super' });
    let p = boss.page;
    await goTo(p, '/companies');
    await p.locator('a', { hasText: 'New Company' }).click();
    await p.waitForURL(/companies\/create/);
    await box(p, 'Legal Name').fill(`Nile Crown ${tag}`);
    await press(p, 'Create Company');
    await p.waitForURL(/\/companies$/); await ready(p);
    const row = p.locator('main *').filter({ hasText: `Nile Crown ${tag}` }).filter({ has: T(p, 'open') }).last();
    await T(row, 'open').click();
    await p.locator('.l-company-banner__exit').waitFor();
    await expect(p.locator('body')).toContainText(`Nile Crown ${tag}`);
    await goTo(p, '/company/users/create');
    await box(p, 'Full Name').fill('Mona Adel');
    await box(p, 'Email').fill(email);
    await choose(box(p, 'Role'), 'Admin');
    await p.locator('input[type=password]').first().fill(password());
    await p.locator('input[type=password]').last().fill(password());
    await press(p, 'Create User');
    await p.waitForURL(/company\/users$/); await ready(p);
    await expect(p.locator('main')).toContainText(email);
    await p.locator('.l-company-banner__exit').click();
    await p.waitForURL(/\/companies$/);
    await expect(p.locator('.l-company-banner__exit')).toHaveCount(0);

    // ── the company: its own person, a company with nothing in it ──
    const mine = await open({ role: 'guest' });
    p = mine.page;
    await activate(p, email);
    await goTo(p, '/settings/installment-plans/create');
    await box(p, 'Name').fill('Ten then delivery');
    await box(p, 'Signing %').fill('10');
    await T(p, 'row-total').fill('40');
    await T(p, 'row-count').fill('4');
    await box(p, 'Start — Month').fill('3');
    await box(p, 'Interval').selectOption('quarterly');
    await p.locator('label', { hasText: 'Delivery Payment' }).locator('input').check();
    await p.waitForTimeout(200);
    const delivery = p.locator('.mrp-card').filter({ hasText: 'Delivery Payment' }).last();
    await delivery.locator('input[type=number]').nth(0).fill('50');
    await delivery.locator('input[type=number]').nth(1).fill('1');
    await delivery.locator('input[type=number]').nth(2).fill('12');
    await mine.shot('g1-plan', { fullPage: true });
    await press(p, 'Create Plan');
    await p.waitForURL(/installment-plans$/); await ready(p);

    await goTo(p, '/projects');
    await p.locator('a', { hasText: 'New Project' }).first().click();
    await p.waitForURL(/projects\/create/);
    await box(p, 'Plan Name').fill('Nile Crown Tower');
    await p.locator('label', { hasText: 'Residential' }).locator('input').check();
    await p.locator('input[type=month]').fill('2027-01');
    await box(p, 'Duration (years)').fill('2');
    await box(p, 'Corporate Tax').fill('0');
    await press(p, 'Create Project');
    await p.waitForURL(/projects\/\d+\//); await ready(p);
    const id = p.url().match(/projects\/(\d+)/)[1], at = (path) => `/projects/${id}/${path}`;

    await goTo(p, at('land'));
    await box(p, 'Land Space').fill('1000');
    await T(p, 'save-next').click();
    await p.waitForURL((u) => !u.pathname.endsWith('/land')); await ready(p);

    await goTo(p, at('buildings'));
    await p.locator('main button').filter({ hasText: '+' }).first().click();
    const add = p.locator('.mrp-modal-card');
    await add.locator('input[type=text]').first().fill('Tower');
    const areas = add.locator('input[type=number]');
    await areas.nth(0).fill('1000'); await areas.nth(1).fill('1'); await areas.nth(2).fill('100');
    if (!(await add.locator('.mrp-btn--primary', { hasText: 'Residential' }).count())) await add.locator('button', { hasText: 'Residential' }).click();
    await add.locator('button', { hasText: 'Create' }).click();
    await p.waitForURL(/buildings\/\d+\/edit/); await ready(p);
    await T(p, 'add-floor').click();
    const types = await T(p, 'floor-type').locator('option').count();
    if (types <= 1) {                                   // a new company has no floor types: add one from here
        await T(p, 'add-floor-type').click();
        await T(p, 'new-type-name').fill('Typical floor');
        await T(p, 'new-type-save').click();
        await p.waitForTimeout(1500);
    }
    if (types > 1) await T(p, 'floor-type').selectOption({ index: 1 });
    await T(p, 'floor-percent').fill('100');
    if (!(await T(p, 'unit-name').count())) await T(p, 'add-unit').click();
    if (await T(p, 'unit-type').locator('option').count() > 1) await T(p, 'unit-type').selectOption({ index: 1 });
    await T(p, 'unit-name').fill('Flat');
    await T(p, 'unit-count').fill('10');
    await T(p, 'unit-area').fill('100');
    await mine.shot('g1-tower', { fullPage: true });
    await T(p, 'save').click();
    await p.waitForURL((u) => !/buildings\/\d+\/edit/.test(u.pathname)); await ready(p);

    await goTo(p, at('land-cost'));
    if (!(await box(p, 'Land cost').count())) await T(p, 'switch-cash').click();
    await box(p, 'Land cost').fill('1200000');
    await T(p, 'save').click();
    await p.waitForURL(/setup-expenses/); await ready(p);

    if (!(await T(p, 'pt-mode').count())) await T(p, 'add-expense').click();
    await p.locator('main select').first().selectOption({ index: 0 });
    await p.locator('main input[type=text]').first().fill('Permits');
    await box(p, 'Amount (EGP)').fill('100000');
    await mine.shot('g1-setup', { fullPage: true });
    await T(p, 'save').click();
    await p.waitForURL(/price-cards/); await ready(p);

    await p.locator('main').getByText('Flat', { exact: true }).first().click();
    await p.waitForURL(/price-cards\/(create|\d+)/); await ready(p);
    await p.locator('label', { hasText: /^\s*Direct/ }).click();
    await box(p, 'Manual Price').fill('10000');
    await press(p, 'Save Price Card');
    await p.waitForURL(/price-cards$/); await ready(p);

    await goTo(p, at('sales-plan/edit'));
    await choose(T(p, 'phase-plan'), 'Ten then delivery');
    await T(p, 'unit-sale').fill('10');
    await T(p, 'rise-percent').fill('0');
    await T(p, 'phase-start').fill('0');
    await T(p, 'sales-after').fill('0');
    await T(p, 'period').fill('10');
    await T(p, 'sell-through').fill('100');
    await T(p, 'spread-even').click();
    await T(p, 'agent-percent').fill('2');
    await ready(p);
    await mine.shot('g1-sales', { fullPage: true });
    await T(p, 'save').click(); await saved(p);

    await goTo(p, at('construction'));
    if (await T(p, 'add-first').count()) await T(p, 'add-first').click();
    await T(p, 'activity').selectOption({ index: 1 });
    await T(p, 'mode-lump_sum').click();
    await T(p, 'rate').fill('4000000');
    await T(p, 'contingency').fill('0');
    await T(p, 'inflation').fill('0');
    await T(p, 'start').fill('0');
    await T(p, 'duration').fill('10');
    await T(p, 'curve-even').click();
    await T(p, 'edit-payment').click();
    await T(p, 'down').fill('20');
    while (await T(p, 'balance-row').count() > 1) await T(p, 'balance-row').last().locator('button').click();
    await T(p, 'balance-percent').fill('80');
    await T(p, 'balance-days').fill('30');
    await T(p, 'retention').fill('0');
    await mine.shot('g1-payment');
    await T(p, 'pay-done').click();
    await ready(p);
    await mine.shot('g1-construction', { fullPage: true });
    await T(p, 'save').click(); await saved(p);

    // a new company has no general expense yet: the page says so and leads to the list
    await goTo(p, at('soft-costs/edit'));
    await T(p, 'category-general_expense').click();
    await T(p, 'no-items').waitFor();
    await goTo(p, '/settings/expense-items');
    await p.getByText('+ Add Expense Item').last().click();   // the last group is the general expenses
    await expect(p.locator('.mrp-modal-card')).toContainText('General Expense');
    await p.locator('.mrp-modal-card input[type=text]').fill('Office rent');
    await p.locator('.mrp-modal-card .mrp-btn--primary').click();
    await p.locator('main').getByText('Office rent').waitFor();
    await goTo(p, at('soft-costs/edit'));
    await T(p, 'category-general_expense').click();
    await T(p, 'item').selectOption({ index: 1 });
    await T(p, 'type-monthly').click();
    await T(p, 'amount').fill('10000');
    await T(p, 'start').fill('0');
    await T(p, 'duration').fill('24');
    await T(p, 'mode-monthly').click();
    await ready(p);
    await mine.shot('g1-soft', { fullPage: true });
    await T(p, 'save').click();
    await saved(p);

    await goTo(p, at('funding'));
    await T(p, 'loan-pct').fill('0');
    await T(p, 'cushion-pct').fill('0');
    await T(p, 'save').click(); await saved(p);
    await expect(T(p, 'kpi-need')).toHaveText('3,130,000');

    // ── what she came for ──
    await goTo(p, at('results-statement'));
    await expect(T(p, 'kpi-profit')).toContainText('4,260,000');
    await mine.shot('g1-results', { fullPage: true });
    await goTo(p, at('cash-flow'));
    await expect(p.locator('main')).toContainText('3,130,000');
    await T(p, 'view-monthly').click(); await ready(p);
    await T(p, 'unit-1').click();
    const bank = p.locator('tr').filter({ hasText: 'Cash in the bank at the end' }).last();
    const cells = (await bank.locator('td').allInnerTexts()).map((x) => x.trim());
    for (const n of ['50,000', '310,000', '1,200,000', '7,390,000']) expect(cells).toContain(n);

    await goTo(p, at('reports'));
    await T(p, 'view-monthly').click();
    const got = p.waitForEvent('download', { timeout: 45000 });
    await T(p, 'download').click();
    const file = await (await got).path();
    const bankRow = excelRows(file, 'Cash in the bank at the end').find((r) => /cash/i.test(r.sheet));
    for (const n of [50000, 310000, 1200000, 7390000]) expect(bankRow.numbers).toContain(n);
    expect(excelRows(file, 'Net profit after tax').some((r) => r.numbers.includes(4260000)), 'the profit in the Excel file').toBe(true);
    expect(mine.problems).toEqual([]);
    expect(boss.problems).toEqual([]);
});

test('a User changes a price and the result follows', async ({ open }) => {
    test.setTimeout(120000);
    const { page: p, problems } = await open({ role: 'user', lang: 'ar' });
    const { buildings: b } = ids();
    const revenue = async () => { await goTo(p, `/projects/${b.project}/results-statement`); return Number((await T(p, 'kpi-revenue').innerText()).match(/[\d,]{5,}/)[0].replace(/,/g, '')); };
    const before = await revenue();
    const price = async (value) => { await goTo(p, `/projects/${b.project}/price-cards/${b.priceCard}/edit`); await p.locator('main input[type=text]').first().fill(value); await p.locator('main button.mrp-btn--primary').last().click(); await p.waitForURL(/price-cards$/); };
    await price('22000');
    const after = await revenue();
    await price('20000');
    const again = await revenue();
    // 10 flats × 100 m² × 2,000 more a metre
    expect([after - before, again - before]).toEqual([2000000, 0]);
    await goTo(p, '/company/users');
    await expect(p.locator('a[href*="users/create"]')).toHaveCount(0);
    expect(problems).toEqual([]);
});

test('a Quick Study up to the price that reaches the target', async ({ open }) => {
    test.setTimeout(120000);
    const { page: p, problems, shot } = await open({ role: 'user' });
    await goTo(p, '/quick-studies');
    await T(p, 'new-name').fill('Corner plot').catch(async () => p.locator('main input[type=text]').first().fill('Corner plot'));
    await T(p, 'create').click();
    await p.waitForURL(/quick-studies\/\d+$/); await ready(p);
    await T(p, 'calculate').click();
    await p.waitForURL(/results/, { timeout: 40000 }); await ready(p);
    await T(p, 'target-pct').fill('20');
    await T(p, 'target-go').click();
    await T(p, 'target-answer').waitFor({ timeout: 40000 });
    await shot('quick-target', { fullPage: true });
    await T(p, 'target-apply').click();
    await p.waitForTimeout(500); await ready(p);
    await shot('quick-applied', { fullPage: true });
    await expect(T(p, 'kpis')).toContainText('margin 20.0%');
    expect(problems).toEqual([]);
});

test('a forgotten password: the email, the new password, the new sign-in', async ({ open }) => {
    test.setTimeout(90000);
    const { page: p, problems, shot } = await open({ role: 'guest', lang: 'ar' });
    const email = 'forgetful@browser.test', fresh = `New-${password()}`;
    await p.goto('/login');
    await p.locator('a[href*="forgot-password"]').click();
    await p.waitForURL(/forgot-password/);
    await p.fill('input[type=email]', email);
    await p.click('button[type=submit]');
    await ready(p); await p.waitForTimeout(500);
    await shot('forgot-sent');
    const link = lastMail(email).match(/https?:\/\/[^\s"<>]*reset-password\/[^\s"<>)\]]+/)?.[0];
    expect(link, 'the link in the email').toBeTruthy();
    await p.goto(link.replace(/^https?:\/\/[^/]+/, URL_BASE)); await ready(p);
    await shot('reset-form');
    await p.locator('input[type=password]').first().fill(fresh);
    await p.locator('input[type=password]').last().fill(fresh);
    await p.click('button[type=submit]');
    await p.waitForURL((u) => !u.pathname.includes('reset-password')); await ready(p);
    await shot('reset-done');
    if (!p.url().includes('/login')) { await p.locator('.l-avatar-wrap').click(); await p.locator('.l-avatar-menu__item--danger').click(); await p.waitForURL(/login/); }
    await p.fill('input[type=email]', email); await p.fill('input[type=password]', password()); await p.click('button[type=submit]');
    await p.waitForTimeout(1500);
    expect(p.url(), 'the old password is refused').toContain('/login');
    await signIn(p, email, fresh);
    expect(problems.filter((x) => !x.startsWith('422'))).toEqual([]);
});

test('the first sign-in: the code of the email opens the account', async ({ open }) => {
    test.setTimeout(90000);
    const { page: p, problems, shot } = await open({ role: 'guest' });
    await activate(p, 'newcomer@browser.test');
    await shot('verify-done');
    await expect(p.locator('.l-avatar-name')).toHaveText('Newcomer Browser');
    expect(problems.filter((x) => !x.startsWith('422'))).toEqual([]);
});
