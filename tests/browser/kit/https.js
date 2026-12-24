// REVERO over https, as on the real server: some protections of the browser exist only there.
// The certificate is made here for one hour; Chrome is started with --ignore-certificate-errors by pwa.spec.js.
import https from 'node:https';
import http from 'node:http';
import { execFileSync, spawn } from 'node:child_process';
import { existsSync, mkdirSync, openSync, readFileSync } from 'node:fs';
import { ROOT, RUN, environment } from './env.js';

const INSIDE = 8124, OUTSIDE = 8443;
export const HTTPS_BASE = `https://127.0.0.1:${OUTSIDE}`;

export async function startHttps() {
    mkdirSync(`${RUN}/tls`, { recursive: true });
    execFileSync('openssl', ['req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '1', '-subj', '/CN=127.0.0.1', '-addext', 'subjectAltName=IP:127.0.0.1',
        '-keyout', `${RUN}/tls/key.pem`, '-out', `${RUN}/tls/cert.pem`], { stdio: 'ignore' });
    const log = openSync(`${RUN}/server-https.log`, 'w');
    const php = spawn('php', ['-d', 'variables_order=EGPCS', '-S', `127.0.0.1:${INSIDE}`, `${ROOT}/tests/browser/kit/https-router.php`],
        { cwd: `${ROOT}/public`, env: { ...environment(), APP_URL: HTTPS_BASE }, stdio: ['ignore', log, log], detached: true });
    const front = https.createServer({ key: readFileSync(`${RUN}/tls/key.pem`), cert: readFileSync(`${RUN}/tls/cert.pem`) }, (req, res) => {
        const path = decodeURIComponent(new URL(req.url, HTTPS_BASE).pathname);
        const type = { js: 'text/javascript', css: 'text/css', woff2: 'font/woff2', png: 'image/png', webmanifest: 'application/manifest+json' }[path.split('.').pop()];
        if (type && !path.includes('..') && existsSync(`${ROOT}/public${path}`)) { res.writeHead(200, { 'content-type': type }); return res.end(readFileSync(`${ROOT}/public${path}`)); }
        const on = http.request({ host: '127.0.0.1', port: INSIDE, path: req.url, method: req.method, headers: { ...req.headers, connection: 'close' } }, (r) => { res.writeHead(r.statusCode, r.headers); r.pipe(res); });
        on.on('error', () => { res.writeHead(502); res.end(); });
        req.pipe(on);
    });
    await new Promise((ok, no) => front.once('error', no).listen(OUTSIDE, '127.0.0.1', ok));
    const stop = () => { front.closeAllConnections(); front.close(); try { process.kill(-php.pid); } catch { /* gone */ } };
    for (let i = 0; i < 60; i++) { if (await fetch(`http://127.0.0.1:${INSIDE}/login`, { headers: { connection: 'close' } }).then(async (r) => { await r.text(); return r.ok; }).catch(() => false)) return stop; await new Promise((r) => setTimeout(r, 250)); }
    stop();
    throw new Error('the https server did not start: see tests/browser/.run/server-https.log');
}
