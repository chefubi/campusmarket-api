<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

// Base class of every state-changing request in CampusMarket (Chapter 2, requirement R4).
//  1. validated() only returns the fields that have a rule (an allow-list).
//  2. A field that has NO rule (is_admin=true, role=admin, ...) is REJECTED with a 422 error.
//  3. Business rules (extraChecks) run only after the basic rules passed.
abstract class StrictFormRequest extends FormRequest
{
    // Keys allowed in the request even though they have no rule of their own
    // (example: password_confirmation, which belongs to the "confirmed" rule).
    protected function allowedExtraKeys(): array
    {
        return [];
    }

    // Children put their business rules here (example: "max 20 active listings").
    protected function extraChecks(Validator $validator): void
    {
    }

    // The keys of $input that are not in $allowed.
    public static function unknownKeys(array $input, array $allowed): array
    {
        return array_values(array_diff(array_keys($input), $allowed));
    }

    // Canonical form of a text: trimmed, and runs of spaces/tabs/new lines become one space.
    protected function tidy(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        return trim(preg_replace('/\s+/u', ' ', $value) ?? '');
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $allowed = array_merge(array_keys($this->rules()), $this->allowedExtraKeys());

                foreach (self::unknownKeys($this->all(), $allowed) as $key) {
                    $validator->errors()->add((string) $key, 'This field is not allowed.');
                }

                if (! $validator->errors()->any()) {
                    $this->extraChecks($validator);
                }
            },
        ];
    }
}
