<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class PersonName implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (
            ! is_string($value)
            || $value !== trim($value)
            || mb_strlen($value) < 2
            || mb_strlen($value) > 50
            || preg_match('/^[A-Za-z\x{00C0}-\x{00FF}]+([ \'.\-][A-Za-z\x{00C0}-\x{00FF}]+)*\.?$/uD', $value) !== 1
        ) {
            $fail('Use 2–50 letters, spaces, hyphens, apostrophes, or periods.');
        }
    }
}
