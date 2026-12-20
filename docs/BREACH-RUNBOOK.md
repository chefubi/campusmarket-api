# Breach runbook - one page

**Trigger:** a leaked secret, an unknown admin action, data seen by the wrong person, suspicious audit-log entries, a report to `security.txt`.

| Step | Time | What to do | Who |
|---|---|---|---|
| 1. Detect and confirm | 0-1 h | Note the time and who reported it. Read `audit_logs` and `login_attempts` for the period. Do not delete anything. | on-call (author) |
| 2. Contain | 1-4 h | Rotate the exposed secret (`APP_KEY` rotation re-encrypts phone numbers - plan it; DB password; API tokens: `DELETE FROM personal_access_tokens`). Suspend suspicious users (`PATCH /admin/users/{id}/status`). Put the site in maintenance (`php artisan down`) if the damage continues. | author |
| 3. Assess | 4-24 h | Which tables, how many users, which fields (see `DATA-INVENTORY.md`)? Was the phone number readable? Money affected (compare `wallet_transactions` to balances)? | author |
| 4. Notify | within 72 h of awareness (GDPR rule; check the Cameroon authority's deadline) | Tell the data-protection authority if personal data was exposed and tell the affected users: what happened, which data, what they should do (change password), who to contact. | owner |
| 5. Recover | 1-3 days | Patch the cause, add a regression test, restore from a clean backup if needed, `php artisan up`. | author |
| 6. Learn | within 1 week | Write what happened, why, what changed; update `SECURITY.md` and the STRIDE table. | author |

Contacts: owner (name, phone) - hosting provider support - supervisor. Fill in before you need it.
