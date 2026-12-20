<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\IdempotencyKey;
use App\Models\LoginAttempt;
use App\Models\LoginLockout;
use App\Support\SecurityAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ReleaseHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function productionConfig(): void
    {
        config([
            'app.env' => 'production', 'app.debug' => false, 'app.url' => 'https://api.campusmarket.example',
            'app.key' => 'base64:' . base64_encode(random_bytes(32)),
            'session.secure' => true, 'session.http_only' => true, 'session.same_site' => 'lax', 'session.lifetime' => 120,
            'sanctum.expiration' => 10080,
            'database.connections.mysql.username' => 'campus_app',
            'database.connections.mysql.password' => 'a-long-password',
        ]);
    }

    private function failedChecks(): array
    {
        return collect((new SecurityAudit('mysql'))->run())->where('ok', false)->pluck('name')->all();
    }

    public function test_a_hardened_configuration_passes_every_check(): void
    {
        $this->productionConfig();
        $this->assertSame([], $this->failedChecks());
    }

    public function test_each_weak_setting_is_reported(): void
    {
        foreach ([
            ['app.debug', true, 'APP_DEBUG is false'],
            ['app.env', 'local', 'APP_ENV is production'],
            ['session.secure', false, 'Session cookie is Secure'],
            ['session.same_site', 'none', 'Session cookie SameSite is lax or strict'],
            ['database.connections.mysql.username', 'root', 'Database account is not root'],
            ['sanctum.expiration', null, 'API tokens expire'],
            ['app.url', 'http://example.com', 'APP_URL uses https'],
        ] as [$key, $bad, $expected]) {
            $this->productionConfig();
            config([$key => $bad]);
            $this->assertContains($expected, $this->failedChecks(), "$key = " . var_export($bad, true) . ' was not reported');
        }
    }

    public function test_the_artisan_command_exits_with_failure_on_a_weak_configuration(): void
    {
        $this->app->bind(SecurityAudit::class, fn () => new SecurityAudit('mysql'));
        config(['app.debug' => true]);
        $this->assertSame(1, Artisan::call('security:check'));

        $this->productionConfig();
        $this->assertSame(0, Artisan::call('security:check'));
    }

    public function test_old_records_are_pruned_and_recent_ones_kept(): void
    {
        $old = fn ($m, $days) => $m->forceFill(['created_at' => now()->subDays($days)])->save();

        $a1 = LoginAttempt::create(['email_hash' => str_repeat('a', 64), 'ip' => '1.1.1.1', 'successful' => false]);
        $old($a1, 91);
        LoginAttempt::create(['email_hash' => str_repeat('b', 64), 'ip' => '1.1.1.1', 'successful' => false]);

        $l1 = LoginLockout::create(['type' => 'ip', 'identifier' => '1.1.1.1', 'ip' => '1.1.1.1', 'reason' => 'x', 'failed_count' => 20, 'blocked_until' => now()->subDays(40)]);
        $old($l1, 31);

        $g1 = AuditLog::create(['action' => 'old.action']);
        $old($g1, 366);
        AuditLog::create(['action' => 'new.action']);

        $k1 = IdempotencyKey::create(['user_id' => $this->makeUser()->id, 'key' => 'old-key-12345', 'route' => 'r', 'status_code' => 200, 'response' => []]);
        $old($k1, 2);

        Artisan::call('model:prune', ['--model' => [LoginAttempt::class, LoginLockout::class, AuditLog::class, IdempotencyKey::class]]);

        $this->assertSame(1, LoginAttempt::count());
        $this->assertSame(0, LoginLockout::count());
        $this->assertSame(['new.action'], AuditLog::pluck('action')->all());
        $this->assertSame(0, IdempotencyKey::count());
    }

    public function test_security_txt_is_published_and_not_expired(): void
    {
        $file = public_path('.well-known/security.txt');
        $this->assertFileExists($file);

        $text = file_get_contents($file);
        $this->assertStringContainsString('Contact:', $text);
        $this->assertMatchesRegularExpression('/^Expires: (.+)$/m', $text);
        preg_match('/^Expires: (.+)$/m', $text, $m);
        $this->assertTrue(strtotime(trim($m[1])) > time(), 'security.txt has expired - update the Expires line.');
    }

    public function test_workflow_files_pin_permissions_and_never_use_secrets_in_run_lines(): void
    {
        foreach (glob(base_path('.github/workflows/*.yml')) as $file) {
            $yaml = file_get_contents($file);
            $this->assertStringContainsString('permissions:', $yaml, basename($file) . ' must declare permissions');
            $this->assertStringContainsString('contents: read', $yaml, basename($file) . ' must be read-only');
            $this->assertDoesNotMatchRegularExpression('/run:.*\$\{\{\s*secrets\./', $yaml, basename($file) . ' puts a secret on a command line');
        }
        $this->assertNotEmpty(glob(base_path('.github/workflows/*.yml')), 'no workflow files found');
    }
}
