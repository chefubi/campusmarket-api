## What does this change?

<!-- One or two sentences. -->

## Security checklist (tick every line or write "n/a" and why)

- [ ] No secrets, passwords or tokens in the code or in test data
- [ ] Every new route has authentication, a policy/ability check and a rate limit
- [ ] Every new input goes through a Form Request (types, ranges, unknown fields refused)
- [ ] No raw SQL built from user input; no `unserialize`, `exec`, `eval`, `dangerouslySetInnerHTML`
- [ ] Errors do not leak internals (no stack traces, SQL or file paths)
- [ ] Sensitive actions are written to the audit log
- [ ] New dependencies were checked (`composer audit` / `npm audit`) and are really needed
- [ ] I added or updated a test that fails without this change
- [ ] `scripts/security-check` passes locally

## How was it tested?

<!-- Commands you ran and what you saw. -->
