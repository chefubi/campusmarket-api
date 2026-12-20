<?php

namespace App\Http\Requests;

// PATCH /api/v1/me : the user may change ONLY his name and phone. role, email, status... are not fields,
// so StrictFormRequest answers 422 if a client sends them (property-level authorisation, API3).
class UpdateProfileRequest extends StrictFormRequest
{
    public function authorize(): bool
    {
        return true;   // the route requires login; a user can only edit himself (no id in the URL)
    }

    protected function prepareForValidation(): void
    {
        $clean = [];   // only the fields that were really sent are touched

        if ($this->has('name')) {
            $clean['name'] = $this->tidy($this->input('name'));
        }
        if ($this->has('phone')) {
            $phone = $this->input('phone');
            $clean['phone'] = is_string($phone) ? preg_replace('/[\s.\-]/', '', $phone) : $phone;
        }

        $this->merge($clean);
    }

    public function rules(): array
    {
        return [
            'name'  => ['sometimes', 'required', 'string', 'min:2', 'max:80'],
            'phone' => ['sometimes', 'nullable', 'regex:/^6[0-9]{8}$/'],
        ];
    }
}
