<?php

namespace App\Http\Requests;

use Illuminate\Validation\Validator;

class StoreListingRequest extends StrictFormRequest
{
    public function authorize(): bool
    {
        return true;   // the route already requires a login; Chapter 3 adds the policy here
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'title'       => $this->tidy($this->input('title')),
            'description' => is_string($this->input('description')) ? trim($this->input('description')) : $this->input('description'),
        ]);
    }

    public function rules(): array
    {
        return [
            'title'       => ['required', 'string', 'min:3', 'max:120', 'not_regex:/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/'],
            'description' => ['required', 'string', 'max:2000'],
            'price'       => ['required', 'integer', 'between:100,5000000'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'image'       => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
            'image_url'   => ['nullable', 'url:http,https', 'max:500'],
        ];
    }

    // Business rule: a seller can have at most 20 active listings.
    protected function extraChecks(Validator $validator): void
    {
        $active = $this->user()->listings()->where('status', 'available')->count();

        if ($active >= 20) {
            $validator->errors()->add('title', 'You already have 20 active listings. Sell or delete one first.');
        }
    }
}
