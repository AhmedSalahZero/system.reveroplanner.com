// The problems of the screens that are proven and not fixed yet; their names are in tests/Support/known-issues.php.
// The specs leave them out, so a new problem is the only thing that turns them red.
import { expect } from '@playwright/test';

/** The right value next to the wrong one of today. Right again → remove the mark. Another wrong value → a new problem. */
export function knownIssue(id, actual, right, wrongToday) {
    if (JSON.stringify(actual) === JSON.stringify(right)) throw new Error(`${id} is fixed: remove its mark here and its line in tests/Support/known-issues.php`);
    expect(actual, `${id}: not the known wrong value`).toEqual(wrongToday);
}

/** [id, the page or screen, the words of the problem] */
const KNOWN = [
    ['N55', /./, /^color-contrast × /],
];

/** The problems that nobody has written down yet. */
export const fresh = (where, problems) => problems.filter((p) => !KNOWN.some(([, page, text]) => page.test(where) && text.test(p)));
