# Personal data inventory - CampusMarket

Law that applies: Cameroon Law No. 2024/017 on personal data protection and Law No. 2010/012 on cybersecurity and cybercriminality. If the platform serves people in the EU, the GDPR applies as well. This table is a student's working summary, not legal advice.

| Field | Table | Purpose | Legal basis | Retention | Protection |
|---|---|---|---|---|---|
| name | users | show who sells / buys | contract (the service) | while the account exists | access control; shown only to logged-in users where needed |
| email | users | login, account recovery | contract | while the account exists | unique index, never in public responses; Resource hides it |
| password hash | users | authentication | contract / security | while the account exists | bcrypt, never returned, never logged |
| phone | users | seller-buyer contact for pickup | consent (optional field) | while the account exists | encrypted column (`encrypted` cast), hidden in Resources |
| role, status | users | authorisation | legitimate interest (security) | while the account exists | only an admin can change; audited |
| listings, comments | listings, comments | the marketplace | contract | until deleted by the owner | validated; output as text |
| orders, wallet balance, wallet transactions | orders, wallets, wallet_transactions | payment record | contract + legal duty (accounting) | 5 years (assumption; confirm with your lecturer) | transactions, row locks, unique index per order and type |
| login attempts (hash of email, IP, user agent, time) | login_attempts | stop password guessing | legitimate interest (security) | **90 days**, then deleted automatically | email stored as keyed hash |
| login lockouts | login_lockouts | record temporary blocks | legitimate interest | **30 days** | admin-only view |
| audit log (action, user, IP, time, small context) | audit_logs | accountability, investigation | legitimate interest / legal duty | **365 days** | no passwords, tokens or phone in `context` |
| idempotency keys | idempotency_keys | stop double payment | contract | **1 day** | per user |

## Retention rule implemented (one is required)

`prunable()` in `LoginAttempt`, `LoginLockout`, `AuditLog` and `IdempotencyKey`; `php artisan model:prune` runs daily from `routes/console.php`. Tested in `ReleaseHardeningTest::test_old_records_are_pruned_and_recent_ones_kept`.

## Rights of the person (summary)

Access, correction, deletion, objection. Operational answer: a user can read his data through `GET /api/v1/user`; deletion is done by an administrator on request (anonymise the user row, keep order and wallet records that the law requires). An automatic export/delete endpoint is optional future work.
