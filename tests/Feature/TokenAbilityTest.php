<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Chapter 7.3: API tokens with abilities (mobile client).
class TokenAbilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_token_is_issued_for_correct_credentials_and_expires(): void
    {
        $user = $this->makeUser(['email' => 'mobile@campus.cm']);   // factory password: "password"

        $response = $this->postJson('/api/v1/mobile/token', ['email' => $user->email, 'password' => 'password', 'device_name' => 'Pixel 8'])
            ->assertStatus(201)
            ->assertJsonStructure(['token', 'abilities', 'expires_at']);

        $this->assertSame(['listings:read', 'orders:read', 'orders:create'], $response->json('abilities'));
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertNotNull($user->tokens()->first()->expires_at);
        $this->assertNotSame($response->json('token'), $user->tokens()->first()->token);   // only a hash is stored
    }

    public function test_wrong_password_unknown_email_and_suspended_user_get_the_same_refusal(): void
    {
        $user = $this->makeUser(['email' => 'a@campus.cm']);
        $suspended = $this->makeUser(['email' => 'b@campus.cm', 'status' => 'suspended']);

        foreach ([[$user->email, 'wrong'], ['nobody@campus.cm', 'password'], [$suspended->email, 'password']] as [$email, $password]) {
            $this->postJson('/api/v1/mobile/token', ['email' => $email, 'password' => $password, 'device_name' => 'Pixel'])
                ->assertStatus(422)->assertJsonPath('message', 'Invalid credentials');
        }
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_the_token_route_refuses_unknown_fields(): void
    {
        $user = $this->makeUser();

        $this->postJson('/api/v1/mobile/token', ['email' => $user->email, 'password' => 'password', 'device_name' => 'Pixel', 'abilities' => ['*']])
            ->assertStatus(422)->assertJsonValidationErrors('abilities');
    }

    public function test_a_token_without_the_ability_gets_403(): void
    {
        $user = $this->makeUser();
        $listing = $this->makeListing($this->makeUser());

        Sanctum::actingAs($user, ['orders:read']);   // no orders:create
        $this->postJson('/api/v1/orders', ['listing_id' => $listing->id])->assertStatus(403);
    }

    public function test_a_token_with_the_ability_can_create_an_order(): void
    {
        $user = $this->makeUser();
        $listing = $this->makeListing($this->makeUser());

        Sanctum::actingAs($user, ['orders:create']);
        $this->postJson('/api/v1/orders', ['listing_id' => $listing->id])->assertStatus(201);
    }

    public function test_a_token_can_never_reach_session_only_routes_even_for_an_admin(): void
    {
        $admin = $this->makeUser(['role' => 'admin'], 1000);

        Sanctum::actingAs($admin, ['*']);   // every ability
        $this->postJson('/api/v1/wallet/deposit', ['amount' => 500])->assertStatus(403);
        $this->getJson('/api/v1/admin/overview')->assertStatus(403);
        $this->patchJson('/api/v1/me', ['name' => 'Hacker'])->assertStatus(403);
    }

    public function test_a_browser_login_passes_the_ability_checks(): void
    {
        $user = $this->makeUser();
        $listing = $this->makeListing($this->makeUser());

        $this->actingAs($user)->postJson('/api/v1/orders', ['listing_id' => $listing->id])->assertStatus(201);
    }

    public function test_real_bearer_token_works_and_stops_working_after_revocation(): void
    {
        $user = $this->makeUser(['email' => 'real@campus.cm']);
        $token = $this->postJson('/api/v1/mobile/token', ['email' => $user->email, 'password' => 'password', 'device_name' => 'Pixel'])
            ->assertStatus(201)->json('token');

        $this->withHeader('Authorization', 'Bearer ' . $token)->getJson('/api/v1/orders')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $token)->deleteJson('/api/v1/mobile/token')->assertStatus(204);

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $token)->getJson('/api/v1/orders')->assertStatus(401);
    }
}
