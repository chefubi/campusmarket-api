# Release checklist - CampusMarket

Tick every line in the pull request that prepares a release. `php artisan security:check` proves the configuration lines.

## Configuration (`.env` on the server)
- [ ] `APP_ENV=production`, `APP_DEBUG=false`, a new `APP_KEY` (never reuse the development key)
- [ ] `APP_URL=https://...`, `SESSION_SECURE_COOKIE=true`, `SESSION_SAME_SITE=lax`, `SESSION_LIFETIME=120` or less
- [ ] `SANCTUM_STATEFUL_DOMAINS` lists only the real front-end domain; CORS allows only that origin
- [ ] The database account is `campus_app` (SELECT/INSERT/UPDATE/DELETE only), not `root`; password is long and random
- [ ] `php artisan security:check` exits with 0
- [ ] `config:cache`, `route:cache`, `event:cache` run (`php artisan optimize`)

## Web server
- [ ] HTTPS only; HTTP redirects to HTTPS; HSTS header present (`SecurityHeaders` adds it on HTTPS)
- [ ] Headers on API and front end: CSP, X-Content-Type-Options, X-Frame-Options or frame-ancestors, Referrer-Policy
- [ ] Only `public/` is served; `.env`, `storage/`, `vendor/` not reachable (try `/.env` - must be 404/403)
- [ ] Directory listing off; upload folder cannot execute PHP

## Front end
- [ ] `npm run build` with `build.sourcemap: false` (already in `vite.config.js`)
- [ ] No secret in any `VITE_*` variable (everything in `VITE_*` is public)

## Quality gates
- [ ] CI is green: tests, PHPStan, Semgrep, Gitleaks, `composer audit`, `npm audit`
- [ ] No open Critical or High finding in `SECURITY-TESTING.md`
- [ ] SBOMs regenerated and attached to the release (`sbom-backend.json`, `sbom-frontend.json`)
- [ ] `docs/SECURITY.md` traceability table is up to date
- [ ] `/.well-known/security.txt` has a future `Expires` date

## Patching policy

| Severity | Fix within |
|---|---|
| Critical (exploited or remote takeover, money loss) | 48 hours |
| High | 7 days |
| Medium | 30 days |
| Low | next release |

Dependabot pull requests are reviewed weekly; a security update is merged as soon as CI is green.
