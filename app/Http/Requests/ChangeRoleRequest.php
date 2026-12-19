<?php

namespace App\Http\Requests;

class ChangeRoleRequest extends StrictFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('changeRole', $this->route('user'));
    }

    public function rules(): array
    {
        return ['role' => ['required', 'string', 'in:member,admin']];
    }
}
