<?php

namespace App\Http\Controllers;

use App\Http\Requests\PickupRequest;
use App\Http\Requests\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\IdempotencyKey;
use App\Models\Listing;
use App\Models\Order;
use App\Models\Wallet;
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
                ->limit($this->limit($request))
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
                ->limit($this->limit($request))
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

    // POST /api/orders/{order}/pay
    // Chapter 6: check and use happen inside ONE transaction, on LOCKED rows, so 20 simultaneous
    // requests cannot spend the same money twice. A repeated request is harmless (idempotent).
    public function pay(Request $request, Order $order)
    {
        Gate::authorize('pay', $order);   // buyer only: seller -> 403, stranger -> 404

        $buyer = $request->user();
        $key = $request->header('Idempotency-Key');

        if ($key !== null && ! preg_match('/^[A-Za-z0-9_\-]{8,64}$/', $key)) {
            abort(422, 'Idempotency-Key must be 8 to 64 letters, digits, - or _.');
        }

        $outcome = DB::transaction(function () use ($order, $buyer, $key) {
            // 1. Lock the order. A second request for the same order WAITS here until we commit.
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            // 2. Same key already used by this user? Replay: no second payment.
            if ($key !== null) {
                $seen = IdempotencyKey::where('user_id', $buyer->id)->where('key', $key)->first();
                if ($seen) {
                    abort_unless($seen->route === 'orders.pay:' . $locked->id, 422, 'This Idempotency-Key was used for another request.');

                    return ['replay' => true];
                }
            }

            // 3. Check AGAIN, now that we hold the lock (this is what removes the race).
            if ($locked->status !== 'pending') {
                abort(409, 'Order already processed.');
            }

            // 4. Lock the item: two buyers cannot both buy the last one.
            $listing = Listing::whereKey($locked->listing_id)->lockForUpdate()->firstOrFail();
            if ($listing->status !== 'available') {
                abort(409, 'This item has already been sold.');
            }

            // 5. Lock both wallets, always in the same order (lowest id first): no deadlock.
            $wallets = Wallet::whereIn('user_id', [$buyer->id, $listing->user_id])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('user_id');
            $buyerWallet = $wallets->get($buyer->id);
            $sellerWallet = $wallets->get($listing->user_id);
            abort_if(! $buyerWallet || ! $sellerWallet, 422, 'Wallet not found.');

            if ($buyerWallet->balance < $locked->amount) {
                abort(422, 'Not enough money in your wallet.');
            }

            // 6. Use.
            $buyerWallet->decrement('balance', $locked->amount);
            $sellerWallet->increment('balance', $locked->amount);

            WalletTransaction::create([
                'wallet_id'   => $buyerWallet->id,
                'type'        => 'payment',
                'amount'      => -$locked->amount,
                'description' => 'Paid for: ' . $listing->title,
                'order_id'    => $locked->id,
            ]);
            WalletTransaction::create([
                'wallet_id'   => $sellerWallet->id,
                'type'        => 'sale',
                'amount'      => $locked->amount,
                'description' => 'Sold: ' . $listing->title,
                'order_id'    => $locked->id,
            ]);

            $locked->update(['status' => 'paid']);
            $listing->status = 'sold';
            $listing->save();

            if ($key !== null) {
                IdempotencyKey::create([
                    'user_id'     => $buyer->id,
                    'key'         => $key,
                    'route'       => 'orders.pay:' . $locked->id,
                    'status_code' => 200,
                    'response'    => ['order_id' => $locked->id],
                ]);
            }

            return ['replay' => false];
        });

        if (! $outcome['replay']) {
            Audit::log('order.paid', $buyer, $order, ['amount' => $order->amount]);
        }

        // The answer is built from the database, so a replay shows the same result as the first call.
        $response = response()->json([
            'order'   => (new OrderResource($order->fresh()->load('listing.user:id,name')))->resolve(),
            'balance' => (int) $buyer->wallet()->value('balance'),
        ]);

        return $outcome['replay'] ? $response->header('Idempotent-Replay', 'true') : $response;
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

    // GET /api/v1/orders/{order} : buyer or seller only (a stranger gets 404)
    public function show(Order $order)
    {
        Gate::authorize('view', $order);

        return new OrderResource($order->load(['listing.user:id,name', 'buyer:id,name']));
    }

    // per_page, forced between 1 and 100 (default 50): nobody can ask for every order of the school.
    private function limit(Request $request): int
    {
        return min(max((int) $request->query('per_page', 50), 1), 100);
    }
}
