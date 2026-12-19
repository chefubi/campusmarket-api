<?php

namespace App\Http\Requests;

use App\Models\Listing;
use App\Models\Order;
use Illuminate\Validation\Validator;

class StoreOrderRequest extends StrictFormRequest
{
    public function authorize(): bool
    {
        return true;   // Chapter 3 adds the policy
    }

    public function rules(): array
    {
        return [
            'listing_id' => ['required', 'integer', 'exists:listings,id'],
        ];
    }

    // Business rules. The price is NOT a field here: the server copies it from the listing.
    protected function extraChecks(Validator $validator): void
    {
        $listing = Listing::find($this->integer('listing_id'));
        $buyerId = $this->user()->id;

        if (! $listing) {
            return;
        }
        if ($listing->status !== 'available') {
            $validator->errors()->add('listing_id', 'This item is no longer available.');
        } elseif ($listing->user_id === $buyerId) {
            $validator->errors()->add('listing_id', 'You cannot buy your own item.');
        } elseif (Order::where('buyer_id', $buyerId)->where('listing_id', $listing->id)->where('status', 'pending')->exists()) {
            $validator->errors()->add('listing_id', 'You already have a pending order for this item.');
        }
    }
}
