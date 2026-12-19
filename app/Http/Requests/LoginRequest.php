<?php

namespace App\Http\Requests;

class LoginRequest extends StrictFormRequest
{
    public function authorize(): bool
    {
        return true;   // guests log in
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        $this->merge([
            'email' => is_string($email) ? strtolower(trim($email)) : $email,
        ]);
    }

    public function rules(): array
    {
        return [
            'email'    => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:255'],   // max: refuse giant strings before hashing
        ];
    }
}
