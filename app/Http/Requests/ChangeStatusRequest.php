<?php

namespace App\Http\Requests;

class ChangeStatusRequest extends StrictFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('changeStatus', $this->route('user'));
    }

    public function rules(): array
    {
        return ['status' => ['required', 'string', 'in:active,suspended']];
    }
}
