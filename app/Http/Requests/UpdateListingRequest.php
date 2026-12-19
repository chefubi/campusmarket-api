<?php

namespace App\Http\Requests;

use Illuminate\Validation\Validator;

class UpdateListingRequest extends StrictFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('listing'));   // ListingPolicy::update: a non-owner gets 403 BEFORE validation runs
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
        ];
    }

    // Business rule: a sold listing can no longer be changed.
    protected function extraChecks(Validator $validator): void
    {
        $listing = $this->route('listing');

        if ($listing && $listing->status !== 'available') {
            $validator->errors()->add('title', 'A sold listing cannot be changed.');
        }
    }
}
