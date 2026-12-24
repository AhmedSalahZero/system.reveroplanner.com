// ══════════════════════════════════════════════════════════════════
//  Magic ReveroPlanner — tailwind.config.js
//
//  Extends Tailwind with the design system defined in app.css.
//  All colors map to CSS custom properties defined in app.css.
//  This gives us both Tailwind utility classes AND CSS var theming.
//
//  Concept: "Blueprint" — Blueprint Navy #14304D | Terracotta #C1552C
//           | Blueprint Cyan #2D9CDB
//  Themes:  Blueprint Paper (light, default) | Blueprint Dark
//  Fonts:   Inter (EN) | Cairo (AR)
// ══════════════════════════════════════════════════════════════════

import defaultTheme from 'tailwindcss/defaultTheme';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
        './resources/js/**/*.js',
    ],

    // ── Theme switching is handled via data-theme on <html>
    // Tailwind dark mode is NOT used — we use CSS custom properties instead
    // darkMode: false,

    theme: {
        extend: {

            // ── FONTS ──────────────────────────────────────────────────
            fontFamily: {
                sans: ['Inter', ...defaultTheme.fontFamily.sans],
                arabic: ['Cairo', 'Inter', ...defaultTheme.fontFamily.sans],
            },

            // ── COLORS — mapped to CSS custom properties ───────────────
            // These let you write: text-primary, bg-surface, border-border
            // The actual hex values live in app.css and swap on theme change
            colors: {
                // ── Backgrounds
                'bg':          'var(--mrp-bg)',
                'surface':     'var(--mrp-surface)',
                'surface-alt': 'var(--mrp-surface-alt)',

                // ── Brand
                'primary':       'var(--mrp-primary)',
                'primary-light': 'var(--mrp-primary-light)',
                'primary-dark':  'var(--mrp-primary-dark)',
                'primary-soft':  'var(--mrp-primary-soft)',

                // ── Header
                'header-bg':     'var(--mrp-header-bg)',
                'header-text':   'var(--mrp-header-text)',
                'header-accent': 'var(--mrp-header-accent)',
                'header-border': 'var(--mrp-header-border)',

                // ── Data / KPI accent
                'blue':       'var(--mrp-blue)',
                'blue-light': 'var(--mrp-blue-light)',
                'blue-dark':  'var(--mrp-blue-dark)',
                'blue-soft':  'var(--mrp-blue-soft)',

                // ── Semantic
                'success':      'var(--mrp-success)',
                'success-soft': 'var(--mrp-success-soft)',
                'danger':       'var(--mrp-danger)',
                'danger-soft':  'var(--mrp-danger-soft)',
                'warning':      'var(--mrp-warning)',
                'warning-soft': 'var(--mrp-warning-soft)',
                'info':         'var(--mrp-info)',
                'info-soft':    'var(--mrp-info-soft)',

                // ── Text
                'text-primary':   'var(--mrp-text-primary)',
                'text-secondary': 'var(--mrp-text-secondary)',
                'text-muted':     'var(--mrp-text-muted)',
                'text-inverse':   'var(--mrp-text-inverse)',
                'text-on-primary':'var(--mrp-text-on-primary)',

                // ── Borders
                'border':       'var(--mrp-border)',
                'border-light': 'var(--mrp-border-light)',
                'border-input': 'var(--mrp-border-input)',
                'border-focus': 'var(--mrp-border-focus)',

                // ── Nav
                'nav-bg':           'var(--mrp-nav-bg)',
                'nav-icon':         'var(--mrp-nav-icon)',
                'nav-icon-active':  'var(--mrp-nav-icon-active)',
                'nav-label':        'var(--mrp-nav-label)',
                'nav-label-active': 'var(--mrp-nav-label-active)',

                // ── Raw brand values (used in theme picker preview — no CSS var)
                'brand-terracotta':    '#C1552C',
                'brand-navy':          '#14304D',
                'brand-slate':         '#0D1B2E',
                'brand-slate-surface': '#14283F',
            },

            // ── SPACING ────────────────────────────────────────────────
            // Matches the --space-* tokens in app.css
            spacing: {
                '1':  '4px',
                '2':  '8px',
                '3':  '12px',
                '4':  '16px',
                '5':  '20px',
                '6':  '24px',
                '8':  '32px',
                '10': '40px',
                '12': '48px',
                '14': '56px',
                '16': '64px',
                '20': '80px',
                '24': '96px',
            },

            // ── BORDER RADIUS ──────────────────────────────────────────
            borderRadius: {
                'sm':   '6px',
                'md':   '10px',
                'lg':   '14px',
                'xl':   '18px',
                '2xl':  '24px',
                'pill': '999px',
            },

            // ── FONT SIZES ─────────────────────────────────────────────
            fontSize: {
                'xs':   ['11px', { lineHeight: '1.4' }],
                'sm':   ['12px', { lineHeight: '1.5' }],
                'base': ['14px', { lineHeight: '1.6' }],
                'md':   ['16px', { lineHeight: '1.5' }],
                'lg':   ['18px', { lineHeight: '1.4' }],
                'xl':   ['22px', { lineHeight: '1.3' }],
                '2xl':  ['28px', { lineHeight: '1.2' }],
                '3xl':  ['36px', { lineHeight: '1.1' }],
                '4xl':  ['48px', { lineHeight: '1.0' }],
            },

            // ── FONT WEIGHTS ───────────────────────────────────────────
            fontWeight: {
                regular:  '400',
                medium:   '500',
                semibold: '600',
                bold:     '700',
            },

            // ── SHADOWS ────────────────────────────────────────────────
            boxShadow: {
                'card':   'var(--shadow-card)',
                'button': 'var(--shadow-button)',
                'float':  'var(--shadow-float)',
                'header': 'var(--shadow-header)',
            },

            // ── Z-INDEX ────────────────────────────────────────────────
            zIndex: {
                'base':     '1',
                'dropdown': '100',
                'modal':    '200',
                'toast':    '300',
                'top':      '400',
            },

            // ── MIN HEIGHT ─────────────────────────────────────────────
            minHeight: {
                'touch': '44px',  // minimum touch target
                'screen': '100vh',
            },

            // ── MAX WIDTH ──────────────────────────────────────────────
            maxWidth: {
                'mobile': '480px',
                'tablet': '768px',
                'wide':   '1024px',
            },

            // ── TRANSITIONS ────────────────────────────────────────────
            transitionDuration: {
                'fast': '150ms',
                'base': '250ms',
                'slow': '400ms',
            },

            // ── SCREENS ────────────────────────────────────────────────
            // Mobile-first breakpoints matching app.css media queries
            screens: {
                'sm':  '640px',   // tablet portrait
                'md':  '768px',   // tablet landscape — nav switches to sidebar
                'lg':  '1024px',  // desktop
                'xl':  '1280px',  // wide desktop
            },
        },
    },

    plugins: [],
};
