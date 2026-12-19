<?php

namespace App\Http\Resources;

use App\Support\PickupCode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'listing_id' => $this->listing_id,
            'buyer_id'   => $this->buyer_id,
            'amount'     => (int) $this->amount,
            'status'     => $this->status,
            // The code is shown ONLY to the buyer, and only while the order is paid and not yet collected.
            'pickup_code' => $this->when(
                $request->user()?->id === $this->buyer_id && $this->status === 'paid',
                fn () => PickupCode::display(PickupCode::forOrder($this->resource))
            ),
            'created_at' => $this->created_at,
            'listing'    => new ListingResource($this->whenLoaded('listing')),
            'buyer'      => new PublicUserResource($this->whenLoaded('buyer')),
        ];
    }
}
