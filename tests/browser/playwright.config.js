// The browser tests: npm run test:browser   (see tests/README.md)
import { defineConfig } from '@playwright/test';
import { URL_BASE } from './kit/env.js';

export default defineConfig({
    testDir: '.',
    testMatch: '*.spec.js',
    outputDir: './.run/results',
    globalSetup: './kit/setup.js',
    workers: 3,
    fullyParallel: true,
    timeout: 60000,
    expect: { timeout: 10000 },
    reporter: [['list'], ['json', { outputFile: '.run/report.json' }]],
    use: { baseURL: URL_BASE, channel: 'chrome', serviceWorkers: 'block', locale: 'en-US', actionTimeout: 10000, navigationTimeout: 30000, screenshot: 'off', acceptDownloads: true },
});
