<?php

namespace Tests\Feature;

use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function pendingOrder(): array
    {
        $seller = $this->makeUser();
        $buyer = $this->makeUser([], 200000);
        $listing = $this->makeListing($seller);
        $order = Order::create(['buyer_id' => $buyer->id, 'listing_id' => $listing->id, 'amount' => $listing->price, 'status' => 'pending']);

        return [$seller, $buyer, $listing, $order];
    }

    public function test_stranger_gets_404_and_seller_gets_403_when_paying_someone_elses_order(): void
    {
        [$seller, , , $order] = $this->pendingOrder();
        $stranger = $this->makeUser([], 500000);

        $this->actingAs($stranger)->postJson("/api/v1/orders/{$order->id}/pay")->assertStatus(404);
        $this->actingAs($seller)->postJson("/api/v1/orders/{$order->id}/pay")->assertStatus(403);
        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_buyer_can_pay_his_own_order(): void
    {
        [, $buyer, $listing, $order] = $this->pendingOrder();

        $this->actingAs($buyer)->postJson("/api/v1/orders/{$order->id}/pay")->assertOk();

        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame('sold', $listing->fresh()->status);
    }

    public function test_user_cannot_order_his_own_item(): void
    {
        $seller = $this->makeUser();
        $listing = $this->makeListing($seller);

        $this->actingAs($seller)->postJson('/api/v1/orders', ['listing_id' => $listing->id])->assertStatus(422);
    }

    public function test_guest_cannot_see_orders(): void
    {
        $this->getJson('/api/v1/orders')->assertStatus(401);
    }
}
