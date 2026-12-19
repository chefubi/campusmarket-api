<?php

namespace App\Http\Requests;

use App\Models\WalletTransaction;
use Illuminate\Validation\Validator;

class DepositRequest extends StrictFormRequest
{
    public function authorize(): bool
    {
        return true;   // Chapter 3 adds the policy
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'between:100,1000000'],
        ];
    }

    // Business rule: at most 1 000 000 FCFA can be added per day.
    protected function extraChecks(Validator $validator): void
    {
        $wallet = $this->user()->wallet;
        $today = (int) WalletTransaction::where('wallet_id', $wallet->id)
            ->where('type', 'deposit')
            ->where('created_at', '>=', now()->startOfDay())
            ->sum('amount');

        if ($today + $this->integer('amount') > 1000000) {
            $validator->errors()->add('amount', 'The daily top-up limit is 1 000 000 FCFA.');
        }
    }
}
