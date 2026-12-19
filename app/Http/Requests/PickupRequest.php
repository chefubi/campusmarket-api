<?php

namespace App\Http\Requests;

use Illuminate\Support\Facades\Gate;

class PickupRequest extends StrictFormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('confirmPickup', $this->route('order'));   // seller only; stranger -> 404

        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9\s\-]+$/'],
        ];
    }
}
