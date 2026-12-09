<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class StrongPassword implements ValidationRule
{
    public function __construct(
        private readonly ?string $email = null,
        private readonly ?string $firstName = null,
        private readonly ?string $lastName = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (
            ! is_string($value)
            || preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9\s])\S{8,64}$/uD', $value) !== 1
        ) {
            $fail('Use 8–64 characters with uppercase and lowercase letters, a number, and a special character. Do not use spaces.');

            return;
        }

        $emailName = explode('@', strtolower((string) $this->email), 2)[0];

        foreach ([$emailName, $this->firstName, $this->lastName] as $identityPart) {
            $identityPart = trim((string) $identityPart);

            if ($identityPart !== '' && mb_stripos($value, $identityPart, 0, 'UTF-8') !== false) {
                $fail('Your password must not contain your email name or first or last name.');

                return;
            }
        }
    }
}
