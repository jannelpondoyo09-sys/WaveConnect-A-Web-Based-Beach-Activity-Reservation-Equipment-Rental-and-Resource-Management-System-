<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class PhilippineMobileNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^(09|\+639)\d{9}$/D', $value) !== 1) {
            $fail('Enter a Philippine mobile number, such as 09171234567 or +639171234567.');
        }
    }
}
