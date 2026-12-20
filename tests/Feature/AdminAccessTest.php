<?php

namespace Tests\Feature;

use App\Models\LoginLockout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_gets_401_and_member_gets_403_on_admin_routes(): void
    {
        $member = $this->makeUser();

        $this->getJson('/api/v1/admin/overview')->assertStatus(401);
        $this->actingAs($member)->getJson('/api/v1/admin/overview')->assertStatus(403);
        $this->actingAs($member)->getJson('/api/v1/admin/security')->assertStatus(403);
    }

    public function test_admin_can_open_overview_and_security(): void
    {
        $admin = $this->makeUser(['role' => 'admin']);

        $this->actingAs($admin)->getJson('/api/v1/admin/overview')->assertOk()->assertJsonStructure(['counts', 'users']);
        $this->actingAs($admin)->getJson('/api/v1/admin/security')->assertOk()->assertJsonStructure(['lockouts', 'attempts']);
    }

    public function test_member_cannot_change_roles_and_admin_cannot_change_own_role(): void
    {
        $admin = $this->makeUser(['role' => 'admin']);
        $member = $this->makeUser();

        $this->actingAs($member)->patchJson("/api/v1/admin/users/{$admin->id}/role", ['role' => 'member'])->assertStatus(403);
        $this->actingAs($admin)->patchJson("/api/v1/admin/users/{$admin->id}/role", ['role' => 'member'])->assertStatus(403);
        $this->actingAs($admin)->patchJson("/api/v1/admin/users/{$member->id}/role", ['role' => 'admin'])->assertOk();
        $this->assertSame('admin', $member->fresh()->role);
    }

    public function test_role_endpoint_refuses_unknown_values(): void
    {
        $admin = $this->makeUser(['role' => 'admin']);
        $member = $this->makeUser();

        $this->actingAs($admin)->patchJson("/api/v1/admin/users/{$member->id}/role", ['role' => 'superuser'])->assertStatus(422);
    }

    public function test_suspending_a_user_deletes_his_sessions(): void
    {
        $admin = $this->makeUser(['role' => 'admin']);
        $member = $this->makeUser();
        DB::table('sessions')->insert([
            'id' => 'abc123', 'user_id' => $member->id, 'ip_address' => '127.0.0.1',
            'user_agent' => 'test', 'payload' => '', 'last_activity' => time(),
        ]);

        $this->actingAs($admin)->patchJson("/api/v1/admin/users/{$member->id}/status", ['status' => 'suspended'])->assertOk();

        $this->assertSame('suspended', $member->fresh()->status);
        $this->assertDatabaseMissing('sessions', ['id' => 'abc123']);
    }

    public function test_admin_can_release_a_lockout(): void
    {
        $admin = $this->makeUser(['role' => 'admin']);
        $lockout = LoginLockout::create([
            'type' => 'ip', 'identifier' => '10.0.0.1', 'ip' => '10.0.0.1', 'reason' => 'test',
            'failed_count' => 20, 'blocked_until' => now()->addMinutes(10),
        ]);

        $this->actingAs($admin)->deleteJson("/api/v1/admin/lockouts/{$lockout->id}")->assertStatus(204);

        $this->assertSame(0, LoginLockout::active()->count());
    }
}
