import { nextTick } from 'vue';
import { forceScrollToTop } from '@/composables/useScrollToTop';

/**
 * Options of a save whose messages stand above a long form: a refused save goes to the messages, a save that works
 * opens the next page at its top. (app.js brings the page to the top after every visit that does not keep its place.)
 */
export const showErrors = {
    preserveScroll: true,
    onSuccess: () => forceScrollToTop(),
    onError: () => nextTick(() => document.querySelector('[data-test="errors"], [data-test="permit-error"]')?.scrollIntoView?.({ block: 'center' })),
};
