<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ListingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'user_id'     => $this->user_id,
            'category_id' => $this->category_id,
            'title'       => $this->title,
            'description' => $this->description,
            'price'       => (int) $this->price,
            'status'      => $this->status,
            'image_url'   => $this->image_url,
            'created_at'  => $this->created_at,
            'user'        => new PublicUserResource($this->whenLoaded('user')),
            'category'    => new CategoryResource($this->whenLoaded('category')),
        ];
    }
}
