#!/usr/bin/env bash
# Run from the API project root:  bash scripts/security-check.sh
# Runs every check the course asks for. Optional tools are skipped with a warning, never silently.
set -u
FAIL=0
run() { echo; echo "=== $1"; shift; "$@" || { echo "!!! FAILED: $*"; FAIL=1; }; }
have() { command -v "$1" >/dev/null 2>&1; }

run "composer audit (known vulnerable PHP packages)" composer audit
run "PHPStan level 6" vendor/bin/phpstan analyse --memory-limit=1G
run "Tests (php artisan test)" php artisan test

echo; echo "=== Forbidden patterns"
if grep -rnE "unserialize\(|shell_exec\(|[^a-zA-Z_>:]exec\(|passthru\(|proc_open\(|[^a-zA-Z_]eval\(|dd\(|dump\(" app routes bootstrap database; then
  echo "!!! forbidden pattern found"; FAIL=1
else echo "none found"; fi

if have semgrep; then run "Semgrep (custom rules)" semgrep --config .semgrep/rules.yml --error --metrics=off app routes
else echo; echo "--- SKIPPED semgrep (install: pip install semgrep)"; fi

if have gitleaks; then run "Gitleaks (secrets in git history)" gitleaks detect --no-banner
else echo; echo "--- SKIPPED gitleaks (install from https://github.com/gitleaks/gitleaks/releases)"; fi

if [ -d ../campusmarket-web ]; then
  echo; echo "=== Frontend (../campusmarket-web)"
  ( cd ../campusmarket-web && npm audit --audit-level=high && npm run lint && npm test ) || { echo "!!! frontend checks FAILED"; FAIL=1; }
fi

echo
if [ "$FAIL" -eq 0 ]; then echo "ALL CHECKS PASSED"; else echo "SOME CHECKS FAILED"; fi
exit $FAIL
