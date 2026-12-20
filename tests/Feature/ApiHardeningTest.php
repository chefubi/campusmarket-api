<?php

namespace Tests\Feature;

use App\Http\Middleware\LimitRequestSize;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

// Chapter 7: the five attacks of the lab ("be the mobile client") as automatic tests.
class ApiHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_per_page_is_capped_and_validated(): void
    {
        $seller = $this->makeUser();
        $category = $this->makeCategory();
        foreach (range(1, 3) as $i) {
            $this->makeListing($seller, ['category_id' => $category->id, 'title' => "Item {$i}"]);
        }

        $this->getJson('/api/v1/listings?per_page=100000')->assertOk()->assertJsonPath('per_page', 100);
        $this->getJson('/api/v1/listings?per_page=0')->assertOk()->assertJsonPath('per_page', 1);
        $this->getJson('/api/v1/listings')->assertOk()->assertJsonPath('per_page', 12);
        $this->getJson('/api/v1/listings?per_page=abc')->assertStatus(422)->assertJsonValidationErrors('per_page');
    }

    public function test_order_lists_are_limited_too(): void
    {
        $buyer = $this->makeUser();
        $seller = $this->makeUser();
        foreach (range(1, 3) as $i) {
            $listing = $this->makeListing($seller);
            Order::create(['buyer_id' => $buyer->id, 'listing_id' => $listing->id, 'amount' => 100, 'status' => 'pending']);
        }

        $this->actingAs($buyer)->getJson('/api/v1/orders?per_page=2')->assertOk()->assertJsonCount(2);
        $this->actingAs($buyer)->getJson('/api/v1/orders?per_page=100000')->assertOk()->assertJsonCount(3);   // capped at 100, only 3 exist
    }

    public function test_the_old_unversioned_routes_are_gone_but_health_stays(): void
    {
        $this->getJson('/api/listings')->assertStatus(404);
        $this->getJson('/api/orders')->assertStatus(404);
        $this->getJson('/api/health')->assertOk();
    }

    public function test_public_routes_are_rate_limited_per_address(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/v1/categories')->assertOk();
        }

        $this->getJson('/api/v1/categories')->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_a_body_larger_than_three_megabytes_is_refused(): void
    {
        $middleware = new LimitRequestSize();
        $big = Request::create('/api/v1/listings', 'POST', [], [], [], ['CONTENT_LENGTH' => 5 * 1024 * 1024]);
        $small = Request::create('/api/v1/listings', 'POST', [], [], [], ['CONTENT_LENGTH' => 1000]);

        $this->assertSame(413, $middleware->handle($big, fn () => response('ok'))->getStatusCode());
        $this->assertSame(200, $middleware->handle($small, fn () => response('ok'))->getStatusCode());
    }

    public function test_buyer_and_seller_can_read_an_order_but_a_stranger_gets_404(): void
    {
        $seller = $this->makeUser();
        $buyer = $this->makeUser();
        $stranger = $this->makeUser();
        $listing = $this->makeListing($seller);
        $order = Order::create(['buyer_id' => $buyer->id, 'listing_id' => $listing->id, 'amount' => 100, 'status' => 'pending']);

        $this->actingAs($buyer)->getJson("/api/v1/orders/{$order->id}")->assertOk();
        $this->actingAs($seller)->getJson("/api/v1/orders/{$order->id}")->assertOk();
        $this->actingAs($stranger)->getJson("/api/v1/orders/{$order->id}")->assertStatus(404);
    }

    public function test_profile_update_changes_only_name_and_phone(): void
    {
        $user = $this->makeUser(['role' => 'member']);

        $this->actingAs($user)->patchJson('/api/v1/me', ['name' => 'Aicha Nkeng', 'phone' => '670 000 111'])
            ->assertOk()->assertJsonPath('name', 'Aicha Nkeng')->assertJsonPath('phone', '670000111');

        $this->actingAs($user)->patchJson('/api/v1/me', ['name' => 'Aicha', 'role' => 'admin'])
            ->assertStatus(422)->assertJsonValidationErrors('role');
        $this->actingAs($user)->patchJson('/api/v1/me', ['email' => 'new@campus.cm', 'status' => 'active'])->assertStatus(422);
        $this->actingAs($user)->patchJson('/api/v1/me', ['phone' => '123'])->assertStatus(422)->assertJsonValidationErrors('phone');

        $this->assertSame('member', $user->fresh()->role);
    }
}
