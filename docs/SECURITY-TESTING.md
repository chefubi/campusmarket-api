# Security testing report - CampusMarket (Chapter 8)

## 1. Automated tests

| Handout requirement | Test file | What it proves |
|---|---|---|
| Access control for all routes | `ApiSecurityTest::test_every_non_public_route_refuses_a_guest` | every `api/v1` route except 5 named public ones answers 401 to a guest; a new route that forgets `auth` fails this test |
| Object-level access | `ApiSecurityTest::test_object_level_access...`, `OrderSecurityTest` | a stranger gets 404 on another user's order |
| Mass assignment | `ApiSecurityTest::test_mass_assignment...` | `role`, `status`, `user_id`, `wallet_id` are refused (422) and nothing changes |
| Input validation | `ApiSecurityTest::test_input_validation...`, `ValidationTest` | bad types, ranges, lengths, arrays refused |
| Rate limit | `ApiSecurityTest::test_login_is_rate_limited`, `ApiHardeningTest` | bad logins end in 429/lockout; public API 429 at the 61st call |
| Race condition | `PaymentRaceTest` | one order can be paid once; no double charge |
| CSRF | `CsrfRoutesTest` + lab `attacker.html` (419) | state-changing routes sit behind CSRF/auth middleware |
| Error response | `ErrorHandlerTest`, `ApiSecurityTest::test_unexpected_errors...` | no trace, SQL or path in a 500 |
| Upload | `UploadSecurityTest` | renamed text/PHP/SVG rejected, >2 MB rejected, stored under random name |

Run: `php artisan test` (SQLite in memory). Target: every test green.

## 2. Tools

| Tool | Command | Result I obtained while writing this guide | Your result (fill in) |
|---|---|---|---|
| Larastan (PHPStan level 6) | `vendor/bin/phpstan analyse` | NOT run (no Laravel/Composer in my workspace) | |
| Semgrep, custom rules | `semgrep --config .semgrep/rules.yml app routes` | 0 findings on the guide's PHP; the 4 rules each fire on a deliberately bad sample file and do not fire on the safe `whereRaw(... ?)` | |
| ESLint / oxlint | `npm run lint` | clean on the React sources of this guide (oxlint) | |
| `composer audit` | `composer audit` | NOT run | |
| `npm audit` | `npm audit` | 0 vulnerabilities on the lockfile I tested (versions change daily - rerun) | |
| OWASP ZAP baseline | see section 4 | NOT run | |

## 3. Triage table (at least 10 rows)

Decision = Fix now / Accept (reason) / False positive (reason). Rows 1-10 are weaknesses found by the tools and reviews in Chapters 2-7 of this project; replace or add rows with what your own tool runs show.

| # | Tool / source | Finding | Decision | Fix / reason |
|---|---|---|---|---|
| 1 | Code review + test | Search `LIKE` used `%` and `_` from the user as wildcards | Fix now | escape with `!` and `ESCAPE '!'`; `SqlInjectionTest` |
| 2 | Semgrep rule `raw-sql-concatenation` | `whereRaw` with a bound `?` parameter | False positive | the user text is a binding, not part of the SQL; justified in `SEARCH-RESULTS-CH6.md` |
| 3 | Test `PaymentRaceTest` | Payment read balance then wrote it (race, double spend) | Fix now | transaction + `lockForUpdate` + 409; Idempotency-Key |
| 4 | Test `CsrfRoutesTest` | Risk: a GET route that changes data | Fix now (none found) | test fails if one is ever added |
| 5 | ESLint security config | `dangerouslySetInnerHTML` flagged in the XSS sample | Fix now | render comments as text via `Comment` component |
| 6 | Browser (CSP lab) | Inline script ran with no CSP | Fix now | `SecurityHeaders` middleware, CSP in `vite preview` |
| 7 | Review | `POST /listings` accepted any `image_url` (SSRF) | Fix now | `SsrfGuard` + `SsrfGuardTest` |
| 8 | Review | Unknown JSON fields were silently accepted (mass assignment) | Fix now | `StrictFormRequest` returns 422 |
| 9 | Review | Wrong-vs-unknown login gave different answers (user enumeration) | Fix now | same 422 + dummy hash check |
| 10 | Review | API tokens would work on money routes | Fix now | abilities + `session.only` |
| 11 | `npm audit` | moderate advisory in a dev-only tool (if reported) | Accept if dev-only, no fix available; else `npm audit fix` | write the reason here |
| 12 | ZAP baseline | "Cache-Control / Server leaks version" style warnings | Decide per alert | `X-Powered-By` is removed by `SecurityHeaders` |

## 4. ZAP baseline scan

1. Start the API: `php artisan serve` (port 8000). Use a test database, never real data.
2. With Docker Desktop installed:
   `docker run --rm -v ${PWD}:/zap/wrk -t ghcr.io/zaproxy/zaproxy:stable zap-baseline.py -t http://host.docker.internal:8000/api/v1/listings -r zap-report.html`
3. Without Docker: install ZAP desktop, "Automated Scan", URL `http://localhost:8000/api/v1/listings`, attack on.
4. Put each alert in the triage table. A baseline scan is passive: it finds missing headers and information leaks, not logic bugs.

## 5. Peer review

1. Swap repositories with a classmate (read access only).
2. Read their routes, controllers, policies and tests with the PR checklist beside you; run `scripts/security-check` on their code.
3. Open three issues in THEIR repo with the template "Security finding" (title, severity, steps, impact, fix).
4. Fix the three issues you receive and link each fix PR to the issue.

| Issue (link) | Severity | Fixed in PR | Test added |
|---|---|---|---|
| | | | |
