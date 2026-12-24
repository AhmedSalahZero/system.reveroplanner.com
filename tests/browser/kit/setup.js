// Runs once before all browser tests: fresh data, the server, and one sign-in that proves the server reads the test database.
// REUSE=1 keeps the data of the last run (faster while a test is being written).
import { chromium } from '@playwright/test';
import { existsSync, rmSync } from 'node:fs';
import { seed, startServer, RUN } from './env.js';
import { signIn } from './login.js';

export default async function setup() {
    if (!process.env.REUSE || !existsSync(`${RUN}/ids.json`)) seed();
    const server = await startServer();
    const stop = () => { try { process.kill(-server.pid); } catch { /* already gone */ } };
    try {
        const browser = await chromium.launch({ channel: 'chrome' });
        rmSync(`${RUN}/logins`, { recursive: true, force: true });
        await signIn(browser, 'admin', `${RUN}/logins/first.json`);
        await browser.close();
    } catch (e) { stop(); throw e; }
    return stop;
}
