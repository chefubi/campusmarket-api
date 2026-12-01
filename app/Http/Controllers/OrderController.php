<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Models\Order;
use App\Models\WalletTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    // GET /api/orders : orders I placed as a buyer
    public function index(Request $request)
    {
        return Order::where('buyer_id', $request->user()->id)
            ->with('listing.user:id,name')
            ->latest()
            ->get();
    }

    // GET /api/orders/sales : orders other students placed on MY listings
    public function sales(Request $request)
    {
        return Order::whereHas('listing', fn ($q) => $q->where('user_id', $request->user()->id))
            ->with(['listing:id,title,price', 'buyer:id,name'])
            ->latest()
            ->get();
    }

    // POST /api/orders {listing_id} : place an order (starts "pending")
    public function store(Request $request)
    {
        $data = $request->validate([
            'listing_id' => ['required', 'integer', 'exists:listings,id'],
        ]);

        $listing = Listing::findOrFail($data['listing_id']);

        abort_if($listing->status !== 'available', 422, 'This item is no longer available.');
        abort_if($listing->user_id === $request->user()->id, 422, 'You cannot buy your own item.');

        $order = Order::create([
            'buyer_id'   => $request->user()->id,
            'listing_id' => $listing->id,
            'amount'     => $listing->price,      // the price comes from the database, never from the client
            'status'     => 'pending',
        ]);

        return response()->json($order->load('listing.user:id,name'), 201);
    }

    // POST /api/orders/{order}/pay : pay from my wallet
    public function pay(Request $request, Order $order)
    {
        $buyer = $request->user();

        abort_unless($order->buyer_id === $buyer->id, 403);
        abort_if($order->status !== 'pending', 422, 'This order is not waiting for payment.');

        $buyerWallet = $buyer->wallet;
        abort_if($buyerWallet->balance < $order->amount, 422, 'Not enough money in your wallet.');

        $listing = $order->listing;
        $sellerWallet = $listing->user->wallet;

        // A transaction = all steps succeed together, or none of them happen.
        // NOTE for Chapter 6: this version has a race condition (two requests at the
        // same moment can spend the same balance). We will fix it there.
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

        return response()->json([
            'order'   => $order->fresh()->load('listing.user:id,name'),
            'balance' => (int) $buyerWallet->fresh()->balance,
        ]);
    }
}
