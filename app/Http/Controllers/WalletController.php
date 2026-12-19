<?php

namespace App\Http\Controllers;

use App\Http\Requests\DepositRequest;
use App\Http\Resources\WalletTransactionResource;
use App\Models\WalletTransaction;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class WalletController extends Controller
{
    public function show(Request $request)
    {
        $wallet = $request->user()->wallet;
        Gate::authorize('view', $wallet);

        return [
            'balance'      => (int) $wallet->balance,
            'transactions' => WalletTransactionResource::collection($wallet->transactions()->latest()->limit(50)->get())->resolve(),
        ];
    }

    // SIMULATED top-up: no real payment provider.
    public function deposit(DepositRequest $request)
    {
        $wallet = $request->user()->wallet;
        Gate::authorize('deposit', $wallet);
        $amount = $request->validated()['amount'];

        $wallet->increment('balance', $amount);

        WalletTransaction::create([
            'wallet_id'   => $wallet->id,
            'type'        => 'deposit',
            'amount'      => $amount,
            'description' => 'Wallet top-up',
        ]);

        Audit::log('wallet.deposit', $request->user(), null, ['amount' => $amount]);

        return ['balance' => (int) $wallet->fresh()->balance];
    }
}
