<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\WalletTransaction;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Chapter 6.5: the payment is atomic and idempotent.
// NOTE: PHPUnit sends requests one after the other, so these tests prove the rules that make the parallel
// attack fail (lock, second look, 409, keys, unique constraint). The REAL parallel attack is the lab script
// lab/parallel_pay.php (20 simultaneous requests) that you run against MySQL.
class PaymentRaceTest extends TestCase
{
    use RefreshDatabase;

    private function pending(int $balance = 100000, int $price = 5000): array
    {
        $seller = $this->makeUser();
        $buyer = $this->makeUser([], $balance);
        $listing = $this->makeListing($seller, ['price' => $price]);
        $order = Order::create(['buyer_id' => $buyer->id, 'listing_id' => $listing->id, 'amount' => $price, 'status' => 'pending']);

        return [$seller, $buyer, $listing, $order];
    }

    public function test_paying_twice_is_refused_and_money_leaves_only_once(): void
    {
        [$seller, $buyer, , $order] = $this->pending();

        $this->actingAs($buyer)->postJson("/api/v1/orders/{$order->id}/pay")->assertOk();
        $this->actingAs($buyer)->postJson("/api/v1/orders/{$order->id}/pay")->assertStatus(409);

        $this->assertSame(95000, (int) $buyer->wallet->fresh()->balance);
        $this->assertSame(5000, (int) $seller->wallet->fresh()->balance);
    }

    public function test_same_idempotency_key_replays_without_a_second_payment(): void
    {
        [, $buyer, , $order] = $this->pending();
        $headers = ['Idempotency-Key' => 'key-0001-abcdef'];

        $first = $this->actingAs($buyer)->postJson("/api/v1/orders/{$order->id}/pay", [], $headers)->assertOk();
        $second = $this->actingAs($buyer)->postJson("/api/v1/orders/{$order->id}/pay", [], $headers)->assertOk();

        $this->assertNull($first->headers->get('Idempotent-Replay'));
        $this->assertSame('true', $second->headers->get('Idempotent-Replay'));
        $this->assertSame(95000, (int) $buyer->wallet->fresh()->balance);
        $this->assertDatabaseCount('idempotency_keys', 1);
    }

    public function test_an_idempotency_key_cannot_be_reused_for_another_order(): void
    {
        [, $buyer, , $order] = $this->pending();
        $headers = ['Idempotency-Key' => 'key-0002-abcdef'];
        $this->actingAs($buyer)->postJson("/api/v1/orders/{$order->id}/pay", [], $headers)->assertOk();

        $listing2 = $this->makeListing($this->makeUser(), ['price' => 1000]);
        $order2 = Order::create(['buyer_id' => $buyer->id, 'listing_id' => $listing2->id, 'amount' => 1000, 'status' => 'pending']);

        $this->actingAs($buyer)->postJson("/api/v1/orders/{$order2->id}/pay", [], $headers)->assertStatus(422);
        $this->assertSame('pending', $order2->fresh()->status);
    }

    public function test_a_malformed_idempotency_key_is_refused(): void
    {
        [, $buyer, , $order] = $this->pending();

        $this->actingAs($buyer)->postJson("/api/v1/orders/{$order->id}/pay", [], ['Idempotency-Key' => 'short'])->assertStatus(422);
        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_two_buyers_cannot_both_buy_the_same_item(): void
    {
        [, $buyer1, $listing, $order1] = $this->pending();
        $buyer2 = $this->makeUser([], 100000);
        $order2 = Order::create(['buyer_id' => $buyer2->id, 'listing_id' => $listing->id, 'amount' => 5000, 'status' => 'pending']);

        $this->actingAs($buyer1)->postJson("/api/v1/orders/{$order1->id}/pay")->assertOk();
        $this->actingAs($buyer2)->postJson("/api/v1/orders/{$order2->id}/pay")->assertStatus(409);

        $this->assertSame(100000, (int) $buyer2->wallet->fresh()->balance);
        $this->assertSame('pending', $order2->fresh()->status);
    }

    public function test_insufficient_balance_changes_nothing(): void
    {
        [$seller, $buyer, $listing, $order] = $this->pending(balance: 100, price: 5000);

        $this->actingAs($buyer)->postJson("/api/v1/orders/{$order->id}/pay")->assertStatus(422);

        $this->assertSame(100, (int) $buyer->wallet->fresh()->balance);
        $this->assertSame(0, (int) $seller->wallet->fresh()->balance);
        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame('available', $listing->fresh()->status);
    }

    public function test_the_database_refuses_a_second_payment_row_for_the_same_order(): void
    {
        [, $buyer, , $order] = $this->pending();
        $row = ['wallet_id' => $buyer->wallet->id, 'type' => 'payment', 'amount' => -5000, 'order_id' => $order->id];

        WalletTransaction::create($row);

        $this->expectException(QueryException::class);
        WalletTransaction::create($row);
    }
}
