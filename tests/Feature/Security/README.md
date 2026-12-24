# Security tests

What each file proves:

| File | What it checks |
|---|---|
| AllRoutesCrossCompanyTest | Every address of the app, read from the router, with the records of another company, as admin, user and super admin. Nothing opens and nothing is written. The owner gets through on the same addresses. |
| ForeignIdsInBodiesTest | A record of another company inside each form, and extra fields such as `company_id` |
| TenantIsolationTest, RoleRouteMatrixTest, PrivilegeEscalationTest | Lists show only your own data, who opens what, nobody raises their own rights |
| RouteRulesTest | Every address needs a sign-in, stays inside a company, and opening a page writes nothing |
| CsrfTest | Another website cannot send a form for a signed-in person. Private files need a signed address. |
| SessionsTest | Two devices on one account: a changed, forgotten or admin-set password signs the other devices out, "remember me", 30 wrong passwords in 10 minutes from one internet address |
| AuthHardeningTest, SecurityFindingsTest | Login limits, verification codes, weak passwords, suspended people and companies |
| InputLimitsTest, InputHandlingTest | A huge number, a negative one, words, a list or nothing in every field of every form |
| UploadsTest | Disguised, damaged and very heavy files in the Statistica import (10,000 rows at most) |
| HostileTextTest | A formula or a script in a name stays text in Excel, pages and emails |
| HeadersAndConfigTest | What the browser is told, no fonts or styles from other websites, and the settings used when the server's `.env` leaves them out |
| SourceCodeSecurityTest | No hand-written SQL, commands, debug output, text printed as HTML, or passwords in the files |

A new address is attacked by itself. If it takes a kind of record the tests do not know, `AllRoutesCrossCompanyTest`
fails until the record is added to `tests/Support/BuildsFullCompany.php`.

The requests that can use up the memory run in a program of their own (`tests/Support/hostile-request.php`), with 512 MB and 20 seconds.

## Known problems, not fixed yet

The list is `tests/Support/known-issues.php`. Their tests show as incomplete and turn green when the problem is fixed.

## Packages

Run before every release:

```
composer audit --locked
npm audit
```

On 2026-12-23: 27 notices in 8 PHP packages (`guzzlehttp/guzzle`, `league/commonmark` and six `symfony` packages) and
2 in npm (`jsdom`, `parse5`, used only by the tests). Newer patch versions fix all of the PHP ones.

## Server checklist

The tests cannot see the server. Check these there, before the first release and after every move:

- [ ] `APP_ENV=production` and `APP_DEBUG=false`. With debug on, an error page shows the code and the settings.
- [ ] https only, with `SESSION_SECURE_COOKIE=true`.
- [ ] `APP_URL` is the real address. The link in the "forgot password" email is made from it.
- [ ] `QUEUE_CONNECTION=database` and a queue worker that is always running. Without the worker, no password or verification email goes out. With `sync`, the link takes the name from the request, so a stranger could choose where it points.
- [ ] If the site is behind a proxy (Cloudflare, a load balancer), add it to `trustProxies` in `bootstrap/app.php`. Without it every visitor seems to come from one address, and 30 wrong passwords by anyone stop everyone from signing in for up to 10 minutes.
- [ ] The web server answers only to the real domain name.
- [ ] The account made by `SuperAdminSeeder` does not exist, or has another password. The one in the file is known.
- [ ] The web root is the `public` folder. `.env`, `storage`, `dump_schema.php` and `schema_*.txt` do not open in a browser.
- [ ] `upload_max_filesize` and `post_max_size` are 6 MB or more. The import page allows 5 MB.
- [ ] `memory_limit` and `max_execution_time` are set, so one heavy request cannot take the whole server.
- [ ] The database user of the app has rights on its own database only.
- [ ] A daily backup, tried once by restoring it.
