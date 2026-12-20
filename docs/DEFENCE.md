# Oral defence plan - 15 minutes

| Minutes | What | Show |
|---|---|---|
| 0-2 | The app and its data: what is valuable (money, phone numbers, accounts) | `SECURITY.md` section 1, data-flow diagram |
| 2-5 | Threat model: three highest risks and the control for each | STRIDE table (login guessing 9, price tampering 9, privilege escalation 9) |
| 5-10 | **Live attack on my own app** (below) | terminal + browser |
| 10-12 | Pipeline: a failing check blocks a merge | GitHub Actions, branch protection, Dependabot PR |
| 12-14 | Residual risk and what I would do next | triage table, accepted risks |
| 14-15 | Questions | |

## Live attack 1 - race condition (the strongest demo)

Since Chapter 7 the pay route accepts only the browser session (not tokens), so the 20-parallel-requests lab script
(`lab/parallel_pay.php`, Chapter 6) works on the Chapter 6 code only. For the defence use the regression test instead:

1. Show the lab result you saved during Chapter 6 (screenshot: before = several 200, after = one 200 and nine 409).
2. Live, in a **separate copy** of the project (never in your real one): in `OrderController::pay()` delete the block
   `// 3. Check AGAIN ...` (the `if ($locked->status !== 'pending') { abort(409 ...) }`). Run
   `php artisan test --filter=PaymentRaceTest` -> red: a second payment is attempted and the test catches it.
3. Put the block back -> green. Say: "every fix has a test that fails without it".

## Live attack 2 - forged cross-site request

Open `lab/attacker.html` (served on port 8081) while logged in on the app: the browser sends the forged POST, the API answers 419. Show the same request without the cookie: 401.

## Live attack 3 - stolen token with limited power

Create a token with `/api/v1/mobile/token`, call `POST /api/v1/wallet/deposit` with it: 403 (session-only route). `GET /api/v1/orders` works. Revoke with `DELETE /api/v1/mobile/token`, repeat: 401.

## Questions to prepare

- Why 404 and not 403 for another user's order? (do not reveal that it exists)
- Why a temporary lockout instead of a permanent ban? (an attacker could lock out any victim for ever)
- Why `lockForUpdate` and an idempotency key - are both needed? (lock: one at a time; key: a retry of the same click is not a second payment)
- What is the weakest part of the project today? (be honest: e.g. logs in the same database, no WAF, not penetration tested by a third party)
