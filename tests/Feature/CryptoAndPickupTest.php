<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Support\PickupCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CryptoAndPickupTest extends TestCase
{
    use RefreshDatabase;

    private function paidOrder(): array
    {
        $seller = $this->makeUser();
        $buyer = $this->makeUser();
        $listing = $this->makeListing($seller, ['status' => 'sold']);
        $order = Order::create(['buyer_id' => $buyer->id, 'listing_id' => $listing->id, 'amount' => $listing->price, 'status' => 'paid']);

        return [$seller, $buyer, $order];
    }

    public function test_phone_is_encrypted_in_the_database_but_readable_through_the_model(): void
    {
        $user = $this->makeUser(['phone' => '670000000']);

        $raw = DB::table('users')->where('id', $user->id)->value('phone');

        $this->assertNotSame('670000000', $raw);
        $this->assertStringNotContainsString('670000000', $raw);
        $this->assertSame('670000000', $user->fresh()->phone);
    }

    public function test_buyer_sees_the_pickup_code_and_the_seller_does_not(): void
    {
        [$seller, $buyer, $order] = $this->paidOrder();

        $this->actingAs($buyer)->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonPath('0.pickup_code', PickupCode::display(PickupCode::forOrder($order)));

        $this->actingAs($seller)->getJson('/api/v1/orders/sales')
            ->assertOk()
            ->assertJsonMissingPath('0.pickup_code');
    }

    public function test_seller_confirms_with_the_right_code_even_if_typed_in_lowercase_with_dashes(): void
    {
        [$seller, , $order] = $this->paidOrder();
        $typed = strtolower(PickupCode::display(PickupCode::forOrder($order)));

        $this->actingAs($seller)->postJson("/api/v1/orders/{$order->id}/pickup", ['code' => $typed])->assertOk();

        $this->assertSame('completed', $order->fresh()->status);
    }

    public function test_a_modified_code_is_refused(): void
    {
        [$seller, , $order] = $this->paidOrder();
        $code = PickupCode::forOrder($order);
        $tampered = substr($code, 0, -1) . ($code[11] === 'A' ? 'B' : 'A');

        $this->actingAs($seller)->postJson("/api/v1/orders/{$order->id}/pickup", ['code' => $tampered])->assertStatus(422);
        $this->assertSame('paid', $order->fresh()->status);
    }

    public function test_a_code_of_another_order_is_refused(): void
    {
        [$seller, , $order] = $this->paidOrder();
        $other = PickupCode::compute($order->id + 1, $order->buyer_id, $order->listing_id);

        $this->actingAs($seller)->postJson("/api/v1/orders/{$order->id}/pickup", ['code' => $other])->assertStatus(422);
    }

    public function test_buyer_gets_403_and_stranger_gets_404_on_pickup(): void
    {
        [, $buyer, $order] = $this->paidOrder();
        $stranger = $this->makeUser();
        $code = PickupCode::forOrder($order);

        $this->actingAs($buyer)->postJson("/api/v1/orders/{$order->id}/pickup", ['code' => $code])->assertStatus(403);
        $this->actingAs($stranger)->postJson("/api/v1/orders/{$order->id}/pickup", ['code' => $code])->assertStatus(404);
    }
}
