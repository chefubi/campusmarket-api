<?php

namespace App\Http\Requests;

class MobileTokenRequest extends StrictFormRequest
{
    public function authorize(): bool
    {
        return true;   // credentials are the proof
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        $this->merge(['email' => is_string($email) ? strtolower(trim($email)) : $email]);
    }

    public function rules(): array
    {
        return [
            'email'       => ['required', 'email', 'max:254'],
            'password'    => ['required', 'string', 'max:255'],
            'device_name' => ['required', 'string', 'min:2', 'max:60', 'regex:/^[\w .\-]+$/u'],
        ];
    }
}
