<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rules\Password;

class RegisterRequest extends StrictFormRequest
{
    public function authorize(): bool
    {
        return true;   // guests are allowed to register
    }

    protected function allowedExtraKeys(): array
    {
        return ['password_confirmation'];
    }

    // Canonical form BEFORE the rules run: same email always looks the same.
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        $phone = $this->input('phone');

        $this->merge([
            'name'  => $this->tidy($this->input('name')),
            'email' => is_string($email) ? strtolower(trim($email)) : $email,
            'phone' => is_string($phone) ? preg_replace('/[\s.\-]/', '', $phone) : $phone,
        ]);
    }

    public function rules(): array
    {
        return [
            'name'     => ['required', 'string', 'min:2', 'max:80'],
            'email'    => ['required', 'email:rfc', 'max:254', 'unique:users,email'],
            'phone'    => ['nullable', 'regex:/^6[0-9]{8}$/'],   // Cameroon mobile: 9 digits starting with 6
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'The phone number must have 9 digits and start with 6 (example: 670000000).',
        ];
    }
}
