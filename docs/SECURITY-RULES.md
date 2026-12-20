# CampusMarket security rules (coding standard)

Course: CYCP5107 Secure Programming. Author: Chefubi Samuel.

## 1. Rules every developer follows

| # | Rule | How it is enforced |
|---|------|--------------------|
| 1 | Every state-changing endpoint uses a Form Request that extends `StrictFormRequest` | Code review; `ListingSecurityTest` |
| 2 | Unknown fields are rejected (`is_admin`, `role`, ...), never silently accepted | `StrictFormRequest::after()` |
| 3 | Controllers use `$request->validated()`, never `$request->all()` | Code review; grep |
| 4 | Every model leaves the API through a Resource (allow-list of fields) | `app/Http/Resources/*` |
| 5 | No password, token, phone of others, or secret in any response | Resources + tests |
| 6 | React never uses `dangerouslySetInnerHTML` | ESLint rule (`lint:security`) |
| 7 | Query-string parameters are validated like body fields | `ListingController::index` |
| 8 | Prices and ownership come from the server, never from the client | `OrderController::store` |

## 2. Tools

| Tool | Purpose | Command |
|------|---------|---------|
| Pint | PHP code style | `./vendor/bin/pint` |
| Larastan (PHPStan level 5) | Finds bugs and unsafe types in PHP | `./vendor/bin/phpstan analyse --memory-limit=1G` |
| ESLint + eslint-plugin-security | Unsafe patterns in React | `npm run lint:security` |
| oxlint (already installed) | Fast general lint | `npm run lint` |

## 3. Messages found by the tools (fill in with YOUR real output)

| Tool | Message | File:line | Decision (fixed / accepted) and why |
|------|---------|-----------|--------------------------------------|
| Larastan | _paste message 1_ | | |
| Larastan | _paste message 2_ | | |
| ESLint | _paste message 3_ | | |
