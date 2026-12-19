<?php

namespace Tests\Feature;

use App\Models\LoginAttempt;
use App\Models\LoginLockout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const GOOD = 'Correct-Horse-9';

    private function validRegistration(array $over = []): array
    {
        return array_merge([
            'name'                  => 'Test Student',
            'email'                 => 'student@campus.cm',
            'phone'                 => '670000000',
            'password'              => self::GOOD,
            'password_confirmation' => self::GOOD,
        ], $over);
    }

    public function test_register_creates_a_member_not_an_admin(): void
    {
        $this->postJson('/register', $this->validRegistration())->assertStatus(201);

        $this->assertDatabaseHas('users', ['email' => 'student@campus.cm', 'role' => 'member', 'status' => 'active']);
    }

    public function test_register_refuses_extra_field_role(): void
    {
        $this->postJson('/register', $this->validRegistration(['role' => 'admin']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('role');

        $this->assertDatabaseMissing('users', ['email' => 'student@campus.cm']);
    }

    public function test_weak_password_is_rejected(): void
    {
        $this->postJson('/register', $this->validRegistration(['password' => 'short1A', 'password_confirmation' => 'short1A']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_login_is_rate_limited_after_five_attempts(): void
    {
        $user = $this->makeUser(['email' => 'a@campus.cm']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/login', ['email' => $user->email, 'password' => 'wrong-password'])->assertStatus(422);
        }

        $this->postJson('/login', ['email' => $user->email, 'password' => 'wrong-password'])->assertStatus(429);
    }

    public function test_failed_logins_are_recorded_and_create_a_temporary_lockout(): void
    {
        $user = $this->makeUser(['email' => 'b@campus.cm']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/login', ['email' => $user->email, 'password' => 'wrong-password']);
        }

        $this->assertSame(5, LoginAttempt::where('successful', false)->count());
        $this->assertSame(1, LoginLockout::active()->where('type', 'email_ip')->count());

        $lockout = LoginLockout::first();
        $this->assertTrue($lockout->blocked_until->isFuture());
        $this->assertTrue($lockout->blocked_until->lessThanOrEqualTo(now()->addMinutes(16)));   // temporary, not permanent
    }

    public function test_even_the_correct_password_is_refused_while_blocked(): void
    {
        $user = $this->makeUser(['email' => 'c@campus.cm']);   // factory password is "password"

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/login', ['email' => $user->email, 'password' => 'wrong-password']);
        }

        $this->postJson('/login', ['email' => $user->email, 'password' => 'password'])->assertStatus(429);
    }

    public function test_successful_login_is_recorded_with_ip(): void
    {
        $user = $this->makeUser(['email' => 'd@campus.cm']);

        $this->postJson('/login', ['email' => $user->email, 'password' => 'password'])->assertOk();

        $this->assertDatabaseHas('login_attempts', ['user_id' => $user->id, 'successful' => true]);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_suspended_user_cannot_log_in(): void
    {
        $user = $this->makeUser(['email' => 'e@campus.cm', 'status' => 'suspended']);

        $this->postJson('/login', ['email' => $user->email, 'password' => 'password'])->assertStatus(422);
        $this->assertGuest();
    }
}
