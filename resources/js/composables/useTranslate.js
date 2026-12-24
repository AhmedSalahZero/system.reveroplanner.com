/**
 * useTranslate — general-purpose translation composable.
 *
 * Pattern: write real English copy directly in the template, wrapped
 * in t('...'). English needs no lookup — it's already the literal
 * text. When the active locale is 'ar', t() looks that exact string
 * up in resources/js/lang/ar.js and returns the Arabic translation;
 * if it's not there yet, it falls back to the English text rather
 * than throwing or showing a raw key, so a missing translation is
 * never a broken page, just an English string in an Arabic screen.
 *
 * This is the general-purpose sibling of useAuthTranslations (which
 * stays as-is for the Auth/* pages it already covers) — use this one
 * for everything else (Companies, Users, and all Phase 3+ pages).
 *
 * Supports the same ":placeholder" replacement syntax used elsewhere
 * in the app (see lang/en/companies.php) so server-driven strings
 * and t() strings read consistently.
 */
import { computed } from 'vue';
import { useAuthStore } from '@/stores/useAuthStore';
import ar from '@/lang/ar';

export function useTranslate() {
    const authStore = useAuthStore();
    const locale = computed(() => authStore.locale);

    function t(text, replacements = {}) {
        let value = locale.value === 'ar' ? (ar[text] ?? text) : text;

        Object.entries(replacements).forEach(([placeholder, replacement]) => {
            value = value.replace(`:${placeholder}`, String(replacement));
        });

        return value;
    }

    return { t, locale };
}
