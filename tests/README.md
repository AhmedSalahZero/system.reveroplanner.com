# REVERO tests

Four kinds of test, and the saved answers they use:

| Folder | What it checks | Needs |
|---|---|---|
| `tests/js` | Every Vue page and shared piece in a simulated browser: what is shown, what each button sends (Save, Edit, Delete, Cancel, Add, Remove…), validation messages, English/Arabic | `npm install` |
| `tests/Unit` | The calculations one by one, with numbers checked by hand | PHP only |
| `tests/Feature` | The real server: sign-in, who can open what, saving, the results of whole studies, security, speed, updating an old database | MySQL test database `revero_test` |
| `tests/browser` | The real pages in Google Chrome: every page on a computer and a phone, every action, whole journeys, printing, the keyboard | Chrome, `npm install`, `phpunit.local.xml`, MySQL database `revero_browser_test` |
| `tests/Fixtures` | Saved exact answers (`loan_scenarios.json`, 12 loan scenarios) and a sample loan result for the JS test | — |
| `tests/Fixtures/same-number` | What the server and its Excel files say for one study. Written by `ScreenExcelServerTest`, read by `sameNumber.test.js`. After a change that is meant: `UPDATE_FIXTURES=1 php vendor/bin/phpunit -c phpunit.local.xml --filter=ScreenExcelServerTest`, look at the difference, then `npm test` | — |
| `tests/Fixtures/twins` | The same inputs for a calculation that exists both on the server and in the page, with an answer worked out by `make.py`, outside the application | Python only to add cases |

## One-time setup

```
npm install
```
Create two **separate** databases. The tests empty them on every run:
```
CREATE DATABASE revero_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE revero_browser_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```
Give them a MySQL user of their own that cannot open the real database. Copy `phpunit.xml` to `phpunit.local.xml` and
write the user and its password there. That file stays on your computer (it is in `.gitignore`).
The tests refuse to run on a database whose name does not end in `_test`, or when `bootstrap/cache/config.php` exists.

## Run

```
npm test                                                        # all JavaScript tests
npx vitest run tests/js/authPages.test.js                       # one JavaScript file
XDEBUG_MODE=off php vendor/bin/phpunit -c phpunit.local.xml --testsuite=Unit      # calculations
XDEBUG_MODE=off php vendor/bin/phpunit -c phpunit.local.xml --testsuite=Feature   # the server
XDEBUG_MODE=off php vendor/bin/phpunit -c phpunit.local.xml --filter=LoanEngineTest   # one PHP class
npm run test:browser                                            # the real pages in Chrome
```
Close one PHP run before starting another: both would empty the same database.

What each file checks is in `doc/TEST_INDEX.md`. A new test file has to be added there, or `TestIndexTest` fails.
`SHOW_COST=1` with `--filter=BigStudyTest` prints the queries, time and memory of every page of a big study.

## When a test fails
The message says which page/button and what it expected. A failure after you changed a page usually
means the change broke a Save/Edit request or a displayed value — fix the page or, if the new
behaviour is intended, update the test.

## Page guards (`tests/js/guards`)

They open the real pages with what the server really sent. `_app.js` opens a page, `_press.js` presses its buttons, `_known.js` holds what is found and not fixed yet.

- A page, an address or a field changed on purpose: write the files again with `UPDATE_FIXTURES=1`, one test at a time, `PagesForTheScreensTest` then `RefusalsForTheScreensTest`. Look at the difference before keeping it.
- A new page is picked up by itself once its file is written.
- A new form: every refused box needs its message under it. A box the person only picks from a list may stay in `NOT_UNDER_THE_BOX` (`_known.js`); its message is then in the notice at the bottom of the screen. Give the box a name in `lang/*/validation.php`.
- A problem was fixed: the guard fails and says which line to take out of `_known.js`, `known-issues.php` or the test.
- On a busy computer add `--testTimeout=30000 --maxWorkers=3`.

## Browser tests (`tests/browser`)

```
npm run test:browser                                   # all: empties revero_browser_test, about 13 minutes
npx playwright test -c tests/browser/playwright.config.js findings          # one file
REUSE=1 npx playwright test -c tests/browser/playwright.config.js -g "good save"   # keep the data of the last run
```
The run fills the database through the real forms, starts its own server on port 8123 and stops it at the end. It never
touches another database, and it stops when `bootstrap/cache/config.php` exists. The accounts get a new password every time.
Pictures, printed pages and results are left in `tests/browser/.run` (not in git).

| File | What it checks |
|---|---|
| `screens.spec.js` | Every page × computer and phone × English and Arabic: no error, nothing cut, outside the screen or over something else. A new page must be added to `kit/screens.js` |
| `actions.spec.js` | Every action from the middle of the page: periods, search, windows, refused and good saves, back, downloads |
| `journeys.spec.js` | Whole jobs from start to end, such as typing a study and reading its profit on the screen and in Excel |
| `conditions.spec.js` | Printing, a dark computer, a device in Arabic (Egypt), a wide table on a phone |
| `a11y.spec.js` | axe, everything that needs a mouse, the mark of the focus |
| `findings.spec.js` | Problems that were found on the screens and fixed, each next to a case that was always right |
| `together.spec.js` | Two people who press at the same moment. `kit/hold.js` holds the lines of the database until both requests are waiting, so the result does not depend on luck |
| `pwa.spec.js` | The same system over https (`kit/https.js`, port 8443): back after signing out, what the device keeps |

- `kit/index.js` opens a page: `open({ role, lang, size })`. Arabic uses an account whose language is Arabic, because the messages of the server follow the account.
- `kit/known.js` holds what is found and not fixed yet. A fix: take its line out there and in `Support/known-issues.php`.
- `node tests/browser/kit/sql.js "select ..."` reads the browser database.
- Do not edit the kit or a running spec while the tests run.
