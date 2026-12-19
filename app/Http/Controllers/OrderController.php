<?php

namespace App\Http\Controllers;

use App\Http\Requests\PickupRequest;
use App\Http\Requests\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Listing;
use App\Models\Order;
use App\Models\WalletTransaction;
use App\Support\Audit;
use App\Support\PickupCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Order::class);

        return OrderResource::collection(
            Order::where('buyer_id', $request->user()->id)
                ->with('listing.user:id,name')
                ->latest()
                ->get()
        );
    }

    public function sales(Request $request)
    {
        Gate::authorize('viewAny', Order::class);

        return OrderResource::collection(
            Order::whereHas('listing', fn ($q) => $q->where('user_id', $request->user()->id))
                ->with(['listing', 'buyer:id,name'])
                ->latest()
                ->get()
        );
    }

    public function store(StoreOrderRequest $request)
    {
        Gate::authorize('create', Order::class);

        $listing = Listing::findOrFail($request->validated()['listing_id']);

        $order = Order::create([
            'buyer_id'   => $request->user()->id,
            'listing_id' => $listing->id,
            'amount'     => $listing->price,   // price comes from the database
            'status'     => 'pending',
        ]);

        Audit::log('order.created', $request->user(), $order, ['amount' => $order->amount]);

        return (new OrderResource($order->load('listing.user:id,name')))->response()->setStatusCode(201);
    }

    public function pay(Request $request, Order $order)
    {
        $buyer = $request->user();

        Gate::authorize('pay', $order);   // buyer only: seller -> 403, stranger -> 404
        abort_if($order->status !== 'pending', 422, 'This order is not waiting for payment.');

        $buyerWallet = $buyer->wallet;
        abort_if($buyerWallet->balance < $order->amount, 422, 'Not enough money in your wallet.');

        $listing = $order->listing;
        $sellerWallet = $listing->user->wallet;

        // Chapter 6 fixes the race condition in this block.
        DB::transaction(function () use ($order, $listing, $buyerWallet, $sellerWallet) {
            $buyerWallet->decrement('balance', $order->amount);
            $sellerWallet->increment('balance', $order->amount);

            WalletTransaction::create([
                'wallet_id'   => $buyerWallet->id,
                'type'        => 'payment',
                'amount'      => -$order->amount,
                'description' => 'Paid for: ' . $listing->title,
                'order_id'    => $order->id,
            ]);
            WalletTransaction::create([
                'wallet_id'   => $sellerWallet->id,
                'type'        => 'sale',
                'amount'      => $order->amount,
                'description' => 'Sold: ' . $listing->title,
                'order_id'    => $order->id,
            ]);

            $order->update(['status' => 'paid']);
            $listing->status = 'sold';
            $listing->save();
        });

        Audit::log('order.paid', $buyer, $order, ['amount' => $order->amount]);

        return [
            'order'   => (new OrderResource($order->fresh()->load('listing.user:id,name')))->resolve(),
            'balance' => (int) $buyerWallet->fresh()->balance,
        ];
    }

    // POST /api/orders/{order}/pickup {code} : the SELLER types the code the buyer shows him.
    public function pickup(PickupRequest $request, Order $order)
    {
        Gate::authorize('confirmPickup', $order);   // seller only (also checked in PickupRequest)

        abort_if($order->status !== 'paid', 422, 'This order is not waiting for pickup.');

        if (! PickupCode::matches($order, $request->validated()['code'])) {
            Audit::log('order.pickup_failed', $request->user(), $order);   // the wrong code is NOT stored

            return response()->json(['message' => 'The code is not valid.'], 422);
        }

        $order->update(['status' => 'completed']);
        Audit::log('order.pickup_confirmed', $request->user(), $order);

        return new OrderResource($order->load(['listing', 'buyer:id,name']));
    }
}
