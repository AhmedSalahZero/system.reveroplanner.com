import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import { VitePWA } from 'vite-plugin-pwa';
import { copyFileSync, existsSync } from 'fs';
import { resolve } from 'path';
import { fileURLToPath } from 'url';

const __dirname = fileURLToPath(new URL('.', import.meta.url));

// ══════════════════════════════════════════════════════════════════
//  Magic ReveroPlanner — Vite Configuration
//
//  Builds the frontend and configures the PWA.
//  The PWA makes Magic ReveroPlanner installable on any mobile phone
//  without needing the App Store or Google Play.
// ══════════════════════════════════════════════════════════════════

/** Workbox precaches /manifest.webmanifest — copy from build output to public root */
function copyManifestToPublicRoot() {
    return {
        name: 'copy-manifest-to-public-root',
        closeBundle() {
            const built = resolve(__dirname, 'public/build/manifest.webmanifest');
            const root  = resolve(__dirname, 'public/manifest.webmanifest');
            if (existsSync(built)) {
                copyFileSync(built, root);
            }
        },
    };
}

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
            ],
            refresh: true,
        }),

        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),

        VitePWA({
            registerType: 'autoUpdate',
            strategies: 'generateSW',
            injectRegister: false,
            scope: '/',
            base: '/',
            manifestFilename: 'manifest.webmanifest',

            includeAssets: [
                'favicon.ico',
                'images/icons/icon-192.png',
                'images/icons/icon-512.png',
                'images/icons/icon-maskable-512.png',
            ],

            manifest: {
                // ── Identity ───────────────────────────────────────────
                id:          '/',
                name:        'Real Estate Vero Planner (REVERO)',
                short_name:  'REVERO',
                description: 'Real estate development feasibility, cash-flow, and IRR planning.',

                // ── Display ────────────────────────────────────────────
                theme_color:      '#1D54D8',   // REVERO brand blue
                background_color: '#FFFFFF',
                display:          'standalone',
                orientation:      'portrait',
                lang:             'en',
                dir:              'ltr',

                // ── Start ──────────────────────────────────────────────
                start_url: '/?source=pwa',
                scope:     '/',

                prefer_related_applications: false,

                // ── Icons ──────────────────────────────────────────────
                icons: [
                    {
                        src:     '/images/icons/icon-192.png',
                        sizes:   '192x192',
                        type:    'image/png',
                        purpose: 'any',
                    },
                    {
                        src:     '/images/icons/icon-512.png',
                        sizes:   '512x512',
                        type:    'image/png',
                        purpose: 'any',
                    },
                    {
                        src:     '/images/icons/icon-maskable-512.png',
                        sizes:   '512x512',
                        type:    'image/png',
                        purpose: 'maskable',
                    },
                ],

                // ── Screenshots ────────────────────────────────────────
                screenshots: [
                    {
                        src:         '/images/screenshots/screen-mobile.png',
                        sizes:       '540x720',
                        type:        'image/png',
                        form_factor: 'narrow',
                        label:       'Magic ReveroPlanner — Dashboard',
                    },
                ],
            },

            // ── Workbox — caching strategy ─────────────────────────────
            workbox: {
                navigateFallback: null,
                // deletes the page copies that earlier versions kept on the device
                importScripts: ['/sw-cleanup.js'],
                globDirectory: resolve(__dirname, 'public/build'),
                globPatterns:  ['**/*.{js,css,woff2}'],
                // the letters of languages REVERO does not use are not kept on the device
                globIgnores:   ['**/manifest.webmanifest', '**/*-{cyrillic,greek,vietnamese}-*.woff2'],
                swDest: resolve(__dirname, 'public/sw.js'),
                modifyURLPrefix: {
                    '': '/build/',
                },
                runtimeCaching: [
                    // Pages are never cached: they hold study figures, and a shared computer
                    // must not show them later. Only pictures and fonts are kept.

                    // ── Images — cache first ────────────────────────────
                    // Images don't change often — serve from cache
                    {
                        urlPattern: /\/images\/.+\.(jpg|png|webp|svg)$/,
                        handler:    'CacheFirst',
                        options: {
                            cacheName:  'images-cache',
                            expiration: {
                                maxEntries:    50,
                                maxAgeSeconds: 60 * 60 * 24 * 30,  // 30 days
                            },
                        },
                    },
                    // ── Fonts — cache forever ───────────────────────────
                    {
                        urlPattern: /\.(woff|woff2|ttf|eot)$/,
                        handler:    'CacheFirst',
                        options: {
                            cacheName:  'fonts-cache',
                            expiration: {
                                maxEntries:    10,
                                maxAgeSeconds: 60 * 60 * 24 * 365,  // 1 year
                            },
                        },
                    },
                ],
            },
        }),

        copyManifestToPublicRoot(),
    ],
});