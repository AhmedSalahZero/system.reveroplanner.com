// ══════════════════════════════════════════════════════════════════
//  env.js — where the browser tests run. Everything they write stays away from the real REVERO:
//    - the database is revero_browser_test and nothing else (the user of phpunit.local.xml cannot open the real one)
//    - sessions, cache, logs, uploads and emails go to tests/browser/.run/storage
//  The database password is read from phpunit.local.xml at run time and is written nowhere.
// ══════════════════════════════════════════════════════════════════
import { readFileSync, openSync, mkdirSync, existsSync, writeFileSync } from 'node:fs';
import { spawn, execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { resolve } from 'node:path';

export const ROOT = resolve(import.meta.dirname, '../../..');
export const RUN = resolve(ROOT, 'tests/browser/.run');
export const DATABASE = 'revero_browser_test';
export const PORT = 8123;
export const URL_BASE = `http://127.0.0.1:${PORT}`;
export const MAIL_LOG = `${RUN}/storage/logs/laravel.log`;
export const ACCOUNTS = { admin: 'admin@browser.test', user: 'user@browser.test', super: 'super@browser.test', empty: 'empty@browser.test',
    'admin-ar': 'admin-ar@browser.test', 'user-ar': 'user-ar@browser.test', 'super-ar': 'super-ar@browser.test', 'empty-ar': 'empty-ar@browser.test',
    chief: 'chief@browser.test', deputy: 'deputy@browser.test' };

const PASSWORD_FILE = `${RUN}/password`;
/** One password for all accounts, new on every seed: it opens our database only, so a login proves where we are. */
export const password = () => readFileSync(PASSWORD_FILE, 'utf8');

function databaseSettings() {
    const file = `${ROOT}/phpunit.local.xml`;
    if (!existsSync(file)) throw new Error('phpunit.local.xml is missing: see tests/README.md');
    const env = {};
    for (const [, name, value] of readFileSync(file, 'utf8').matchAll(/<env name="(DB_[A-Z]+)" value="([^"]*)"/g)) env[name] = value;
    return env;
}

export function environment() {
    if (existsSync(`${ROOT}/bootstrap/cache/config.php`)) throw new Error('STOP: the config is cached, so the real database would be used. Run: php artisan config:clear');
    for (const d of ['app', 'logs', 'framework/views', 'framework/sessions', 'framework/cache/data']) mkdirSync(`${RUN}/storage/${d}`, { recursive: true });
    return {
        ...process.env, ...databaseSettings(), DB_DATABASE: DATABASE, LARAVEL_STORAGE_PATH: `${RUN}/storage`,
        APP_ENV: 'local', APP_DEBUG: 'false', APP_URL: URL_BASE, SESSION_DRIVER: 'file', CACHE_STORE: 'file', QUEUE_CONNECTION: 'sync',
        MAIL_MAILER: 'log', LOG_CHANNEL: 'single', BCRYPT_ROUNDS: '4', XDEBUG_MODE: 'off', PHP_CLI_SERVER_WORKERS: '6',
    };
}

function php(args, extra = {}) {
    try {
        return execFileSync('php', ['-d', 'variables_order=EGPCS', ...args], { cwd: ROOT, env: { ...environment(), ...extra }, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] });
    } catch (e) {
        throw new Error(`php ${args[0]} ${args[1] ?? ''} failed:\n${`${e.stdout}\n${e.stderr}`.slice(-2500)}`);
    }
}

/** Empties the test database and fills it again through the real forms of the system. */
export function seed() {
    mkdirSync(RUN, { recursive: true });
    writeFileSync(PASSWORD_FILE, `Run-${randomBytes(9).toString('hex')}-9`);
    // the same phpunit settings, on the browser database
    const xml = readFileSync(`${ROOT}/phpunit.local.xml`, 'utf8')
        .replace(/(name="DB_DATABASE" value=")[^"]*/, `$1${DATABASE}`)
        .replace(/bootstrap="[^"]*"/, `bootstrap="${ROOT}/tests/bootstrap.php"`)
        .replace(/<testsuites>[\s\S]*<\/testsuites>/, '').replace(/<source>[\s\S]*<\/source>/, '')
        .replace(/name="DB_PASSWORD" value="[^"]*"( force="true")?/, 'name="NOT_KEPT" value=""').replace(/cacheDirectory="[^"]*"/, '');
    if (!xml.includes(`value="${DATABASE}"`)) throw new Error('could not point phpunit at the browser database');
    writeFileSync(`${RUN}/phpunit.xml`, xml);
    php(['artisan', 'migrate:fresh', '--force']);
    php(['artisan', 'db:seed', '--class=GeoDataSeeder', '--force']);
    php(['vendor/bin/phpunit', '-c', `${RUN}/phpunit.xml`, '--do-not-cache-result', '--no-progress', 'tests/browser/kit/SeedBrowserData.php'],
        { APP_ENV: 'testing', SESSION_DRIVER: 'array', CACHE_STORE: 'array', BROWSER_RUN: RUN });
}

export const ids = () => JSON.parse(readFileSync(`${RUN}/ids.json`, 'utf8'));

export const isUp = async () => fetch(`${URL_BASE}/login`, { headers: { connection: "close" } }).then(async (r) => { await r.text(); return r.ok; }).catch(() => false);

export async function startServer() {
    // a run that was stopped half way leaves its server behind
    if (existsSync(`${RUN}/server.pid`)) { try { process.kill(-Number(readFileSync(`${RUN}/server.pid`, 'utf8'))); await new Promise((r) => setTimeout(r, 500)); } catch { /* gone */ } }
    if (await isUp()) throw new Error(`port ${PORT} is in use: another browser run?`);
    const log = openSync(`${RUN}/server.log`, 'w');
    const server = spawn('php', ['-d', 'variables_order=EGPCS', '-S', `127.0.0.1:${PORT}`, `${ROOT}/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`],
        { cwd: `${ROOT}/public`, env: environment(), stdio: ['ignore', log, log], detached: true });
    writeFileSync(`${RUN}/server.pid`, String(server.pid));
    for (let i = 0; i < 60; i++) { if (await isUp()) return server; await new Promise((r) => setTimeout(r, 250)); }
    process.kill(-server.pid);
    throw new Error('the server did not start: see tests/browser/.run/server.log');
}
