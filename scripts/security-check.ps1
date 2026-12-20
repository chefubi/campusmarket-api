# Run from the API project root in PowerShell:  powershell -ExecutionPolicy Bypass -File scripts\security-check.ps1
$fail = $false
function Step($name, [scriptblock]$cmd) {
    Write-Host "`n=== $name"
    & $cmd
    if ($LASTEXITCODE -ne 0) { Write-Host "!!! FAILED: $name" -ForegroundColor Red; $script:fail = $true }
}

Step 'composer audit'  { composer audit }
Step 'PHPStan level 6' { php vendor/bin/phpstan analyse --memory-limit=1G }
Step 'Tests'           { php artisan test }

Write-Host "`n=== Forbidden patterns"
$hits = Get-ChildItem app, routes, bootstrap, database -Recurse -Filter *.php |
    Select-String -Pattern 'unserialize\(|shell_exec\(|passthru\(|proc_open\(|\beval\(|\bdd\(|\bdump\('
if ($hits) { $hits | ForEach-Object { $_.ToString() }; Write-Host '!!! forbidden pattern found' -ForegroundColor Red; $fail = $true } else { Write-Host 'none found' }

if (Get-Command semgrep -ErrorAction SilentlyContinue) { Step 'Semgrep' { semgrep --config .semgrep/rules.yml --error --metrics=off app routes } }
else { Write-Host "`n--- SKIPPED semgrep (needs Python: pip install semgrep; works best in Kali/WSL)" }

if (Get-Command gitleaks -ErrorAction SilentlyContinue) { Step 'Gitleaks' { gitleaks detect --no-banner } }
else { Write-Host "`n--- SKIPPED gitleaks (not installed)" }

if (Test-Path ..\campusmarket-web) {
    Push-Location ..\campusmarket-web
    Step 'npm audit'  { npm audit --audit-level=high }
    Step 'ESLint'     { npm run lint }
    Step 'Vitest'     { npm test }
    Pop-Location
}

if ($fail) { Write-Host "`nSOME CHECKS FAILED" -ForegroundColor Red; exit 1 } else { Write-Host "`nALL CHECKS PASSED" -ForegroundColor Green }
