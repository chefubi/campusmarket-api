<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Support\Audit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_and_successful_logins_are_audited_without_the_raw_email(): void
    {
        $user = $this->makeUser(['email' => 'audit@campus.cm']);

        $this->postJson('/login', ['email' => 'audit@campus.cm', 'password' => 'wrong-password']);
        $this->postJson('/login', ['email' => 'audit@campus.cm', 'password' => 'password'])->assertOk();

        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login_failed']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login', 'user_id' => $user->id]);

        $dump = json_encode(AuditLog::all()->toArray());
        $this->assertStringNotContainsString('audit@campus.cm', $dump);
        $this->assertStringNotContainsString('wrong-password', $dump);
    }

    public function test_listing_create_and_delete_are_audited(): void
    {
        $user = $this->makeUser();
        $category = $this->makeCategory();

        $id = $this->actingAs($user)->postJson('/api/v1/listings', $this->listingPayload($category->id))
            ->assertStatus(201)->json('id');
        $this->actingAs($user)->deleteJson("/api/v1/listings/{$id}")->assertStatus(204);

        $this->assertDatabaseHas('audit_logs', ['action' => 'listing.created', 'user_id' => $user->id, 'subject_id' => $id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'listing.deleted', 'user_id' => $user->id, 'subject_id' => $id]);
    }

    public function test_permission_change_and_deposit_are_audited(): void
    {
        $admin = $this->makeUser(['role' => 'admin']);
        $member = $this->makeUser([], 0);

        $this->actingAs($admin)->patchJson("/api/v1/admin/users/{$member->id}/role", ['role' => 'admin'])->assertOk();
        $this->actingAs($member)->postJson('/api/v1/wallet/deposit', ['amount' => 5000])->assertOk();

        $this->assertDatabaseHas('audit_logs', ['action' => 'user.role_changed', 'user_id' => $admin->id, 'subject_id' => $member->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'wallet.deposit', 'user_id' => $member->id]);
    }

    public function test_sensitive_keys_never_reach_the_audit_table(): void
    {
        $clean = Audit::clean([
            'password' => 'x', 'phone' => '670000000', 'pickup_code' => 'AAAA', 'api_token' => 't',
            'amount' => 5, 'email' => 'someone@campus.cm',
        ]);

        $this->assertSame(['amount', 'email_hash'], array_keys($clean));
    }
}
