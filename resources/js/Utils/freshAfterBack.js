/**
 * Utils/freshAfterBack.js
 *
 * Back and Forward show the page the way it was when it was left: the values from before the last save. Asks the
 * server for it again, so the page shows what is saved now and the next save is not refused as an older page.
 */
import { router } from '@inertiajs/vue3';

const closeMain = (closed) => document.querySelectorAll('main').forEach((main) => { main.inert = closed; });

export function refreshAfterBack() {
    // a page that was left by a full load comes back out of the history too
    let back = performance.getEntriesByType?.('navigation')[0]?.type === 'back_forward' && Boolean(window.history.state?.page);

    window.addEventListener('popstate', (e) => { if (e.state?.page) back = true; });
    router.on('start', () => { back = false; });

    // only after Inertia has put the old page back: it cancels every visit that starts earlier
    router.on('navigate', () => {
        if (!back) return;
        back = false;
        router.visit(window.location.href, {
            replace: true, preserveState: false, preserveScroll: true,
            // nothing is typed in the old values, it would be lost when the new ones arrive
            onStart: () => closeMain(true),
            onFinish: () => closeMain(false),
        });
    });
}

/**
 * For the save of a page that adds something new (?new=1). Back would open that page again as an empty form, and a
 * second save would add the same thing twice. The page leaves the history with its save, so Back goes to the list.
 */
export const leaveNewForm = () => ({ replace: new URLSearchParams(window.location.search).has('new') });
