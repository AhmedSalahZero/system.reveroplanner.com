/**
 * Utils/serverProblem.js
 *
 * What to tell a person when the server did not do what was asked. Gives an
 * English text that is also a key of lang/ar.js, or the server's own words.
 */
export const SESSION_ENDED = 'Your session has ended. What you typed is still here: sign in again in a new tab, then come back and press the button again.';
export const NO_CONNECTION = 'No connection to the server. Check your internet and try again.';
export const SERVER_BROKE = 'Something went wrong on our side. Please try again in a moment.';

export const PAGE_GONE = 'This page was removed, or you no longer have access to it.';
export const TOO_MANY = 'Too many requests in a short time. Wait a minute, then try again.';

/** the text for a refusal that has the same reason on every page, or undefined */
export const refusal = (status) => ({ 403: PAGE_GONE, 404: PAGE_GONE, 429: TOO_MANY })[status];

export const isSessionEnded = (status) => status === 401 || status === 419;

/** @param e the axios error  @param t the page's translate function */
export function problemText(e, t) {
    if (!e?.response) return t(NO_CONNECTION);
    const status = e.response.status;
    if (isSessionEnded(status)) return t(SESSION_ENDED);
    const { errors, error } = e.response.data ?? {};
    if (errors) return Object.values(errors).flat().join(' | ');
    return error && !(status >= 500) ? error : t(refusal(status) ?? SERVER_BROKE);
}
