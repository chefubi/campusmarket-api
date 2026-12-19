<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// What a user sees about HIMSELF (login, register, GET /api/user).
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'      => $this->id,
            'name'    => $this->name,
            'email'   => $this->email,
            'phone'   => $this->phone,
            'role'    => $this->role,
            'balance' => (int) optional($this->wallet)->balance,
        ];
    }
}
