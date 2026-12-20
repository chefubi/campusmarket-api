<?php

namespace Tests\Feature;

use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Chapter 8 - one test class that treats the whole API as an attacker would.
 */
class ApiSecurityTest extends TestCase
{
    use RefreshDatabase;

    // Routes that are public ON PURPOSE. Anything new that is not here must require a login.
    private const PUBLIC_ROUTES = [
        'GET api/v1/categories',
        'GET api/v1/listings',
        'GET api/v1/listings/{listing}',
        'GET api/v1/listings/{listing}/comments',
        'POST api/v1/mobile/token',
    ];

    /** @return array<string, array{0:string,1:string}> every non-public API route as ["GET api/v1/x" => [method, url]] */
    private function protectedRoutes(): array
    {
        $cases = [];
        foreach (Route::getRoutes() as $route) {
            /** @var LaravelRoute $route */
            if (! str_starts_with($route->uri(), 'api/v1/')) {
                continue;
            }
            foreach ($route->methods() as $method) {
                if (in_array($method, ['HEAD', 'OPTIONS'], true)) {
                    continue;
                }
                $key = $method . ' ' . $route->uri();
                if (in_array($key, self::PUBLIC_ROUTES, true)) {
                    continue;
                }
                $cases[$key] = [$method, '/' . preg_replace('/\{[^}]+\}/', '1', $route->uri())];
            }
        }

        return $cases;
    }

    public function test_every_non_public_route_refuses_a_guest(): void
    {
        $cases = $this->protectedRoutes();
        $this->assertGreaterThan(15, count($cases), 'The route inventory looks empty - the test would prove nothing.');

        $failures = [];
        foreach ($cases as $name => [$method, $url]) {
            $status = $this->json($method, $url)->getStatusCode();
            if ($status !== 401) {
                $failures[] = "$name answered $status instead of 401";
            }
        }

        $this->assertSame([], $failures, implode("\n", $failures));
    }

    public function test_object_level_access_stranger_cannot_read_or_touch_an_order(): void
    {
        $seller = $this->makeUser();
        $buyer = $this->makeUser([], 200000);
        $stranger = $this->makeUser([], 200000);
        $listing = $this->makeListing($seller);
        $order = Order::create(['buyer_id' => $buyer->id, 'listing_id' => $listing->id, 'amount' => $listing->price, 'status' => 'pending']);

        $this->actingAs($stranger)->getJson("/api/v1/orders/{$order->id}")->assertStatus(404);
        $this->actingAs($stranger)->postJson("/api/v1/orders/{$order->id}/pay")->assertStatus(404);
        $this->actingAs($stranger)->postJson("/api/v1/orders/{$order->id}/pickup", ['code' => '000000'])->assertStatus(404);
    }

    public function test_mass_assignment_cannot_change_role_status_or_owner(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->patchJson('/api/v1/me', ['name' => 'Eve', 'role' => 'admin'])->assertStatus(422);
        $this->actingAs($user)->patchJson('/api/v1/me', ['status' => 'active', 'wallet_id' => 1])->assertStatus(422);
        $this->assertSame('member', $user->fresh()->role);

        $category = $this->makeCategory();
        $payload = $this->listingPayload($category->id, ['user_id' => 999, 'status' => 'sold']);
        $this->actingAs($user)->postJson('/api/v1/listings', $payload)->assertStatus(422);
        $this->assertDatabaseCount('listings', 0);
    }

    public function test_input_validation_rejects_bad_types_and_ranges(): void
    {
        $user = $this->makeUser();
        $category = $this->makeCategory();

        foreach ([
            ['price' => -5],
            ['price' => 'free'],
            ['price' => 99999999],
            ['title' => ''],
            ['title' => str_repeat('a', 500)],
            ['category_id' => 9999],
            ['title' => ['array']],
        ] as $bad) {
            $this->actingAs($user)
                ->postJson('/api/v1/listings', $this->listingPayload($category->id, $bad))
                ->assertStatus(422);
        }
    }

    public function test_wallet_cannot_be_driven_negative_or_given_junk_amounts(): void
    {
        $user = $this->makeUser([], 1000);

        foreach ([-500, 0, 'abc', 1.5, 99999999999] as $amount) {
            $this->actingAs($user)->postJson('/api/v1/wallet/deposit', ['amount' => $amount])->assertStatus(422);
        }

        $this->assertSame(1000, (int) $user->wallet->fresh()->balance);
    }

    public function test_unexpected_errors_never_leak_internals(): void
    {
        Route::get('/api/v1/boom8', fn () => throw new \RuntimeException('DB_PASSWORD=secret at C:\\xampp'));

        $this->getJson('/api/v1/boom8')
            ->assertStatus(500)
            ->assertDontSee('DB_PASSWORD')
            ->assertDontSee('xampp')
            ->assertJsonMissingPath('trace');
    }

    public function test_login_is_rate_limited(): void
    {
        $this->makeUser(['email' => 'rate@campus.cm']);

        $codes = [];
        for ($i = 0; $i < 12; $i++) {
            $codes[] = $this->postJson('/api/v1/mobile/token', [
                'email' => 'rate@campus.cm', 'password' => 'wrong-password', 'device_name' => 'test',
            ])->getStatusCode();
        }

        $this->assertContains(429, $codes, 'Repeated bad logins must end in 429 (limiter) or lockout.');
        $this->assertNotContains(200, $codes);
        $this->assertNotContains(201, $codes);
    }
}
