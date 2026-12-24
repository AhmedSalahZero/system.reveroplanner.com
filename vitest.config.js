// ══════════════════════════════════════════════════════════════════
//  vitest.config.js
//
//  Settings for the JavaScript tests (npm test). Tests run in a
//  simulated browser (jsdom) so Vue pages can be opened and clicked
//  without a real browser or a running server.
// ══════════════════════════════════════════════════════════════════
import { defineConfig } from 'vitest/config';
import vue from '@vitejs/plugin-vue';
import { fileURLToPath, URL } from 'node:url';

export default defineConfig({
    // Images such as /images/logo.png live in public/ — leave their addresses
    // alone instead of letting Vite try to load them as files (fails on Windows).
    plugins: [vue({ template: { transformAssetUrls: false } })],
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
        },
    },
    test: {
        environment: 'jsdom',
        include: ['tests/js/**/*.test.js'],
        setupFiles: ['tests/js/_setup.js'],
        globals: false,
        css: false,
        testTimeout: 15000,
    },
});
