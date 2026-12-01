<?php

namespace App\Http\Controllers;

use App\Models\WalletTransaction;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    // GET /api/wallet : my balance and my history
    public function show(Request $request)
    {
        $wallet = $request->user()->wallet;

        return [
            'balance'      => (int) $wallet->balance,
            'transactions' => $wallet->transactions()->latest()->limit(50)->get(),
        ];
    }

    // POST /api/wallet/deposit {amount} : top up (SIMULATED: no real payment provider here)
    public function deposit(Request $request)
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'between:100,1000000'],
        ]);

        $wallet = $request->user()->wallet;
        $wallet->increment('balance', $data['amount']);

        WalletTransaction::create([
            'wallet_id'   => $wallet->id,
            'type'        => 'deposit',
            'amount'      => $data['amount'],
            'description' => 'Wallet top-up',
        ]);

        return ['balance' => (int) $wallet->fresh()->balance];
    }
}
