# CampusMarket: security sheet

Course: CYCP5107 Secure Programming, M.Tech Level 4. Author: Chefubi Samuel.

CampusMarket is a student marketplace. Students list items for sale, comment, order, and pay from an
in-app wallet. An administrator can see platform statistics.

Stack: React 19 (Vite) front end, Laravel 12 API with Sanctum cookie authentication, MySQL database.

This file is written before the security code (Chapter 1) and is updated in every later chapter.
Where a requirement is not met yet, the "Status" column says so, and it is a known gap, not a surprise.

## 1. Data classification

| Level | Meaning | CampusMarket data | Handling rule |
| --- | --- | --- | --- |
| Public | Anyone may read it | Categories, listing title, description, price, picture, seller display name, comments | Served to guests; still validated and encoded on output (R4, R5) |
| Internal | For logged-in users of the platform | Orders (own), the list of sales (own), role of a user | Only after login; only the owner (R3) |
| Confidential | Personal data, harm if leaked | E-mail address, phone number, order history | Never in public responses; phone encrypted in the database (R7) |
| Highly sensitive | Secrets and money | Password hashes, session cookie, wallet balance and transactions, `APP_KEY`, database password | Hashed or kept out of the repository; wallet changes are atomic and logged (R1, R6, R9, R10) |

## 2. Security requirements

Pattern: the system shall [do something] when [condition], so that [threat is stopped].

| # | Requirement | Verification | Status |
| --- | --- | --- | --- |
| R1 | The system shall accept only passwords of at least 12 characters that are not in known leaked-password lists when a user registers, and shall store them hashed with bcrypt or Argon2id, so that a database leak or a guessed password does not give access. | Unit test and code review | Hashing done; length and leaked-password check in Chapter 3 |
| R2 | The system shall allow at most 5 login attempts per minute per account and address, so that password guessing is stopped. | Automated test | Chapter 3 |
| R3 | The system shall refuse every route to guests unless it is listed as public in section 5, and shall check the owner of an object on every read, change and delete, so that a user cannot touch another user's data. | Test with two users | Login required: done. Owner checks are inline today; policies in Chapter 3 |
| R4 | The system shall validate every input on the server against an allow-list of fields, types and ranges, and reject unknown fields, so that a changed request cannot inject data or change a price. | Test with extra fields | Chapter 2 |
| R5 | The system shall return output in a fixed JSON shape and never raw HTML from users, and the front end shall display user text as text, so that stored cross-site scripting is stopped. | Code review and XSS test | JSON output done; API Resources in Chapter 2 |
| R6 | The system shall set the session cookie HttpOnly, Secure (on HTTPS) and SameSite, with a short lifetime, so that a script or another site cannot use it. | Browser inspection and test | HttpOnly and SameSite done; Secure when HTTPS is used (Chapter 3 and 9) |
| R7 | The system shall store the phone number encrypted in the database, so that a backup or a leaked dump does not show it. | Database inspection | Chapter 4 |
| R8 | The system shall show a generic error message and never a stack trace or SQL to users when something fails, and write the details to the log, so that internals are not leaked. | Test with `APP_DEBUG=false` | Chapter 4 |
| R9 | The system shall make every wallet operation atomic, so that a balance never becomes negative when requests arrive at the same moment. | Parallel request test | Chapter 6 |
| R10 | The system shall scan dependencies at every push and keep secrets out of the repository, so that known vulnerable libraries and leaked keys are caught. | CI pipeline | `.env` is ignored by Git; CI scanning in Chapter 9 |

## 3. Data-flow diagram with trust boundaries

Three trust zones: the user's device (untrusted), the server (trusted, but it must still check every
request), and the data store (most trusted). Every arrow that crosses a boundary needs validation,
authentication and logging.

```mermaid
flowchart LR
  subgraph Z1["Zone 1: user device (untrusted)"]
    U["Student / admin<br/>(browser)"]
    R["React app<br/>(localhost:5173)"]
  end
  subgraph Z2["Zone 2: server (trusted, verifies everything)"]
    A["Laravel API<br/>(Sanctum, validation, policies)"]
    F["Public file storage<br/>(listing pictures)"]
  end
  subgraph Z3["Zone 3: data store (most trusted)"]
    D[("MySQL database<br/>users, listings, orders, wallets")]
  end
  U -->|"1. clicks, typing"| R
  R ==>|"2. HTTPS request + session cookie (boundary A)"| A
  A ==>|"3. SQL through Eloquent, prepared statements (boundary B)"| D
  A -->|"4. save / read pictures"| F
  A ==>|"5. JSON response (boundary A)"| R
```

Trust boundaries:

- **Boundary A**: between the user's device and the API. Everything the browser sends can be forged.
- **Boundary B**: between the API and the database. Only the API may talk to the database, with its own account.

Three data flows that cross a boundary:

1. Login: email and password go from the React app to the API (boundary A). Needs validation, throttling and logging.
2. Create a listing: title, price and picture go from the app to the API (A), then to the database (B). The price is checked on the server.
3. Pay an order: the order id goes to the API (A), which changes the wallet and the order in one transaction (B).

## 4. STRIDE threat table

Risk = likelihood (1 to 3) x impact (1 to 3). Fix the highest first. A risk that is accepted is written down.

| Element | Threat | STRIDE | Planned control | Chapter | Likelihood | Impact | Risk | Decision |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| React app to API | Stolen session cookie used by an attacker | S | HttpOnly, Secure, SameSite cookies; short lifetime | 3 | 2 | 3 | 6 | Fix first |
| Login endpoint | Password guessing and credential stuffing | S | Throttle 5 per minute, strong password rule | 3 | 3 | 3 | 9 | Fix first |
| Laravel API | A user changes the price or the owner in the request | T | Server computes the price; allow-listed fields only | 2, 6 | 3 | 3 | 9 | Fix first |
| Laravel API | A seller denies having sold an item or a buyer denies paying | R | Audit log with user, time, action | 4 | 1 | 2 | 2 | Accept for now, keep the audit log |
| Database | A backup or dump leaks phone numbers | I | Encrypted column, encrypted backups | 4 | 2 | 3 | 6 | Fix first |
| API errors | Stack trace or SQL shown to users | I | Global error handler, `APP_DEBUG=false` | 4 | 2 | 2 | 4 | Plan |
| Search and list endpoints | Millions of requests exhaust the server | D | Rate limiting, pagination caps | 7 | 2 | 2 | 4 | Plan |
| Laravel API | A buyer calls the admin endpoint | E | Policies and role check, deny by default | 3 | 3 | 3 | 9 | Fix first |
| Wallet and orders | The same balance is spent by parallel requests | T | Database transaction with row lock | 6 | 2 | 3 | 6 | Fix first |
| Listing picture from a URL | The server is tricked into calling an internal address | T/I | Allow-list of outbound hosts, no redirects | 7 | 2 | 3 | 6 | Fix first |
| Dependencies | A library with a known vulnerability | T | Dependency scan at every push | 9 | 2 | 2 | 4 | Plan |

## 5. Endpoint inventory (lab step)

Every route is private unless it appears here as public (deny by default).

| Method and path | Access | Purpose |
| --- | --- | --- |
| GET `/api/health` | Public | Health check |
| GET `/api/categories` | Public | List categories |
| GET `/api/listings`, `/api/listings/{id}` | Public | Browse and read listings |
| GET `/api/listings/{id}/comments` | Public | Read comments |
| POST `/register`, POST `/login` | Public | Create account, sign in (throttled in Chapter 3) |
| POST `/logout` | Private | Sign out |
| GET `/api/user` | Private | Current user |
| POST `/api/listings`, PUT and DELETE `/api/listings/{id}` | Private, owner only | Create, change, remove own listing |
| POST `/api/listings/{id}/comments` | Private | Add a comment |
| GET `/api/orders`, `/api/orders/sales` | Private, own data | Own purchases and own sales |
| POST `/api/orders`, POST `/api/orders/{id}/pay` | Private, buyer only | Place and pay an order |
| GET `/api/wallet`, POST `/api/wallet/deposit` | Private, own wallet | Show balance, add money |
| GET `/api/admin/overview` | Private, admin only | Platform statistics |

## 6. Known gaps

None of the gaps listed in Chapter 1 remain open. Open items are tracked in `docs/SECURITY-TESTING.md` (triage table).
Accepted risks: the audit log is kept in the same database as the data it protects (a stronger setup would ship logs to a separate system); the server runs behind the hosting provider's TLS, which is outside this project.

Note: after Chapter 7 every API path is under `/api/v1/` (for example `GET /api/v1/listings`). Only `GET /api/health` is unversioned. The full route table with the three authorisation levels is in `docs/API-AUTHORISATION.md`; the OpenAPI description is `docs/openapi.yaml`.

## 7. Traceability: requirement -> threat -> control -> test or evidence -> OWASP Top 10:2025 -> status

| # | Requirement | Threat (STRIDE) | Control in the project | Test or evidence | OWASP Top 10:2025 | Status |
| --- | --- | --- | --- | --- | --- | --- |
| R1 | Strong, hashed passwords | S | 12+ characters, leaked-password check, bcrypt | `AuthSecurityTest::test_weak_password_is_rejected`; `RegisterRequest` | A07 Authentication Failures | Done |
| R2 | Limit password guessing | S | 5 failures per email+IP in 15 min give a 15-minute lockout, 20 per IP; `throttle:login` | `AuthSecurityTest` (rate limit, lockout, blocked correct password), `ApiSecurityTest::test_login_is_rate_limited`; tables `login_attempts`, `login_lockouts` | A07 Authentication Failures | Done |
| R3 | Deny by default, owner checks | E, I | `auth:sanctum` on all non-public routes, policies, 404 for other people's objects, token abilities, session-only money routes | `ApiSecurityTest::test_every_non_public_route_refuses_a_guest`, `OrderSecurityTest`, `ListingSecurityTest`, `AdminAccessTest`, `TokenAbilityTest`; `docs/API-AUTHORISATION.md` | A01 Broken Access Control | Done |
| R4 | Validate every input, refuse unknown fields | T | Form Requests with allow-listed fields (422 on unknown), upload checks, sort allow-list | `ValidationTest`, `ApiSecurityTest` (mass assignment, validation), `UploadSecurityTest`, `SqlInjectionTest` | A05 Injection; A06 Insecure Design | Done |
| R5 | No script injection | T, I | JSON Resources; React renders text; ESLint bans `dangerouslySetInnerHTML`; CSP; no `{!! !!}` | `Comment.test.jsx`, `ForbiddenFunctionsTest`, `SecurityHeadersTest`; CSP console screenshot | A05 Injection | Done |
| R6 | Safe session cookie | S, I | HttpOnly, Secure, SameSite session cookie, 120-minute lifetime; CSRF token | `ReleaseHardeningTest` (config checks), `php artisan security:check`, `CsrfRoutesTest`, lab `attacker.html` (419) | A02 Security Misconfiguration; A07 Authentication Failures | Done (Secure flag needs HTTPS in production) |
| R7 | Encrypt the phone; sign the pickup code | I, T | `encrypted` cast; HMAC pickup code checked with `hash_equals` | `CryptoAndPickupTest`; database row shows ciphertext | A04 Cryptographic Failures | Done |
| R8 | Generic errors, details only in the log | I | Global exception handler with error id, `APP_DEBUG=false` | `ErrorHandlerTest`, `ApiSecurityTest::test_unexpected_errors_never_leak_internals` | A10 Mishandling of Exceptional Conditions | Done |
| R9 | Atomic wallet operations | T | Transaction + `lockForUpdate`, 409, Idempotency-Key, unique `(order_id, type)` | `PaymentRaceTest`; lab `parallel_pay.php` (10 parallel requests: 1 success, 9 refused); screenshots before/after | A06 Insecure Design | Done |
| R10 | Scan dependencies and secrets at every push | T | CI: `composer audit`, `npm audit`, Semgrep, Gitleaks, Dependabot, SBOM, OSV-Scanner | `ReleaseHardeningTest::test_workflow_files...`; green run in the Actions tab; `sbom-*.json` | A03 Software Supply Chain Failures | Done once the pipeline is green |
| R11 | Server never calls internal addresses | T, I | `SsrfGuard`: https only, public IPs only, pinned address, no redirects, size and type limits | `SsrfGuardTest` | A01 Broken Access Control (SSRF) | Done |
| R12 | API limits and token limits | D, E | `/api/v1`, per-user rate limits, pagination cap, body-size cap, token abilities and 7-day expiry | `ApiHardeningTest`, `TokenAbilityTest`; `docs/openapi.yaml` | A06 Insecure Design; A02 Security Misconfiguration | Done |
| R13 | Security headers | T, I | Security headers middleware, CORS allow-list | `SecurityHeadersTest`; ZAP baseline report | A02 Security Misconfiguration | Done |
| R14 | Record security events; delete old data | R | Audit log of security events; retention pruning | `AuditLogTest`, `ReleaseHardeningTest::test_old_records_are_pruned...`; `audit_logs` table; `DATA-INVENTORY.md` | A09 Security Logging and Alerting Failures | Done |

R1 to R10 are the requirements of Chapter 1. R11 to R14 were added after the work showed they were needed. Evidence that I could not produce while writing the guide (green pipeline run, ZAP report, Larastan output) is marked in `docs/SECURITY-TESTING.md` and must be attached by the author.
