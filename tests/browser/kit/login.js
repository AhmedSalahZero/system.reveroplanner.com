// Signing in through the login page. Every worker keeps its own login: two tests that share one session
// take each other's "saved" and error messages.
import { ACCOUNTS, URL_BASE, password } from './env.js';

export async function signIn(browser, role, file) {
    const context = await browser.newContext({ serviceWorkers: 'block', locale: 'en-US' });
    const page = await context.newPage();
    await page.goto(`${URL_BASE}/login`);
    await page.fill('input[type=email]', ACCOUNTS[role]);
    await page.fill('input[type=password]', password());
    await page.click('button[type=submit]');
    // the password was made for this database a moment ago: signing in proves the server reads it
    await page.waitForURL((u) => !u.pathname.includes('login'), { timeout: 20000 });
    await context.storageState({ path: file });
    await context.close();
    return file;
}
