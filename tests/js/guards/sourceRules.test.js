// ══════════════════════════════════════════════════════════════════
//  Rules read from the code itself, for the parts no test opens (a button inside a closed box, a rare state):
//   1. every address name used in the pages exists on the server
//   2. no amount or date written "in the way of the phone"
//   3. no new fixed left/right that turns the wrong way in Arabic
//  3 counts today's places, file by file. A new one fails. When one is removed, lower its number here.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect } from 'vitest';
import { JS_DIR, walk, read, rel } from '../_helpers.js';
import { Ziggy } from './_app.js';

const files = [...walk(JS_DIR, '.vue'), ...walk(JS_DIR, '.js')];
const NAMES = Object.keys(Ziggy.routes);
const count = (pattern) => Object.fromEntries(files.map((f) => [rel(f).replace('resources/js/', ''), (read(f).match(pattern) ?? []).length]).filter(([, n]) => n).sort());

// a name that ends with a dot is the first half: route('projects.rent-plan.' + …)
describe('address names', () => {
    const used = files.flatMap((f) => [...read(f).matchAll(/\broute\(\s*'([^']+)'/g)].map((m) => [m[1], rel(f)]));
    it('every route(\'…\') exists', () => {
        expect(used.length).toBeGreaterThan(150);
        expect(used.filter(([name]) => !(name.endsWith('.') ? NAMES.some((n) => n.startsWith(name)) : NAMES.includes(name)))).toEqual([]);
    });
    it('every route().current(\'…\') matches something', () => {
        const asked = files.flatMap((f) => [...read(f).matchAll(/\.current\(\s*'([^']+)'/g)].map((m) => m[1]));
        expect(asked.length).toBeGreaterThan(15);
        expect(asked.filter((p) => !NAMES.some((n) => new RegExp(`^${p.replace(/\./g, '\\.').replace(/\*/g, '.*')}$`).test(n)))).toEqual([]);
    });
});

it('no amount or date in the way of the phone', () => {
    expect(count(/toLocale(?:Date|Time)?String\((?:\)|undefined)/g)).toEqual({});
});

// most of these have their Arabic twin next to them ([dir="rtl"] …)
const FIXED_SIDES = {
    'Components/PwaInstallBanner.vue': 1,
    'Layouts/AppLayout.vue': 26,
    'Layouts/AuthLayout.vue': 2,
    'Layouts/GuestLayout.vue': 1,
    'Pages/Auth/ForgotPassword.vue': 2,
    'Pages/Auth/Login.vue': 13,
    'Pages/LoanEngine/Index.vue': 4,
    'Pages/Projects/Index.vue': 3,
};
it('no new fixed left or right', () => {
    expect(count(/(?:margin|padding|border)-(?:left|right)(?:-\w+)?\s*:|text-align:\s*(?:left|right)|(?<![-\w])(?:left|right):\s*[-\d.vc]/g)).toEqual(FIXED_SIDES);
});
