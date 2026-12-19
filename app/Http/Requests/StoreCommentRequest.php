<?php

namespace App\Http\Requests;

use Illuminate\Validation\Validator;

class StoreCommentRequest extends StrictFormRequest
{
    public function authorize(): bool
    {
        return true;   // login is required by the route; Chapter 3 adds the policy
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['body' => $this->tidy($this->input('body'))]);
    }

    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'min:1', 'max:500', 'not_regex:/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/'],
        ];
    }

    // Business rule: at most 10 comments per hour per user (stops comment flooding).
    protected function extraChecks(Validator $validator): void
    {
        $recent = $this->user()->comments()->where('created_at', '>=', now()->subHour())->count();

        if ($recent >= 10) {
            $validator->errors()->add('body', 'You are commenting too fast. Please wait a little.');
        }
    }
}
